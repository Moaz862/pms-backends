<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Unit;
use App\Jobs\RecalculateContractSummaries;

class Contract extends Model
{
    use HasFactory;

    protected $fillable = [
        'contract_id',
        'reference',
        'property_type',
        'address',
        'property_id',
        'property_name',
        'property_owner',
        'owner_payable_account_id',
        'unit_id',
        'unit_number',
        'tenant_id',
        'tenant_name',
        'tenant_contact',
        'tenant_email',
        'tenant_id_number',
        'start_date',
        'end_date',
        'rent_amount',
        'security_deposit',
        'parking_fees',
        'ejari_registration_fees',
        'administration_fees',
        'attestation_fees',
        'booking_fees',
        'guarantee_cheque',
        'commission_fees',
        'seweragefees',
        'agent_commission',
        'vat_percent',
        'payment_frequency',
        'number_of_installments',
        'fees_installments',
        'include_utilities',
        'include_internet',
        'include_cleaning',
        'include_parking',
        'installment_schedule',
        'manual_installments',
        'cheque_details',
        'notes',
        'contract_type',
        'unit_mode',
        'renewal_type',
        'original_contract_id',
        'status',
        'terminated_at',
        'termination_reason',
        'terminated_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'rent_amount' => 'decimal:2',
        'security_deposit' => 'decimal:2',
        'parking_fees' => 'decimal:2',
        'ejari_registration_fees' => 'decimal:2',
        'administration_fees' => 'decimal:2',
        'attestation_fees' => 'decimal:2',
        'booking_fees' => 'decimal:2',
        'guarantee_cheque' => 'decimal:2',
        'commission_fees' => 'decimal:2',
        'seweragefees' => 'decimal:2',
        'agent_commission' => 'decimal:2',
        'vat_percent' => 'decimal:2',
        'include_utilities' => 'boolean',
        'include_internet' => 'boolean',
        'include_cleaning' => 'boolean',
        'include_parking' => 'boolean',
        'installment_schedule' => 'array',
        'manual_installments' => 'array',
        'cheque_details' => 'array',
        'terminated_at' => 'datetime',
    ];

