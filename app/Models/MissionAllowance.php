<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MissionAllowance extends Model
{
    use HasFactory;

    protected $fillable = [
        'mission_id',
        'allowance_type_id',
        'quantity',
        'unit_amount',
        'total',
        'calculation_stage',
        'status',
        'policy_id',
        'policy_snapshot',
        'metadata',
        'approved_by',
        'approved_at',
        'paid_at',
        'currency',
        'exchange_rate',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_amount' => 'integer',
        'total' => 'integer',
        'exchange_rate' => 'decimal:4',
        'policy_snapshot' => 'array',
        'metadata' => 'array',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function allowanceType()
    {
        return $this->belongsTo(AllowanceType::class, 'allowance_type_id');
    }

    public function policy()
{
    return $this->belongsTo(MissionPolicy::class, 'policy_id');
}

    public function mission()
    {
        return $this->belongsTo(Mission::class);
    }
}