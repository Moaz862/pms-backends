<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shift extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'employee_id',
        'name',
        'start_time',
        'end_time',
        'start_date',
        'end_date',
        'description',
        'status',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'start_time' => 'string',
        'end_time' => 'string',
    ];

    /**
     * Get the employee that owns the shift
     */
    public function employee()
    {
        return $this->belongsTo(Contact::class, 'employee_id');
    }

    /**
     * Get the user who created the shift
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

