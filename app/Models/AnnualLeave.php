<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AnnualLeave extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'employee_id',
        'year',
        'total_days',
        'used_days',
        'remaining_days',
        'status',
        'created_by',
    ];

    protected $casts = [
        'year' => 'integer',
        'total_days' => 'decimal:2',
        'used_days' => 'decimal:2',
        'remaining_days' => 'decimal:2',
    ];

    /**
     * Get the employee that owns the annual leave record
     */
    public function employee()
    {
        return $this->belongsTo(Contact::class, 'employee_id');
    }

    /**
     * Get the user who created the annual leave record
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

