<?php

namespace App\Services\Purchase;

use App\Models\RequestOrder;

class RequestOrderTaxCalculator
{
    /**
     * Calcule les montants fiscaux du bon de commande.
     *
     * L'assiette est égale au montant HT diminué de la remise.
     * La TVA est calculée sur cette assiette, sans inclure les accises.
     */
    public function calculate(
        RequestOrder $requestOrder,
        float $subtotal
    ): array {
        $discount = (float) $requestOrder->discount_amount;
        $shipping = (float) $requestOrder->shipping_amount;

        $taxableAmount = max(0, $subtotal - $discount);

        $exciseRate = (float) $requestOrder->excise_duty_rate_snapshot;
        $vatRate = (float) $requestOrder->vat_rate_snapshot;

        $exciseAmount = round(
            $taxableAmount * ($exciseRate / 100),
            2
        );

        $vatAmount = round(
            $taxableAmount * ($vatRate / 100),
            2
        );

        $totalAmount = round(
            $taxableAmount
            + $exciseAmount
            + $vatAmount
            + $shipping,
            2
        );

        return [
            'taxable_amount_snapshot' => $taxableAmount,
            'excise_duty_amount_snapshot' => $exciseAmount,
            'vat_amount_snapshot' => $vatAmount,
            'total_amount_snapshot' => $totalAmount,
        ];
    }
}