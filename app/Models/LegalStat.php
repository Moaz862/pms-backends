<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LegalStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'property_id',
        'active_legal_cases_count',
        'pending_legal_cases_count',
        'resolved_legal_cases_count',
        'active_legal_cases_cost',
        'pending_legal_cases_cost',
        'resolved_legal_cases_cost',
        'next_legal_hearing_date',
        'next_legal_case_cost',
    ];

    protected $casts = [
        'active_legal_cases_cost' => 'decimal:2',
        'pending_legal_cases_cost' => 'decimal:2',
        'resolved_legal_cases_cost' => 'decimal:2',
        'next_legal_case_cost' => 'decimal:2',
        'next_legal_hearing_date' => 'date',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }
}
