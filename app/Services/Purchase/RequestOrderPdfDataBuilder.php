<?php

namespace App\Services\Purchase;

use App\Models\RequestOrder;

class RequestOrderPdfDataBuilder
{
    protected $amountToWords;

    public function __construct(FrenchAmountToWords $amountToWords)
    {
        $this->amountToWords = $amountToWords;
    }

    public function build(RequestOrder $requestOrder): array
    {
        $requestOrder->load([
            'items',
            'paymentSchedules',
        ]);

        $subtotal = $requestOrder->items->sum(function ($item) {
            return (float) $item->total_amount;
        });

        $totalTtc = (float) $requestOrder->total_amount_snapshot;

        $logoPath = public_path(
            config('purchase.pdf.logo', 'images/logo-cas.png')
        );

        return [
            'order' => $requestOrder,

            'items' => $requestOrder->items,

            'paymentSchedules' => $requestOrder->paymentSchedules,

            'subtotal' => $subtotal,

            'discount' => (float) $requestOrder->discount_amount,

            'shipping' => (float) $requestOrder->shipping_amount,

            'taxableAmount' => (float) $requestOrder->taxable_amount_snapshot,

            'exciseRate' => (float) $requestOrder->excise_duty_rate_snapshot,

            'exciseAmount' => (float) $requestOrder->excise_duty_amount_snapshot,

            'vatRate' => (float) $requestOrder->vat_rate_snapshot,

            'vatAmount' => (float) $requestOrder->vat_amount_snapshot,

            'totalTtc' => $totalTtc,

            'amountInWords' => $this->amountToWords->convert($totalTtc),

            'currency' => config('purchase.pdf.currency', 'FCFA'),

            'logoPath' => is_file($logoPath) ? $logoPath : null,
        ];
    }
}