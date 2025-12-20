<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UnitStatusTransition extends Model
{
    use HasFactory;

    protected $fillable = [
        'unit_id',
        'from_status',
        'to_status',
        'reason',
        'contract_id',
        'changed_by',
        'notes',
    ];

    protected $casts = [
        'unit_id' => 'string',
    ];

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}