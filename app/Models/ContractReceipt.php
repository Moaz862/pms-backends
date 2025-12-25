<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractReceipt extends Model
{
    use HasFactory;

    protected $fillable = [
        'contract_id',
        'voucher_type',
        'total_amount',
        'pdf_url',
        'pdf_filename',
        'voucher_data',
        'receipt_number',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'voucher_data' => 'json',
    ];

    /**
     * Get the contract that owns the receipt
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * Get the full PDF URL
     */
    public function getFullPdfUrlAttribute(): string
    {
        if (!$this->pdf_url) {
            return '';
        }
        
        // Extract filename from path (e.g., "contract-receipts/filename.pdf" -> "filename.pdf")
        $filename = basename($this->pdf_url);
        
        // Use API route to serve PDF files (avoids conflicts with storage directory)
        // This route is accessible at /api/receipts/{filename}
        // Use config() instead of env() to respect cached configuration
        $baseUrl = config('app.url', 'http://localhost:8000');
        
        // Ensure port 8000 is included if using localhost
        if (strpos($baseUrl, 'localhost') !== false && strpos($baseUrl, ':8000') === false) {
            $baseUrl = str_replace('localhost', 'localhost:8000', $baseUrl);
        }
        
        return $baseUrl . '/api/receipts/' . $filename;
    }
}