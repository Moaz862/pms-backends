<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

class MaintenanceRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'request_number',
        'property_id',
        'unit_id',
        'city_id',
        'tenant_id',
        'contract_id',
        'assigned_vendor_id',
        'assigned_to',
        'assigned_contact_id',
        'title',
        'description',
        'category',
        'priority',
        'status',
        'request_type',
        'reported_by',
        'requested_date',
        'scheduled_date',
        'completed_date',
        'preferred_time',
        'estimated_cost',
        'actual_cost',
        'currency',
        'attachments',
        'tenant_notes',
        'internal_notes',
        'resolution_notes',
        'requires_tenant_access',
        'is_emergency',
        'is_recurring',
        'recurring_frequency',
        'assigned_at',
        'started_at',
        'completed_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'attachments' => 'array',
        'requested_date' => 'date',
        'scheduled_date' => 'date',
        'completed_date' => 'date',
        'estimated_cost' => 'decimal:2',
        'actual_cost' => 'decimal:2',
        'requires_tenant_access' => 'boolean',
        'is_emergency' => 'boolean',
        'is_recurring' => 'boolean',
        'assigned_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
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
        });

        static::created(function ($request) {
            self::dispatchMaintenanceSummaryJob();
        });

        static::updated(function ($request) {
            if ($request->isDirty('status') || $request->isDirty('estimated_cost') || $request->isDirty('actual_cost') || $request->isDirty('property_id')) {
                self::dispatchMaintenanceSummaryJob();
            }
        });

        static::deleted(function ($request) {
            self::dispatchMaintenanceSummaryJob();
        });
    }

    protected static function dispatchMaintenanceSummaryJob(): void
    {
        \App\Jobs\RecalculateMaintenanceSummaries::dispatch(null);
    }

    /**
     * Generate unique request number
     */
    public static function generateRequestNumber()
    {
        $prefix = 'MR';
        $date = now()->format('Ymd');
        $lastRequest = self::whereDate('created_at', now())->latest()->first();
        $sequence = $lastRequest ? (int) substr($lastRequest->request_number, -4) + 1 : 1;
        
        return $prefix . $date . str_pad($sequence, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Relationships
     */
    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Contact::class, 'tenant_id');
    }

    public function assignedContact()
    {
        return $this->belongsTo(Contact::class, 'assigned_contact_id');
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function vendor()
    {
        return $this->belongsTo(MaintenanceVendor::class, 'assigned_vendor_id');
    }

    public function assignedStaff()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function comments()
    {
        return $this->hasMany(MaintenanceRequestComment::class)->orderBy('created_at', 'desc');
    }

    /**
     * Scopes
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeInProgress($query)
    {
        return $query->where('status', 'in_progress');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeUrgent($query)
    {
        return $query->where('priority', 'urgent');
    }

    public function scopeEmergency($query)
    {
        return $query->where('is_emergency', true);
    }

    public function scopeOverdue($query)
    {
        // Requests are overdue if they exceed 1 day from creation and are not completed/cancelled
        $oneDayAgo = now()->subDay();
        return $query->where('created_at', '<', $oneDayAgo)
                    ->whereNotIn('status', ['completed', 'cancelled']);
    }

    /**
     * Accessors
     */
    public function getStatusColorAttribute()
    {
        return match($this->status) {
            'pending' => 'yellow',
            'assigned' => 'blue',
            'in_progress' => 'purple',
            'on_hold' => 'orange',
            'completed' => 'green',
            'cancelled' => 'gray',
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

    public function getIsOverdueAttribute()
    {
        if (in_array($this->status, ['completed', 'cancelled'])) {
            return false;
        }
        
        return $this->scheduled_date && $this->scheduled_date->isPast();
    }

    public function getDaysOverdueAttribute()
    {
        if (!$this->is_overdue) {
            return 0;
        }
        
        return now()->diffInDays($this->scheduled_date);
    }

    public function getFormattedEstimatedCostAttribute()
    {
        return $this->estimated_cost ? $this->currency . ' ' . number_format($this->estimated_cost, 2) : 'N/A';
    }

    public function getFormattedActualCostAttribute()
    {
        return $this->actual_cost ? $this->currency . ' ' . number_format($this->actual_cost, 2) : 'N/A';
    }
}
