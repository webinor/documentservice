<?php

namespace App\Services;

use App\Models\ExpenseLimit;
use App\Models\ExpenseCategory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExpenseLimitService
{
    protected UserServiceClient $userServiceClient;

    protected $employeeCategories = null;

    public function __construct(UserServiceClient $userServiceClient)
    {
        $this->userServiceClient = $userServiceClient;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATIONS
    |--------------------------------------------------------------------------
    */

    /**
     * Récupère les catégories d'employés depuis le User Service.
     */
    protected function getEmployeeCategories(): array
    {
        if ($this->employeeCategories === null) {
            $this->employeeCategories =
                $this->userServiceClient->getEmployeeCategories();
        }

        return $this->employeeCategories;
    }

    /**
     * Vérifie l'existence d'une catégorie d'employé.
     */
    protected function validateEmployeeCategory(int $employeeCategoryId): void
    {
        throw new \Exception(json_encode($this->getEmployeeCategories()), 1);
        
        $exists = collect($this->getEmployeeCategories())->contains(
            function ($category) use ($employeeCategoryId) {
                return (int) data_get($category, 'id') === $employeeCategoryId;
            }
        );

        if (!$exists) {
            throw ValidationException::withMessages([
                'employee_category_id' => [
                    "La catégorie d'employé sélectionnée {$employeeCategoryId} n'existe pas dans le User Service."
                ],
            ]);
        }
    }

    /**
     * Vérifie plusieurs catégories d'employés.
     */
    protected function validateEmployeeCategories(array $employeeCategoryIds): void
    {
        $categories = collect($this->getEmployeeCategories());

        $existingIds = $categories->map(function ($category) {
            return (int) data_get($category, 'id');
        });

        $invalidIds = collect($employeeCategoryIds)
            ->unique()
            ->filter(function ($id) use ($existingIds) {
                return !$existingIds->contains((int) $id);
            })
            ->values()
            ->all();

        if (!empty($invalidIds)) {
            throw ValidationException::withMessages([
                'employee_category_ids' => [
                    'Certaines catégories d’employés sont introuvables dans le User Service : '
                    . implode(', ', $invalidIds),
                ],
            ]);
        }
    }

    /**
     * Vérifie la cohérence d'une période.
     *
     * Convention : [valid_from, valid_to)
     */
    protected function validatePeriod(array $data): void
    {
        if (empty($data['valid_from'])) {
            throw ValidationException::withMessages([
                'valid_from' => [
                    'La date de début est obligatoire.'
                ],
            ]);
        }

        $start = Carbon::parse($data['valid_from']);

        if (!empty($data['valid_to'])) {
            $end = Carbon::parse($data['valid_to']);

            if ($end->lessThanOrEqualTo($start)) {
                throw ValidationException::withMessages([
                    'valid_to' => [
                        'La date de fin doit être strictement postérieure à la date de début.'
                    ],
                ]);
            }
        }

        if (isset($data['amount']) && (float) $data['amount'] < 0) {
            throw ValidationException::withMessages([
                'amount' => [
                    'Le montant du plafond ne peut pas être négatif.'
                ],
            ]);
        }
    }

    /**
     * Verrouille les catégories de dépenses concernées.
     *
     * Ce verrouillage permet de sérialiser les créations
     * et modifications portant sur les mêmes catégories.
     */
    protected function lockExpenseCategories(array $categoryIds): void
    {
        $categoryIds = collect($categoryIds)
            ->map(function ($id) {
                return (int) $id;
            })
            ->unique()
            ->sort()
            ->values();

        if ($categoryIds->isEmpty()) {
            return;
        }

        $categories = ExpenseCategory::query()
            ->whereIn('id', $categoryIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $existingIds = $categories->pluck('id')
            ->map(function ($id) {
                return (int) $id;
            });

        $missingIds = $categoryIds->diff($existingIds);

        if ($missingIds->isNotEmpty()) {
            throw ValidationException::withMessages([
                'expense_category_id' => [
                    'Certaines catégories de dépenses sont introuvables.'
                ],
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CHEVAUCHEMENTS
    |--------------------------------------------------------------------------
    */

    /**
     * Empêche deux plafonds actifs de se chevaucher
     * pour une même combinaison.
     *
     * Les intervalles sont semi-ouverts :
     * [valid_from, valid_to)
     */
    protected function validateNoOverlap(
        array $data,
        ?int $exceptId = null
    ): void {
        $start = Carbon::parse($data['valid_from']);

        $query = ExpenseLimit::query()
            ->where('expense_category_id', $data['expense_category_id'])
            ->where('employee_category_id', $data['employee_category_id'])
            ->where('scope', $data['scope'])
            ->where('is_active', true);

        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        /*
         * Une période existante chevauche la nouvelle période si :
         *
         * existing.valid_from < new.valid_to
         * ET
         * existing.valid_to > new.valid_from
         *
         * Les bornes NULL sont considérées comme infinies.
         */

        $query->where(function ($q) use ($start) {
            $q->whereNull('valid_to')
                ->orWhere('valid_to', '>', $start);
        });

        if (!empty($data['valid_to'])) {
            $end = Carbon::parse($data['valid_to']);

            $query->where('valid_from', '<', $end);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'valid_from' => [
                    'Un plafond actif existe déjà pour cette combinaison sur cette période.'
                ],
            ]);
        }
    }

    /**
     * Recherche le prochain plafond programmé
     * pour une combinaison donnée.
     */
    protected function getNextScheduledLimit(
        array $data,
        Carbon $referenceDate,
        ?int $exceptId = null
    ): ?ExpenseLimit {
        $query = ExpenseLimit::query()
            ->where('expense_category_id', $data['expense_category_id'])
            ->where('employee_category_id', $data['employee_category_id'])
            ->where('scope', $data['scope'])
            ->where('is_active', true)
            ->where('valid_from', '>', $referenceDate)
            ->orderBy('valid_from');

        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        return $query->lockForUpdate()->first();
    }

    /**
 * Vérifie les combinaisons possibles avant une création en masse.
 *
 * Génère le produit cartésien :
 * catégories de dépenses × catégories d'employés × portées.
 *
 * Une combinaison est AVAILABLE si aucun plafond actif
 * ne chevauche la période demandée.
 */
public function getAvailableCombinations(array $data): array
{
    $expenseCategoryIds = collect($data['expense_category_ids'])
        ->map(function ($id) {
            return (int) $id;
        })
        ->unique()
        ->values();

    $employeeCategoryIds = collect($data['employee_category_ids'])
        ->map(function ($id) {
            return (int) $id;
        })
        ->unique()
        ->values();

    $scopes = collect($data['scopes'])
        ->unique()
        ->values();

    // Vérifier les catégories d'employés auprès du User Service.
    $this->validateEmployeeCategories(
        $employeeCategoryIds->all()
    );

    $this->validatePeriod([
        'valid_from' => $data['valid_from'],
        'valid_to' => $data['valid_to'] ?? null,
    ]);

    $start = Carbon::parse($data['valid_from']);

    $end = !empty($data['valid_to'])
        ? Carbon::parse($data['valid_to'])
        : null;

    /*
     * Récupérer les plafonds actifs qui pourraient chevaucher
     * la période demandée.
     *
     * Convention : [valid_from, valid_to)
     */
    $existingQuery = ExpenseLimit::query()
        ->with('expense_category:id,code,name')
        ->whereIn('expense_category_id', $expenseCategoryIds)
        ->whereIn('employee_category_id', $employeeCategoryIds)
        ->whereIn('scope', $scopes)
        ->where('is_active', true)
        ->where(function ($query) use ($start) {
            $query->whereNull('valid_to')
                ->orWhere('valid_to', '>', $start);
        });

    if ($end !== null) {
        $existingQuery->where('valid_from', '<', $end);
    }

    $existingLimits = $existingQuery->get();

    /*
     * Indexer les plafonds existants par combinaison.
     */
    $existingByCombination = [];

    foreach ($existingLimits as $existingLimit) {
        $key = implode('|', [
            $existingLimit->expense_category_id,
            $existingLimit->employee_category_id,
            $existingLimit->scope,
        ]);

        if (!isset($existingByCombination[$key])) {
            $existingByCombination[$key] = $existingLimit;
        }
    }

    /*
     * Récupérer les libellés des catégories employé.
     */
    $employeeCategories = collect($this->getEmployeeCategories())
        ->keyBy(function ($category) {
            return (int) data_get($category, 'id');
        });

    /*
     * Générer le produit cartésien.
     */
    $combinations = [];

    $expenseCategories = ExpenseCategory::query()
    ->whereIn('id', $expenseCategoryIds)
    ->get()
    ->keyBy('id');

foreach ($expenseCategoryIds as $expenseCategoryId) {

    $expenseCategory = $expenseCategories->get($expenseCategoryId);

        foreach ($employeeCategoryIds as $employeeCategoryId) {

            $employeeCategory = $employeeCategories->get(
                (int) $employeeCategoryId
            );

            foreach ($scopes as $scope) {

                $key = implode('|', [
                    $expenseCategoryId,
                    $employeeCategoryId,
                    $scope,
                ]);

                $conflictingLimit = $existingByCombination[$key] ?? null;

                $available = $conflictingLimit === null;

                $combinations[] = [
                    'expense_category_id' => (int) $expenseCategoryId,
                    'expense_category' => $expenseCategory ? [
                        'id' => $expenseCategory->id,
                        'code' => $expenseCategory->code,
                        'name' => $expenseCategory->name,
                    ] : null,

                    'employee_category_id' => (int) $employeeCategoryId,
                    'employee_category' => $employeeCategory,

                    'scope' => $scope,

                    'status' => $available
                        ? 'AVAILABLE'
                        : 'CONFLICT',

                    'available' => $available,

                    'conflicting_limit' => $conflictingLimit ? [
                        'id' => $conflictingLimit->id,
                        'amount' => $conflictingLimit->amount,
                        'valid_from' => $conflictingLimit->valid_from,
                        'valid_to' => $conflictingLimit->valid_to,
                    ] : null,
                ];
            }
        }
    }

    $availableCount = collect($combinations)
        ->where('available', true)
        ->count();

    $conflictCount = count($combinations) - $availableCount;

    return [
        'total' => count($combinations),
        'available_count' => $availableCount,
        'conflict_count' => $conflictCount,
        'valid_from' => $start->toDateTimeString(),
        'valid_to' => $end ? $end->toDateTimeString() : null,
        'combinations' => $combinations,
    ];
}

    /*
    |--------------------------------------------------------------------------
    | LISTING
    |--------------------------------------------------------------------------
    */

    /**
     * Liste les plafonds avec filtres.
     */
    public function getAll(array $filters = [])
    {
        $query = ExpenseLimit::with('expense_category')
            ->orderBy('scope')
            ->orderBy('employee_category_id')
            ->orderBy('expense_category_id')
            ->orderByDesc('valid_from');

        if (!empty($filters['scope'])) {
            $query->where('scope', $filters['scope']);
        }

        if (isset($filters['employee_category_id'])) {
            $query->where(
                'employee_category_id',
                $filters['employee_category_id']
            );
        }

        if (isset($filters['expense_category_id'])) {
            $query->where(
                'expense_category_id',
                $filters['expense_category_id']
            );
        }

        if (isset($filters['is_active'])) {
            $query->where(
                'is_active',
                filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN)
            );
        }

        /*
         * Filtre de vue :
         *
         * current  : en vigueur
         * scheduled: programmés
         * history  : historique
         */

        if (!empty($filters['period'])) {
            $now = Carbon::now();

            if ($filters['period'] === 'current') {
                $query->where('valid_from', '<=', $now)
                    ->where(function ($q) use ($now) {
                        $q->whereNull('valid_to')
                            ->orWhere('valid_to', '>', $now);
                    })
                    ->where('is_active', true);
            }

            if ($filters['period'] === 'scheduled') {
                $query->where('valid_from', '>', $now)
                    ->where('is_active', true);
            }

            if ($filters['period'] === 'history') {
                $query->where(function ($q) use ($now) {
                    $q->where('valid_to', '<=', $now)
                        ->orWhere('is_active', false);
                });
            }
        }

        return $query->paginate(
            isset($filters['per_page'])
                ? (int) $filters['per_page']
                : 20
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CREATION INDIVIDUELLE
    |--------------------------------------------------------------------------
    */

    /**
     * Crée un plafond.
     */
    public function create(array $data): ExpenseLimit
    {
        $this->validateEmployeeCategory(
            (int) $data['employee_category_id']
        );

        $this->validatePeriod($data);

        return DB::transaction(function () use ($data) {

            $this->lockExpenseCategories([
                $data['expense_category_id'],
            ]);

            $this->validateNoOverlap($data);

            return ExpenseLimit::create($data);
        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | CREATION EN MASSE
    |--------------------------------------------------------------------------
    */

    /**
     * Crée plusieurs plafonds dans une transaction unique.
     *
     * Format attendu :
     *
     * [
     *     [
     *         'expense_category_id' => 1,
     *         'employee_category_id' => 2,
     *         'scope' => 'LOCAL',
     *         'amount' => 25000,
     *         'valid_from' => '2027-01-01 00:00:00',
     *         'valid_to' => null,
     *     ],
     * ]
     */
    public function bulkCreate(array $limits): array
    {
        if (empty($limits)) {
            throw ValidationException::withMessages([
                'limits' => [
                    'Aucun plafond à enregistrer.'
                ],
            ]);
        }

        /*
         * Vérification des catégories employé avant transaction.
         */
        $employeeCategoryIds = collect($limits)
            ->pluck('employee_category_id')
            ->unique()
            ->values()
            ->all();

        $this->validateEmployeeCategories($employeeCategoryIds);

        foreach ($limits as $index => $data) {
            try {
                $this->validatePeriod($data);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages([
                    'limits.' . $index => $e->errors(),
                ]);
            }
        }

        return DB::transaction(function () use ($limits) {

            /*
             * Verrouillage de toutes les catégories concernées,
             * dans un ordre déterministe.
             */
            $categoryIds = collect($limits)
                ->pluck('expense_category_id')
                ->unique()
                ->values()
                ->all();

            $this->lockExpenseCategories($categoryIds);

            $createdLimits = [];

            foreach ($limits as $index => $data) {

                try {
                    $this->validateNoOverlap($data);

                    $createdLimits[] = ExpenseLimit::create($data);

                } catch (ValidationException $e) {

                    throw ValidationException::withMessages([
                        'limits.' . $index => $e->errors(),
                    ]);
                }
            }

            return $createdLimits;

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | MODIFICATION AVEC HISTORIQUE
    |--------------------------------------------------------------------------
    */

    /**
     * Modifie un plafond sans écraser son historique.
     *
     * Deux cas sont traités :
     *
     * 1. Plafond programmé :
     *    L'ancien enregistrement est désactivé.
     *    Une nouvelle version reprend exactement la même date d'effet.
     *
     * 2. Plafond en vigueur :
     *    L'ancien enregistrement est clôturé à maintenant.
     *    Une nouvelle version commence immédiatement.
     *    Sa date de fin respecte le prochain plafond programmé.
     */
    public function update(
        ExpenseLimit $limit,
        array $data
    ): ExpenseLimit {

        $this->validateEmployeeCategory(
            (int) $data['employee_category_id']
        );

        return DB::transaction(function () use ($limit, $data) {

            /*
             * Recharger et verrouiller le plafond.
             */
            $limit = ExpenseLimit::query()
                ->where('id', $limit->id)
                ->lockForUpdate()
                ->firstOrFail();

            /*
             * Verrouiller les catégories d'origine et de destination.
             */
            $this->lockExpenseCategories([
                $limit->expense_category_id,
                $data['expense_category_id'],
            ]);

            if (!$limit->is_active) {
                throw ValidationException::withMessages([
                    'limit' => [
                        'Impossible de modifier un plafond désactivé.'
                    ],
                ]);
            }

            $now = Carbon::now();

            $oldStart = Carbon::parse($limit->valid_from);

            $isScheduled = $oldStart->greaterThanOrEqualTo($now);

            /*
             * CAS 1 : MODIFICATION D'UN PLAFOND PROGRAMMÉ
             */
            if ($isScheduled) {

                /*
                 * On conserve impérativement la date d'effet
                 * initialement programmée.
                 */
                $newStart = $oldStart->copy();

                $newData = array_merge($data, [
                    'valid_from' => $newStart,
                    'valid_to' => $limit->valid_to,
                    'is_active' => true,
                ]);

                $this->validatePeriod($newData);

                /*
                 * L'ancien enregistrement reste dans la base,
                 * mais il ne sera plus applicable.
                 */
                $limit->is_active = false;
                $limit->save();

                $this->validateNoOverlap($newData);

                return ExpenseLimit::create($newData);
            }

            /*
             * CAS 2 : MODIFICATION D'UN PLAFOND EN VIGUEUR
             */

            $oldEnd = $limit->valid_to
                ? Carbon::parse($limit->valid_to)
                : null;

            if ($oldEnd !== null && $oldEnd->lessThanOrEqualTo($now)) {
                throw ValidationException::withMessages([
                    'limit' => [
                        'Impossible de modifier un plafond dont la période de validité est expirée.'
                    ],
                ]);
            }

            /*
             * La nouvelle version commence maintenant.
             */
            $newStart = $now->copy();

            /*
             * Si la nouvelle version concerne la même combinaison,
             * on conserve la date de fin de la période précédente.
             *
             * Si la combinaison change, la nouvelle période est
             * indépendante de l'ancienne.
             */
            $sameCombination =
                (int) $data['expense_category_id'] === (int) $limit->expense_category_id
                && (int) $data['employee_category_id'] === (int) $limit->employee_category_id
                && $data['scope'] === $limit->scope;

            $newEnd = $sameCombination && $oldEnd !== null
                ? $oldEnd->copy()
                : null;

            /*
             * Recherche du prochain plafond programmé pour
             * la combinaison de destination.
             */
            $nextLimit = $this->getNextScheduledLimit(
                $data,
                $now,
                $limit->id
            );

            /*
             * La nouvelle version ne doit jamais dépasser
             * le début de la prochaine version programmée.
             */
            if ($nextLimit !== null) {

                $nextStart = Carbon::parse($nextLimit->valid_from);

                if ($newEnd === null || $nextStart->lessThan($newEnd)) {
                    $newEnd = $nextStart;
                }
            }

            $newData = array_merge($data, [
                'valid_from' => $newStart,
                'valid_to' => $newEnd,
                'is_active' => true,
            ]);

            $this->validatePeriod($newData);

            /*
             * Clôture de l'ancien plafond.
             *
             * On conserve is_active = true :
             * l'enregistrement reste une version historique valide.
             */
            $limit->valid_to = $newStart;
            $limit->save();

            /*
             * Vérification de la nouvelle période.
             */
            $this->validateNoOverlap($newData);

            return ExpenseLimit::create($newData);

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVATION / DESACTIVATION
    |--------------------------------------------------------------------------
    */

    /**
     * Active ou désactive un plafond.
     */
    public function updateStatus(
        ExpenseLimit $limit,
        bool $isActive
    ): ExpenseLimit {

        return DB::transaction(function () use ($limit, $isActive) {

            $limit = ExpenseLimit::query()
                ->where('id', $limit->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->lockExpenseCategories([
                $limit->expense_category_id,
            ]);

            if ($limit->is_active === $isActive) {
                return $limit;
            }

            if ($isActive) {

                $now = Carbon::now();

                $start = Carbon::parse($limit->valid_from);

                $end = $limit->valid_to
                    ? Carbon::parse($limit->valid_to)
                    : null;

                if ($end !== null && $end->lessThanOrEqualTo($now)) {
                    throw ValidationException::withMessages([
                        'is_active' => [
                            'Impossible de réactiver un plafond dont la période de validité est expirée.'
                        ],
                    ]);
                }

                $this->validateNoOverlap([
                    'expense_category_id' => $limit->expense_category_id,
                    'employee_category_id' => $limit->employee_category_id,
                    'scope' => $limit->scope,
                    'valid_from' => $start,
                    'valid_to' => $end,
                ], $limit->id);
            }

            $limit->is_active = $isActive;
            $limit->save();

            return $limit;

        }, 3);
    }
}