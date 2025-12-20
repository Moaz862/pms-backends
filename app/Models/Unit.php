<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Unit extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * The table associated with the model.
     */
    protected $table = 'units';

    /**
     * The primary key for the model.
     */
    protected $primaryKey = 'id';

    /**
     * Indicates if the model's ID is auto-incrementing.
     */
    public $incrementing = false;

    /**
     * The data type of the auto-incrementing ID.
     */
    protected $keyType = 'string';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'property_id',
        'unit_number',
        'type',
        'status',
        'area',
        'bedrooms',
        'bathrooms',
        'floor',
        'is_furnished',
        'description',
        'amenities',
        'rent_amount',
        'sale_price',
        'service_charge',
        'primary_image_url',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'amenities' => 'array',
        'area' => 'decimal:2',
        'rent_amount' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'service_charge' => 'decimal:2',
        'is_furnished' => 'boolean',
        'is_active' => 'boolean',
        'bedrooms' => 'integer',
        'bathrooms' => 'integer',
        'floor' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'created_by',
        'updated_by',
        'deleted_at',
    ];

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();
        
        // Auto-generate reference when creating
        static::creating(function ($unit) {
            if (empty($unit->created_by)) {
                $unit->created_by = auth()->id() ?? 'system';
            }
        });

        static::updating(function ($unit) {
            $unit->updated_by = auth()->id() ?? 'system';
        });

        static::created(function ($unit) {
            self::dispatchPropertySummaryJob($unit->property_id);
        });

        static::updated(function ($unit) {
            if ($unit->isDirty('status') || $unit->isDirty('property_id')) {
                self::dispatchPropertySummaryJob($unit->property_id);
                if ($unit->isDirty('property_id') && $unit->getOriginal('property_id')) {
                    self::dispatchPropertySummaryJob($unit->getOriginal('property_id'));
                }
            }
        });

        static::deleted(function ($unit) {
            self::dispatchPropertySummaryJob($unit->property_id);
        });
    }

    protected static function dispatchPropertySummaryJob(?int $propertyId): void
    {
        \App\Jobs\RecalculatePropertySummaries::dispatch($propertyId);
        if ($propertyId !== null) {
            \App\Jobs\RecalculatePropertySummaries::dispatch(null);
        }
    }

    // Relationships

    /**
     * Get the property that owns the unit.
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id');
    }

    // Scopes

    /**
     * Scope a query to only include active units.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope a query to only include vacant units.
     */
    public function scopeVacant($query)
    {
        return $query->where('status', 'vacant');
    }

    /**
     * Scope a query to only include occupied units.
     */
    public function scopeOccupied($query)
    {
        return $query->where('status', 'occupied');
    }

    /**
     * Scope a query to filter by unit type.
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope a query to filter by status.
     */
    public function scopeWithStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope a query to filter by property.
     */
    public function scopeForProperty($query, $propertyId)
    {
        return $query->where('property_id', $propertyId);
    }

    // Accessors & Mutators

    /**
     * Get the unit's full name (property name + unit number).
     */
    public function getFullNameAttribute(): string
    {
        return $this->property->name . ' - Unit ' . $this->unit_number;
    }

    /**
     * Get the unit's display status.
     */
    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'vacant' => 'Vacant',
            'occupied' => 'Occupied', 
            'reserved' => 'Reserved',
            'under_maintenance' => 'Under Maintenance',
            'sold' => 'Sold',
            'for_rent' => 'For Rent',
            'for_sale' => 'For Sale',
            default => 'Unknown'
        };
    }

    /**
     * Get the unit's type label.
     */
    public function getTypeLabelAttribute(): string
    {
        return match($this->type) {
            'flat' => 'Flat/Apartment',
            'villa' => 'Villa',
            'shop' => 'Shop',
            'retail' => 'Retail Space',
            'office' => 'Office',
            'land' => 'Land Plot',
            'warehouse' => 'Warehouse',
            'studio' => 'Studio',
            default => 'Unknown'
        };
    }

    // Constants

    const TYPES = [
        'flat' => 'Flat/Apartment',
        'villa' => 'Villa',
        'shop' => 'Shop', 
        'retail' => 'Retail Space',
        'office' => 'Office',
        'land' => 'Land Plot',
        'warehouse' => 'Warehouse',
        'studio' => 'Studio',
    ];

    const STATUSES = [
        'vacant' => 'Vacant',
        'occupied' => 'Occupied',
        'reserved' => 'Reserved', 
        'under_maintenance' => 'Under Maintenance',
        'sold' => 'Sold',
        'for_rent' => 'For Rent',
        'for_sale' => 'For Sale',
    ];

    /**
     * Get all contracts for this unit
     */
    public function contracts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Contract::class, 'unit_id');
    }

    /**
     * Get all cheques for contracts in this unit
     */
    public function cheques(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Cheque::class, 'unit_id');
    }

    /**
     * Get active contracts for this unit
     */
    public function activeContracts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->contracts()->active();
    }

    /**
     * Get the current tenant (from active contract)
     */
    public function currentTenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        $activeContract = $this->activeContracts()->first();
        return $activeContract ? $activeContract->tenant() : null;
    }

    /**
     * Check if unit is currently occupied
     */
    public function getIsOccupiedAttribute(): bool
    {
        return $this->activeContracts()->exists();
    }

    /**
     * Get current rental income
     */
    public function getCurrentRentalIncomeAttribute(): float
    {
        $activeContract = $this->activeContracts()->first();
        return $activeContract ? $activeContract->rent_amount : 0;
    }

    /**
     * Get pending cheques for this unit
     */
    public function pendingCheques(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->cheques()->pending();
    }

    /**
     * Get overdue cheques for this unit
     */
    public function overdueCheques(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->cheques()->overdue();
    }

    /**
     * Scope for units with active contracts
     */
    public function scopeWithActiveContracts($query)
    {
        return $query->whereHas('activeContracts');
    }

    /**
     * Scope for units without active contracts (vacant)
     */
    public function scopeWithoutActiveContracts($query)
    {
        return $query->whereDoesntHave('activeContracts');
    }

    /**
     * Get status transitions for this unit
     */
    public function statusTransitions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(UnitStatusTransition::class);
    }

    /**
     * Change unit status with transition tracking
     */
    public function changeStatus(string $newStatus, string $reason = 'manual_change', ?int $contractId = null, ?int $changedBy = null, ?string $notes = null): bool
    {
        $oldStatus = $this->status;
        
        if ($oldStatus === $newStatus) {
            return true; // No change needed
        }

        // Validate status transition
        if (!$this->isValidStatusTransition($oldStatus, $newStatus)) {
            throw new \InvalidArgumentException("Invalid status transition from {$oldStatus} to {$newStatus}");
        }

        // Update unit status
        $this->status = $newStatus;
        $this->save();

        // Record the transition
        $this->statusTransitions()->create([
            'from_status' => $oldStatus,
            'to_status' => $newStatus,
            'reason' => $reason,
            'contract_id' => $contractId,
            'changed_by' => $changedBy ?? auth()->id(),
            'notes' => $notes,
        ]);

        return true;
    }

    /**
     * Validate if status transition is allowed
     */
    public function isValidStatusTransition(string $fromStatus, string $toStatus): bool
    {
        $allowedTransitions = [
            'vacant' => ['reserved', 'occupied', 'maintenance'],
            'reserved' => ['vacant', 'occupied', 'maintenance'],
            'occupied' => ['vacant', 'maintenance'],
            'maintenance' => ['vacant', 'occupied', 'reserved'],
        ];

        return isset($allowedTransitions[$fromStatus]) && 
               in_array($toStatus, $allowedTransitions[$fromStatus]);
    }

    /**
     * Check if unit is available for contract creation
     */
    public function isAvailableForContract(): bool
    {
        return in_array($this->status, ['vacant', 'reserved']);
    }

    /**
     * Scope for units available for contract creation
     */
    public function scopeAvailableForContract($query)
    {
        return $query->whereIn('status', ['vacant', 'reserved']);
    }
}
