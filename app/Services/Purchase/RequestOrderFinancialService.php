<?php

namespace App\Services\Purchase;

use App\Models\RequestOrder;
use App\Models\RequestOrderItem;
use InvalidArgumentException;

class RequestOrderFinancialService
{
    protected $taxCalculator;

    public function __construct(
        RequestOrderTaxCalculator $taxCalculator
    ) {
        $this->taxCalculator = $taxCalculator;
    }

    /**
     * Recalcule toutes les lignes et les totaux du BC.
     *
     * Convention :
     * - unit_price : prix unitaire HT ;
     * - total_ht : quantité x prix unitaire HT ;
     * - discount_amount : remise HT ;
     * - tax_amount : accise + TVA ;
     * - total_amount : TTC de la ligne ;
     * - RequestOrder.total_amount : TTC du BC.
     *
     * Les frais de livraison restent au niveau du BC.
     */
    public function recalculate(RequestOrder $purchaseOrder)
    {
        $purchaseOrder->loadMissing('items');

        $items = $purchaseOrder->items()
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            throw new InvalidArgumentException(
                'Le bon de commande doit contenir au moins un article.'
            );
        }

        $exciseRate = (string) (
            $purchaseOrder->excise_duty_rate_snapshot ?: '0'
        );

        $vatRate = (string) (
            $purchaseOrder->vat_rate_snapshot ?: '0'
        );

        $subtotal = '0.00';
        $discountTotal = '0.00';
        $lineTaxTotal = '0.00';

        /*
         * Première étape :
         * calcul du HT et des taxes de chaque ligne.
         */
        foreach ($items as $item) {
            $quantity = (string) $item->quantity;
            $unitPrice = (string) $item->unit_price;
            $discount = (string) ($item->discount_amount ?: '0');

            if (bccomp($quantity, '0', 3) <= 0) {
                throw new InvalidArgumentException(
                    'La quantité de chaque article doit être supérieure à zéro.'
                );
            }

            if (bccomp($unitPrice, '0', 2) < 0) {
                throw new InvalidArgumentException(
                    'Le prix unitaire HT ne peut pas être négatif.'
                );
            }

            if (bccomp($discount, '0', 2) < 0) {
                throw new InvalidArgumentException(
                    'La remise d’un article ne peut pas être négative.'
                );
            }

            $lineHt = $this->roundMoney(
                bcmul($quantity, $unitPrice, 6)
            );

            if (bccomp($discount, $lineHt, 2) > 0) {
                throw new InvalidArgumentException(
                    'La remise ne peut pas dépasser le montant HT de l’article.'
                );
            }

            $lineTaxes = $this->taxCalculator->calculate(
                $lineHt,
                $discount,
                '0.00',
                $exciseRate,
                $vatRate
            );

            $item->total_ht = $lineHt;
            $item->tax_rate = bcadd(
                $exciseRate,
                $vatRate,
                4
            );
            $item->tax_amount = $lineTaxes['tax_amount'];

            $item->total_amount = $lineTaxes['total_amount'];

            $item->save();

            $subtotal = bcadd($subtotal, $lineHt, 2);
            $discountTotal = bcadd($discountTotal, $discount, 2);
            $lineTaxTotal = bcadd(
                $lineTaxTotal,
                $lineTaxes['tax_amount'],
                2
            );
        }

        /*
         * Deuxième étape :
         * calcul du montant global du BC.
         *
         * Le calcul global reste celui du RequestOrderTaxCalculator.
         */
        $shipping = (string) (
            $purchaseOrder->shipping_amount ?: '0'
        );

        $taxes = $this->taxCalculator->calculate(
            $subtotal,
            $discountTotal,
            $shipping,
            $exciseRate,
            $vatRate
        );

        /*
         * Les arrondis par ligne peuvent différer d'un centime
         * du calcul global. On affecte cet écart à la dernière ligne
         * afin de garantir :
         *
         * somme des TTC lignes + livraison = TTC du BC.
         */
        $difference = bcsub(
            $taxes['tax_amount'],
            $lineTaxTotal,
            2
        );

        if (bccomp($difference, '0.00', 2) !== 0) {
            $lastItem = $items->last();

            $lastItemTax = bcadd(
                (string) $lastItem->tax_amount,
                $difference,
                2
            );

            $lastItemTotal = bcadd(
                bcsub(
                    (string) $lastItem->total_ht,
                    (string) $lastItem->discount_amount,
                    2
                ),
                $lastItemTax,
                2
            );

            $lastItem->tax_amount = $lastItemTax;
            $lastItem->total_amount = $lastItemTotal;
            $lastItem->save();
        }

        /*
         * Troisième étape :
         * sauvegarde des montants du BC et des snapshots fiscaux.
         */
        $purchaseOrder->subtotal = $subtotal;
        $purchaseOrder->discount_amount = $discountTotal;
        $purchaseOrder->tax_amount = $taxes['tax_amount'];
        $purchaseOrder->total_amount = $taxes['total_amount'];

        $purchaseOrder->taxable_amount_snapshot =
            $taxes['taxable_amount_snapshot'];

        $purchaseOrder->excise_duty_amount_snapshot =
            $taxes['excise_duty_amount_snapshot'];

        $purchaseOrder->vat_amount_snapshot =
            $taxes['vat_amount_snapshot'];

        $purchaseOrder->total_amount_snapshot =
            $taxes['total_amount_snapshot'];

        $purchaseOrder->tax_calculated_at = now();

        $purchaseOrder->save();

        return $purchaseOrder->fresh([
            'items',
            'paymentSchedules',
        ]);
    }

    /**
     * Arrondi commercial à deux décimales sans float.
     */
    private function roundMoney($amount)
    {
        $amount = bcadd((string) $amount, '0', 6);

        if (strpos($amount, '-') === 0) {
            throw new InvalidArgumentException(
                'Un montant négatif ne peut pas être arrondi.'
            );
        }

        $parts = explode('.', $amount);

        $integerPart = $parts[0];
        $decimalPart = isset($parts[1])
            ? str_pad($parts[1], 6, '0')
            : '000000';

        $result = $integerPart . '.' . substr($decimalPart, 0, 2);

        if ((int) $decimalPart[2] >= 5) {
            $result = bcadd($result, '0.01', 2);
        }

        return $result;
    }
}