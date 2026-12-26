<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class RequestOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'request_order_id',
        'purchase_request_item_id',
        'designation',
        'description',
        'specification',
        'unit',
        'quantity',
        'received_quantity',
          'total_ht',
        'unit_price',
        'actual_unit_price',
        'total_received_amount',
        'discount_amount',
        'tax_rate',
        'tax_amount',
        'total_amount',
        'position',
    ];

    protected $casts = [
        // 'quantity' => 'decimal:3',
        'quantity' => 'integer',
        'received_quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'actual_unit_price' => 'decimal:2',
         'total_ht' => 'decimal:2',
        'total_received_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_rate' => 'decimal:4',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'position' => 'integer',
    ];

    // protected $casts = [
    //     'quantity' => 'integer',
    //     'unit_price' => 'integer',
    //     'discount_amount' => 'decimal:2',
    //     'tax_rate' => 'decimal:4',
    //     'tax_amount' => 'decimal:2',
    //     'total_amount' => 'decimal:2',
    // ];

    /**
     * Bon de commande auquel appartient la ligne.
     */
    public function requestOrder(): BelongsTo
    {
        return $this->belongsTo(
            RequestOrder::class,
            'request_order_id'
        );
    }

    /**
     * Article correspondant dans la demande initiale.
     */
    public function purchaseRequestItem(): BelongsTo
    {
        return $this->belongsTo(
            PurchaseRequestItem::class,
            'purchase_request_item_id'
        );
    }

    /**
 * Réceptions auxquelles cette ligne du bon de commande est associée.
 */
public function receipts(): BelongsToMany
{
    return $this->belongsToMany(
        PurchaseReceipt::class,
        'purchase_receipt_request_order_items',
        'request_order_item_id',
        'purchase_receipt_id'
    )
        ->withPivot([
            // 'received_quantity',
            // 'received_unit_price',
            'allocated_amount',
        ])
        ->withTimestamps();
}
}