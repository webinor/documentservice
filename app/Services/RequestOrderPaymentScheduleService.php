<?php

namespace App\Services;

use App\Models\RequestOrder;
use App\Models\PurchaseSupplierQuote;
use InvalidArgumentException;

class RequestOrderPaymentScheduleService
{
    /**
     * Crée les échéances à partir des pourcentages du devis.
     *
     * Le montant de référence est le TTC du BC.
     */
    public function createFromQuote(
        RequestOrder $purchaseOrder,
        PurchaseSupplierQuote $quote
    ) {
        $quote->loadMissing('paymentInstallments');

        $installments = $quote->paymentInstallments
            ->sortBy('sequence')
            ->values();

        if ($installments->isEmpty()) {
            throw new InvalidArgumentException(
                'Aucune échéance de paiement définie dans le devis fournisseur.'
            );
        }

        $totalPercentage = '0.00';

        foreach ($installments as $installment) {
            $totalPercentage = bcadd(
                $totalPercentage,
                (string) $installment->percentage,
                2
            );
        }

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

        if ($purchaseOrder->paymentSchedules()->exists()) {
            return $purchaseOrder->paymentSchedules()
                ->orderBy('sequence')
                ->get();
        }

        $allocatedAmount = '0.00';
        $count = $installments->count();

        foreach ($installments as $index => $installment) {
            if ($index === $count - 1) {
                /*
                 * La dernière échéance absorbe le reliquat
                 * pour garantir une somme exactement égale au TTC.
                 */
                $amount = bcsub(
                    $totalAmount,
                    $allocatedAmount,
                    2
                );
            } else {
                $amount = $this->percentageAmount(
                    $totalAmount,
                    (string) $installment->percentage
                );

                $allocatedAmount = bcadd(
                    $allocatedAmount,
                    $amount,
                    2
                );
            }

            $purchaseOrder->paymentSchedules()->create([
                'payment_term_installment_id' => $installment->id,
                'sequence' => $installment->sequence,
                'label' => $installment->label,
                'trigger_type' => $installment->trigger_type,
                'days_after_trigger' => $installment->days_after_trigger,
                'percentage' => $installment->percentage,
                'amount' => $amount,
                'paid_amount' => '0.00',
                'status' => 'PLANNED',
            ]);
        }

        return $purchaseOrder->paymentSchedules()
            ->orderBy('sequence')
            ->get();
    }

    /**
     * Recalcule les montants des échéances après modification
     * du montant TTC du BC.
     *
     * Les échéances ayant déjà fait l'objet d'un paiement,
     * d'une réception financière ou d'une annulation ne sont
     * jamais modifiées automatiquement.
     */
    public function recalculateAmounts(RequestOrder $purchaseOrder)
    {
        $schedules = $purchaseOrder->paymentSchedules()
            ->orderBy('sequence')
            ->lockForUpdate()
            ->get();

        if ($schedules->isEmpty()) {
            return $schedules;
        }

        $totalPercentage = '0.00';

        foreach ($schedules as $schedule) {
            if ($schedule->status === 'CANCELLED') {
                throw new InvalidArgumentException(
                    'Impossible de recalculer les échéances : une échéance est annulée.'
                );
            }

            if (
                bccomp((string) $schedule->paid_amount, '0.00', 2) > 0
                || in_array($schedule->status, [
                    'PAID',
                    'PARTIALLY_PAID',
                ], true)
                || $schedule->receipts()->exists()
            ) {
                throw new InvalidArgumentException(
                    'Impossible de modifier le montant du BC : une échéance a déjà fait l’objet d’un paiement ou d’un justificatif.'
                );
            }

            $totalPercentage = bcadd(
                $totalPercentage,
                (string) $schedule->percentage,
                2
            );
        }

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

        $allocatedAmount = '0.00';
        $count = $schedules->count();

        foreach ($schedules as $index => $schedule) {
            if ($index === $count - 1) {
                $amount = bcsub(
                    $totalAmount,
                    $allocatedAmount,
                    2
                );
            } else {
                $amount = $this->percentageAmount(
                    $totalAmount,
                    (string) $schedule->percentage
                );

                $allocatedAmount = bcadd(
                    $allocatedAmount,
                    $amount,
                    2
                );
            }

            /*
             * On ne modifie que le montant.
             * Le déclencheur, la date, le libellé et les notes
             * restent inchangés.
             */
            $schedule->amount = $amount;
            $schedule->save();
        }

        return $purchaseOrder->paymentSchedules()
            ->orderBy('sequence')
            ->get();
    }

    /**
     * Calcule une échéance à partir d'un pourcentage.
     */
    private function percentageAmount($totalAmount, $percentage)
    {
        $raw = bcdiv(
            bcmul($totalAmount, $percentage, 6),
            '100',
            4
        );

        return $this->roundMoney($raw);
    }

    /**
     * Arrondi commercial à deux décimales.
     */
    private function roundMoney($amount)
    {
        $amount = bcadd((string) $amount, '0', 4);

        $parts = explode('.', $amount);

        $integerPart = $parts[0];
        $decimalPart = isset($parts[1])
            ? str_pad($parts[1], 4, '0')
            : '0000';

        $result = $integerPart . '.' . substr($decimalPart, 0, 2);

        if ((int) $decimalPart[2] >= 5) {
            $result = bcadd($result, '0.01', 2);
        }

        return $result;
    }
}