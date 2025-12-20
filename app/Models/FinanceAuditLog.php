<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FinanceAuditLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'transaction_type',
        'transaction_id',
        'action',
        'user_id',
        'user_name',
        'user_role',
        'details',
        'amount',
        'ip_address',
    ];

    protected $casts = [
        'details' => 'array',
        'amount' => 'decimal:2',
    ];
}
