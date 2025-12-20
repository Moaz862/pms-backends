<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Property extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'reference',
        'type',
        'building_name',
        'address',
        'city',
        'city_id',
        'map_url',
        'state',
        'postal_code',
        'country',
        'plot_id',
        'basin_no',
        'total_area',
        'built_up_area',
        'description',
        'property_type_detail',
        'model',
        'year_built',
        'status',
        'purchase_price',
        'market_value',
        'amenities',
        'owner_id',
        'real_estate_id',
        'service_provider_id',
        'is_active',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'amenities' => 'array',
        'total_area' => 'decimal:2',
        'built_up_area' => 'decimal:2',
        'purchase_price' => 'decimal:2',
        'market_value' => 'decimal:2',
        'year_built' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Property type constants
     */
    const TYPES = [
        'residential',
        'commercial',
        'industrial',
        'land',
        'mixed_use',
    ];

    /**
     * Property status constants
     */
    const STATUSES = [
        'available',
        'fully_occupied',
        'partially_occupied',
        'under_maintenance',
        'under_construction',
        'for_sale',
    ];

    /**
     * Boot the model and set up event listeners.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($property) {
            if (empty($property->reference)) {
                $property->reference = 'PROP-' . strtoupper(Str::random(8));
            }
            
            // Auto-sync city and country from city_id (always sync if city_id is provided)
            if ($property->city_id) {
                $city = City::find($property->city_id);
                if ($city) {
                    $property->city = $city->name;
                    $property->country = $city->country;
                }
            }
        });

        static::updating(function ($property) {
            // Auto-sync city and country from city_id if city_id changed
            if ($property->isDirty('city_id') && $property->city_id) {
                $city = City::find($property->city_id);
                if ($city) {
                    $property->city = $city->name;
                    $property->country = $city->country;
                }
            }
            
            // Create owner payable account when owner_id is set or changed
            if ($property->isDirty('owner_id') && $property->owner_id) {
                $ownerAccountService = app(\App\Services\OwnerAccountService::class);
                $ownerAccount = $ownerAccountService->getOrCreateOwnerPayableAccount($property);
                
                if ($ownerAccount) {
                    // Update existing contracts for this property
                    $ownerAccountService->updateContractsWithOwnerAccount($property, $ownerAccount);
                }
            }
        });

        static::created(function ($property) {
            // Create owner payable account when property is created with an owner
            if ($property->owner_id) {
                $ownerAccountService = app(\App\Services\OwnerAccountService::class);
                $ownerAccountService->getOrCreateOwnerPayableAccount($property);
            }
            
            self::dispatchPropertySummaryJob($property->id);
        });

        static::updated(function ($property) {
            self::dispatchPropertySummaryJob($property->id);
        });

        static::deleted(function ($property) {
            self::dispatchPropertySummaryJob(null);
        });
    }

    protected static function dispatchPropertySummaryJob(?int $propertyId): void
    {
        \App\Jobs\RecalculatePropertySummaries::dispatch($propertyId);
        if ($propertyId !== null) {
            \App\Jobs\RecalculatePropertySummaries::dispatch(null);
        }
    }

    /**
     * Get the owner of the property.
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'owner_id');
    }

    /**
     * Get the city of the property.
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    /**
     * Get the real estate contact of the property.
     */
    public function realEstate(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'real_estate_id');
    }

    /**
     * Get the service provider contact of the property.
     */
    public function serviceProvider(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'service_provider_id');
    }

    /**
     * Get the units for the property.
     */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class, 'property_id');
    }

    /**
     * Get the images for the property.
     * Note: PropertyImages table/model would need to be created separately
     */
    // public function images(): HasMany
    // {
    //     return $this->hasMany(PropertyImage::class);
    // }

    /**
     * Scope for active properties only
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for filtering by type
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope for filtering by status
     */
    public function scopeWithStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for filtering by city
     * Supports both city_id (integer) and city name (string) for backward compatibility
     */
    public function scopeInCity($query, $city)
    {
        // If $city is numeric, treat it as city_id
        if (is_numeric($city)) {
            return $query->where('city_id', $city);
        }
        // Otherwise, treat it as city name (for backward compatibility)
        return $query->where('city', $city);
    }

    /**
     * Scope for filtering by city_ids
     */
    public function scopeInCityIds($query, array $cityIds)
    {
        return $query->whereIn('city_id', $cityIds);
    }

    /**
     * Scope to filter by user's accessible cities
     */
    public function scopeAccessibleByUser($query, $user)
    {
        if ($user->isSuperAdmin()) {
            // Super admin sees all properties
            return $query;
        }
        
        $accessibleCityIds = $user->getAccessibleCityIds();
        
        if (empty($accessibleCityIds)) {
            // User has no cities assigned, return empty result
            return $query->whereRaw('1 = 0');
        }
        
        return $query->whereIn('city_id', $accessibleCityIds);
    }

    /**
     * Scope for filtering by owner
     */
    public function scopeOwnedBy($query, $ownerId)
    {
        return $query->where('owner_id', $ownerId);
    }

    /**
     * Scope for filtering by price range
     */
    public function scopePriceRange($query, $minPrice = null, $maxPrice = null)
    {
        if ($minPrice !== null) {
            $query->where('market_value', '>=', $minPrice);
        }
        if ($maxPrice !== null) {
            $query->where('market_value', '<=', $maxPrice);
        }
        return $query;
    }

    /**
     * Scope for filtering by area range
     */
    public function scopeAreaRange($query, $minArea = null, $maxArea = null)
    {
        if ($minArea !== null) {
            $query->where('total_area', '>=', $minArea);
        }
        if ($maxArea !== null) {
            $query->where('total_area', '<=', $maxArea);
        }
        return $query;
    }

    /**
     * Scope for filtering by amenities
     */
    public function scopeHasAmenities($query, array $amenities)
    {
        foreach ($amenities as $amenity) {
            $query->whereJsonContains('amenities', $amenity);
        }
        return $query;
    }

    /**
     * Scope for searching properties
     */
    public function scopeSearch($query, $search)
    {
        return $query->where(function ($q) use ($search) {
            $q->where('name', 'like', "%{$search}%")
              ->orWhere('reference', 'like', "%{$search}%")
              ->orWhere('address', 'like', "%{$search}%")
              ->orWhere('city', 'like', "%{$search}%")
              ->orWhere('building_name', 'like', "%{$search}%")
              ->orWhere('description', 'like', "%{$search}%");
        });
    }

    /**
     * Get formatted address
     */
    public function getFormattedAddressAttribute(): string
    {
        $parts = array_filter([
            $this->address,
            $this->city,
            $this->state,
            $this->postal_code,
            $this->country,
        ]);

        return implode(', ', $parts);
    }

    /**
     * Check if property is available
     */
    public function getIsAvailableAttribute(): bool
    {
        return $this->status === 'available' && $this->is_active;
    }

    /**
     * Get property type label
     */
    public function getTypeLabel(): string
    {
        return match($this->type) {
            'residential' => 'Residential',
            'commercial' => 'Commercial',
            'industrial' => 'Industrial',
            'land' => 'Land',
            'mixed_use' => 'Mixed Use',
            default => ucfirst($this->type),
        };
    }

    /**
     * Get property status label
     */
    public function getStatusLabel(): string
    {
        return match($this->status) {
            'available' => 'Available',
            'fully_occupied' => 'Fully Occupied',
            'partially_occupied' => 'Partially Occupied',
            'under_maintenance' => 'Under Maintenance',
            'under_construction' => 'Under Construction',
            'for_sale' => 'For Sale',
            default => ucfirst(str_replace('_', ' ', $this->status)),
        };
    }

    /**
     * Get all contracts for this property
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'property_id');
    }

    /**
     * Get all cheques for contracts in this property
     */
    public function cheques(): HasMany
    {
        return $this->hasMany(Cheque::class, 'property_id');
    }

    /**
     * Get active contracts for this property
     */
    public function activeContracts(): HasMany
    {
        return $this->contracts()->active();
    }

    /**
     * Get expired contracts for this property
     */
    public function expiredContracts(): HasMany
    {
        return $this->contracts()->expired();
    }

    /**
     * Get total vacant units count
     */
    public function getVacantUnitsCountAttribute(): int
    {
        return $this->units()->whereDoesntHave('activeContracts')->count();
    }

    /**
     * Get total occupied units count
     */
    public function getOccupiedUnitsCountAttribute(): int
    {
        return $this->units()->whereHas('activeContracts')->count();
    }

    /**
     * Get total rental income from active contracts
     */
    public function getTotalRentalIncomeAttribute(): float
    {
        return $this->activeContracts()->sum('rent_amount');
    }

    /**
     * Get occupancy rate as percentage
     */
    public function getOccupancyRateAttribute(): float
    {
        $totalUnits = $this->units()->count();
        if ($totalUnits === 0) return 0;
        
        $occupiedUnits = $this->getOccupiedUnitsCountAttribute();
        return round(($occupiedUnits / $totalUnits) * 100, 2);
    }
}
