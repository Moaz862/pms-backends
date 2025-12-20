<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContactType extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_vendor_type',
        'is_active',
        'display_order',
    ];

    protected $casts = [
        'is_vendor_type' => 'boolean',
        'is_active' => 'boolean',
        'display_order' => 'integer',
    ];

    /**
     * Get all contacts of this type
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /**
     * Check if this is a vendor type
     */
    public function isVendorType(): bool
    {
        return $this->is_vendor_type === true;
    }

    /**
     * Scope to get only active contact types
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to get only vendor types
     */
    public function scopeVendorTypes($query)
    {
        return $query->where('is_vendor_type', true);
    }

    /**
     * Scope to order by display order
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('display_order')->orderBy('name');
    }
}

