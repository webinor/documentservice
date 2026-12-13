<?php

namespace App\Services\Mission;

use App\Models\MissionPolicy;
use Carbon\Carbon;

class MissionAllowanceCalculator
{
    /**
     * Calcule une indemnité pour un type donné.
     *
     * @param string|null $departureDate
     * @param string|null $returnDate
     * @param string $scope
     * @param array $employee
     * @param int $allowanceTypeId
     * @param string $stage
     *
     * @return array|null
     */
    public function calculateDetails(
        ?string $departureDate,
        ?string $returnDate,
        string $scope,
        array $employee,
        int $allowanceTypeId,
        string $stage = 'ESTIMATED'
    ) {
        /*
         * Vérification de l'étape de calcul.
         */
        if (!in_array($stage, ['ESTIMATED', 'FINAL'], true)) {
            throw new \InvalidArgumentException(
                'Étape de calcul des indemnités invalide.'
            );
        }

        /*
         * Recherche des policies applicables à l'employé
         * et au type d'indemnité demandé.
         */
        $matcher = new PolicyMatcherService();
        $resolver = new PolicyResolver();

        $policies = $matcher->match($employee, $scope , $allowanceTypeId);


        $policy = $resolver->resolve($policies);

        /*
         * Aucune policy applicable.
         */
        if (!$policy) {
            return null;
        }

        $quantity = 1;
        $unitAmount = null;
        $total = 0;

        /*
         * ==========================================
         * PER DAY
         * ==========================================
         */
        if ($policy->calculation_type === 'PER_DAY') {
            $quantity = $this->calculateBillableDays(
                $departureDate,
                $returnDate,
                $policy
            );

            /*
             * Les dates nécessaires ne sont pas disponibles.
             */
            if ($quantity === null) {
                return [
                    'policy_id' => $policy->id,
                    'allowance_type_id' => $allowanceTypeId,
                    'calculation_type' => $policy->calculation_type,
                    'quantity' => null,
                    'unit_amount' => (float) $policy->amount,
                    'total' => null,
                ];
            }

            $unitAmount = (float) $policy->amount;
            $total = $quantity * $unitAmount;
        }

        /*
         * ==========================================
         * FIXED
         * ==========================================
         */
        elseif ($policy->calculation_type === 'FIXED') {
            $quantity = 1;
            $unitAmount = (float) $policy->amount;
            $total = $unitAmount;
        }

        /*
         * ==========================================
         * PERCENTAGE
         * ==========================================
         */
        elseif ($policy->calculation_type === 'PERCENTAGE') {
            $quantity = 1;
            $unitAmount = null;

            /*
             * À remplacer par la véritable base de calcul
             * lorsque celle-ci sera définie.
             */
            $baseAmount = 0;

            $total = $baseAmount * (
                (float) $policy->percentage / 100
            );
        }

        else {
            throw new \InvalidArgumentException(
                "Type de calcul d'indemnité non supporté : {$policy->calculation_type}"
            );
        }

        return [
            'policy_id' => $policy->id,
            'allowance_type_id' => $allowanceTypeId,
            'calculation_type' => $policy->calculation_type,
            'quantity' => $quantity,
            'unit_amount' => $unitAmount,
            'total' => round($total, 2),
        ];
    }

    /**
     * Calcule le nombre de jours indemnisables.
     *
     * Les limites start_day et end_day sont inclusives.
     */
    private function calculateBillableDays(
        ?string $departureDate,
        ?string $returnDate,
        MissionPolicy $policy
    ): ?int {
        if (!$departureDate || !$returnDate) {
            return null;
        }

        $departure = Carbon::parse($departureDate)->startOfDay();
        $return = Carbon::parse($returnDate)->startOfDay();

        if ($return->lt($departure)) {
            return null;
        }

        /*
         * Nombre de jours calendaires,
         * premier et dernier jours inclus.
         */
        $duration = $departure->diffInDays($return) + 1;

        /*
         * Application des limites de la policy.
         */
        $startDay = $policy->start_day !== null
            ? max(1, (int) $policy->start_day)
            : 1;

        $endDay = $policy->end_day !== null
            ? min($duration, (int) $policy->end_day)
            : $duration;

        if ($endDay < $startDay) {
            return 0;
        }

        return $endDay - $startDay + 1;
    }
}