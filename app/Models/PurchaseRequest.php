<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

class PurchaseRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'request_number',
        'requested_by',
        'requester_name',
        'department',
        'property_id',
        'unit_id',
        'request_date',
        'required_date',
        'priority',
        'status',
        'total_amount',
        'shipping_handling',
        'currency',
        'notes',
        'rejection_reason',
        'items',
        'item_description',
        'reason',
        'urgency_level',
        'cost_center',
        'wbs_code',
        'preferred_vendor_id',
        'supporting_docs',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'items' => 'array',
        'supporting_docs' => 'array',
        'request_date' => 'date',
        'required_date' => 'date',
        'total_amount' => 'decimal:2',
        'shipping_handling' => 'decimal:2',
    ];

    /**
     * Boot method to auto-generate request number
     */
    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($request) {
            if (!$request->request_number) {
                $request->request_number = self::generateRequestNumber();
            }
            if (!$request->request_date) {
                $request->request_date = now()->toDateString();
            }
        });
    }

    /**
     * Generate unique request number
     */
    public static function generateRequestNumber()
    {
        $prefix = 'PR';
        $year = now()->format('Y');
        $lastRequest = self::whereYear('created_at', now()->year)->latest()->first();
        
        if ($lastRequest && preg_match('/PR-' . $year . '-(\d+)/', $lastRequest->request_number, $matches)) {
            $sequence = (int) $matches[1] + 1;
        } else {
            $sequence = 1;
        }
        
        return $prefix . '-' . $year . '-' . str_pad($sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Calculate total amount from items
     */
    public function calculateTotalAmount()
    {
        if (!$this->items || !is_array($this->items)) {
            return 0;
        }
        
        $total = 0;
        foreach ($this->items as $item) {
            $quantity = $item['quantity'] ?? 0;
            $unitPrice = $item['unit_price'] ?? 0;
            $total += $quantity * $unitPrice;
        }
        
        return $total;
    }

    /**
     * Relationships
     */
    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function preferredVendor()
    {
        return $this->belongsTo(MaintenanceVendor::class, 'preferred_vendor_id');
    }

    /**
     * Scopes
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeHighPriority($query)
    {
        return $query->where('priority', 'high');
    }

    public function scopeUrgent($query)
    {
        return $query->where('priority', 'urgent');
    }

    /**
     * Accessors
     */
    public function getStatusColorAttribute()
    {
        return match($this->status) {
            'pending' => 'yellow',
            'approved' => 'green',
            'rejected' => 'red',
            default => 'gray',
        };
    }

    public function getPriorityColorAttribute()
    {
        return match($this->priority) {
            'low' => 'green',
            'medium' => 'blue',
            'high' => 'orange',
            'urgent' => 'red',
            default => 'gray',
        };
    }

    public function getFormattedTotalAmountAttribute()
    {
        return $this->currency . ' ' . number_format($this->total_amount, 2);
    }
}
