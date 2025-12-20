<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Leave extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'employee_id',
        'leave_type',
        'start_date',
        'end_date',
        'days',
        'reason',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'approved_at' => 'datetime',
        'days' => 'decimal:2',
    ];

    /**
     * Get the employee that owns the leave request
     */
    public function employee()
    {
        return $this->belongsTo(Contact::class, 'employee_id');
    }

    /**
     * Get the user who approved the leave
     */
    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the user who created the leave request
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the HR contract for this employee
     */
    public function contract()
    {
        return $this->hasOne(HrContract::class, 'employee_id', 'employee_id')
            ->where('contract_start_date', '<=', $this->start_date)
            ->orderBy('contract_start_date', 'desc');
    }
}

