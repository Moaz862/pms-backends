<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountRole extends Model
{
    use HasFactory;

    protected $fillable = [
        'role_code',
        'role_name',
        'role_category',
        'normal_balance',
        'description',
        'is_system_role',
        'is_active',
        'display_order'
    ];

    protected $casts = [
        'is_system_role' => 'boolean',
        'is_active' => 'boolean',
        'display_order' => 'integer'
    ];

    // Relationships
    public function mappings(): HasMany
    {
        return $this->hasMany(AccountRoleMapping::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByCategory($query, $category)
    {
        return $query->where('role_category', $category);
    }

    public function scopeSystemRoles($query)
    {
        return $query->where('is_system_role', true);
    }

    public function scopeCustomRoles($query)
    {
        return $query->where('is_system_role', false);
    }

    // Helper methods
    public function getMappedAccount(?int $branchId = null): ?ChartOfAccount
    {
        $mapping = $this->mappings()
            ->where('is_active', true)
            ->when($branchId, function($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            })
            ->first();

        return $mapping ? $mapping->chartOfAccount : null;
    }

    public function isMapped(?int $branchId = null): bool
    {
        return $this->mappings()
            ->where('is_active', true)
            ->when($branchId, function($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            })
            ->exists();
    }
}