    /**
     * Boot method to set up event listeners
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($contract) {
            if (empty($contract->contract_id)) {
                $contract->contract_id = self::generateContractId();
            }
        });

        static::created(function ($contract) {
            // Change unit status to occupied when contract is created
            if ($contract->unit_id) {
                $unit = Unit::find($contract->unit_id);
                if ($unit && $unit->isAvailableForContract()) {
                    try {
                        $unit->changeStatus(
                            'occupied',
                            'contract_created',
                            $contract->id,
                            auth()->id(),
                            "Unit status changed to occupied due to contract creation: {$contract->contract_id}"
                        );
                    } catch (\Exception $e) {
                        \Log::error('Failed to change unit status after contract creation: ' . $e->getMessage());
                        // Don't fail the contract creation if unit status change fails
                    }
                }
            }

            self::dispatchContractSummaryJob($contract->property_id);
        });

        static::updated(function ($contract) {
            self::dispatchContractSummaryJob($contract->property_id);
        });

        static::deleted(function ($contract) {
            // Change unit status back to vacant when contract is deleted
            if ($contract->unit_id) {
                $unit = Unit::find($contract->unit_id);
                if ($unit) {
                    try {
                        $unit->changeStatus(
                            'vacant',
                            'contract_terminated',
                            $contract->id,
                            auth()->id(),
                            "Unit status changed to vacant due to contract termination: {$contract->contract_id}"
                        );
                    } catch (\Exception $e) {
                        \Log::error('Failed to change unit status after contract deletion: ' . $e->getMessage());
                        // Don't fail the contract deletion if unit status change fails
                    }
                }
            }

            self::dispatchContractSummaryJob($contract->property_id);
        });
    }

    protected static function dispatchContractSummaryJob(?int $propertyId): void
    {
        RecalculateContractSummaries::dispatch($propertyId);
        if ($propertyId !== null) {
            RecalculateContractSummaries::dispatch(null);
        }
    }

    /**
     * Get the property that owns the contract
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id');
    }

    /**
     * Get the owner payable account for this contract
     */
    public function ownerPayableAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'owner_payable_account_id');
    }

    /**
     * Get the unit associated with the contract
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /**
     * Get the tenant for this contract
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'tenant_id');
    }

    /**
     * Get all cheques for this contract
     */
    public function cheques(): HasMany
    {
        return $this->hasMany(Cheque::class, 'contract_id');
    }

    /**
     * Get the units attached to this contract (primary + secondary)
     */
    public function contractUnits(): HasMany
    {
        return $this->hasMany(ContractUnit::class, 'contract_id');
    }

    /**
     * Get the receipts for this contract
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(ContractReceipt::class);
    }

    /**
     * Get the financial vouchers for this contract
     */
    public function financialVouchers(): HasMany
    {
        return $this->hasMany(FinancialVoucher::class, 'contract_id');
    }

    /**
     * Get formatted contract period
     */
    public function getContractPeriodAttribute()
    {
        return $this->start_date->format('d/m/Y') . ' - ' . $this->end_date->format('d/m/Y');
    }

    /**
     * Get days remaining until contract expires
     */
    public function getDaysRemainingAttribute()
    {
        if ($this->end_date && $this->end_date > now()) {
            return now()->diffInDays($this->end_date);
        }
        return 0;
    }

    /**
     * Check if contract is active
     */
    public function isActive()
    {
        return is_null($this->terminated_at) && 
               $this->start_date <= now() && 
               $this->end_date >= now();
    }

    /**
     * Check if contract is expired
     */
    public function isExpired()
    {
        return is_null($this->terminated_at) && $this->end_date < now();
    }

    /**
     * Check if contract is terminated
     */
    public function isTerminated()
    {
        return !is_null($this->terminated_at);
    }

    /**
     * Get contract status
     */
    public function getStatusAttribute()
    {
        if ($this->isTerminated()) {
            return 'terminated';
        } elseif ($this->isExpired()) {
            return 'expired';
        } elseif ($this->isActive()) {
            return 'active';
        } else {
            return 'pending';
        }
    }

    /**
     * Terminate the contract
     */
    public function terminate(string $reason = null, int $terminatedBy = null): bool
    {
        if ($this->isTerminated()) {
            return false; // Already terminated
        }

        $this->update([
            'terminated_at' => now(),
            'termination_reason' => $reason,
            'terminated_by' => $terminatedBy ?? auth()->id(),
        ]);

        // Update unit status to vacant
        if ($this->unit_id) {
            $unit = Unit::find($this->unit_id);
            if ($unit) {
                try {
                    $unit->changeStatus(
                        'vacant',
                        'contract_terminated',
                        $this->id,
                        $terminatedBy ?? auth()->id(),
                        "Unit status changed to vacant due to contract termination: {$this->contract_id}"
                    );
                } catch (\Exception $e) {
                    \Log::error('Failed to change unit status after contract termination: ' . $e->getMessage());
                    // Don't fail the contract termination if unit status change fails
                }
            }
        }

        return true;
    }

    /**
     * Scope a query to only include active contracts
     */
    public function scopeActive($query)
    {
        return $query->whereNull('terminated_at')
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now());
    }

    /**
     * Scope a query to only include expired contracts
     */
    public function scopeExpired($query)
    {
        return $query->whereNull('terminated_at')
            ->where('end_date', '<', now());
    }

    /**
     * Scope a query to only include contracts by status
     */
    public function scopeByStatus($query, $status)
    {
        if ($status === 'active') {
            return $query->active();
        } elseif ($status === 'expired') {
            return $query->expired();
        } elseif ($status === 'terminated') {
            return $query->whereNotNull('terminated_at');
        }
        return $query;
    }

    /**
     * Generate a unique contract ID
     */
    public static function generateContractId(): string
    {
        $date = now()->format('ymd');
        $lastContract = self::where('contract_id', 'like', $date . '-%')
            ->orderBy('contract_id', 'desc')
            ->first();

        if ($lastContract) {
            $lastNumber = (int) substr($lastContract->contract_id, -1);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $date . '-' . $newNumber;
    }
}