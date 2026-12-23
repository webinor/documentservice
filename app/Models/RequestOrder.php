<?php

namespace App\Models;

use App\Models\Misc\Document;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RequestOrder extends Model
{
    use HasFactory;

 protected $fillable = [
    'purchase_request_id',
    'supplier_quote_id',
    'order_number',
    'supplier_id',

    'supplier_tax_regime_snapshot',
    'supplier_vat_number_snapshot',

    'supplier_name',
    'supplier_reference',

    'order_date',
    'delivery_date',

    'subtotal',
    'discount_amount',
    'shipping_amount',
    'tax_amount',
    'total_amount',

    'excise_duty_rate_snapshot',
    'vat_rate_snapshot',

    'taxable_amount_snapshot',
    'excise_duty_amount_snapshot',
    'vat_amount_snapshot',
    'total_amount_snapshot',
    'tax_calculated_at',

    'status',
    'notes',
    'created_by',
    'updated_by',

    'payment_mode',
    'payment_agent_employee_id',
    'financial_commitment_id',

    'payment_term_id',
    'payment_term_snapshot',
];

protected $casts = [

 'order_date' => 'date',
    'delivery_date' => 'date',
    'created_at' => 'datetime',
    'updated_at' => 'datetime',
    
    'subtotal' => 'decimal:2',
    'discount_amount' => 'decimal:2',
    'shipping_amount' => 'decimal:2',
    'tax_amount' => 'decimal:2',
    'total_amount' => 'decimal:2',

    'excise_duty_rate_snapshot' => 'decimal:4',
    'vat_rate_snapshot' => 'decimal:4',

    'taxable_amount_snapshot' => 'decimal:2',
    'excise_duty_amount_snapshot' => 'decimal:2',
    'vat_amount_snapshot' => 'decimal:2',
    'total_amount_snapshot' => 'decimal:2',

    'tax_calculated_at' => 'datetime',
];


protected static function booted()
{
    static::updating(function ($requestOrder) {
        if ($requestOrder->isDirty('order_number')) {
            throw new \RuntimeException(
                'Le numéro du bon de commande ne peut pas être modifié.'
            );
        }
    });
}

   

    /**
     * Demande d'achat d'origine.
     */
    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(
            PurchaseRequest::class,
            'purchase_request_id'
        );
    }

    /**
     * Document GED associé au bon de commande.
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(
            Document::class,
            'document_id'
        );
    }

    /**
     * Lignes du bon de commande.
     */
    public function items(): HasMany
    {
        return $this->hasMany(
            RequestOrderItem::class,
            'request_order_id'
        )->orderBy('position');
    }

    /**
 * Condition de paiement du catalogue.
 */
public function paymentTerm(): BelongsTo
{
    return $this->belongsTo(
        PaymentTerm::class,
        'payment_term_id'
    );
}

/**
 * Échéancier enregistré pour ce bon de commande.
 */
public function paymentSchedules(): HasMany
{
    return $this->hasMany(
        RequestOrderPaymentSchedule::class,
        'request_order_id'
    )->orderBy('sequence');
}

/**
 * Échéancier correspondant au paiement initial (avance).
 *
 * Le trigger associé doit avoir is_initial_payment = true.
 */
public function initialPaymentSchedule(): HasOne
{
    return $this->hasOne(
        RequestOrderPaymentSchedule::class,
        'request_order_id'
    )->whereHas('paymentTrigger', function ($query) {
        $query->where('is_initial_payment', true);
    });
}


/**
 * Réceptions physiques du bon de commande.
 */
public function receipts(): HasMany
{
    return $this->hasMany(
        PurchaseReceipt::class,
        'request_order_id'
    );
}

public function supplierQuote()
{
    return $this->belongsTo(
        PurchaseSupplierQuote::class,
        'supplier_quote_id'
    );
}


  public function financialCommitment(): BelongsTo
    {
        return $this->belongsTo(
            FinancialCommitment::class,
            'financial_commitment_id'
        );
    }

   


}