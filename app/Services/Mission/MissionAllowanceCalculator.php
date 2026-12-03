<?php

namespace App\Services\Mission;

use App\Models\Mission;
use App\Models\MissionPolicy;
use Carbon\Carbon;

class MissionAllowanceCalculator
{
    /**
     * Compatibilité avec les anciens appels.
     *
     * Retourne uniquement le montant total.
     */
    public function calculate(Mission $mission, array $employee)
    {
        $result = $this->calculateDetails(
            $mission,
            $employee,
            null,
            'ESTIMATED'
        );

        return $result ? $result['total'] : 0;
    }

    /**
     * Calcule une indemnité et retourne les informations
     * nécessaires à sa traçabilité.
     *
     * @param Mission $mission
     * @param array $employee
     * @param MissionPolicy|null $policy
     * @param string $stage ESTIMATED ou FINAL
     */
    public function calculateDetails(
        Mission $mission,
        array $employee,
        MissionPolicy $policy = null,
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
         * Si aucune policy n'est fournie,
         * rechercher celle qui correspond à la mission et au collaborateur.
         */
        if (!$policy) {
            $matcher = new PolicyMatcherService();
            $resolver = new PolicyResolver();

            $policies = $matcher->match($mission, $employee);

            $policy = $resolver->resolve($policies);
        }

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
         *
         * ESTIMATED : dates prévisionnelles.
         * FINAL     : dates réelles.
         */
        if ($policy->calculation_type === 'PER_DAY') {

            $quantity = $this->calculateBillableDays(
                $mission,
                $policy,
                $stage
            );

            /*
             * Les dates réelles peuvent ne pas être encore renseignées.
             * Dans ce cas, aucun montant FINAL ne doit être inventé.
             */
            if ($quantity === null) {
                return [
                    'policy' => $policy,
                    'policy_id' => $policy->id,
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

            /*
             * Un pourcentage n'a pas de tarif unitaire fixe.
             */
            $unitAmount = null;

            $baseAmount = (float) $mission->estimated_budget;

            $total = $baseAmount * (
                (float) $policy->percentage / 100
            );
        }

        return [
            'policy' => $policy,
            'policy_id' => $policy->id,
            'quantity' => $quantity,
            'unit_amount' => $unitAmount,
            'total' => round($total, 2),
        ];
    }

    /**
     * Calcule le nombre de jours indemnisables.
     *
     * Les limites start_day et end_day sont inclusives.
     *
     * Exemple :
     * durée = 5 jours
     * start_day = 2
     * end_day = 4
     * résultat = 3 jours.
     */
    private function calculateBillableDays(
        Mission $mission,
        MissionPolicy $policy,
        string $stage
    ): ?int {

        /*
         * Sélection des dates selon l'étape.
         */
        if ($stage === 'ESTIMATED') {

            $departureDate = $mission->departure_date_base_planned;
            $returnDate = $mission->arrival_date_base_planned;

        } else {

            $departureDate = $mission->departure_date_base_actual;
            $returnDate = $mission->arrival_date_base_actual;
        }

        /*
         * Les deux dates sont obligatoires.
         */
        if (!$departureDate || !$returnDate) {
            return null;
        }

        $departure = Carbon::parse($departureDate)->startOfDay();

        $return = Carbon::parse($returnDate)->startOfDay();

        /*
         * Une date de retour antérieure au départ
         * indique une période invalide.
         */
        if ($return->lt($departure)) {
            return null;
        }

        /*
         * Nombre de jours calendaires, premier et dernier
         * jours inclus.
         */
        $duration = $departure->diffInDays($return) + 1;

        /*
         * Application des limites de la policy.
         *
         * Si start_day est NULL, on commence au jour 1.
         * Si end_day est NULL, on termine au dernier jour.
         */
        $startDay = $policy->start_day !== null
            ? max(1, (int) $policy->start_day)
            : 1;

        $endDay = $policy->end_day !== null
            ? min($duration, (int) $policy->end_day)
            : $duration;

        /*
         * Nombre de jours compris entre les deux limites.
         */
        if ($endDay < $startDay) {
            return 0;
        }

        return $endDay - $startDay + 1;
    }
}