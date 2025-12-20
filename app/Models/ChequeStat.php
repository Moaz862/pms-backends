<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChequeStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'property_id',
        'upcoming_cheques_count',
        'upcoming_cheques_amount',
        'next_cheque_date',
        'next_cheque_amount',
    ];

    protected $casts = [
        'upcoming_cheques_amount' => 'decimal:2',
        'next_cheque_amount' => 'decimal:2',
        'next_cheque_date' => 'date',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }
}
