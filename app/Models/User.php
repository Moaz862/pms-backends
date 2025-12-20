<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'is_active',
        'last_login_at',
        'contact_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
    ];

    /**
     * Get the role that the user belongs to.
     */
    public function userRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * Get the contact linked to this user (for owners).
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /**
     * Check if user has a specific role.
     */
    public function hasRole(string $roleName): bool
    {
        // Load userRole if not already loaded
        if (!$this->relationLoaded('userRole')) {
            $this->load('userRole');
        }
        return $this->userRole && $this->userRole->name === $roleName;
    }

    /**
     * Check if user has any of the given roles.
     */
    public function hasAnyRole(array $roles): bool
    {
        return $this->userRole && in_array($this->userRole->name, $roles);
    }

    /**
     * Check if user has a specific permission.
     */
    public function hasPermission(string $permissionName): bool
    {
        return $this->userRole && $this->userRole->hasPermission($permissionName);
    }

    /**
     * Check if user has any of the given permissions.
     */
    public function hasAnyPermission(array $permissions): bool
    {
        return $this->userRole && $this->userRole->hasAnyPermission($permissions);
    }

    /**
     * Check if user has all of the given permissions.
     */
    public function hasAllPermissions(array $permissions): bool
    {
        return $this->userRole && $this->userRole->hasAllPermissions($permissions);
    }

    /**
     * Get all permissions for the user.
     */
    public function permissions()
    {
        return $this->userRole ? $this->userRole->permissions : collect([]);
    }

    /**
     * Check if user is a super admin.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /**
     * Cities that the user has access to
     */
    public function cities(): BelongsToMany
    {
        return $this->belongsToMany(City::class, 'user_cities')
                    ->withTimestamps();
    }

    /**
     * Check if user has access to a specific city
     */
    public function hasAccessToCity($cityId): bool
    {
        if ($this->isSuperAdmin()) {
            return true; // Super admin has access to all cities
        }
        
        return $this->cities()->where('city_id', $cityId)->exists();
    }

    /**
     * Get user's accessible city IDs
     */
    public function getAccessibleCityIds(): array
    {
        // Load userRole if not already loaded
        if (!$this->relationLoaded('userRole')) {
            $this->load('userRole');
        }
        
        if ($this->isSuperAdmin()) {
            return City::active()->pluck('id')->toArray();
        }
        
        return $this->cities()->pluck('cities.id')->toArray();
    }

    /**
     * Branches that the user has access to
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'user_branches')
                    ->withTimestamps();
    }

    /**
     * Check if user has access to a specific branch
     */
    public function hasAccessToBranch($branchId): bool
    {
        if ($this->isSuperAdmin()) {
            return true; // Super admin has access to all branches
        }
        
        return $this->branches()->where('branch_id', $branchId)->exists();
    }

    /**
     * Get user's accessible branch IDs
     */
    public function getAccessibleBranchIds(): array
    {
        // Load userRole if not already loaded
        if (!$this->relationLoaded('userRole')) {
            $this->load('userRole');
        }
        
        if ($this->isSuperAdmin()) {
            return Branch::active()->pluck('id')->toArray();
        }
        
        return $this->branches()->pluck('branches.id')->toArray();
    }

    /**
     * Get the primary/default branch for the user (first assigned branch)
     */
    public function getDefaultBranchId(): ?int
    {
        if ($this->isSuperAdmin()) {
            return Branch::active()->first()?->id;
        }
        
        return $this->branches()->first()?->id;
    }

    /**
     * Update last login timestamp.
     */
    public function updateLastLogin(): void
    {
        $this->update(['last_login_at' => now()]);
    }
}

