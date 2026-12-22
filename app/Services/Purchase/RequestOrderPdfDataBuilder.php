<?php

namespace App\Services\Purchase;

use App\Models\RequestOrder;
use App\Services\Supplier\SupplierServiceClient;
use Exception;

class RequestOrderPdfDataBuilder
{
    protected $amountToWords;
    private SupplierServiceClient $supplierServiceClient;


        
    public function __construct(FrenchAmountToWords $amountToWords ,SupplierServiceClient $supplierServiceClient )
    {
        $this->amountToWords = $amountToWords;
        $this->supplierServiceClient = $supplierServiceClient;
        
        
    }

    public function build(RequestOrder $requestOrder): array
    {
        $requestOrder->load([
            'items',
            'paymentSchedules',
            'supplierQuote'
        ]);

        $subtotal = $requestOrder->items->sum(function ($item) {
            return (float) $item->total_amount;
        });

        $totalTtc = (float) $requestOrder->total_amount_snapshot;

        $logoPath = public_path(
            config('purchase.pdf.logo', 'images/logo-cas.png')
        );

         
      $supplierId = $requestOrder->supplierQuote ? $requestOrder->supplierQuote->supplier_id : null;

     

          $supplier = $supplierId
        ? $this->supplierServiceClient->getSupplier($supplierId)
        : null;

      
        // throw new Exception(json_encode($requestOrder->supplierQuote), 1);
        
  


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

            'supplier' => $supplier,

            'amountInWords' => $this->amountToWords->convert($totalTtc),

            'currency' => config('purchase.pdf.currency', 'FCFA'),

            'logoPath' => is_file($logoPath) ? $logoPath : null,
        ];
    }
}