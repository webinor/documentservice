<?php

namespace App\Services\Purchase;

use App\Models\RequestOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RequestOrderPdfService
{
    protected RequestOrderTaxCalculator $taxCalculator;
    protected RequestOrderPdfDataBuilder $dataBuilder;


    // protected PurchaseOrderSignatoryService $signatoryService;



    public function __construct(
        RequestOrderTaxCalculator $taxCalculator,
        RequestOrderPdfDataBuilder $dataBuilder
    // PurchaseOrderSignatoryService $signatoryService

    ) {
        $this->taxCalculator = $taxCalculator;
        $this->dataBuilder = $dataBuilder;
    // $this->signatoryService = $signatoryService;

    }

    public function generate(RequestOrder $requestOrder)
    {
        DB::transaction(function () use ($requestOrder) {

            $lockedOrder = RequestOrder::whereKey($requestOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

           

            $requestOrder->refresh();

if (
    $requestOrder->tax_calculated_at === null
    || $requestOrder->total_amount_snapshot === null
    || $requestOrder->taxable_amount_snapshot === null
    || $requestOrder->vat_amount_snapshot === null
    || $requestOrder->excise_duty_amount_snapshot === null
) {
    throw new \RuntimeException(
        'Les informations fiscales du bon de commande sont incomplètes. Le PDF ne peut pas être généré.'
    );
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