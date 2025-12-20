<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractAuditLog extends Model
{
    use HasFactory;

    protected $table = 'contract_audit_logs';

    protected $fillable = [
        'contract_id',
        'log_date',
        'log_time',
        'user_role',
        'user_name',
        'action',
        'details',
        'references',
        'accounting_impact',
        'category',
        'is_system_generated',
    ];

    protected $casts = [
        'log_date' => 'date',
        'references' => 'array',
        'is_system_generated' => 'boolean',
    ];

    /**
     * Get the contract that owns the audit log.
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
