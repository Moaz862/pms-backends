<?php

namespace App\Observers;

use App\Models\Cheque;
use App\Services\AccountingService;
use Illuminate\Support\Facades\Log;

class ChequeObserver
{
    protected $accountingService;

    public function __construct(AccountingService $accountingService)
    {
        $this->accountingService = $accountingService;
    }

    /**
     * Handle the Cheque "created" event.
     * Automatically record PDC received if cheque is future-dated
     */
    public function created(Cheque $cheque): void
    {
        // Only process if cheque is a PDC (has future due date)
        if ($cheque->due_date && $cheque->due_date > now()) {
            try {
                $this->accountingService->recordPDCReceived($cheque);
                Log::info("PDC automatically recorded on cheque creation", [
                    'cheque_id' => $cheque->id,
                    'cheque_number' => $cheque->cheque_number,
                    'due_date' => $cheque->due_date
                ]);
            } catch (\Exception $e) {
                Log::error("Failed to automatically record PDC on cheque creation", [
                    'cheque_id' => $cheque->id,
                    'error' => $e->getMessage()
                ]);
                // Don't fail cheque creation if PDC recording fails
            }
        }
    }

    /**
     * Handle the Cheque "updated" event.
     * Automatically record PDC cleared when status changes to 'cleared'
     */
    public function updated(Cheque $cheque): void
    {
        // Check if status changed to 'cleared'
        if ($cheque->wasChanged('status') && $cheque->status === 'cleared') {
            // Only process PDC cheques (not issued cheques)
            // Issued cheques are handled in IssuedChequeController
            if ($cheque->cheque_type === 'issued') {
                Log::info("Skipping PDC clearing in observer for issued cheque", [
                    'cheque_id' => $cheque->id,
                    'cheque_number' => $cheque->cheque_number
                ]);
                return;
            }
            
            // Only process if it's a PDC cheque (has fee_item)
            if (!$cheque->fee_item) {
                Log::info("Skipping PDC clearing in observer - cheque has no fee_item", [
                    'cheque_id' => $cheque->id,
                    'cheque_number' => $cheque->cheque_number
                ]);
                return;
            }
            
            try {
                $this->accountingService->recordPDCCleared($cheque);
                Log::info("PDC automatically cleared on cheque status change", [
                    'cheque_id' => $cheque->id,
                    'cheque_number' => $cheque->cheque_number
                ]);
            } catch (\Exception $e) {
                Log::error("Failed to automatically record PDC cleared", [
                    'cheque_id' => $cheque->id,
                    'error' => $e->getMessage()
                ]);
                // Don't fail status update if PDC clearing fails
            }
        }
        
        // Check if status changed to 'cancelled' or 'returned' and PDC was recorded
        if ($cheque->wasChanged('status') && in_array($cheque->status, ['cancelled', 'returned'])) {
            // Check if there's a PDC received entry to reverse
            $pdcEntry = \App\Models\JournalEntry::where('source_type', 'PDC_RECEIVED')
                ->where('source_id', $cheque->id)
                ->where('is_posted', true)
                ->first();
            
            if ($pdcEntry) {
                try {
                    $reason = $cheque->cancel_reason ?? $cheque->return_reason ?? 'Cheque cancelled/returned';
                    $this->accountingService->reversePDCReceived($cheque, $reason);
                    Log::info("PDC automatically reversed on cheque cancellation/return", [
                        'cheque_id' => $cheque->id,
                        'cheque_number' => $cheque->cheque_number,
                        'status' => $cheque->status
                    ]);
                } catch (\Exception $e) {
                    Log::error("Failed to automatically reverse PDC", [
                        'cheque_id' => $cheque->id,
                        'error' => $e->getMessage()
                    ]);
                    // Don't fail status update if PDC reversal fails
                }
            }
        }
    }
}
