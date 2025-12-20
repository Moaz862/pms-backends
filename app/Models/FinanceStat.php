<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'property_id',
        'monthly_income',
        'monthly_expenses',
        'yearly_income',
        'yearly_expenses',
        'generated_at',
    ];

    protected $casts = [
        'monthly_income' => 'decimal:2',
        'monthly_expenses' => 'decimal:2',
        'yearly_income' => 'decimal:2',
        'yearly_expenses' => 'decimal:2',
        'generated_at' => 'datetime',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
