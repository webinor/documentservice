<?php

namespace App\Services\Purchase;

use App\Models\RequestOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RequestOrderPdfService
{
    protected $taxCalculator;
    protected $dataBuilder;

    public function __construct(
        RequestOrderTaxCalculator $taxCalculator,
        RequestOrderPdfDataBuilder $dataBuilder
    ) {
        $this->taxCalculator = $taxCalculator;
        $this->dataBuilder = $dataBuilder;
    }

    public function generate(RequestOrder $requestOrder)
    {
        DB::transaction(function () use ($requestOrder) {

            $lockedOrder = RequestOrder::whereKey($requestOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Les taxes sont calculées une seule fois.
            if (!$lockedOrder->tax_calculated_at) {

                $lockedOrder->load('items');

                if ($lockedOrder->items->isEmpty()) {
                    throw new RuntimeException(
                        'Impossible de générer un bon de commande sans article.'
                    );
                }

                $subtotal = $lockedOrder->items->sum(function ($item) {
                    return (float) $item->total_amount;
                });

                $taxSnapshots = $this->taxCalculator->calculate(
                    $lockedOrder,
                    $subtotal
                );

                $lockedOrder->fill($taxSnapshots);

                $lockedOrder->tax_calculated_at = now();

                $lockedOrder->save();
            }
        }, 3);

        // Recharge les snapshots après la transaction.
        $requestOrder = RequestOrder::findOrFail($requestOrder->id);

        $data = $this->dataBuilder->build($requestOrder);

        $pdf = Pdf::loadView(
            'pdf.purchase.request-order',
            $data
        )->setPaper('A4', 'portrait');

        $orderNumber = $requestOrder->order_number
            ?: 'BC-' . $requestOrder->id;

        $filename = preg_replace(
            '/[^A-Za-z0-9_-]/',
            '_',
            $orderNumber
        ) . '.pdf';

        return $pdf->download($filename);
    }
}