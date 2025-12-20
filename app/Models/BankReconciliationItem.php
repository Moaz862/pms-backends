<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class BankReconciliationItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'reconciliation_id',
        'item_type',
        'reference_type',
        'reference_id',
        'description',
        'transaction_date',
        'amount',
        'reconciliation_status',
        'reconciled_date',
        'reconciliation_notes',
        'reconciled_by',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'amount' => 'decimal:2',
        'reconciled_date' => 'date',
    ];

    // Relationships
    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class, 'reconciliation_id');
    }

    public function reconciledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->where('reconciliation_status', 'PENDING');
    }

    public function scopeReconciled($query)
    {
        return $query->where('reconciliation_status', 'RECONCILED');
    }

    // Helper methods
    public function isReconciled(): bool
    {
        return $this->reconciliation_status === 'RECONCILED';
    }

    public function markAsReconciled($userId, $date = null, $notes = null): void
    {
        $this->update([
            'reconciliation_status' => 'RECONCILED',
            'reconciled_date' => $date ?? now(),
            'reconciliation_notes' => $notes,
            'reconciled_by' => $userId,
        ]);
    }
}
