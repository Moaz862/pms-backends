<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PreventiveMaintenanceAuditLog extends Model
{
    use HasFactory;

    protected $table = 'preventive_maintenance_audit_logs';

    protected $fillable = [
        'preventive_maintenance_schedule_id',
        'log_date',
        'log_time',
        'user_name',
        'user_role',
        'action',
        'details',
        'references',
        'accounting_impact',
        'category',
        'is_system_generated',
    ];

    protected $casts = [
        'references' => 'array',
        'log_date' => 'date',
        'is_system_generated' => 'boolean',
    ];

    /**
     * Relationships
     */
    public function schedule()
    {
        return $this->belongsTo(PreventiveMaintenanceSchedule::class, 'preventive_maintenance_schedule_id');
    }
}

