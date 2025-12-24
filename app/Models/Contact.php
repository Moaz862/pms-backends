<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use App\Models\ContactType;
use App\Models\ChartOfAccount;
use App\Models\City;

class Contact extends Model
{
    use HasFactory;

    protected $fillable = [
        'id',
        'name',
        'company_name',
        'email',
        'company_email',
        'phone',
        'secondary_phone',
        'type',
        'contact_type_id',
        'vat_number',
        'language',
        'gender',
        'nationality',
        'passport_expiry',
        'visa_number',
        'visa_expiry',
        'marital_status',
        'marriage_certificate',
        'po_box',
        'trn_number',
        'date_of_birth',
        'number_of_children',
        'id_number',
        'address',
        'company_address',
        'city',
        'city_id',
        'country',
        'notes',
        'profile_complete',
    ];

    protected $casts = [
        'passport_expiry' => 'date',
        'visa_expiry' => 'date',
        'date_of_birth' => 'date',
        'profile_complete' => 'boolean',
        'number_of_children' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function (Contact $contact) {
            // Ensure UUID is set for non-nullable 'id' column if present in schema
            if (empty($contact->id)) {
                $contact->id = (string) Str::uuid();
            }
            
            // Auto-sync city and country from city_id (always sync if city_id is provided)
            if ($contact->city_id) {
                $city = City::find($contact->city_id);
                if ($city) {
                    $contact->city = $city->name;
                    $contact->country = $city->country;
                }
            }
        });

        static::updating(function (Contact $contact) {
            // Auto-sync city and country from city_id if city_id changed
            if ($contact->isDirty('city_id') && $contact->city_id) {
                $city = City::find($contact->city_id);
                if ($city) {
                    $contact->city = $city->name;
                    $contact->country = $city->country;
                }
            }
            
            // Auto-create vendor payable account if contact type changes to vendor-related
            if ($contact->isDirty('contact_type_id') && $contact->contact_type_id) {
                $contactType = ContactType::find($contact->contact_type_id);
                if ($contactType && $contactType->is_vendor_type) {
                    app(\App\Services\VendorAccountService::class)->getOrCreateVendorPayableAccount($contact);
                }
            }
        });

        static::created(function (Contact $contact) {
            // Auto-create vendor payable account if contact type is vendor-related
            if ($contact->contact_type_id) {
                $contactType = ContactType::find($contact->contact_type_id);
                if ($contactType && $contactType->is_vendor_type) {
                    app(\App\Services\VendorAccountService::class)->getOrCreateVendorPayableAccount($contact);
                }
            }
        });
    }
    
    public $incrementing = false;
    protected $keyType = 'string';

    /**
     * Get the city of the contact.
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    /**
     * Get the bank accounts for the contact.
     */
    public function bankAccounts(): HasMany
    {
        return $this->hasMany(BankAccount::class);
    }

    /**
     * Get the contracts where this contact is the tenant.
     */
    public function tenantContracts(): HasMany
    {
        return $this->hasMany(Contract::class, 'tenant_id');
    }

    /**
     * Get all cheques for contracts where this contact is the tenant.
     */
    public function cheques(): HasMany
    {
        return $this->hasMany(Cheque::class, 'tenant_id');
    }

    /**
     * Get active contracts as tenant.
     */
    public function activeTenantContracts(): HasMany
    {
        return $this->tenantContracts()->active();
    }

    /**
     * Get pending cheques for this contact.
     */
    public function pendingCheques(): HasMany
    {
        return $this->cheques()->pending();
    }

    /**
     * Get overdue cheques for this contact.
     */
    public function overdueCheques(): HasMany
    {
        return $this->cheques()->overdue();
    }

    /**
     * Get the contact type relationship.
     */
    public function contactType(): BelongsTo
    {
        return $this->belongsTo(ContactType::class);
    }

    /**
     * Get the vendor payable account for this contact (via service).
     */
    public function getVendorPayableAccount()
    {
        return app(\App\Services\VendorAccountService::class)->getOrCreateVendorPayableAccount($this);
    }

    /**
     * Scope to filter contacts by vendor types.
     */
    public function scopeVendorTypes($query)
    {
        return $query->whereHas('contactType', function ($q) {
            $q->where('is_vendor_type', true);
        });
    }

    /**
     * Get the type code (for backward compatibility).
     */
    public function getTypeAttribute($value)
    {
        // If contact_type_id exists, return the code from the relationship
        if ($this->contact_type_id && $this->relationLoaded('contactType')) {
            return $this->contactType->code;
        }
        
        // Fallback to the old type column if it exists
        return $value;
    }
}
