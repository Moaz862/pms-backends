<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChequeEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'cheque_id',
        'event_type',
        'timestamp',
        'user_id',
        'user_name',
        'remarks'
    ];

    protected $casts = [
        'timestamp' => 'datetime'
    ];

    /**
     * Get the cheque that owns the event
     */
    public function cheque()
    {
        return $this->belongsTo(Cheque::class);
    }
}