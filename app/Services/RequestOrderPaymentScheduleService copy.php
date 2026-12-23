<?php

namespace App\Services;


use App\Models\RequestOrder;
use App\Models\PurchaseSupplierQuote;
use InvalidArgumentException;

class OldRequestOrderPaymentScheduleService
{
    /**
     * Crée les échéances du BC à partir des échéances du devis retenu.
     *
     * Le montant de référence est le TTC du bon de commande.
     */
    public function createFromQuote(
        RequestOrder $purchaseOrder,
        PurchaseSupplierQuote $quote
    ) {
        $installments = $quote->paymentInstallments;

        if (!$installments || $installments->isEmpty()) {
            throw new InvalidArgumentException(
                'Aucune échéance de paiement définie dans le devis fournisseur.'
            );
        }

        $totalPercentage = (string) $installments->sum('percentage');

        if (bccomp($totalPercentage, '100.00', 2) !== 0) {
            throw new InvalidArgumentException(
                'Le total des pourcentages des échéances doit être égal à 100 %.'
            );
        }

        $totalAmount = (string) $purchaseOrder->total_amount;

        if (bccomp($totalAmount, '0.00', 2) <= 0) {
            throw new InvalidArgumentException(
                'Le montant TTC du bon de commande doit être supérieur à zéro.'
            );
        }

        // Évite de créer les échéances plusieurs fois.
        if ($purchaseOrder->paymentSchedules()->exists()) {
            return $purchaseOrder->paymentSchedules;
        }

        $allocatedAmount = '0.00';
        $installmentCount = $installments->count();

        foreach ($installments->values() as $index => $installment) {
            if ($index === $installmentCount - 1) {
                /*
                 * La dernière échéance récupère le reliquat.
                 * Ainsi, la somme des échéances est exactement égale au TTC.
                 */
                $amount = bcsub(
                    $totalAmount,
                    $allocatedAmount,
                    2
                );
            } else {
                $amount = bcdiv(
                    bcmul(
                        $totalAmount,
                        (string) $installment->percentage,
                        6
                    ),
                    '100',
                    2
                );

                $allocatedAmount = bcadd(
                    $allocatedAmount,
                    $amount,
                    2
                );
            }

            $purchaseOrder->paymentSchedules()->create([
                'sequence' => $installment->sequence,
                'label' => $installment->label,
                'trigger_type' => $installment->trigger_type,
                'days_after_trigger' => $installment->days_after_trigger,
                'percentage' => $installment->percentage,
                'amount' => $amount,
                'status' => 'PLANNED',
            ]);
        }

        return $purchaseOrder->paymentSchedules()->get();
    }
}