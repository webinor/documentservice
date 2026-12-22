<?php

namespace App\Services;

class DocumentStatusResolver
{
    private $priority = [
        'MISSION_CLOSED' => 1,

        'MISSION_SETTLEMENT' => 2,
        'REGULARIZATION_ADVANCE' => 2,
        'REGULARIZATION_SETTLEMENT' => 2,
        'PURCHASE_ADVANCE' => 2,
        'PURCHASE_SETTLEMENT' => 2,

        'MISSION_EXPENSE_PAYMENT' => 3,
        'MISSION_EXPENSE_ADVANCE' => 4,
    ];

    public function resolve(array $transactionTypes): string
    {
        
        $transactionTypes = array_map('strtoupper', $transactionTypes);

        $matched = array_intersect(
            array_keys($this->priority),
            $transactionTypes
        );

        if (empty($matched)) {
            return 'UNKNOWN';
        }

        usort($matched, function ($a, $b) {
            return $this->priority[$a] <=> $this->priority[$b];
        });

        $top = $matched[0];

        switch ($top) {
            case 'MISSION_CLOSED':
                return 'CLOSED';

            case 'MISSION_SETTLEMENT':
                return 'MISSION_SETTLEMENT';

            case 'REGULARIZATION_ADVANCE':
                return 'REGULARIZATION_ADVANCE';

            case 'REGULARIZATION_SETTLEMENT':
                return 'REGULARIZATION_SETTLEMENT';

            case 'PURCHASE_ADVANCE':
                return 'PURCHASE_ADVANCE';

            case 'PURCHASE_SETTLEMENT':
                return 'PURCHASE_SETTLEMENT';

            case 'MISSION_EXPENSE_PAYMENT':
                return 'PAYMENT_IN_PROGRESS';

            case 'MISSION_EXPENSE_ADVANCE':
                return 'MISSION_EXPENSE_ADVANCE';

            default:
                return 'UNKNOWN';
        }
    }
}