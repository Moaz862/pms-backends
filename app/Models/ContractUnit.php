<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ContractUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'contract_id',
        'unit_id',
        'unit_number',
        'is_primary',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }
}

