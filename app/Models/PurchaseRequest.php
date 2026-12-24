<?php

namespace App\Models;

use App\Contracts\PayableDocumentInterface;
use App\Models\Misc\Document;
use Exception;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PurchaseRequest extends Model implements PayableDocumentInterface
{
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
        'destination_service_id',
        'priority',
        'requested_by',
        'document_id',
        'client_id',
        'category',
        'type',
        'case_number'
    ]; 

     public function financialTransactions()
    {
        return $this->morphMany(FinancialTransaction::class, "transactable");
    }


    public function getSettlementActor(): array{

    $purchaseOrder = $this->request_order;
    $actor = $purchaseOrder->payment_agent;

    //throw new Exception(json_encode($purchaseOrder->payment_agent_employee_id), 1);

     return [

            "actor_type" => "EMPLOYEE",
            "actor_id" => $purchaseOrder->payment_agent_employee_id

        ];

    }
/**
 * Récupère le montant de l'échéance de paiement initial.
 *
 * @param string $transaction_type_code
 * @return float
 */
public function getSettlementAmount(
    string $transaction_type_code,
      $isDynamicAmount = false
): float {

// return 200000;

//   throw new Exception($transaction_type_code);

 $purchaseOrder = $this->request_order;

    if (!$purchaseOrder) {

      $selectedSupplierQuote = $this->selectedSupplierQuote;

    return $selectedSupplierQuote->amount ?? 0;


    // throw new Exception(json_encode($this->purchase_request_items()->get()), 1);
    

        // return (float) $this->purchase_request_items()
        //     ->selectRaw('COALESCE(SUM(approved_quantity * approved_amount), 0) as total')
        //     ->value('total');

    return 0;
    
        throw new Exception(
            "Aucun bon de commande associé à cette demande d'achat."
        );
    }

        $schedule = $purchaseOrder->paymentSchedules()
        ->whereHas('paymentTrigger', function ($query) {
            $query->where('is_initial_payment', true);
        })
        // ->wherePaidAmount(0)
        ->orderBy('sequence')
        ->first();



    if ($transaction_type_code === 'PURCHASE_ADVANCE' || $transaction_type_code == "UNKNOWN" ) {
       


//   throw new Exception($schedule);

    

    if (!$schedule) {//aucun paiement initial

    
    return 0;

    $selectedSupplierQuote = $this->selectedSupplierQuote;

    return $selectedSupplierQuote->amount;

    

        throw new Exception(
            "Aucune échéance de paiement initial trouvée pour ce bon de commande."
        );
    }


    $paymentDirectSupplier = $purchaseOrder->payment_mode == "DIRECT_SUPPLIER";
    $paymentByAgent = $purchaseOrder->payment_mode == "ASSIGNED_AGENT";

      $hasFinancialTransaction = $this->financialTransactions()
        ->where('transaction_type_code', 'PURCHASE_ADVANCE')
        ->exists();



    if ($paymentDirectSupplier) {

    return $schedule->amount;
        
    }

    if ($paymentByAgent) {

      return $schedule->amount;
    }


  

    // return abs( $schedule->amount - $schedule->paid_amount ) ;
    return abs( $schedule->paid_amount ) ;
    // return (float) $schedule->amount;

    }


    else if($transaction_type_code === 'PURCHASE_SETTLEMENT'){


    if ($schedule) {

         return abs( $schedule->amount - $schedule->paid_amount ) ;
        
    }


    return 0;

    }

    else {

    return $purchaseOrder->total_amount;

    }

   

}

    public function getSettlementReason(string $transaction_type_code): string {
        return $this->description;
    }

     public function getSettlementDirection(
        string $transaction_type_code = ""
    ): string {



         switch ($transaction_type_code) {

  

        case 'PURCHASE_ADVANCE':

            return "OUT";

                    
            break;
    }



        $balance = $this->getSettlementAmount($transaction_type_code);

       
        

        if ($balance > 0) {
            return "OUT";
        }

        if ($balance < 0) {
            return "IN";
        }

        return "NONE";
    }

    public function getSettlementDetails(): array {
        return [];
    }

    public function createSettlementRecord(
    string $transactionTypeCode,
    string $transactionCode
): void {

    $direction = $this->getSettlementDirection(
        $transactionTypeCode
    );

    $amount = $this->getSettlementAmount(
        $transactionTypeCode
    );

    switch ($transactionTypeCode) {

      case 'PURCHASE_ADVANCE':

    $transaction = $this->financialTransactions()->firstOrCreate(
        [
            'transaction_code' => $transactionCode,
        ],
        [
            'transaction_type_code' => $transactionTypeCode,
            'type' => 'ADVANCE',
            'adjustment_type' => 'NONE',
            'amount' => abs($amount),
            'direction' => 'OUT',
            'status' => 'PENDING',
            'created_by' => request()->get('user')['id'],
        ]
    );

    // throw new Exception(json_encode($transaction->wasRecentlyCreated), 1);
    

    if ($transaction->wasRecentlyCreated) {

        $requestOrder = $this->request_order()->first();

        if ($requestOrder) {
            $initialPaymentSchedule = $requestOrder
                ->paymentSchedules()
                ->whereHas('paymentTrigger', function ($query) {
                    $query->where('is_initial_payment', true);
                })
                ->first();

            if ($initialPaymentSchedule) {
                $initialPaymentSchedule->update([
                    'paid_amount'=>
                    abs($amount)
                ]);

                $initialPaymentSchedule->refresh();

                $initialPaymentSchedule->update([
                    'status' => $initialPaymentSchedule->paid_amount
                        >= $initialPaymentSchedule->amount
                        ? 'PAID'
                        : 'PARTIALLY_PAID',
                ]);
            }
        }
    }

   

            break;

        case 'PURCHASE_SETTLEMENT':

            $this->financialTransactions()->firstOrCreate(
                [
                    'transaction_code' => $transactionCode,
                ],
                [
                    'transaction_type_code' => $transactionTypeCode,
                    'type' => 'SETTLEMENT',
                    'adjustment_type' => $direction === 'OUT'
                        ? 'SUPPLEMENT'
                        : ($direction === 'IN' ? 'REFUND' : 'NONE'),
                    'amount' => abs($amount),
                    'direction' => $direction,
                    'status' => 'PENDING',
                    'created_by' => request()->get('user')['id'],
                ]
            );

          

            break;
    }
}

    /**
     * Get the document that owns the PurchaseRequest
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class,);
    }

    /**
     * Get all of the purchase_request_items for the PurchaseRequest
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function purchase_request_items(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class,);
    }

    /**
     * Get the request_order associated with the PurchaseRequest 
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function request_order(): HasOne
    {
        return $this->hasOne(RequestOrder::class);
    }

    /**
 * Devis fournisseurs associés à la demande d'achat.
 */
public function supplierQuotes(): HasMany
{
    return $this->hasMany(
        PurchaseSupplierQuote::class,
        'purchase_request_id'
    );
}

/**
 * Devis fournisseur retenu pour cette demande d'achat.
 */
public function selectedSupplierQuote(): HasOne
{
    return $this->hasOne(
        PurchaseSupplierQuote::class,
        'purchase_request_id'
    )->where('is_selected', true);
}

/**
 * Bons de commande issus de cette demande.
 */
public function requestOrders(): HasMany
{
    return $this->hasMany(
        RequestOrder::class,
        'purchase_request_id'
    );
}

public function financialCommitments(): HasMany
{
    return $this->hasMany(
        FinancialCommitment::class,
        'purchase_request_id'
    );
}
}
