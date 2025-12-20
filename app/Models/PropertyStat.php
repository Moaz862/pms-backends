<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PropertyStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'property_id',
        'total_properties',
        'total_units',
        'occupied_units',
        'vacant_units',
        'occupancy_rate',
    ];

    protected $casts = [
        'occupancy_rate' => 'decimal:2',
    ];

    public function property()
    {
        return $this->belongsTo(Property::class);
    }
}
