<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'property_id',
        'active_contracts',
        'expired_contracts',
        'expiring_soon_contracts',
        'created_this_month_contracts',
        'generated_at',
    ];

    protected $casts = [
        'active_contracts' => 'integer',
        'expired_contracts' => 'integer',
        'expiring_soon_contracts' => 'integer',
        'created_this_month_contracts' => 'integer',
        'generated_at' => 'datetime',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
