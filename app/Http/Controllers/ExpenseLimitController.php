<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\BulkStoreExpenseLimitRequest;
use App\Http\Requests\CheckExpenseLimitCombinationsRequest;
use App\Http\Requests\StoreExpenseLimitRequest;
use App\Http\Requests\UpdateExpenseLimitRequest;
use App\Http\Requests\UpdateExpenseLimitStatusRequest;
use App\Models\ExpenseCategory;
use App\Models\ExpenseLimit;
use App\Services\ExpenseLimitService;
use App\Services\UserServiceClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class ExpenseLimitController extends Controller
{
    protected UserServiceClient $userServiceClient;

    protected ExpenseLimitService $expenseLimitService;

    public function __construct(
        UserServiceClient $userServiceClient,
        ExpenseLimitService $expenseLimitService
    ) {
        $this->userServiceClient = $userServiceClient;
        $this->expenseLimitService = $expenseLimitService;
    }

    /*
    |--------------------------------------------------------------------------
    | CONFIGURATION
    |--------------------------------------------------------------------------
    */

    /**
     * Récupère les données nécessaires à la configuration des plafonds.
     */
    public function configurationData(): JsonResponse
    {
        try {

            $employeeCategories = $this->userServiceClient
                ->getEmployeeCategories();

            $expenseCategories = ExpenseCategory::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get([
                    'id',
                    'code',
                    'name',
                    'type',
                ]);

            $scopes = [
                [
                    'value' => 'LOCAL',
                    'label' => 'Locale',
                ],
                [
                    'value' => 'NATIONAL',
                    'label' => 'Nationale',
                ],
                [
                    'value' => 'INTERNATIONAL',
                    'label' => 'Internationale',
                ],
            ];

            return response()->json([
                'success' => true,
                'data' => [
                    'employee_categories' => $employeeCategories,
                    'expense_categories' => $expenseCategories,
                    'scopes' => $scopes,
                ],
            ]);

        } catch (Throwable $e) {

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Impossible de récupérer les données de configuration des plafonds.',
            ], 503);
        }
    }

    /**
 * Vérifie les combinaisons disponibles avant création en masse.
 */
public function availableCombinations(
    CheckExpenseLimitCombinationsRequest $request
): JsonResponse {

    $result = $this->expenseLimitService->getAvailableCombinations(
        $request->validated()
    );

    return response()->json([
        'success' => true,
        'message' => 'Vérification des combinaisons effectuée.',
        'data' => $result,
    ]);
}

    /*
    |--------------------------------------------------------------------------
    | INDEX
    |--------------------------------------------------------------------------
    */

    /**
     * Liste les plafonds avec filtres et pagination.
     *
     * period :
     * - current
     * - scheduled
     * - history
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([

            'scope' => [
                'nullable',
                Rule::in([
                    'LOCAL',
                    'NATIONAL',
                    'INTERNATIONAL',
                ]),
            ],

            'employee_category_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'expense_category_id' => [
                'nullable',
                'integer',
                'exists:expense_categories,id',
            ],

            'is_active' => [
                'nullable',
                'boolean',
            ],

            'period' => [
                'nullable',
                Rule::in([
                    'current',
                    'scheduled',
                    'history',
                ]),
            ],

            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $limits = $this->expenseLimitService->getAll($filters);

        return response()->json([
            'success' => true,
            'data' => $limits,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | STORE
    |--------------------------------------------------------------------------
    */

    /**
     * Création individuelle d'un plafond.
     */
    public function store(
        StoreExpenseLimitRequest $request
    ): JsonResponse {

        $limit = $this->expenseLimitService->create(
            array_merge(
                $request->validated(),
                [
                    'is_active' => true,
                ]
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Plafond créé avec succès.',
            'data' => $limit->load('expense_category'),
        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | BULK STORE
    |--------------------------------------------------------------------------
    */

    /**
     * Création de plusieurs plafonds en une seule opération.
     */
    public function bulkStore(
        BulkStoreExpenseLimitRequest $request
    ): JsonResponse {

        $limits = $this->expenseLimitService->bulkCreate(
            $request->validated()['limits']
        );

        return response()->json([
            'success' => true,
            'message' => count($limits) . ' plafond(s) créé(s) avec succès.',
            'data' => [
                'count' => count($limits),
                'limits' => collect($limits)->map(function ($limit) {
                    return $limit->load('expense_category');
                })->values(),
            ],
        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE
    |--------------------------------------------------------------------------
    */

    /**
     * Modification d'un plafond avec création d'une nouvelle version.
     */
    public function update(
        UpdateExpenseLimitRequest $request,
        ExpenseLimit $expenseLimit
    ): JsonResponse {

        $limit = $this->expenseLimitService->update(
            $expenseLimit,
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => 'Une nouvelle version du plafond a été créée avec succès.',
            'data' => $limit->load('expense_category'),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE STATUS
    |--------------------------------------------------------------------------
    */

    /**
     * Activation ou désactivation d'un plafond.
     */
    public function updateStatus(
        UpdateExpenseLimitStatusRequest $request,
        ExpenseLimit $expenseLimit
    ): JsonResponse {

        $limit = $this->expenseLimitService->updateStatus(
            $expenseLimit,
            (bool) $request->validated()['is_active']
        );

        return response()->json([
            'success' => true,
            'message' => 'Statut du plafond mis à jour avec succès.',
            'data' => $limit->load('expense_category'),
        ]);
    }
}