<?php

namespace App\Services\Purchase;

use App\Models\RequestOrder;
use App\Services\Supplier\SupplierServiceClient;
use Exception;

class RequestOrderPdfDataBuilder
{
    protected FrenchAmountToWords $amountToWords;

    private   SupplierServiceClient $supplierServiceClient;

    protected PurchaseOrderSignatoryService $signatoryService;


    public function __construct(
        FrenchAmountToWords $amountToWords,
        SupplierServiceClient $supplierServiceClient,
    PurchaseOrderSignatoryService $signatoryService

    ) {
        $this->amountToWords = $amountToWords;
        $this->supplierServiceClient = $supplierServiceClient;
    $this->signatoryService = $signatoryService;

    }



    public function build(RequestOrder $requestOrder): array
    {
        $requestOrder->load([
            'items',
            'paymentSchedules',
            'supplierQuote'
        ]);


        $responsibilityCode = config(
    'services.purchase.purchase_order_signatory_responsibility'
);

        //  throw new Exception($responsibilityCode);


if (empty($responsibilityCode)) {
    throw new \Exception(
        'La responsabilité du signataire du bon de commande n’est pas configurée.'
    );
}

$signatoryData = $this->signatoryService->getSignatory(
    $responsibilityCode
);


$signatory = $signatoryData['employee'] ?? null;

if (!$signatory) {
    throw new \Exception(
        'Impossible de récupérer le Directeur des opérations.'
    );
}


$signatoryName = trim(
    ($employee['civilite'] ?? '') . ' ' .
    ($employee['nom'] ?? '') . ' ' .
    ($employee['prenom'] ?? '')
);

$signatorySignatureUrl = isset(
                                $signatory['signature']
                            )
                                ? 
                                    'http://localhost:8088/storage/'.
                                    $signatory['signature']
                                : null;



        /*
         * =====================================================
         * SOUS-TOTAL HT
         * =====================================================
         *
         * total_ht représente le montant hors taxes.
         * total_amount représente le montant TTC.
         *
         * On ne doit donc pas utiliser total_amount ici.
         */

        $subtotal = $requestOrder->items->sum(function ($item) {
            return (float) $item->total_ht;
        });

        /*
         * =====================================================
         * SNAPSHOTS FISCAUX
         * =====================================================
         *
         * AUCUN RECALCUL.
         *
         * Les montants proviennent exclusivement de RequestOrder.
         */

        $totalTtc = (float) $requestOrder->total_amount_snapshot;

        $taxableAmount = (float) $requestOrder->taxable_amount_snapshot;

        $exciseRate = (float) $requestOrder->excise_duty_rate_snapshot;

        $exciseAmount = (float) $requestOrder->excise_duty_amount_snapshot;

        $vatRate = (float) $requestOrder->vat_rate_snapshot;

        $vatAmount = (float) $requestOrder->vat_amount_snapshot;

        /*
         * =====================================================
         * FOURNISSEUR
         * =====================================================
         *
         * Utilisé uniquement pour afficher son identité.
         * Son statut fiscal n'intervient plus dans la génération
         * du PDF.
         */

        $supplierId = $requestOrder->supplierQuote
            ? $requestOrder->supplierQuote->supplier_id
            : null;

        $supplier = $supplierId
            ? $this->supplierServiceClient->getSupplier($supplierId)
            : null;

        /*
         * =====================================================
         * LOGO
         * =====================================================
         */

        $logoPath = public_path(
            config('purchase.pdf.logo', 'images/logo-cas.png')
        );

        /*
         * =====================================================
         * DONNÉES PDF
         * =====================================================
         */

        return [
            'order' => $requestOrder,

            'items' => $requestOrder->items,

            'paymentSchedules' => $requestOrder->paymentSchedules,

            // Montants commerciaux
            'subtotal' => $subtotal,

            'discount' => (float) $requestOrder->discount_amount,

            'shipping' => (float) $requestOrder->shipping_amount,

            // Snapshots fiscaux
            'taxableAmount' => $taxableAmount,

            'exciseRate' => $exciseRate,

            'exciseAmount' => $exciseAmount,

            'vatRate' => $vatRate,

            'vatAmount' => $vatAmount,

            'totalTtc' => $totalTtc,

            // Fournisseur
            'supplier' => $supplier,

            // Montant en lettres
            'amountInWords' => $this->amountToWords->convert($totalTtc),

            // Configuration
            'currency' => config('purchase.pdf.currency', 'FCFA'),

            'logoPath' => is_file($logoPath) ? $logoPath : null,

            'signatoryName' => $signatoryName,

               'signatoryUrl' => $signatorySignatureUrl
        ];
    }
}