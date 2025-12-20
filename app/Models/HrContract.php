<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class HrContract extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'employee_id',
        'employee_code',
        'job_title',
        'department',
        'contract_start_date',
        'contract_end_date',
        'visa_expiry_date',
        'emirates_id_expiry_date',
        'passport_expiry_date',
        'visa_status',
        'nationality',
        'emergency_contact_name',
        'emergency_contact_phone',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'contract_start_date' => 'date',
        'contract_end_date' => 'date',
        'visa_expiry_date' => 'date',
        'emirates_id_expiry_date' => 'date',
        'passport_expiry_date' => 'date',
    ];

    /**
     * Get the employee that owns the contract
     */
    public function employee()
    {
        return $this->belongsTo(Contact::class, 'employee_id');
    }

    /**
     * Get the user who created the contract
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get leave requests for this employee
     */
    public function leaves()
    {
        return $this->hasMany(Leave::class, 'employee_id', 'employee_id');
    }
}
