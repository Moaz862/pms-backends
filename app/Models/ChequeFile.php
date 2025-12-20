<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChequeFile extends Model
{
    use HasFactory;

    protected $fillable = [
        'cheque_id',
        'file_path',
        'file_type',
        'file_name',
        'uploaded_by',
    ];

    public function cheque()
    {
        return $this->belongsTo(Cheque::class);
    }
}
