<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_number',
        'property_id',
        'property_name',
        'unit_id',
        'unit_number',
        'tenant_id',
        'tenant_name',
        'owner_id',
        'owner_name',
        'booking_date',
        'expected_move_in_date',
        'booking_amount',
        'paid_amount',
        'balance_amount',
        'payment_method',
        'receipt_number',
        'payment_date',
        'status',
        'expiry_date',
        'converted_to_contract_id',
        'converted_at',
        'notes',
        'terms_and_conditions',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'booking_date' => 'date',
        'expected_move_in_date' => 'date',
        'payment_date' => 'date',
        'expiry_date' => 'date',
        'converted_at' => 'datetime',
        'booking_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance_amount' => 'decimal:2',
    ];

    /**
     * Boot method to set up event listeners
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($booking) {
            if (empty($booking->booking_number)) {
                $booking->booking_number = self::generateBookingNumber();
            }
            
            // Calculate balance amount
            if ($booking->booking_amount && $booking->paid_amount) {
                $booking->balance_amount = $booking->booking_amount - $booking->paid_amount;
            } else {
                $booking->balance_amount = $booking->booking_amount ?? 0;
            }
            
            // Set default expiry date (e.g., 30 days from booking date)
            if (empty($booking->expiry_date) && $booking->booking_date) {
                $booking->expiry_date = Carbon::parse($booking->booking_date)->addDays(30);
            }
        });

        static::created(function ($booking) {
            // Change unit status to reserved when booking is created
            if ($booking->unit_id) {
                $unit = Unit::find($booking->unit_id);
                if ($unit && $unit->status === 'vacant') {
                    try {
                        $unit->changeStatus(
                            'reserved',
                            'booking_created',
                            null,
                            $booking->created_by ?? auth()->id(),
                            "Unit status changed to reserved due to booking creation: {$booking->booking_number}"
                        );
                    } catch (\Exception $e) {
                        \Log::error('Failed to change unit status after booking creation: ' . $e->getMessage());
                    }
                }
            }
        });

        static::updated(function ($booking) {
            // Recalculate balance amount
            if ($booking->booking_amount && $booking->paid_amount) {
                $booking->balance_amount = $booking->booking_amount - $booking->paid_amount;
            }
        });

        static::deleted(function ($booking) {
            // Change unit status back to vacant when booking is cancelled/deleted
            if ($booking->unit_id && $booking->status !== 'converted') {
                $unit = Unit::where('id', $booking->unit_id)->first();
                if ($unit && $unit->status === 'reserved') {
                    try {
                        $unit->changeStatus(
                            'vacant',
                            'booking_cancelled',
                            null,
                            auth()->id(),
                            "Unit status changed to vacant due to booking cancellation: {$booking->booking_number}"
                        );
                    } catch (\Exception $e) {
                        \Log::error('Failed to change unit status after booking deletion: ' . $e->getMessage());
                    }
                }
            }
        });
    }

    /**
     * Generate a unique booking number
     */
    public static function generateBookingNumber(): string
    {
        $year = date('y');
        $month = date('m');
        $day = date('d');
        
        // Get the last booking number for today
        $lastBooking = self::whereDate('created_at', today())
            ->orderBy('id', 'desc')
            ->first();
        
        if ($lastBooking && preg_match('/BK(\d{6})-(\d+)/', $lastBooking->booking_number, $matches)) {
            $sequence = (int)$matches[2] + 1;
        } else {
            $sequence = 1;
        }
        
        return sprintf('BK%s%s%s-%d', $year, $month, $day, $sequence);
    }

    /**
     * Get the property that owns the booking
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id', 'id');
    }

    /**
     * Get the unit that owns the booking
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }

    /**
     * Get the tenant that owns the booking
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'tenant_id', 'id');
    }

    /**
     * Get the owner that owns the booking
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'owner_id', 'id');
    }

    /**
     * Get the contract that this booking was converted to
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'converted_to_contract_id');
    }

    /**
     * Check if booking is expired
     */
    public function isExpired(): bool
    {
        return $this->expiry_date && Carbon::parse($this->expiry_date)->isPast() && $this->status !== 'converted';
    }

    /**
     * Check if booking can be converted to contract
     */
    public function canBeConverted(): bool
    {
        return in_array($this->status, ['pending', 'confirmed']) && !$this->isExpired();
    }

    /**
     * Convert booking to contract
     */
    public function convertToContract(array $contractData): Contract
    {
        if (!$this->canBeConverted()) {
            throw new \Exception('Booking cannot be converted to contract');
        }

        // Deduct paid booking amount from rent amount
        $adjustedRentAmount = max(0, $contractData['rent_amount'] - $this->paid_amount);
        
        // Create contract with booking data
        $contract = Contract::create(array_merge($contractData, [
            'property_id' => $this->property_id,
            'property_name' => $this->property_name,
            'unit_id' => $this->unit_id,
            'unit_number' => $this->unit_number,
            'tenant_id' => $this->tenant_id,
            'tenant_name' => $this->tenant_name,
            'property_owner' => $this->owner_id,
            'rent_amount' => $adjustedRentAmount, // Deduct paid booking fees from rent
            'booking_fees' => $this->paid_amount, // Record paid booking amount as booking fee
        ]));

        // Update booking status
        $this->update([
            'status' => 'converted',
            'converted_to_contract_id' => $contract->id,
            'converted_at' => now(),
        ]);

        // Change unit status from reserved to occupied
        if ($this->unit_id) {
            $unit = Unit::find($this->unit_id);
            if ($unit && $unit->status === 'reserved') {
                try {
                    $unit->changeStatus(
                        'occupied',
                        'booking_converted_to_contract',
                        $contract->id,
                        auth()->id(),
                        "Unit status changed to occupied due to booking conversion: {$this->booking_number} -> {$contract->contract_id}"
                    );
                } catch (\Exception $e) {
                    \Log::error('Failed to change unit status after booking conversion: ' . $e->getMessage());
                }
            }
        }

        return $contract;
    }

    /**
     * Scope for active bookings
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', ['pending', 'confirmed']);
    }

    /**
     * Scope for expired bookings
     */
    public function scopeExpired($query)
    {
        return $query->where('status', '!=', 'converted')
            ->where('expiry_date', '<', now());
    }

    /**
     * Scope for converted bookings
     */
    public function scopeConverted($query)
    {
        return $query->where('status', 'converted');
    }
}

