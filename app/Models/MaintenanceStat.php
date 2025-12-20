<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MaintenanceStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'property_id',
        'pending_maintenance_count',
        'in_progress_maintenance_count',
        'completed_maintenance_count',
        'pending_maintenance_cost',
        'in_progress_maintenance_cost',
        'completed_maintenance_cost',
        'next_maintenance_date',
        'next_maintenance_cost',
    ];

    protected $casts = [
        'pending_maintenance_cost' => 'decimal:2',
        'in_progress_maintenance_cost' => 'decimal:2',
        'completed_maintenance_cost' => 'decimal:2',
        'next_maintenance_cost' => 'decimal:2',
        'next_maintenance_date' => 'date',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }
}
