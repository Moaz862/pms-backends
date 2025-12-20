<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LegalCase extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'case_number',
        'file_number',
        'title',
        'description',
        'type',
        'status',
        'priority',
        'cheque_id',
        'cheque_number',
        'contract_id',
        'contract_reference',
        'property_id',
        'property_name',
        'unit_id',
        'unit_name',
        'tenant_id',
        'tenant_name',
        'lawyer_name',
        'lawyer_contact',
        'court_name',
        'case_reference',
        'claim_amount',
        'total_expenses',
        'expected_resolution',
        'created_by',
        'assigned_to',
        'city_id',
    ];

    protected $casts = [
        'claim_amount' => 'decimal:2',
        'total_expenses' => 'decimal:2',
        'expected_resolution' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // Relationships
    public function cheque()
    {
        return $this->belongsTo(Cheque::class);
    }

    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Contact::class, 'tenant_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignedUser()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function comments()
    {
        return $this->hasMany(LegalCaseComment::class);
    }

    public function expenses()
    {
        return $this->hasMany(LegalCaseExpense::class);
    }

    public function documents()
    {
        return $this->hasMany(LegalCaseDocument::class);
    }

    // Auto-generate case number
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($legalCase) {
            if (empty($legalCase->case_number)) {
                $legalCase->case_number = self::generateCaseNumber();
            }
        });

        static::created(function ($legalCase) {
            self::dispatchLegalSummaryJob();
        });

        static::updated(function ($legalCase) {
            if ($legalCase->isDirty('status') || $legalCase->isDirty('estimated_cost') || $legalCase->isDirty('actual_cost') || $legalCase->isDirty('property_id') || $legalCase->isDirty('next_hearing_date')) {
                self::dispatchLegalSummaryJob();
            }
        });

        static::deleted(function ($legalCase) {
            self::dispatchLegalSummaryJob();
        });
    }

    protected static function dispatchLegalSummaryJob(): void
    {
        \App\Jobs\RecalculateLegalSummaries::dispatch(null);
    }

    public static function generateCaseNumber()
    {
        try {
            $year = date('Y');
            $lastCase = self::whereYear('created_at', $year)
                ->orderBy('id', 'desc')
                ->first();

            if ($lastCase && !empty($lastCase->case_number)) {
                // Extract number from case_number (format: LC-YYYY-XXX)
                $parts = explode('-', $lastCase->case_number);
                $number = count($parts) >= 3 ? ((int) $parts[2]) + 1 : 1;
            } else {
                $number = 1;
            }

            return 'LC-' . $year . '-' . str_pad($number, 3, '0', STR_PAD_LEFT);
        } catch (\Exception $e) {
            // Fallback: use timestamp-based number if generation fails
            $timestamp = time();
            return 'LC-' . date('Y') . '-' . substr($timestamp, -3);
        }
    }
}
