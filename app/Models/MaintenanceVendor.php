<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MaintenanceVendor extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'vendor_name', // Keep old column for compatibility
        'category',
        'contact_person',
        'phone',
        'email',
        'address',
        'rating',
        'total_orders',
        'total_value',
        'status',
        'contract_start_date',
        'contract_expiry_date',
        'payment_terms',
        'last_order_date',
        'notes',
        'license_number',
        'trade_license',
        'insurance_policy',
        'insurance_expiry',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'rating' => 'decimal:2',
        'total_value' => 'decimal:2',
        'contract_start_date' => 'date',
        'contract_expiry_date' => 'date',
        'last_order_date' => 'date',
        'insurance_expiry' => 'date',
    ];

    /**
     * Get the maintenance requests assigned to this vendor
     */
    public function maintenanceRequests()
    {
        return $this->hasMany(MaintenanceRequest::class, 'assigned_vendor_id');
    }

    /**
     * Get the user who created this vendor
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this vendor
     */
    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Scope: Active vendors only
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'Active');
    }

    /**
     * Scope: Filter by category
     */
    public function scopeByCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope: High rated vendors (4.0 and above)
     */
    public function scopeHighRated($query)
    {
        return $query->where('rating', '>=', 4.0);
    }

    /**
     * Scope: Expiring contracts (within 90 days)
     */
    public function scopeExpiringContracts($query)
    {
        return $query->where('contract_expiry_date', '<=', now()->addDays(90))
                    ->where('contract_expiry_date', '>', now());
    }

    /**
     * Scope: Expired contracts
     */
    public function scopeExpiredContracts($query)
    {
        return $query->where('contract_expiry_date', '<', now());
    }

    /**
     * Get contract status
     */
    public function getContractStatusAttribute()
    {
        if (!$this->contract_expiry_date) {
            return 'No Contract';
        }

        $daysUntilExpiry = now()->diffInDays($this->contract_expiry_date, false);
        
        if ($daysUntilExpiry < 0) {
            return 'Expired';
        } elseif ($daysUntilExpiry <= 90) {
            return 'Expiring Soon';
        } else {
            return 'Active';
        }
    }

    /**
     * Get formatted currency value
     */
    public function getFormattedTotalValueAttribute()
    {
        return 'AED ' . number_format($this->total_value, 2);
    }
}
