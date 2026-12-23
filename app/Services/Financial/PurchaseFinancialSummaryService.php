<?php

namespace App\Services\Financial;

use App\Models\FinancialTransaction;
use App\Models\Misc\Document;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseRequest;
use App\Models\RequestOrder;
use App\Models\RequestOrderPaymentSchedule;
use App\Services\DepartmentServiceClient;
use App\Services\Supplier\PurchaseSupplierQuoteEnrichmentService;
use App\Services\Supplier\SupplierServiceClient;
use App\Services\UserServiceClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PurchaseFinancialSummaryService
{
    private const MINIMUM_QUOTES_REQUIRED = 1;
    private const MINIMUM_SELECTED_QUOTES_REQUIRED = 1;

    private PurchaseSupplierQuoteEnrichmentService $quoteEnrichmentService;
    private UserServiceClient $userServiceClient;
    private SupplierServiceClient $supplierServiceClient;
    protected DepartmentServiceClient $departmentClient;



    public function __construct(
        PurchaseSupplierQuoteEnrichmentService $quoteEnrichmentService,
        UserServiceClient $userServiceClient,
        SupplierServiceClient $supplierServiceClient,
        DepartmentServiceClient $departmentClient

    ) {
        $this->quoteEnrichmentService = $quoteEnrichmentService;
        $this->userServiceClient = $userServiceClient;
        $this->supplierServiceClient = $supplierServiceClient;
        $this->departmentClient = $departmentClient;

    }


//  /**
//  * @param SupplierServiceClient $supplierServiceClient
//  */
// public function __construct(
//     SupplierServiceClient $supplierServiceClient, PdfPageCounter $pdfPageCounter,
//         PurchaseSupplierQuoteEnrichmentService $quoteEnrichmentService
// ) {
//     $this->supplierServiceClient = $supplierServiceClient;
    /**
     * Construit le résumé financier d'une demande d'achat GED.
     */
    public function build(int $documentId): array
    {
        $purchaseRequest = DB::table('purchase_requests')
            ->where('document_id', $documentId)
            ->first();

        $document = Document::findOrFail($documentId);

        if (!$purchaseRequest) {
            return $this->emptySummary($documentId);
        }

        /*
        |--------------------------------------------------------------------------
        | Articles de la demande d'achat
        |--------------------------------------------------------------------------
        */

        $items = DB::table('purchase_request_items')
            ->where('purchase_request_id', $purchaseRequest->id)
            ->get();

        $requestedQuantityTotal = 0;
        $approvedQuantityTotal = 0;
        $effectiveQuantityTotal = 0;

        $requestedAmountTotal = 0;
        $approvedAmountTotal = 0;
        $effectiveAmountTotal = 0;

        $itemsWithoutQuantity = 0;
        $itemsWithoutAmount = 0;

        foreach ($items as $item) {
            $requestedQuantity = $item->requested_quantity;
            $approvedQuantity = $item->approved_quantity;

            $requestedUnitPrice = $item->requested_amount;
            $approvedUnitPrice = $item->approved_amount;

            $requestedQuantityTotal += (int) ($requestedQuantity ?? 0);
            $approvedQuantityTotal += (int) ($approvedQuantity ?? 0);

            $effectiveQuantity = $approvedQuantity !== null
                ? (int) $approvedQuantity
                : (int) ($requestedQuantity ?? 0);

            $effectiveQuantityTotal += $effectiveQuantity;

            if (
                $requestedQuantity === null
                && $approvedQuantity === null
            ) {
                $itemsWithoutQuantity++;
            }

            if (
                $requestedQuantity !== null
                && $requestedUnitPrice !== null
            ) {
                $requestedAmountTotal +=
                    (float) $requestedQuantity
                    * (float) $requestedUnitPrice;
            }

            if (
                $approvedQuantity !== null
                && $approvedUnitPrice !== null
            ) {
                $approvedAmountTotal +=
                    (float) $approvedQuantity
                    * (float) $approvedUnitPrice;
            }

            $effectiveUnitPrice = $approvedUnitPrice !== null
                ? (float) $approvedUnitPrice
                : (
                    $requestedUnitPrice !== null
                        ? (float) $requestedUnitPrice
                        : null
                );

            if (
                $effectiveQuantity > 0
                && $effectiveUnitPrice !== null
            ) {
                $effectiveAmountTotal +=
                    $effectiveQuantity * $effectiveUnitPrice;
            } else {
                $itemsWithoutAmount++;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Devis fournisseurs : récupération mutualisée
        |--------------------------------------------------------------------------
        |
        | Tous les devis sont récupérés avec leurs relations.
        | Les fournisseurs sont enrichis en un seul appel groupé.
        | Les fichiers sont également enrichis par le service.
        |
        */

        $quotes = $this->quoteEnrichmentService
            ->getForPurchaseRequest(
                (int) $purchaseRequest->id
            );

        /*
         * Indexation des fichiers par ID du devis.
         *
         * Cette structure conserve la compatibilité avec
         * evaluateQuotes() et evaluateQuoteCompleteness().
         */
        $quoteFiles = $quotes->mapWithKeys(function ($quote) {
            return [
                $quote->id => $quote->files ?? collect(),
            ];
        });

        /*
        |--------------------------------------------------------------------------
        | Identification du devis sélectionné
        |--------------------------------------------------------------------------
        */

        $selectedQuote = $quotes
            ->filter(function ($quote) {
                return (bool) $quote->is_selected
                    || $quote->status === 'SELECTED';
            })
            ->sortByDesc('id')
            ->first();

            $selectedQuoteSignatures = $selectedQuote
    ? $this->getSelectedQuoteSignatures(
        (int) $documentId,
        (int) $selectedQuote->id
    )
    : [];

      

        /*
         * Le fournisseur est déjà enrichi dans le devis.
         * Aucun nouvel appel au SupplierServiceClient n'est nécessaire.
         */
        $selectedSupplier = $selectedQuote
            ? $selectedQuote->supplier
            : null;

        /*
        |--------------------------------------------------------------------------
        | Bon de commande associé au devis sélectionné
        |--------------------------------------------------------------------------
        */

        $requestOrderSummary = null;

        $selectedSupplier = null;

$quoteTotalHt = 0;
  
        // throw new \Exception(json_encode($supplierId), 1);


        if ($selectedQuote) {

                                /*
    |--------------------------------------------------------------------------
    | 3. Récupérer les fournisseurs en un seul appel groupé
    |--------------------------------------------------------------------------
    */
    
      $supplierId = $selectedQuote->supplier_id;

    $selectedSupplier = $supplierId
        ? $this->supplierServiceClient->getSupplier($supplierId)
        : null;

    
        // $selectedQuote->supplier = $selectedSupplier;


            $requestOrder = RequestOrder::with('supplierQuote')
                ->with(['items'])
                ->where('supplier_quote_id', $selectedQuote->id)
                ->orderByDesc('id')
                ->first();


                // Valeurs fiscales par défaut
$requestOrderVatAmount = '0.00';
$requestOrderTotalTtc = '0.00';

            if ($requestOrder) {
                $paymentAgent = null;

                if (!empty($requestOrder->payment_agent_employee_id)) {
                    $paymentAgent = $this->userServiceClient->resolveActor(
                        'EMPLOYEE',
                        (int) $requestOrder->payment_agent_employee_id
                    );
                }


                 $requestOrderVatAmount = (string) (
        $requestOrder->vat_amount_snapshot
        ?? $requestOrder->tax_amount
        ?? '0.00'
    );

    $requestOrderTotalTtc = (string) (
        $requestOrder->total_amount_snapshot
        ?? $requestOrder->total_amount
        ?? '0.00'
    );

  



        
        

                // $supplier = $requestOrder->supplierQuote
                //     ? $selectedSupplier
                //     : null;

                $requestOrder->payment_summary = [
                    'payment_mode' => $requestOrder->payment_mode,
                    'payment_agent' => $paymentAgent,
                    'supplier' => $selectedSupplier,
                ];

                /*
                |--------------------------------------------------------------------------
                | Articles du bon de commande
                |--------------------------------------------------------------------------
                */

                $requestOrderItems = DB::table('request_order_items')
                    ->where('request_order_id', $requestOrder->id)
                    ->orderBy('id')
                    ->get();

                $requestOrderItemsTotal = 0;

                foreach ($requestOrderItems as $item) {
                    $quantity = (float) ($item->quantity ?? 0);
                    $unitPrice = (float) ($item->unit_price ?? 0);

                    $lineTotal = $quantity * $unitPrice;

                    $requestOrderItemsTotal += $lineTotal;

                    $item->line_total = round($lineTotal, 2);
                }

         /*
|--------------------------------------------------------------------------
| Calcul fiscal du devis fournisseur et du bon de commande
|--------------------------------------------------------------------------
|
| Objectifs :
| - Déterminer si le fournisseur est assujetti à la TVA.
| - Récupérer son taux de TVA.
| - Récupérer son taux d'accises éventuel.
| - Convertir le devis TTC en HT.
| - Déterminer le montant HT supplémentaire à ajouter au BC.
|
*/

$taxRegime = strtoupper(
    (string) data_get($selectedSupplier, 'tax_regime', 'STANDARD')
);

$explicitVatApplicability = data_get(
    $selectedSupplier,
    'vat_applicable'
);

if ($explicitVatApplicability !== null) {
    $vatApplicable = filter_var(
        $explicitVatApplicability,
        FILTER_VALIDATE_BOOLEAN
    );
} else {
    $vatApplicable = $taxRegime === 'STANDARD';
}

$vatRate = $vatApplicable
    ? (string) (
        data_get($selectedSupplier, 'vat_rate')
        ?? config('purchase.tax.vat_rate', 19.25)
    )
    : '0.0000';

/*
 * Le droit d'accises est exprimé en taux.
 * Exemple : excise_right = 2 signifie 2 %.
 */
$exciseRate = (string) (
    data_get($selectedSupplier, 'excise_right') ?? 0
);

if (!$vatApplicable) {
    $vatRate = '0.0000';
}

/*
|--------------------------------------------------------------------------
| HT actuel du BC
|--------------------------------------------------------------------------
*/

$requestOrderTotalHt = bcsub(
    (string) $requestOrder->subtotal,
    (string) ($requestOrder->discount_amount ?: '0.00'),
    2
);

/*
|--------------------------------------------------------------------------
| TTC du devis fournisseur
|--------------------------------------------------------------------------
*/

$quoteTotalTtc = (string) $selectedQuote->amount;

/*
|--------------------------------------------------------------------------
| Conversion TTC vers HT
|--------------------------------------------------------------------------
|
| Selon la convention fiscale actuellement utilisée :
| TVA et accises sont calculées sur la même base taxable.
|
| TTC = HT + TVA + Accises
|
| Donc :
| HT = TTC / (1 + (TVA + Accises) / 100)
|
*/

$totalTaxRate = bcadd(
    $vatRate,
    $exciseRate,
    4
);

$taxFactor = bcadd(
    '1.000000',
    bcdiv($totalTaxRate, '100', 8),
    8
);

/*
 * Division avec précision intermédiaire.
 */
$quoteHtRaw = bcdiv(
    $quoteTotalTtc,
    $taxFactor,
    6
);

/*
 * Arrondi commercial au centime.
 */
$quoteHtCents = bcadd(
    bcmul($quoteHtRaw, '100', 6),
    '0.5',
    0
);

$quoteTotalHt = bcdiv(
    $quoteHtCents,
    '100',
    2
);

/*
|--------------------------------------------------------------------------
| Montant HT supplémentaire à ajouter
|--------------------------------------------------------------------------
*/

$additionalHtAmount = bcsub(
    $quoteTotalHt,
    $requestOrderTotalHt,
    2
);

/*
 * Si le BC dépasse déjà le HT du devis,
 * aucun montant supplémentaire n'est nécessaire.
 */
if (bccomp($additionalHtAmount, '0.00', 2) < 0) {
    $additionalHtAmount = '0.00';
}

/*
|--------------------------------------------------------------------------
| Calcul de la TVA et des accises du devis
|--------------------------------------------------------------------------
*/

$quoteVatAmount = bcmul(
    $quoteTotalHt,
    bcdiv($vatRate, '100', 8),
    6
);

$quoteVatCents = bcadd(
    bcmul($quoteVatAmount, '100', 6),
    '0.5',
    0
);

$quoteVatAmount = bcdiv($quoteVatCents, '100', 2);

$quoteExciseAmount = bcmul(
    $quoteTotalHt,
    bcdiv($exciseRate, '100', 8),
    6
);

$quoteExciseCents = bcadd(
    bcmul($quoteExciseAmount, '100', 6),
    '0.5',
    0
);

$quoteExciseAmount = bcdiv($quoteExciseCents, '100', 2);

                /*
                |--------------------------------------------------------------------------
                | Échéances de paiement
                |--------------------------------------------------------------------------
                */

                $schedules = RequestOrderPaymentSchedule::with(
                    'paymentTrigger'
                )
                    ->where('request_order_id', $requestOrder->id)
                    ->orderBy('id')
                    ->get();

                $requestOrderPaidAmount = (float) $schedules->sum(
                    function ($schedule) {
                        return (float) ($schedule->paid_amount ?? 0);
                    }
                );

                $requestOrderTotalAmount = (float) (
                    $requestOrder->total_amount ?? 0
                );

                $requestOrderRemainingAmount = round(
                    $requestOrderTotalAmount - $requestOrderPaidAmount,
                    2
                );

                /*
                |--------------------------------------------------------------------------
                | Avance initiale
                |--------------------------------------------------------------------------
                */

                $initialPaymentSchedule = $schedules->first(
                    function ($schedule) {
                        return $this->isInitialPaymentSchedule($schedule);
                    }
                );

                $initialPaymentAmount = $initialPaymentSchedule
                    ? (float) ($initialPaymentSchedule->amount ?? 0)
                    : 0;

                $initialPaymentPaidAmount = $initialPaymentSchedule
                    ? (float) ($initialPaymentSchedule->paid_amount ?? 0)
                    : 0;

                $amountToRegularize = round(
                    $initialPaymentAmount - $initialPaymentPaidAmount,
                    2
                );

                $initialPaymentMade = $initialPaymentPaidAmount > 0;

                $initialPaymentCompleted =
                    $initialPaymentSchedule !== null
                    && $initialPaymentPaidAmount >= $initialPaymentAmount;

                /*
                |--------------------------------------------------------------------------
                | Transactions financières
                |--------------------------------------------------------------------------
                */

                $transactions = FinancialTransaction::query()
                    ->where(
                        'transactable_type',
                        PurchaseRequest::class
                    )
                    ->where(
                        'transactable_id',
                        $purchaseRequest->id
                    )
                    ->where('status', 'PAID')
                    ->get();

                $advanceTransactions = $transactions->where(
                    'transaction_type_code',
                    'PURCHASE_ADVANCE'
                );

                $totalAdvance = (float) $advanceTransactions->sum('amount');

                $settlementTransactions = $transactions->where(
                    'transaction_type_code',
                    'PURCHASE_SETTLEMENT'
                );

                $refundTransactions = $settlementTransactions->where(
                    'adjustment_type',
                    'REFUND'
                );

                $totalRefund = (float) $refundTransactions->sum('amount');

                $supplementTransactions = $settlementTransactions->where(
                    'adjustment_type',
                    'SUPPLEMENT'
                );

                $totalSupplement = (float) $supplementTransactions->sum(
                    'amount'
                );

                $totalSettlement = (float) $settlementTransactions->sum(
                    'amount'
                );

                $settledAmount = round(
                    $totalSupplement - $totalRefund,
                    2
                );

                $remainingToRegularize = round(
                    $amountToRegularize - $settledAmount,
                    2
                );

                $hasFinancialMovement = $settlementTransactions->isNotEmpty();

                $financialMovementCompleted =
                    $initialPaymentMade
                    && abs($remainingToRegularize) < 0.01;

                $regularizationRequired =
                    $initialPaymentMade
                    && abs($remainingToRegularize) >= 0.01;

                $regularizationCompleted = $financialMovementCompleted;

                $settlementStatus = $this->resolvePurchaseSettlementStatus(
                    $initialPaymentSchedule !== null,
                    $initialPaymentMade,
                    $remainingToRegularize,
                    $regularizationCompleted
                );

                /*
                |--------------------------------------------------------------------------
                | Structure du bon de commande
                |--------------------------------------------------------------------------
                */

                // $requestOrderSummary = [
                //     'id' => (int) $requestOrder->id,

                //     'request_order' => $requestOrder->toArray(),

                //     'items' => $requestOrderItems,

                /*
|--------------------------------------------------------------------------
| Informations du bon de commande enrichies avec les montants fiscaux
|--------------------------------------------------------------------------
*/

$requestOrderData = $requestOrder->toArray();

$requestOrderData = array_merge($requestOrderData, [
    'total_ht' => $requestOrderTotalHt,

    'vat_applicable' => $vatApplicable,
    'tax_regime' => $taxRegime,
    'vat_rate' => $vatRate,
    'vat_amount' => $requestOrder->vat_amount_snapshot ?? '0.00',

    'excise_rate' => $exciseRate,
    'excise_amount' => $requestOrder->excise_duty_amount_snapshot ?? '0.00',

    'total_ttc' => $requestOrder->total_amount,

    'supplier_quote' => [
        'amount_ttc' => $quoteTotalTtc,
        'amount_ht' => $quoteHtCents,// $quoteTotalHt,
        'vat_applicable' => $vatApplicable,
        'vat_rate' => $vatRate,
        'vat_amount' => $quoteVatAmount,
        'excise_rate' => $exciseRate,
        'excise_amount' => $quoteExciseAmount,
    ],

    'additional_ht_to_reach_quote' => $additionalHtAmount,
]);

$requestOrderSummary = [
    'id' => (int) $requestOrder->id,

    'request_order' => $requestOrderData,

    'items' => $requestOrderItems,

    'items_count' => $requestOrderItems->count(),

    'items_total_amount' => round(
        $requestOrderItemsTotal,
        2
    ),

    'total_ht' => $requestOrderTotalHt,

    'vat_applicable' => $vatApplicable,

    'tax_regime' => $taxRegime,

    'vat_rate' => $vatRate,

    'vat_amount' => $requestOrderVatAmount,

    'total_ttc' => $requestOrderTotalTtc,

    'quote_total_ht' => $quoteTotalHt,

'additional_ht_to_reach_quote' => $additionalHtAmount,

                    // 'items_count' => $requestOrderItems->count(),

                    // 'items_total_amount' => round(
                    //     $requestOrderItemsTotal,
                    //     2
                    // ),

                    'schedules' => $schedules,

                    'schedules_count' => $schedules->count(),

                    'total_amount' => round(
                        $requestOrderTotalAmount,
                        2
                    ),

                    'paid_amount' => round(
                        $requestOrderPaidAmount,
                        2
                    ),

                    'remaining_amount' => $requestOrderRemainingAmount,

                    'regularization' => [
                        'initial_payment_found' =>
                            $initialPaymentSchedule !== null,

                        'initial_payment_schedule_id' =>
                            $initialPaymentSchedule
                                ? (int) $initialPaymentSchedule->id
                                : null,

                        'initial_payment_amount' => round(
                            $initialPaymentAmount,
                            2
                        ),

                        'initial_payment_paid_amount' => round(
                            $initialPaymentPaidAmount,
                            2
                        ),

                        'initial_payment_made' => $initialPaymentMade,

                        'initial_payment_completed' =>
                            $initialPaymentCompleted,

                        'amount_to_regularize' => $amountToRegularize,

                        'total_settlement' => round(
                            $totalSettlement,
                            2
                        ),

                        'total_refund' => round($totalRefund, 2),

                        'total_supplement' => round(
                            $totalSupplement,
                            2
                        ),

                        'settled_amount' => $settledAmount,

                        'remaining_to_regularize' =>
                            $remainingToRegularize,

                        'has_financial_movement' => $hasFinancialMovement,

                        'financial_movement_completed' =>
                            $financialMovementCompleted,

                        'regularization_required' =>
                            $regularizationRequired,

                        'regularization_completed' =>
                            $regularizationCompleted,

                        'settlement_status' => $settlementStatus,
                    ],
                ];
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Conformité des devis
        |--------------------------------------------------------------------------
        */

        $quoteQuality = $this->evaluateQuotes(
            $quotes,
            $quoteFiles,
            $selectedQuote,
            self::MINIMUM_QUOTES_REQUIRED,
            self::MINIMUM_SELECTED_QUOTES_REQUIRED
        );

        /*
        |--------------------------------------------------------------------------
        | Engagements financiers
        |--------------------------------------------------------------------------
        */

        $commitments = DB::table('financial_commitments')
            ->where('purchase_request_id', $purchaseRequest->id)
            ->orderBy('id')
            ->get();

        $commitmentIds = $commitments
            ->pluck('id')
            ->map(function ($id) {
                return (int) $id;
            })
            ->all();

        /*
        |--------------------------------------------------------------------------
        | Factures
        |--------------------------------------------------------------------------
        */

        $invoiceAmount = 0.0;
        $invoiceCount = 0;

        if (!empty($commitmentIds)) {
            $invoiceSummary = DB::table('invoice_providers')
                ->whereIn('financial_commitment_id', $commitmentIds)
                ->selectRaw(
                    'COUNT(*) as invoice_count,
                    COALESCE(SUM(amount), 0) as total'
                )
                ->first();

            $invoiceAmount = (float) $invoiceSummary->total;
            $invoiceCount = (int) $invoiceSummary->invoice_count;
        }


        

        /*
        |--------------------------------------------------------------------------
        | Paiements
        |--------------------------------------------------------------------------
        */

        $paidAmount = (float) DB::table('payments')
            ->where('document_id', $documentId)
            ->where('status', 'completed')
            ->sum('amount');

        /*
        |--------------------------------------------------------------------------
        | Justificatifs
        |--------------------------------------------------------------------------
        */

        $requestOrderId = $requestOrderSummary['id'] ?? null;

        $receiptAllocatedAmount = 0.0;
        $receiptJustifiedAmount = 0.0;
        $receiptCount = 0;
        $receiptsWithFileCount = 0;

        if ($requestOrderId !== null) {
            $receiptAllocatedAmount = (float) DB::table(
                'purchase_receipt_payment_schedule as pivot'
            )
                ->join(
                    'purchase_receipts as receipt',
                    'receipt.id',
                    '=',
                    'pivot.purchase_receipt_id'
                )
                ->where('receipt.request_order_id', $requestOrderId)
                ->sum('pivot.allocated_amount');

            $receiptJustifiedAmount = (float) DB::table(
                'purchase_receipt_payment_schedule as pivot'
            )
                ->join(
                    'purchase_receipts as receipt',
                    'receipt.id',
                    '=',
                    'pivot.purchase_receipt_id'
                )
                ->where('receipt.request_order_id', $requestOrderId)
                ->whereExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('files')
                        ->whereColumn('files.model_id', 'receipt.id')
                        ->where(
                            'files.model_type',
                            PurchaseReceipt::class
                        )
                        ->where('files.type', 'RECEIPT')
                        ->whereNotNull('files.path')
                        ->where('files.path', '<>', '');
                })
                ->sum('pivot.allocated_amount');

            $receiptCount = DB::table('purchase_receipts')
                ->where('request_order_id', $requestOrderId)
                ->count();

            $receiptsWithFileCount = DB::table(
                'purchase_receipts as receipt'
            )
                ->where('receipt.request_order_id', $requestOrderId)
                ->whereExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('files')
                        ->whereColumn('files.model_id', 'receipt.id')
                        ->where(
                            'files.model_type',
                            PurchaseReceipt::class
                        )
                        ->where('files.type', 'RECEIPT')
                        ->whereNotNull('files.path')
                        ->where('files.path', '<>', '');
                })
                ->count();
        }

        $remainingToJustify = max(
            0,
            $paidAmount - $receiptJustifiedAmount
        );

        $excessJustifiedAmount = max(
            0,
            $receiptJustifiedAmount - $paidAmount
        );

        $paymentFullyJustified = $receiptJustifiedAmount >= $paidAmount;

        /*
        |--------------------------------------------------------------------------
        | Calcul des engagements
        |--------------------------------------------------------------------------
        */

        $committedAmount = 0.0;
        $approvedCommitmentAmount = 0.0;
        $commitmentsWithoutApprovedAmount = 0;

        $commitmentSummaries = [];

        foreach ($commitments as $commitment) { ///////////////// a revoir apres
            $initialAmount = (float) $commitment->initial_amount;

            $approvedAmount = $commitment->approved_amount !== null
                ? (float) $commitment->approved_amount
                : null;

            $effectiveAmount = $approvedAmount !== null
                ? $approvedAmount
                : $initialAmount;

            $committedAmount += $effectiveAmount;

            if ($approvedAmount !== null) {
                $approvedCommitmentAmount += $approvedAmount;
            } else {
                $commitmentsWithoutApprovedAmount++;
            }

            $commitmentSummaries[] = [
                'id' => (int) $commitment->id,

                'document_id' => $commitment->document_id !== null
                    ? (int) $commitment->document_id
                    : null,

                'commitment_number' => $commitment->commitment_number,
                'commitment_type' => $commitment->commitment_type,

                'supplier_id' => $commitment->supplier_id !== null
                    ? (int) $commitment->supplier_id
                    : null,

                'supplier_name' => $commitment->supplier_name,
                'title' => $commitment->title,

                'initial_amount' => $initialAmount,
                'approved_amount' => $approvedAmount,
                'effective_amount' => $effectiveAmount,

                'currency' => $commitment->currency,
                'status' => $commitment->status,
            ];
        }

        $remainingToInvoice = $committedAmount - $invoiceAmount;
        $remainingToPay = $invoiceAmount - $paidAmount;

        /*
|--------------------------------------------------------------------------
| Synthèse financière basée sur le bon de commande
|--------------------------------------------------------------------------
*/

$committedAmount = (float) (
    $requestOrderSummary['total_amount'] ?? 0
);

// Pour le moment, aucune facture fournisseur n'est encore intégrée.
$invoiceAmount = 0.0;
$invoiceCount = 0;

// En attendant l'intégration du module de facturation,
// le montant du BC sert de montant prévisionnel de facture.
$invoiceAmount = $committedAmount;

// Montant restant à facturer.
$remainingToInvoice = max(
    0,
    $committedAmount - $invoiceAmount
);

// Montant restant à payer.
$remainingToPay = max(
    0,
    $invoiceAmount - $paidAmount
);

        $financialDataComplete =
            $commitments->isNotEmpty()
            && $commitmentsWithoutApprovedAmount === 0;


            $financialDataComplete = $requestOrderSummary !== null
    && $committedAmount > 0;

        /*
        |--------------------------------------------------------------------------
        | Fichiers du devis sélectionné
        |--------------------------------------------------------------------------
        */

        $selectedQuoteFiles = $selectedQuote
            ? $quoteFiles->get($selectedQuote->id, collect())
            : collect();

                     // Enrichir le service destinataire.
    $departmentDetails = $this->departmentClient->resolveDepartment(
        $document->actor_id
    );

        /*
        |--------------------------------------------------------------------------
        | Réponse finale
        |--------------------------------------------------------------------------
        */

        return [
            'success' => true,

            'document_id' => $documentId,

            'purchase_request_id' => (int) $purchaseRequest->id,

            'purchase_request' => [
                'type' => $purchaseRequest->type ?? null,
                'status' => $purchaseRequest->status,
                'priority' => $purchaseRequest->priority,

                  'type_fr' => $this->translatePurchaseRequestType(
        $purchaseRequest->type ?? null
    ),

    'status_fr' => $this->translatePurchaseRequestStatus(
        $purchaseRequest->status
    ),

    'priority_fr' => $this->translatePurchaseRequestPriority(
        $purchaseRequest->priority
    ),

                'destination_service_id' =>
                    $purchaseRequest->destination_service_id,

        

                'destination_service' => $departmentDetails,

                'requested_amount' => round($requestedAmountTotal, 2),

                'approved_amount' => round($approvedAmountTotal, 2),

                'amount' => round($effectiveAmountTotal, 2),

                'items_without_amount' => $itemsWithoutAmount,
            ],

            'items' => [
                'count' => $items->count(),

                'details' => $items,

                'requested_quantity_total' => $requestedQuantityTotal,
                'approved_quantity_total' => $approvedQuantityTotal,
                'quantity' => $effectiveQuantityTotal,

                'requested_amount' => round($requestedAmountTotal, 2),
                'approved_amount' => round($approvedAmountTotal, 2),
                'amount' => round($effectiveAmountTotal, 2),

                'items_without_quantity' => $itemsWithoutQuantity,
                'items_without_amount' => $itemsWithoutAmount,
            ],

            'quotes' => $quotes,

            'selected_quote' => [
                'id' => $selectedQuote
                    ? (int) $selectedQuote->id
                    : null,

                'details' => $selectedQuote,

                'amount_ht' => $quoteTotalHt,

                'supplier_id' => $selectedQuote
                    && $selectedQuote->supplier_id !== null
                        ? (int) $selectedQuote->supplier_id
                        : null,

                'supplier' => $selectedSupplier,

                'reference' => $selectedQuote
                    ? $selectedQuote->reference
                    : null,

                'amount' => $selectedQuote
                    && $selectedQuote->amount !== null
                        ? (float) $selectedQuote->amount
                        : null,

                'status' => $selectedQuote
                    ? $selectedQuote->status
                    : null,

                'completeness' => $selectedQuote
                    ? $this->evaluateQuoteCompleteness(
                        $selectedQuote,
                        $selectedQuoteFiles
                    )
                    : null,

                        // Signatures réellement apposées sur les fichiers du devis.
    'signatures' => $selectedQuoteSignatures,

    'signature_count' => count($selectedQuoteSignatures),

    'is_signed' => count($selectedQuoteSignatures) > 0,


            ],

            'request_order' => $requestOrderSummary,

            'quote_quality' => $quoteQuality,

            'commitments' => $commitmentSummaries,

            'totals' => [
                'selected_quote_amount' => $selectedQuote
                    && $selectedQuote->amount !== null
                        ? (float) $selectedQuote->amount
                        : null,

                    'purchase_order_amount_ht' =>
    $requestOrderSummary['total_ht'] ?? null,

'purchase_order_vat_amount' =>
    $requestOrderSummary['vat_amount'] ?? null,

'purchase_order_amount_ttc' =>
    $requestOrderSummary['total_ttc'] ?? null,

                'committed_amount' => round($committedAmount, 2),

                'approved_commitment_amount' => round(
                    $approvedCommitmentAmount,
                    2
                ),

                'invoiced_amount' => round($invoiceAmount, 2),

                'paid_amount' => round($paidAmount, 2),

                'receipt_allocated_amount' => round(
                    $receiptAllocatedAmount,
                    2
                ),

                'receipt_justified_amount' => round(
                    $receiptJustifiedAmount,
                    2
                ),

                'remaining_to_justify' => round(
                    $remainingToJustify,
                    2
                ),

                'excess_justified_amount' => round(
                    $excessJustifiedAmount,
                    2
                ),

                'remaining_to_invoice' => round(
                    $remainingToInvoice,
                    2
                ),

                'remaining_to_pay' => round($remainingToPay, 2),
            ],

            'counts' => [
                'commitments' => count($commitmentSummaries),
                'invoices' => $invoiceCount,
                'receipts' => $receiptCount,
                'receipts_with_file' => $receiptsWithFileCount,
            ],

            'quality' => [
                'financial_data_complete' => $financialDataComplete,

                'commitments_without_approved_amount' =>
                    $commitmentsWithoutApprovedAmount,

                'payment_allocation_available' => false,

                'payment_fully_justified' => $paymentFullyJustified,

                'payment_justification_complete' =>
                    $remainingToJustify <= 0,

                'payment_justification_missing_amount' => round(
                    $remainingToJustify,
                    2
                ),
            ],
        ];
    }

/**
 * Récupère les signatures effectivement apposées
 * sur les fichiers du devis fournisseur sélectionné,
 * puis enrichit chaque signature avec les informations
 * des utilisateurs concernés depuis le User Service.
 */
private function getSelectedQuoteSignatures(
    int $documentId,
    int $quoteId
): array {
    $signatures = DB::table('document_signatures as ds')
        ->join(
            'file_signatures as fs',
            'fs.document_signature_id',
            '=',
            'ds.id'
        )
        ->join(
            'files as f',
            'f.id',
            '=',
            'fs.file_id'
        )
        ->where('ds.document_id', $documentId)
        ->where('ds.signature_type', 'SUPPLIER_QUOTE')
        ->whereNotNull('ds.signed_at')
        ->whereNotNull('fs.signed_at')
        ->where(
            'f.model_type',
            \App\Models\PurchaseSupplierQuote::class
        )
        ->where('f.model_id', $quoteId)
        ->select([
            'ds.id as document_signature_id',
            'ds.document_id',
            'ds.signature_type',
            'ds.signed_by',
            'ds.signed_at as document_signed_at',

            'fs.id as file_signature_id',
            'fs.user_id as signer_id',
            'fs.signed_at as file_signed_at',
            'fs.page',
            'fs.x',
            'fs.y',
            'fs.width',
            'fs.height',

            'f.id as file_id',
            'f.name as file_name',
            'f.path as file_path',
            'f.signed_path',
        ])
        ->orderBy('fs.signed_at')
        ->get();

    if ($signatures->isEmpty()) {
        return [];
    }

    /*
    |--------------------------------------------------------------------------
    | Récupération des identifiants des signataires
    |--------------------------------------------------------------------------
    */

    $userIds = $signatures
        ->flatMap(function ($signature) {
            return [
                $signature->signer_id,
                $signature->signed_by,
            ];
        })
        ->filter()
        ->map(function ($id) {
            return (int) $id;
        })
        ->unique()
        ->values()
        ->all();

    /*
    |--------------------------------------------------------------------------
    | Récupération groupée des utilisateurs
    |--------------------------------------------------------------------------
    */

    $usersById = [];

    if (!empty($userIds)) {
        try {
            $users = $this->userServiceClient
                ->getUsersSignatures($userIds);

            foreach ($users as $user) {
                $userId = data_get($user, 'user_id')
                    ?? data_get($user, 'id')
                    ?? data_get($user, 'user.id');

                if ($userId !== null) {
                    $usersById[(int) $userId] = $user;
                }
            }
        } catch (\Throwable $exception) {
            \Illuminate\Support\Facades\Log::warning(
                'Impossible de récupérer les informations des signataires.',
                [
                    'document_id' => $documentId,
                    'quote_id' => $quoteId,
                    'user_ids' => $userIds,
                    'error' => $exception->getMessage(),
                ]
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Enrichissement des signatures
    |--------------------------------------------------------------------------
    */

    return $signatures
        ->map(function ($signature) use ($usersById) {
            $signerId = $signature->signer_id !== null
                ? (int) $signature->signer_id
                : null;

            $documentSignerId = $signature->signed_by !== null
                ? (int) $signature->signed_by
                : null;

            return [
                'document_signature_id' =>
                    (int) $signature->document_signature_id,

                'document_id' =>
                    (int) $signature->document_id,

                'signature_type' =>
                    $signature->signature_type,

                'signed_by' => $documentSignerId,

                'document_signed_at' =>
                    $signature->document_signed_at,

                'document_signer' => $documentSignerId !== null
                    ? ($usersById[$documentSignerId] ?? null)
                    : null,

                'file_signature_id' =>
                    (int) $signature->file_signature_id,

                'signer_id' => $signerId,

                'signer' => $signerId !== null
                    ? ($usersById[$signerId] ?? null)
                    : null,

                'file_signed_at' =>
                    $signature->file_signed_at,

                'file' => [
                    'id' => (int) $signature->file_id,
                    'name' => $signature->file_name,
                    'path' => $signature->file_path,
                    'signed_path' => $signature->signed_path,
                ],

                'position' => [
                    'page' => $signature->page,
                    'x' => $signature->x,
                    'y' => $signature->y,
                    'width' => $signature->width,
                    'height' => $signature->height,
                ],
            ];
        })
        ->values()
        ->toArray();
}


    /**
 * Récupère les signatures effectivement apposées
 * sur les fichiers du devis fournisseur sélectionné.
 */
private function oldGetSelectedQuoteSignatures(
    int $documentId,
    int $quoteId
): array {
    return DB::table('document_signatures as ds')
        ->join(
            'file_signatures as fs',
            'fs.document_signature_id',
            '=',
            'ds.id'
        )
        ->join(
            'files as f',
            'f.id',
            '=',
            'fs.file_id'
        )
        ->where('ds.document_id', $documentId)
        ->where('ds.signature_type', 'SUPPLIER_QUOTE')
        ->whereNotNull('ds.signed_at')
        ->whereNotNull('fs.signed_at')
        ->where(
            'f.model_type',
            \App\Models\PurchaseSupplierQuote::class
        )
        ->where('f.model_id', $quoteId)
        ->select([
            'ds.id as document_signature_id',
            'ds.document_id',
            'ds.signature_type',
            'ds.signed_by',
            'ds.signed_at as document_signed_at',

            'fs.id as file_signature_id',
            'fs.user_id as signer_id',
            'fs.signed_at as file_signed_at',
            'fs.page',
            'fs.x',
            'fs.y',
            'fs.width',
            'fs.height',

            'f.id as file_id',
            'f.name as file_name',
            'f.path as file_path',
            'f.signed_path',
        ])
        ->orderBy('fs.signed_at')
        ->get()
        ->map(function ($signature) {
            return [
                'document_signature_id' => (int) $signature->document_signature_id,

                'document_id' => (int) $signature->document_id,

                'signature_type' => $signature->signature_type,

                'signed_by' => $signature->signed_by !== null
                    ? (int) $signature->signed_by
                    : null,

                'document_signed_at' => $signature->document_signed_at,

                'file_signature_id' => (int) $signature->file_signature_id,

                'signer_id' => $signature->signer_id !== null
                    ? (int) $signature->signer_id
                    : null,

                'file_signed_at' => $signature->file_signed_at,

                'file' => [
                    'id' => (int) $signature->file_id,
                    'name' => $signature->file_name,
                    'path' => $signature->file_path,
                    'signed_path' => $signature->signed_path,
                ],

                'position' => [
                    'page' => $signature->page,
                    'x' => $signature->x,
                    'y' => $signature->y,
                    'width' => $signature->width,
                    'height' => $signature->height,
                ],
            ];
        })
        ->values()
        ->toArray();
}

    private function translatePurchaseRequestType(?string $type): string
{
    return [
        'INTERNAL' => 'Interne',
        'EXTERNAL' => 'Externe',
    ][$type] ?? ($type ?? 'Non défini');
}

private function translatePurchaseRequestStatus(?string $status): string
{
    return [
        'DRAFT' => 'Brouillon',
        'PENDING' => 'En attente',
        'SUBMITTED' => 'Soumise',
        'APPROVED' => 'Approuvée',
        'REJECTED' => 'Rejetée',
        'CANCELLED' => 'Annulée',
        'IN_PROGRESS' => 'En cours',
        'COMPLETED' => 'Terminée',
    ][$status] ?? ($status ?? 'Non défini');
}

private function translatePurchaseRequestPriority(?string $priority): string
{
    return [
        'LOW' => 'Basse',
        'MEDIUM' => 'Moyenne',
        'HIGH' => 'Haute',
        'URGENT' => 'Urgente',
    ][$priority] ?? ($priority ?? 'Non définie');
}

    /**
     * Vérifie la présence des informations obligatoires d'un devis.
     */
    private function evaluateQuoteCompleteness(
        $quote,
        Collection $quoteFiles
    ): array {
        $checks = [
            'supplier' => $quote->supplier_id !== null,

            'amount' => $quote->amount !== null
                && is_numeric($quote->amount)
                && (float) $quote->amount > 0,

            'files' => $quoteFiles->isNotEmpty(),

            'reference' => isset($quote->reference)
                && trim((string) $quote->reference) !== '',

            'date' => isset($quote->quote_date)
                && trim((string) $quote->quote_date) !== '',

            'delivery_delay' => isset($quote->delivery_days)
                && is_numeric($quote->delivery_days)
                && (int) $quote->delivery_days > 0,
        ];

        $missingFields = array_keys(
            array_filter($checks, function ($isValid) {
                return !$isValid;
            })
        );

        return [
            'complete' => count($missingFields) === 0,
            'checks' => $checks,
            'missing_fields' => $missingFields,
        ];
    }

    /**
     * Vérifie si une échéance correspond au paiement initial.
     */
    private function isInitialPaymentSchedule($schedule): bool
    {
        $trigger = $schedule->paymentTrigger ?? null;

        if (!$trigger) {
            return false;
        }

        /*
         * Le trigger peut être un modèle Eloquent,
         * un objet stdClass, un tableau ou une chaîne JSON.
         */
        if (is_string($trigger)) {
            $decoded = json_decode($trigger, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                $trigger = $decoded;
            }
        }

        if (is_object($trigger)) {
            $value = $trigger->is_initial_payment ?? false;
        } elseif (is_array($trigger)) {
            $value = $trigger['is_initial_payment'] ?? false;
        } else {
            return false;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Détermine le statut de la régularisation d'un achat.
     */
    private function resolvePurchaseSettlementStatus(
        bool $initialPaymentFound,
        bool $initialPaymentMade,
        float $remainingToRegularize,
        bool $regularizationCompleted
    ): array {
        if (!$initialPaymentFound) {
            return [
                'code' => 'NOT_CONFIGURED',
                'label' => 'Avance initiale non configurée',
                'color' => 'gray',
            ];
        }

        if (!$initialPaymentMade) {
            return [
                'code' => 'WAITING_INITIAL_PAYMENT',
                'label' => 'En attente du paiement initial',
                'color' => 'gray',
            ];
        }

        if ($regularizationCompleted) {
            return [
                'code' => 'SETTLED',
                'label' => 'Régularisée',
                'color' => 'green',
            ];
        }

        if ($remainingToRegularize > 0) {
            return [
                'code' => 'TO_PAY',
                'label' => 'Supplément à payer',
                'color' => 'orange',
            ];
        }

        return [
            'code' => 'TO_REFUND',
            'label' => 'Remboursement à effectuer',
            'color' => 'red',
        ];
    }

    /**
     * Calcule les indicateurs de conformité de tous les devis.
     */
    private function evaluateQuotes(
        Collection $quotes,
        Collection $quoteFiles,
        $selectedQuote,
        int $minimumQuotesRequired = self::MINIMUM_QUOTES_REQUIRED,
        int $minimumSelectedQuotesRequired = self::MINIMUM_SELECTED_QUOTES_REQUIRED
    ): array {
        $quoteSummaries = [];
        $incompleteQuotesCount = 0;
        $selectedQuoteCompleteness = null;

        foreach ($quotes as $quote) {
            $files = $quoteFiles->get($quote->id, collect());

            $completeness = $this->evaluateQuoteCompleteness(
                $quote,
                $files
            );

            if (!$completeness['complete']) {
                $incompleteQuotesCount++;
            }

            $isSelected = $selectedQuote !== null
                && (int) $selectedQuote->id === (int) $quote->id;

            if ($isSelected) {
                $selectedQuoteCompleteness = $completeness;
            }

            $quoteSummaries[] = [
                'id' => (int) $quote->id,

                'reference' => $quote->reference ?? null,

                'supplier_id' => $quote->supplier_id !== null
                    ? (int) $quote->supplier_id
                    : null,

                'amount' => $quote->amount !== null
                    ? (float) $quote->amount
                    : null,

                'status' => $quote->status,

                'is_selected' => $isSelected,

                'complete' => $completeness['complete'],

                'checks' => $completeness['checks'],

                'missing_fields' => $completeness['missing_fields'],
            ];
        }

        $totalQuotes = $quotes->count();

        $selectedQuotesCount = $quotes
            ->filter(function ($quote) {
                return (bool) $quote->is_selected
                    || $quote->status === 'SELECTED';
            })
            ->count();

        $selectedQuoteComplete = $selectedQuoteCompleteness !== null
            && $selectedQuoteCompleteness['complete'];

        $allQuotesComplete = $totalQuotes > 0
            && $incompleteQuotesCount === 0;

        return [
            'total_quotes' => $totalQuotes,

            'selected_quotes_count' => $selectedQuotesCount,

            'minimum_quotes_required' => $minimumQuotesRequired,

            'minimum_selected_quotes_required' =>
                $minimumSelectedQuotesRequired,

            'minimum_quotes_satisfied' =>
                $totalQuotes >= $minimumQuotesRequired,

            'minimum_selected_quotes_satisfied' =>
                $selectedQuotesCount >= $minimumSelectedQuotesRequired,

            'selection_is_unique' => $selectedQuotesCount === 1,

            'all_quotes_complete' => $allQuotesComplete,

            'incomplete_quotes_count' => $incompleteQuotesCount,

            'selected_quote_complete' => $selectedQuoteComplete,

            'selected_quote_completeness' =>
                $selectedQuoteCompleteness
                    ? $selectedQuoteCompleteness['checks']
                    : null,

            'quotes' => $quoteSummaries,
        ];
    }

    /**
     * Retourne une structure stable lorsqu'aucune demande d'achat
     * n'est associée au document.
     */
    private function emptySummary(int $documentId): array
    {
        return [
            'success' => true,

            'document_id' => $documentId,

            'purchase_request_id' => null,

            'purchase_request' => null,

            'items' => [
                'count' => 0,
                'requested_quantity_total' => 0,
                'approved_quantity_total' => 0,
                'quantity' => 0,
                'requested_amount' => 0,
                'approved_amount' => 0,
                'amount' => 0,
                'items_without_quantity' => 0,
                'items_without_amount' => 0,
            ],

            'selected_quote' => null,

            'request_order' => null,

            'quote_quality' => [
                'total_quotes' => 0,
                'selected_quotes_count' => 0,
                'minimum_quotes_required' => self::MINIMUM_QUOTES_REQUIRED,
                'minimum_selected_quotes_required' =>   self::MINIMUM_SELECTED_QUOTES_REQUIRED,
                'minimum_quotes_satisfied' => false,
                'minimum_selected_quotes_satisfied' => false,
                'selection_is_unique' => false,
                'all_quotes_complete' => false,
                'incomplete_quotes_count' => 0,
                'selected_quote_complete' => false,
                'selected_quote_completeness' => null,
                'quotes' => [],
            ],

            'commitments' => [],

            'totals' => [
                'selected_quote_amount' => null,
                'committed_amount' => 0,
                'approved_commitment_amount' => 0,
                'invoiced_amount' => 0,
                'paid_amount' => 0,
                'remaining_to_invoice' => 0,
                'remaining_to_pay' => 0,
                'receipt_allocated_amount' => 0,
                'receipt_justified_amount' => 0,
                'remaining_to_justify' => 0,
                'excess_justified_amount' => 0,

                'purchase_order_amount_ht' => null,
'purchase_order_vat_amount' => null,
'purchase_order_amount_ttc' => null,
            ],

            'counts' => [
                'commitments' => 0,
                'invoices' => 0,
                'receipts' => 0,
                'receipts_with_file' => 0,
            ],

            'quality' => [
                'financial_data_complete' => false,
                'commitments_without_approved_amount' => 0,
                'payment_allocation_available' => false,
                'payment_fully_justified' => false,
                'payment_justification_complete' => false,
                'payment_justification_missing_amount' => 0,
            ],
        ];
    }
}