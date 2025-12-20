<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;
use App\Models\Property;
use App\Models\Unit;
use App\Models\User;
use App\Models\MaintenanceVendor;

class PreventiveMaintenanceSchedule extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'preventive_maintenance_schedules';

    protected $fillable = [
        'schedule_number',
        'title',
        'description',
        'property_id',
        'unit_id',
        'asset_name',
        'asset_tag',
        'frequency',
        'start_date',
        'next_due_date',
        'last_completed_date',
        'assigned_to',
        'assigned_vendor_id',
        'priority',
        'status',
        'estimated_duration_hours',
        'estimated_cost',
        'checklist_items',
        'notes',
        'started_at',
        'completed_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'checklist_items' => 'array',
        'start_date' => 'date',
        'next_due_date' => 'date',
        'last_completed_date' => 'date',
        'estimated_cost' => 'decimal:2',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * Boot method to auto-generate schedule number
     */
    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($schedule) {
            if (!$schedule->schedule_number) {
                $schedule->schedule_number = self::generateScheduleNumber();
            }
        });
    }

    /**
     * Generate unique schedule number
     */
    public static function generateScheduleNumber()
    {
        $prefix = 'PMS';
        $year = now()->format('Y');
        $lastSchedule = self::whereYear('created_at', now()->year)->latest()->first();
        
        if ($lastSchedule && preg_match('/PMS-' . $year . '-(\d+)/', $lastSchedule->schedule_number, $matches)) {
            $sequence = (int) $matches[1] + 1;
        } else {
            $sequence = 1;
        }
        
        return $prefix . '-' . $year . '-' . str_pad($sequence, 4, '0', STR_PAD_LEFT);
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

    public function assignedToUser()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function assignedVendor()
    {
        return $this->belongsTo(MaintenanceVendor::class, 'assigned_vendor_id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function auditLogs()
    {
        return $this->hasMany(PreventiveMaintenanceAuditLog::class, 'preventive_maintenance_schedule_id');
    }

    /**
     * Scopes
     */
    public function scopeScheduled($query)
    {
        return $query->where('status', 'scheduled');
    }

    public function scopeInProgress($query)
    {
        return $query->where('status', 'in_progress');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'overdue')
            ->orWhere(function($q) {
                $q->where('status', 'scheduled')
                  ->where('next_due_date', '<', now()->toDateString());
            });
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', ['scheduled', 'in_progress']);
    }

    /**
     * Check if schedule is overdue
     */
    public function isOverdue()
    {
        if ($this->status === 'overdue') {
            return true;
        }
        
        if ($this->status === 'scheduled' && $this->next_due_date < now()->toDateString()) {
            return true;
        }
        
        return false;
    }

    /**
     * Calculate next due date based on frequency
     */
    public function calculateNextDueDate()
    {
        $lastDate = $this->last_completed_date ?? $this->start_date;
        $daysToAdd = 0;

        switch ($this->frequency) {
            case 'daily':
                $daysToAdd = 1;
                break;
            case 'weekly':
                $daysToAdd = 7;
                break;
            case 'monthly':
                $daysToAdd = 30;
                break;
            case 'quarterly':
                $daysToAdd = 90;
                break;
            case 'bi-annual':
                $daysToAdd = 180;
                break;
            case 'annual':
                $daysToAdd = 365;
                break;
        }

        return Carbon::parse($lastDate)->addDays($daysToAdd)->toDateString();
    }

    /**
     * Mark as completed
     */
    public function markAsCompleted()
    {
        $this->status = 'completed';
        $this->last_completed_date = now()->toDateString();
        $this->completed_at = now();
        $this->next_due_date = $this->calculateNextDueDate();
        $this->save();
    }

    /**
     * Start task
     */
    public function startTask()
    {
        $this->status = 'in_progress';
        $this->started_at = now();
        $this->save();
    }

    /**
     * Pause task
     */
    public function pauseTask()
    {
        $this->status = 'paused';
        $this->save();
    }
}

