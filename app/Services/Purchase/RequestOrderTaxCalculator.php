<?php

namespace App\Services\Purchase;

class RequestOrderTaxCalculator
{
    /**
     * Calcule les montants fiscaux du bon de commande.
     *
     * Les montants retournés sont arrondis à deux décimales.
     *
     * @param string|float $subtotal
     * @param string|float $discount
     * @param string|float $shipping
     * @param string|float $exciseRate
     * @param string|float $vatRate
     *
     * @return array
     */
    public function calculate(
        $subtotal,
        $discount,
        $shipping,
        $exciseRate,
        $vatRate
    ) {
        $subtotal = (string) $subtotal;
        $discount = (string) $discount;
        $shipping = (string) $shipping;
        $exciseRate = (string) $exciseRate;
        $vatRate = (string) $vatRate;

        if (bccomp($subtotal, '0', 2) < 0) {
            throw new \InvalidArgumentException(
                'Le montant HT ne peut pas être négatif.'
            );
        }

        if (bccomp($discount, '0', 2) < 0) {
            throw new \InvalidArgumentException(
                'La remise ne peut pas être négative.'
            );
        }

        if (bccomp($shipping, '0', 2) < 0) {
            throw new \InvalidArgumentException(
                'Les frais de livraison ne peuvent pas être négatifs.'
            );
        }

        if (bccomp($discount, $subtotal, 2) > 0) {
            throw new \InvalidArgumentException(
                'La remise ne peut pas dépasser le montant HT.'
            );
        }

        $taxableAmount = bcsub($subtotal, $discount, 2);

        $exciseRaw = bcdiv(
            bcmul($taxableAmount, $exciseRate, 8),
            '100',
            6
        );

        $vatRaw = bcdiv(
            bcmul($taxableAmount, $vatRate, 8),
            '100',
            6
        );

        /*
         * Arrondi monétaire à deux décimales.
         * Les montants étant positifs, l'ajout de 0.005
         * avant la réduction à deux décimales permet l'arrondi.
         */
        $exciseAmount = bcadd($exciseRaw, '0.005', 2);
        $vatAmount = bcadd($vatRaw, '0.005', 2);

        $taxAmount = bcadd(
            $exciseAmount,
            $vatAmount,
            2
        );

        $totalAmount = bcadd(
            $taxableAmount,
            $taxAmount,
            2
        );

        $totalAmount = bcadd(
            $totalAmount,
            $shipping,
            2
        );

        return [
            'taxable_amount_snapshot' => $taxableAmount,
            'excise_duty_amount_snapshot' => $exciseAmount,
            'vat_amount_snapshot' => $vatAmount,
            'total_amount_snapshot' => $totalAmount,

            // Montants utilisés directement par le BC.
            'tax_amount' => $taxAmount,
            'total_amount' => $totalAmount,
        ];
    }
}