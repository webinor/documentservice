<?php

namespace App\Services\Mission;

use App\Models\Mission;
use App\Services\Mission\MissionAllowanceCalculator;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MissionAllowanceService
{
    /**
     * Retourne les indemnités d'une mission avec leurs montants.
     *
     * Priorité des données :
     * 1. Valeurs enregistrées dans mission_allowances.
     * 2. Valeurs conservées dans policy_snapshot.
     * 3. Policy actuelle, pour les valeurs toujours absentes.
     *
     * Cette méthode est uniquement destinée à la lecture :
     * elle ne modifie aucune donnée en base.
     */
    public function calculate(Mission $mission , int $employeeId): array
    {

      /*
     * Initialiser les indemnités réelles si elles n'existent pas.
     */
    $this->initializeFinalAllowances($mission);


        $allowances = $mission->allowances()
    ->with([
        'allowanceType',
        'policy',
    ])
    ->orderBy('id', 'desc')
    ->get();

        /*
         * Transformation des enregistrements en données exploitables
         * par le frontend.
         */
        $items = $allowances->map(function ($item) use ($mission , $employeeId) {

            $values = $this->resolveAllowanceValues($item , $mission , $employeeId);

            // throw new Exception(json_encode($values), 1);
            

            $quantity = $values['quantity'];
            $unitAmount = $values['unit_amount'];
            $total = $values['total'];

            /*
             * Si le total historique n'existe pas, on le calcule
             * à partir de la quantité et du tarif disponibles.
             *
             * On ne remplace jamais un total existant.
             */
            if ($total === null && $quantity !== null && $unitAmount !== null) {
                $total = $quantity * $unitAmount;
            }

            return [
                'id' => $item->id,
                'allowance_type_id' => $item->allowance_type_id,

                'name' => optional($item->allowanceType)->name,
                'code' => optional($item->allowanceType)->code,

                'quantity' => $quantity,
                'unit_amount' => $unitAmount,
                'total' => $total,

                'currency' => $item->currency,
                'status' => $item->status,

                'calculation_stage' => $item->calculation_stage,

                'approved_at' => $item->approved_at,
                'paid_at' => $item->paid_at,

                'is_estimated' => $item->calculation_stage === 'ESTIMATED',
                'is_final' => $item->calculation_stage === 'FINAL',

                // Indique si certaines valeurs restent à déterminer.
                'is_complete' => (
                    $quantity !== null &&
                    $unitAmount !== null &&
                    $total !== null
                ),
            ];
        });

        /*
         * Regroupement par type d'indemnité.
         */
        $allowancesByType = $items
            ->groupBy('allowance_type_id')
            ->map(function (Collection $group) {

                $estimatedTotal = $group
                    ->where('is_estimated', true)
                    ->sum(function ($item) {
                        return $item['total'] ?? 0;
                    });

                $finalTotal = $group
                    ->where('is_final', true)
                    ->sum(function ($item) {
                        return $item['total'] ?? 0;
                    });

                return [
                    'allowance_type_id' => $group->first()['allowance_type_id'],
                    'name' => $group->first()['name'],

                    'total_estimated' => $estimatedTotal,
                    'total_final' => $finalTotal,

                    // Convention : prévisionnel - réel.
                    'variance' => $estimatedTotal - $finalTotal,
                ];
            })
            ->values();

        /*
         * Séparation des indemnités prévisionnelles et réelles.
         */
        $estimatedItems = $items
            ->where('calculation_stage', 'ESTIMATED')
            ->values();

        $finalItems = $items
            ->where('calculation_stage', 'FINAL')
            ->values();

        /*
         * Calcul des totaux.
         */
        $totalEstimated = $estimatedItems->sum(function ($item) {
            return $item['total'] ?? 0;
        });

        $totalFinal = $finalItems->sum(function ($item) {
            return $item['total'] ?? 0;
        });

        $difference = $totalEstimated - $totalFinal;

        $variancePercentage = $totalEstimated > 0
            ? ($difference / $totalEstimated) * 100
            : 0;

        return [
            'mission_id' => $mission->id,

            // Liste complète.
            'items' => $items,

            // Prévisionnel.
            'estimatedItems' => $estimatedItems,
            'total_estimated' => $totalEstimated,

            // Réel.
            'finalItems' => $finalItems,
            'total_final' => $totalFinal,

            // Écart : prévisionnel - réel.
            'difference' => $difference,
            'variance_percentage' => round($variancePercentage, 2),

            'allowances_by_type' => $allowancesByType,

            'summary' => [
                'count' => $items->count(),
                'incomplete_count' => $items->where('is_complete', false)->count(),
            ],
        ];
    }


    /**
 * Récupère les informations d'un employé depuis le User Service.
 *
 * @throws HttpException
 */
public function getEmployee(int $employeeId, ?string $token): array
{
    $userServiceUrl = config('services.user_service.base_url');

    try {
        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(5)
            ->get("$userServiceUrl/employees/{$employeeId}");

        if (!$response->successful()) {
            Log::warning('User service failed', [
                'status' => $response->status(),
                'body' => $response->body(),
                'employee_id' => $employeeId,
            ]);

            throw new HttpException(
                502,
                'Impossible de récupérer les informations de l’employé.'
            );
        }

        $employee = $response->json('employee') ?? [];

        if (empty($employee)) {
            Log::warning('Employee not found in user service', [
                'employee_id' => $employeeId,
            ]);

            throw new HttpException(
                404,
                'Les informations de l’employé sont introuvables.'
            );
        }

        return $employee;

    } catch (HttpException $e) {
        throw $e;

    } catch (\Throwable $e) {
        Log::error('User service connection error', [
            'employee_id' => $employeeId,
            'error' => $e->getMessage(),
        ]);

        throw new HttpException(
            502,
            'Le service utilisateur est temporairement indisponible.'
        );
    }
}

    /**
 * Initialise les indemnités réelles à partir des indemnités prévisionnelles.
 *
 * Cette initialisation est effectuée uniquement lorsqu'aucune indemnité
 * FINAL n'existe pour la mission.
 *
 * Les quantités et montants restent volontairement à NULL.
 */
private function initializeFinalAllowances(Mission $mission): void
{
    $estimatedAllowances = $mission->allowances()
        ->where('calculation_stage', 'ESTIMATED')
        ->get();

    if ($estimatedAllowances->isEmpty()) {
        return;
    }

    $finalExists = $mission->allowances()
        ->where('calculation_stage', 'FINAL')
        ->exists();

    // Ne rien créer si des indemnités réelles existent déjà.
    if ($finalExists) {
        return;
    }

    foreach ($estimatedAllowances as $estimated) {

        $mission->allowances()->create([
            'allowance_type_id' => $estimated->allowance_type_id,

            'calculation_stage' => 'FINAL',

            'quantity' => null,
            'unit_amount' => null,
            'total' => null,

            'currency' => $estimated->currency,
            'status' => $estimated->status,

            'policy_id' => $estimated->policy_id,
            'policy_snapshot' => $estimated->policy_snapshot,
            'metadata' => $estimated->metadata,
        ]);
    }
}

    /**
     * Retourne le snapshot sous forme de tableau.
     */
    private function getPolicySnapshot($item): array
{
    return is_array($item->policy_snapshot)
        ? $item->policy_snapshot
        : [];
}

    /**
     * Retourne la première valeur disponible.
     *
     * On vérifie strictement NULL :
     * 0 est une valeur valide et ne doit pas être remplacé.
     */
    private function resolveValue($storedValue, $snapshotValue)
    {
        if ($storedValue !== null) {
            return $storedValue;
        }

        if ($snapshotValue !== null) {
            return $snapshotValue;
        }

        return null;
    }

    /**
 * Résout une valeur en respectant l'ordre de priorité :
 * 1. Valeur enregistrée dans mission_allowances.
 * 2. Valeur historique dans policy_snapshot.
 * 3. Valeur de la policy actuelle.
 */
private function resolveAllowanceValues(
    $item,
    Mission $mission,
    int $employeeId
): array {

    $snapshot = $this->getPolicySnapshot($item);

    /*
     * Si le snapshot est absent, on utilise la policy
     * actuellement référencée par l'enregistrement.
     */
    $policy = $item->policy;

        // throw new Exception(json_encode($item), 1);


    $snapshotCalculation = data_get($snapshot, 'calculation', []);

    /*
     * Priorité :
     * 1. Base de données.
     * 2. Snapshot.
     * 3. Policy référencée.
     */

    $quantity = $this->resolveValue(
        $item->quantity,
        data_get($snapshotCalculation, 'quantity')
    );

    $unitAmount = $this->resolveValue(
        $item->unit_amount,
        data_get($snapshotCalculation, 'unit_amount')
    );

    $total = $this->resolveValue(
        $item->total,
        data_get($snapshotCalculation, 'total')
    );

            // throw new Exception(json_encode($policy), 1);


    /*
     * Compléter les valeurs absentes à partir de la policy.
     */
    if (
        $policy &&
        (
            $quantity === null ||
            $unitAmount === null ||
            $total === null
        )
    ) {


    $userData = $this->getEmployee($employeeId, request()->bearerToken());

        $calculator = new MissionAllowanceCalculator();

        

        $calculation = $calculator->calculateDetails(
            $mission['departure_date'],
            $mission['return_date'],
            $mission['scope'],
            $userData,
            $item->allowance_type_id,
            $policy
        );

            // throw new Exception(json_encode($calculation), 1);


        if ($calculation) {

            if ($quantity === null) {
                $quantity = $calculation['quantity'];
            }

            if ($unitAmount === null) {
                $unitAmount = $calculation['unit_amount'];
            }

            if ($total === null) {
                $total = $calculation['total'];
            }
        }
    }

    return [
        'quantity' => $quantity,
        'unit_amount' => $unitAmount,
        'total' => $total,
    ];
}

    /**
 * Enregistre une photographie de la policy appliquée.
 *
 * Les données calculées sont conservées pour éviter qu'une
 * modification ultérieure de la policy altère l'historique.
 */
private function buildPolicySnapshot(
    $policy,
    $quantity,
    $unitAmount,
    $total
): array {
    return [
        'policy_id' => $policy->id,

        'policy' => [
            'allowance_type_id' => $policy->allowance_type_id,
            'scope' => $policy->scope,
            'country_code' => $policy->country_code,
            'employee_category_id' => $policy->employee_category_id,
            'position_id' => $policy->position_id,

            'calculation_type' => $policy->calculation_type,
            'amount' => $policy->amount,
            'percentage' => $policy->percentage,

            'start_day' => $policy->start_day,
            'end_day' => $policy->end_day,
        ],

        'calculation' => [
            'quantity' => $quantity,
            'unit_amount' => $unitAmount,
            'total' => $total,
        ],

        'captured_at' => now()->toIso8601String(),
    ];
}
}