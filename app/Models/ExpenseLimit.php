<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseLimit extends Model
{
    use HasFactory;

    protected $fillable = [
        'expense_category_id',
        'employee_category_id',
        'scope',
        'amount',
        'valid_from',
        'valid_to',
        'is_active',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'valid_from' => 'datetime',
        'valid_to' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function expense_category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class);
    }

 
}