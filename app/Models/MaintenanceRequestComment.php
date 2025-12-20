<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MaintenanceRequestComment extends Model
{
    use HasFactory;

    protected $fillable = [
        'maintenance_request_id',
        'comment',
        'comment_type',
        'commented_by',
        'is_internal',
    ];

    protected $casts = [
        'is_internal' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the maintenance request that owns the comment
     */
    public function maintenanceRequest()
    {
        return $this->belongsTo(MaintenanceRequest::class);
    }

    /**
     * Get the user who made the comment
     */
    public function commentedBy()
    {
        return $this->belongsTo(User::class, 'commented_by');
    }
}
