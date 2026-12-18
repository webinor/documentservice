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
        'supplier_quote_id',
        'purchase_request_id',
        'order_number',
        'supplier_id',
        'supplier_name',
        'supplier_reference',
        'order_date',
        'expected_delivery_date',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'shipping_amount',
        'total_amount',
        'status',
        'notes',
        'created_by',
        'updated_by',
        'payment_mode',
        'payment_agent_employee_id',

        'financial_commitment_id',

        'payment_term_id',
'payment_term_code_snapshot',
'payment_term_name_snapshot',
'payment_term_description_snapshot',
'payment_mode_snapshot',
'payment_due_days_snapshot',

////////
'excise_duty_rate_snapshot',
'vat_rate_snapshot',
'taxable_amount_snapshot',
'excise_duty_amount_snapshot',
'vat_amount_snapshot',
'total_amount_snapshot',
'tax_calculated_at',
    ];

    protected $casts = [
        'order_date' => 'date',
        'expected_delivery_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'shipping_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
         'has_custom_payment_terms_snapshot' => 'boolean',
    'payment_installments_snapshot' => 'array',

    /////

'excise_duty_rate_snapshot' => 'decimal:4',
'vat_rate_snapshot' => 'decimal:4',
'taxable_amount_snapshot' => 'decimal:2',
'excise_duty_amount_snapshot' => 'decimal:2',
'vat_amount_snapshot' => 'decimal:2',
'total_amount_snapshot' => 'decimal:2',
'tax_calculated_at' => 'datetime',

    ];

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