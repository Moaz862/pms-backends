<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attendance extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'employee_id',
        'date',
        'check_in',
        'check_out',
        'status',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'check_in' => 'string',
        'check_out' => 'string',
    ];

    /**
     * Get the employee that owns the attendance record
     */
    public function employee()
    {
        return $this->belongsTo(Contact::class, 'employee_id');
    }

    /**
     * Get the user who created the attendance record
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

