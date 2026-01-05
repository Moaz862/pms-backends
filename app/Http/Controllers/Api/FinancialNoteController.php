<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\LogsFinancialActivity;
use App\Models\FinancialVoucher;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\ChartOfAccount;
use App\Models\Contract;
use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Dompdf\Dompdf;
use Dompdf\Options;

class FinancialNoteController extends Controller
{
    use LogsFinancialActivity;
    /**
     * Get all credit notes with filters
     */
    public function getCreditNotes(Request $request)
    {
        try {
            $query = FinancialVoucher::creditNotes()
                ->with(['contact', 'fromContact', 'contract.property', 'contract.unit', 'createdBy', 'approver', 'debitAccount', 'creditAccount', 'vatAccount']);

            // Apply filters
            if ($request->has('status') && $request->status !== 'ALL') {
                $query->where('approval_status', $request->status);
            }

            if ($request->has('search') && $request->search) {
                $query->where(function($q) use ($request) {
                    $q->where('voucher_number', 'like', '%' . $request->search . '%')
                      ->orWhere('reference_number', 'like', '%' . $request->search . '%')
                      ->orWhereHas('contact', function($cq) use ($request) {
                          $cq->where('name', 'like', '%' . $request->search . '%');
                      });
                });
            }

            if ($request->has('date_from') && $request->date_from) {
                $query->where('voucher_date', '>=', $request->date_from);
            }

            if ($request->has('date_to') && $request->date_to) {
                $query->where('voucher_date', '<=', $request->date_to);
            }

            if ($request->has('contact_id') && $request->contact_id) {
                $query->where('contact_id', $request->contact_id);
            }

            // Order by date descending
            $query->orderBy('voucher_date', 'desc')->orderBy('id', 'desc');

            // Paginate
            $perPage = $request->get('per_page', 15);
            $creditNotes = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $creditNotes
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching credit notes: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch credit notes',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all debit notes with filters
     */
    public function getDebitNotes(Request $request)
    {
        try {
            $query = FinancialVoucher::debitNotes()
                ->with(['contact', 'fromContact', 'contract.property', 'contract.unit', 'createdBy', 'approver', 'debitAccount', 'creditAccount', 'vatAccount']);

            // Apply filters
            if ($request->has('status') && $request->status !== 'ALL') {
                $query->where('approval_status', $request->status);
            }

            if ($request->has('search') && $request->search) {
                $query->where(function($q) use ($request) {
                    $q->where('voucher_number', 'like', '%' . $request->search . '%')
                      ->orWhere('reference_number', 'like', '%' . $request->search . '%')
                      ->orWhereHas('contact', function($cq) use ($request) {
                          $cq->where('name', 'like', '%' . $request->search . '%');
                      });
                });
            }

            if ($request->has('date_from') && $request->date_from) {
                $query->where('voucher_date', '>=', $request->date_from);
            }

            if ($request->has('date_to') && $request->date_to) {
                $query->where('voucher_date', '<=', $request->date_to);
            }

            if ($request->has('contact_id') && $request->contact_id) {
                $query->where('contact_id', $request->contact_id);
            }

            // Order by date descending
            $query->orderBy('voucher_date', 'desc')->orderBy('id', 'desc');

            // Paginate
            $perPage = $request->get('per_page', 15);
            $debitNotes = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $debitNotes
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching debit notes: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch debit notes',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get a single credit note by ID
     */
    public function getCreditNote($id)
    {
        try {
            $creditNote = FinancialVoucher::creditNotes()
                ->with(['contact', 'contract', 'createdBy', 'approver', 'debitAccount', 'creditAccount', 'vatAccount', 'journalEntry.lines'])
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $creditNote
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching credit note: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Credit note not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Get a single debit note by ID
     */
    public function getDebitNote($id)
    {
        try {
            $debitNote = FinancialVoucher::debitNotes()
                ->with(['contact', 'contract', 'createdBy', 'approver', 'debitAccount', 'creditAccount', 'vatAccount', 'journalEntry.lines'])
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $debitNote
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching debit note: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Debit note not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Create a new credit note
     */
    public function createCreditNote(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'contact_id' => 'required|exists:contacts,id',
            'from_contact_id' => 'required|exists:contacts,id',
            'voucher_date' => 'required|date',
            'note_reason' => 'required|string',
            'subtotal_amount' => 'required|numeric|min:0',
            'vat_rate' => 'required|numeric|min:0|max:100',
            'debit_account_id' => 'required|exists:chart_of_accounts,id',
            'credit_account_id' => 'required|exists:chart_of_accounts,id',
            'vat_account_id' => 'nullable|exists:chart_of_accounts,id',
            'notes' => 'required|string',
            'internal_notes' => 'nullable|string',
            'reference_type' => 'nullable|in:RECEIPT,CONTRACT,INVOICE',
            'reference_id' => 'nullable|string',
            'reference_number' => 'nullable|string',
            'contract_id' => 'nullable|exists:contracts,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            $user = auth()->user();
            
            // Calculate VAT and total
            $subtotal = (float) $request->subtotal_amount;
            $vatRate = (float) $request->vat_rate;
            $vatAmount = round($subtotal * ($vatRate / 100), 2);
            $totalAmount = $subtotal + $vatAmount;

            // Get branch_id
            $branchId = $user && method_exists($user, 'getDefaultBranchId') 
                ? $user->getDefaultBranchId() 
                : 1;

            // Generate credit note number with branch prefix
            $voucherNumber = $this->generateNoteNumber('CN', $branchId);

            // Create credit note
            $creditNote = FinancialVoucher::create([
                'voucher_number' => $voucherNumber,
                'voucher_type' => 'CREDIT_NOTE',
                'voucher_date' => $request->voucher_date,
                'contact_id' => $request->contact_id, // Credit Note To
                'from_contact_id' => $request->from_contact_id, // Credit Note From
                'contract_id' => $request->contract_id,
                'note_reason' => $request->note_reason,
                'reference_type' => $request->reference_type,
                'reference_id' => $request->reference_id,
                'reference_number' => $request->reference_number,
                'subtotal_amount' => $subtotal,
                'vat_rate' => $vatRate,
                'vat_amount' => $vatAmount,
                'total_amount' => $totalAmount,
                'amount' => $totalAmount, // For compatibility
                'debit_account_id' => $request->debit_account_id,
                'credit_account_id' => $request->credit_account_id,
                'vat_account_id' => $request->vat_account_id,
                'notes' => $request->notes,
                'internal_notes' => $request->internal_notes,
                'status' => 'DRAFT',
                'approval_status' => 'PENDING',
                'created_by' => $user->id,
                'branch_id' => $branchId,
            ]);

            // AUDIT LOG: Record credit note creation
            $this->logFinancialNoteActivity($creditNote, 'CREATE', [
                'note_reason' => $request->note_reason,
                'subtotal' => $subtotal,
                'vat_rate' => $vatRate,
                'vat_amount' => $vatAmount,
                'total_amount' => $totalAmount,
                'reference_type' => $request->reference_type,
                'reference_number' => $request->reference_number
            ]);

            DB::commit();

            // Load relationships
            $creditNote->load(['contact', 'fromContact', 'contract', 'debitAccount', 'creditAccount', 'vatAccount']);

            return response()->json([
                'success' => true,
                'message' => 'Credit note created successfully',
                'data' => $creditNote
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating credit note: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create credit note',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create a new debit note
     */
    public function createDebitNote(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'contact_id' => 'required|exists:contacts,id',
            'voucher_date' => 'required|date',
            'note_reason' => 'required|string',
            'subtotal_amount' => 'required|numeric|min:0',
            'vat_rate' => 'required|numeric|min:0|max:100',
            'debit_account_id' => 'required|exists:chart_of_accounts,id',
            'credit_account_id' => 'required|exists:chart_of_accounts,id',
            'vat_account_id' => 'nullable|exists:chart_of_accounts,id',
            'notes' => 'required|string',
            'internal_notes' => 'nullable|string',
            'reference_type' => 'nullable|in:RECEIPT,CONTRACT,INVOICE',
            'reference_id' => 'nullable|string',
            'reference_number' => 'nullable|string',
            'contract_id' => 'nullable|exists:contracts,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        DB::beginTransaction();
        try {
            $user = auth()->user();
            
            // Calculate VAT and total
            $subtotal = (float) $request->subtotal_amount;
            $vatRate = (float) $request->vat_rate;
            $vatAmount = round($subtotal * ($vatRate / 100), 2);
            $totalAmount = $subtotal + $vatAmount;

            // Get branch_id
            $branchId = $user && method_exists($user, 'getDefaultBranchId') 
                ? $user->getDefaultBranchId() 
                : 1;

            // Generate debit note number with branch prefix
            $voucherNumber = $this->generateNoteNumber('DN', $branchId);

            // Create debit note
            $debitNote = FinancialVoucher::create([
                'voucher_number' => $voucherNumber,
                'voucher_type' => 'DEBIT_NOTE',
                'voucher_date' => $request->voucher_date,
                'contact_id' => $request->contact_id, // Debit Note To
                'from_contact_id' => $request->from_contact_id, // Debit Note From
                'contract_id' => $request->contract_id,
                'note_reason' => $request->note_reason,
                'reference_type' => $request->reference_type,
                'reference_id' => $request->reference_id,
                'reference_number' => $request->reference_number,
                'subtotal_amount' => $subtotal,
                'vat_rate' => $vatRate,
                'vat_amount' => $vatAmount,
                'total_amount' => $totalAmount,
                'amount' => $totalAmount, // For compatibility
                'debit_account_id' => $request->debit_account_id,
                'credit_account_id' => $request->credit_account_id,
                'vat_account_id' => $request->vat_account_id,
                'notes' => $request->notes,
                'internal_notes' => $request->internal_notes,
                'status' => 'DRAFT',
                'approval_status' => 'PENDING',
                'created_by' => $user->id,
                'branch_id' => $branchId,
            ]);

            // AUDIT LOG: Record debit note creation
            $this->logFinancialNoteActivity($debitNote, 'CREATE', [
                'note_reason' => $request->note_reason,
                'subtotal' => $subtotal,
                'vat_rate' => $vatRate,
                'vat_amount' => $vatAmount,
                'total_amount' => $totalAmount,
                'reference_type' => $request->reference_type,
                'reference_number' => $request->reference_number
            ]);

            DB::commit();

            // Load relationships
            $debitNote->load(['contact', 'fromContact', 'contract', 'debitAccount', 'creditAccount', 'vatAccount']);

            return response()->json([
                'success' => true,
                'message' => 'Debit note created successfully',
                'data' => $debitNote
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating debit note: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create debit note',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve a credit or debit note
     */
    public function approveNote($id)
    {
        DB::beginTransaction();
        try {
            $note = FinancialVoucher::where(function($q) {
                $q->where('voucher_type', 'CREDIT_NOTE')
                  ->orWhere('voucher_type', 'DEBIT_NOTE');
            })->findOrFail($id);

            if ($note->approval_status === 'APPROVED') {
                return response()->json([
                    'success' => false,
                    'message' => 'Note is already approved'
                ], 400);
            }

            $user = auth()->user();

            // Update approval status
            $note->update([
                'approval_status' => 'APPROVED',
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            // Create journal entry
            $this->createJournalEntry($note);

            // AUDIT LOG: Record note approval
            $this->logFinancialNoteActivity($note, 'APPROVE', [
                'approved_by' => $user->id,
                'approved_at' => now()->toDateTimeString(),
                'journal_entry_id' => $note->journal_entry_id
            ]);

            DB::commit();

            $note->load(['contact', 'contract', 'debitAccount', 'creditAccount', 'vatAccount', 'journalEntry']);

            return response()->json([
                'success' => true,
                'message' => ucfirst(strtolower(str_replace('_', ' ', $note->voucher_type))) . ' approved successfully',
                'data' => $note
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error approving note: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve note',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject a credit or debit note
     */
    public function rejectNote(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'rejection_reason' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $note = FinancialVoucher::where(function($q) {
                $q->where('voucher_type', 'CREDIT_NOTE')
                  ->orWhere('voucher_type', 'DEBIT_NOTE');
            })->findOrFail($id);

            if ($note->approval_status === 'REJECTED') {
                return response()->json([
                    'success' => false,
                    'message' => 'Note is already rejected'
                ], 400);
            }

            $user = auth()->user();

            $note->update([
                'approval_status' => 'REJECTED',
                'approved_by' => $user->id,
                'approved_at' => now(),
                'approval_remarks' => $request->rejection_reason,
            ]);

            // AUDIT LOG: Record note rejection
            $this->logFinancialNoteActivity($note, 'REJECT', [
                'rejected_by' => $user->id,
                'rejected_at' => now()->toDateTimeString(),
                'rejection_reason' => $request->rejection_reason
            ]);

            return response()->json([
                'success' => true,
                'message' => ucfirst(strtolower(str_replace('_', ' ', $note->voucher_type))) . ' rejected successfully',
                'data' => $note
            ]);
        } catch (\Exception $e) {
            Log::error('Error rejecting note: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject note',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete a credit or debit note (only if not approved)
     */
    public function deleteNote($id)
    {
        try {
            $note = FinancialVoucher::where(function($q) {
                $q->where('voucher_type', 'CREDIT_NOTE')
                  ->orWhere('voucher_type', 'DEBIT_NOTE');
            })->findOrFail($id);

            if ($note->approval_status === 'APPROVED') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete an approved note'
                ], 400);
            }

            $note->delete();

            return response()->json([
                'success' => true,
                'message' => ucfirst(strtolower(str_replace('_', ' ', $note->voucher_type))) . ' deleted successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error deleting note: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete note',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate PDF for credit or debit note
     */
    public function generatePDF($id)
    {
        try {
            $note = FinancialVoucher::where(function($q) {
                $q->where('voucher_type', 'CREDIT_NOTE')
                  ->orWhere('voucher_type', 'DEBIT_NOTE');
            })->with([
                'contact', 
                'fromContact',
                'contract.property', 
                'contract.unit',
                'debitAccount', 
                'creditAccount', 
                'vatAccount', 
                'approver',
                'branch',
                'createdBy'
            ])->findOrFail($id);

            $isDebitNote = $note->voucher_type === 'DEBIT_NOTE';
            $noteType = $isDebitNote ? 'Debit' : 'Credit';
            $noteTypeArabic = $isDebitNote ? 'إشعار مدين ضريبي' : 'إشعار دائن ضريبي';

            // Generate PDF using DomPDF with Blade view (same pattern as FinalSettlement)
            $options = new Options();
            $options->set('isRemoteEnabled', true);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans'); // Supports Arabic
            
            $dompdf = new Dompdf($options);
            
            // Render the Blade view
            $html = view('pdfs.financial-note', [
                'note' => $note,
                'noteType' => $noteType,
                'noteTypeArabic' => $noteTypeArabic
            ])->render();
            
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            $filename = str_replace('/', '-', $note->voucher_number) . '.pdf';

            return response($dompdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            Log::error('Note not found for PDF generation: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Note not found',
                'error' => 'The requested credit/debit note does not exist'
            ], 404);
        } catch (\Exception $e) {
            Log::error('Error generating PDF for note ID ' . $id . ': ' . $e->getMessage(), [
                'exception' => get_class($e),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate PDF',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while generating the PDF'
            ], 500);
        }
    }

    /**
     * Generate HTML for Financial Note PDF (matching payables receipt pattern EXACTLY)
     */
    private function generateFinancialNotePDFHTML($note)
    {
        $isDebitNote = $note->voucher_type === 'DEBIT_NOTE';
        $noteType = $isDebitNote ? 'Debit' : 'Credit';
        $noteTypeArabic = $isDebitNote ? 'إشعار مدين ضريبي' : 'إشعار دائن ضريبي';
        
        $contact = $note->contact;
        $contract = $note->contract;
        $property = $contract ? $contract->property : null;
        
        $companyName = config('app.company_name', 'Property Management Company');
        $vatNumber = config('app.vat_number', '100000000000000');
        
        // Skip logo for now (PHP GD extension not installed)
        // Logo can be added later when GD is enabled
        $logoData = '';
        
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Tax ' . $noteType . ' Note - ' . htmlspecialchars($note->voucher_number) . '</title>
    <style>
        @page { 
            size: A4; 
            margin: 15mm; 
        }
        body { 
            font-family: \'DejaVu Sans\', Arial, sans-serif; 
            margin: 0; 
            padding: 20px;
            font-size: 11pt;
            direction: ltr;
        }
        .header { 
            text-align: center; 
            margin-bottom: 15px;
            border-bottom: 3px solid #000000;
            padding-bottom: 10px;
        }
        .logo { 
            max-height: 80px; 
            margin-bottom: 8px; 
        }
        .title { 
            font-size: 18pt; 
            font-weight: bold; 
            margin: 8px 0;
            color: #000000;
        }
        .trn { 
            font-size: 10pt; 
            margin-top: 4px;
            color: #000000;
        }
        .info-section {
            display: flex;
            justify-content: space-between;
            margin: 12px 0;
            padding: 8px;
            background-color: #f8fafc;
            border: 1px solid #000000;
            border-radius: 3px;
        }
        .info-left {
            flex: 1;
            text-align: left;
        }
        .info-right {
            text-align: right;
            flex: 1;
        }
        .info-row {
            margin: 8px 0;
            display: flex;
            align-items: center;
        }
        .label {
            font-weight: bold;
            margin-right: 10px;
            color: #000000;
        }
        .label-ar {
            font-weight: bold;
            margin-left: 10px;
            color: #000000;
        }
        .value {
            color: #000000;
        }
        .details-section {
            margin: 15px 0;
            padding: 10px;
            border: 2px solid #000000;
            border-radius: 5px;
            background-color: #ffffff;
        }
        .detail-row {
            display: flex;
            justify-content: space-between;
            margin: 6px 0;
            padding: 5px 0;
            border-bottom: 1px dotted #000000;
        }
        .detail-label {
            font-weight: bold;
            flex: 1;
            color: #000000;
        }
        .detail-value {
            flex: 2;
            text-align: center;
            color: #000000;
        }
        .detail-label-ar {
            font-weight: bold;
            flex: 1;
            text-align: right;
            direction: rtl;
            color: #000000;
        }
        .payment-info {
            background-color: #f9fafb;
            padding: 8px;
            margin: 10px 0;
            border-left: 4px solid #000000;
            border-radius: 3px;
            font-size: 9pt;
            color: #000000;
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin: 15px 0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        th { 
            background: #f5f5f5;
            color: #000000;
            padding: 8px 6px;
            text-align: center;
            font-weight: bold;
            border: 1px solid #000000;
            font-size: 9pt;
        }
        td { 
            border: 1px solid #000000;
            padding: 6px 4px;
            text-align: center;
            font-size: 9pt;
            color: #000000;
        }
        tbody tr:nth-child(even) {
            background-color: #f9fafb;
        }
        .arabic-col {
            direction: rtl;
            font-size: 8pt;
        }
        .signatures {
            display: flex;
            justify-content: space-around;
            margin-top: 60px;
            padding-top: 40px;
        }
        .signature-box {
            text-align: center;
            flex: 1;
            padding: 0 10px;
        }
        .signature-line {
            border-top: 2px solid #000000;
            width: 140px;
            margin: 0 auto 5px;
            padding-top: 20px;
        }
        .signature-label {
            font-weight: bold;
            margin-bottom: 2px;
            color: #000000;
            font-size: 9pt;
        }
        .signature-label-ar {
            font-size: 8pt;
            color: #000000;
            direction: rtl;
        }
        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            margin-top: 30px;
            padding: 10px 20px;
            border-top: 1px solid #000000;
            font-size: 8pt;
            color: #000000;
            text-align: center;
            background: white;
        }
        .footer-note {
            margin-top: 5px;
            font-style: italic;
            color: #000000;
        }
        @media print {
            .footer {
                position: fixed;
                bottom: 0;
            }
        }
    </style>
</head>
<body>
    <!-- Header with Logo -->
    <div class="header">';
    
        if ($logoData) {
            $html .= '
        <img src="' . $logoData . '" alt="Company Logo" class="logo" />';
        }
        
        $html .= '
        <div class="title">Tax ' . $noteType . ' Note | ' . $noteTypeArabic . '</div>
        <div class="trn">TRN : ' . htmlspecialchars($vatNumber) . '</div>
    </div>

    <!-- Voucher Number and Date -->
    <div class="info-section">
        <div class="info-left">
            <div class="info-row">
                <span class="label">Voucher No:</span>
                <span class="value">' . htmlspecialchars($note->voucher_number) . '</span>
            </div>
            <div class="info-row">
                <span class="label">Voucher Date:</span>
                <span class="value">' . date('d/m/Y', strtotime($note->voucher_date)) . '</span>
            </div>
        </div>
        <div class="info-right">
            <div class="info-row" style="direction: rtl;">
                <span class="label-ar">رقم السند :</span>
                <span class="value"> ' . htmlspecialchars($note->voucher_number) . '</span>
            </div>
            <div class="info-row" style="direction: rtl;">
                <span class="label-ar">التاريخ :</span>
                <span class="value"> ' . date('d/m/Y', strtotime($note->voucher_date)) . '</span>
            </div>
        </div>
    </div>

    <!-- Note From/To Details -->
    <div class="details-section">
        <div class="detail-row">
            <span class="detail-label">' . $noteType . ' Note From:</span>
            <span class="detail-value"><strong>' . htmlspecialchars($companyName) . '</strong></span>
            <span class="detail-label-ar">إشعار مدين من :</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">VAT Reg. No:</span>
            <span class="detail-value">' . htmlspecialchars($vatNumber) . '</span>
            <span class="detail-label-ar">الرقم الضريبي :</span>
        </div>
        <div class="detail-row">
            <span class="detail-label">' . $noteType . ' Note To:</span>
            <span class="detail-value"><strong>' . htmlspecialchars($contact ? $contact->name : 'N/A') . '</strong></span>
            <span class="detail-label-ar">إشعار مدين إلى :</span>
        </div>';
        
        if ($property) {
            $html .= '
        <div class="detail-row">
            <span class="detail-label">Property:</span>
            <span class="detail-value">' . htmlspecialchars($property->name) . '</span>
            <span class="detail-label-ar">العقار :</span>
        </div>';
        }
        
        $html .= '
        <div class="detail-row">
            <span class="detail-label">Reason:</span>
            <span class="detail-value"><strong>' . htmlspecialchars(str_replace('_', ' ', ucwords(strtolower($note->note_reason ?? '')))) . '</strong></span>
            <span class="detail-label-ar">السبب :</span>
        </div>
    </div>';

    if ($note->reference_number) {
        $html .= '
    <div class="payment-info">
        <strong>' . strtoupper($note->reference_type ?? 'REFERENCE') . ' Reference:</strong> ' . htmlspecialchars($note->reference_number) . '
    </div>';
    }

    if ($note->internal_notes) {
        $html .= '
    <div class="payment-info">
        <strong>Notes:</strong> ' . htmlspecialchars($note->internal_notes) . '
    </div>';
    }

    $html .= '
    <!-- Payment Details Table -->
    <table>
        <thead>
            <tr>
                <th>S#<br/><span class="arabic-col">م</span></th>
                <th>Description<br/><span class="arabic-col">الوصف</span></th>
                <th>Qty<br/><span class="arabic-col">الكمية</span></th>
                <th>Unit Rate<br/><span class="arabic-col">قيمة الوحدة</span></th>
                <th>Amount<br/><span class="arabic-col">المبلغ</span></th>
                <th>VAT%<br/><span class="arabic-col">الضريبة %</span></th>
                <th>VAT Amount<br/><span class="arabic-col">قيمة الضريبة</span></th>
                <th>Total<br/><span class="arabic-col">الإجمالي</span></th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>1</td>
                <td>' . htmlspecialchars($note->notes ?? str_replace('_', ' ', ucwords(strtolower($note->note_reason ?? '')))) . '</td>
                <td>1</td>
                <td><strong>' . number_format($note->subtotal_amount, 2) . '</strong></td>
                <td><strong>' . number_format($note->subtotal_amount, 2) . '</strong></td>
                <td>' . number_format($note->vat_rate, 2) . '%</td>
                <td><strong>' . number_format($note->vat_amount, 2) . '</strong></td>
                <td><strong>' . number_format($note->total_amount, 2) . '</strong></td>
            </tr>
            <tr style="background-color: #f5f5f5; font-weight: bold;">
                <td colspan="5" style="text-align: right;">Total (Exclusive VAT)</td>
                <td colspan="3"><strong>' . number_format($note->subtotal_amount, 2) . '</strong></td>
            </tr>
            <tr style="background-color: #f5f5f5; font-weight: bold;">
                <td colspan="5" style="text-align: right;">Total VAT</td>
                <td colspan="3"><strong>' . number_format($note->vat_amount, 2) . '</strong></td>
            </tr>
            <tr style="background-color: #f5f5f5; font-weight: bold;">
                <td colspan="5" style="text-align: right;">Total With VAT (AED)</td>
                <td colspan="3"><strong>' . number_format($note->total_amount, 2) . '</strong></td>
            </tr>
        </tbody>
    </table>

    <!-- Signatures -->
    <div class="signatures">
        <div class="signature-box">
            <div class="signature-line"></div>
            <div class="signature-label">Prepared By</div>
            <div class="signature-label-ar">أعده</div>
        </div>
        <div class="signature-box">
            <div class="signature-line"></div>
            <div class="signature-label">Verified By</div>
            <div class="signature-label-ar">تحقق منه</div>
        </div>
        <div class="signature-box">
            <div class="signature-line"></div>
            <div class="signature-label">Approved By</div>
            <div class="signature-label-ar">وافق عليه</div>
        </div>
        <div class="signature-box">
            <div class="signature-line"></div>
            <div class="signature-label">Received By</div>
            <div class="signature-label-ar">استلمه</div>
        </div>
    </div>

    <!-- Footer -->
    <div class="footer">
        <div>
            ' . htmlspecialchars($companyName) . '
        </div>
        <div class="footer-note">
            Generated on ' . date('d/m/Y') . ' at ' . date('H:i:s') . ' by ' . htmlspecialchars($note->createdBy ? $note->createdBy->name : 'system') . '
        </div>
    </div>
</body>
</html>';

        return $html;
    }

    /**
     * Get summary statistics for credit notes
     */
    public function getCreditNotesSummary(Request $request)
    {
        try {
            $query = FinancialVoucher::creditNotes();

            // Apply date filter if provided
            if ($request->has('date_from') && $request->date_from) {
                $query->where('voucher_date', '>=', $request->date_from);
            }
            if ($request->has('date_to') && $request->date_to) {
                $query->where('voucher_date', '<=', $request->date_to);
            }

            $total = $query->count();
            $pending = (clone $query)->where('approval_status', 'PENDING')->count();
            $approved = (clone $query)->where('approval_status', 'APPROVED')->count();
            $rejected = (clone $query)->where('approval_status', 'REJECTED')->count();
            $totalAmount = (clone $query)->where('approval_status', 'APPROVED')->sum('total_amount');

            return response()->json([
                'success' => true,
                'data' => [
                    'total' => $total,
                    'pending' => $pending,
                    'approved' => $approved,
                    'rejected' => $rejected,
                    'total_amount' => $totalAmount,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching credit notes summary: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch summary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get summary statistics for debit notes
     */
    public function getDebitNotesSummary(Request $request)
    {
        try {
            $query = FinancialVoucher::debitNotes();

            // Apply date filter if provided
            if ($request->has('date_from') && $request->date_from) {
                $query->where('voucher_date', '>=', $request->date_from);
            }
            if ($request->has('date_to') && $request->date_to) {
                $query->where('voucher_date', '<=', $request->date_to);
            }

            $total = $query->count();
            $pending = (clone $query)->where('approval_status', 'PENDING')->count();
            $approved = (clone $query)->where('approval_status', 'APPROVED')->count();
            $rejected = (clone $query)->where('approval_status', 'REJECTED')->count();
            $totalAmount = (clone $query)->where('approval_status', 'APPROVED')->sum('total_amount');

            return response()->json([
                'success' => true,
                'data' => [
                    'total' => $total,
                    'pending' => $pending,
                    'approved' => $approved,
                    'rejected' => $rejected,
                    'total_amount' => $totalAmount,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching debit notes summary: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch summary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create journal entry for approved note
     */
    private function createJournalEntry(FinancialVoucher $note)
    {
        // Generate entry number
        $entryNumber = JournalEntry::generateEntryNumber();

        // Get account details
        $debitAccount = ChartOfAccount::findOrFail($note->debit_account_id);
        $creditAccount = ChartOfAccount::findOrFail($note->credit_account_id);

        $user = auth()->user();

        // Determine total debit and credit
        $totalAmount = $note->total_amount;
        
        // Create journal entry
        $journalEntry = JournalEntry::create([
            'entry_number' => $entryNumber,
            'entry_date' => $note->voucher_date,
            'source_type' => $note->voucher_type,
            'source_id' => $note->id,
            'description' => ucfirst(strtolower(str_replace('_', ' ', $note->voucher_type))) . ' - ' . $note->voucher_number,
            'notes' => $note->notes,
            'total_debit' => $totalAmount,
            'total_credit' => $totalAmount,
            'created_by' => $user->id,
            'branch_id' => $note->branch_id,
            'is_posted' => false,
        ]);

        // Create journal entry lines
        // Debit line
        JournalEntryLine::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $debitAccount->id,
            'account_code' => $debitAccount->account_code,
            'account_name' => $debitAccount->account_name,
            'debit_amount' => $note->subtotal_amount,
            'credit_amount' => 0,
            'description' => $note->notes,
        ]);

        // VAT line if applicable
        if ($note->vat_amount > 0 && $note->vat_account_id) {
            $vatAccount = ChartOfAccount::findOrFail($note->vat_account_id);
            
            if ($note->voucher_type === 'DEBIT_NOTE') {
                // For debit notes, VAT is also debited
                JournalEntryLine::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $vatAccount->id,
                    'account_code' => $vatAccount->account_code,
                    'account_name' => $vatAccount->account_name,
                    'debit_amount' => $note->vat_amount,
                    'credit_amount' => 0,
                    'description' => 'VAT on ' . $note->voucher_number,
                ]);
            } else {
                // For credit notes, VAT is credited
                JournalEntryLine::create([
                    'journal_entry_id' => $journalEntry->id,
                    'account_id' => $vatAccount->id,
                    'account_code' => $vatAccount->account_code,
                    'account_name' => $vatAccount->account_name,
                    'debit_amount' => 0,
                    'credit_amount' => $note->vat_amount,
                    'description' => 'VAT on ' . $note->voucher_number,
                ]);
            }
        }

        // Credit line
        JournalEntryLine::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $creditAccount->id,
            'account_code' => $creditAccount->account_code,
            'account_name' => $creditAccount->account_name,
            'debit_amount' => 0,
            'credit_amount' => $totalAmount,
            'description' => $note->notes,
        ]);

        // Post the journal entry
        $journalEntry->post();

        // Update note with journal entry ID
        $note->update([
            'journal_entry_id' => $journalEntry->id,
            'status' => 'POSTED',
        ]);

        return $journalEntry;
    }

    /**
     * Generate note number with branch-specific prefix
     * Format: CN-{BRANCH}-XXXXX or DN-{BRANCH}-XXXXX
     * Examples: CN-SHJ-00001, DN-AUH-00001
     */
    private function generateNoteNumber(string $prefix, ?int $branchId = null): string
    {
        // Determine branch
        if (!$branchId) {
            $user = auth()->user();
            if ($user && method_exists($user, 'getDefaultBranchId')) {
                $branchId = $user->getDefaultBranchId();
            }
        }
        
        // Fallback to default branch
        if (!$branchId) {
            $branchId = 1;
        }
        
        // Get branch details
        $branch = \App\Models\Branch::find($branchId);
        if (!$branch) {
            \Log::warning('Branch not found for note generation, falling back to default', [
                'branch_id' => $branchId,
                'prefix' => $prefix
            ]);
            $branchId = 1;
            $branch = \App\Models\Branch::find($branchId);
        }
        
        // Custom branch prefix mapping
        $branchPrefixMap = [
            'Abu Dhabi' => 'AUH',
            'Abu Dhabi Branch' => 'AUH',
            'Sharjah' => 'SHJ',
            'Sharjah Branch' => 'SHJ',
            'Al Ain' => 'AA',
            'Al Ain Branch' => 'AA',
        ];
        
        $branchPrefix = $branchPrefixMap[$branch->name] ?? strtoupper(substr($branch->name, 0, 3));
        $noteType = $prefix === 'CN' ? 'CREDIT_NOTE' : 'DEBIT_NOTE';
        $fullPrefix = $prefix . '-' . $branchPrefix;
        
        // Use database transaction with row locking to prevent race conditions
        return DB::transaction(function () use ($branchId, $noteType, $fullPrefix) {
            // Get or create counter for this branch and note type (with row-level lock)
            $counter = DB::table('note_counters')
                ->where('branch_id', $branchId)
                ->where('note_type', $noteType)
                ->lockForUpdate() // Prevents concurrent access
            ->first();

            if (!$counter) {
                // Create new counter for this branch and note type
                DB::table('note_counters')->insert([
                    'branch_id' => $branchId,
                    'note_type' => $noteType,
                    'prefix' => $fullPrefix,
                    'counter' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $nextNumber = 1;
        } else {
                // Increment counter
                $nextNumber = $counter->counter + 1;
                DB::table('note_counters')
                    ->where('branch_id', $branchId)
                    ->where('note_type', $noteType)
                    ->update([
                        'counter' => $nextNumber,
                        'updated_at' => now(),
                    ]);
        }

            // Format: CN-SHJ-00001 or DN-AUH-00001
            return sprintf('%s-%05d', $fullPrefix, $nextNumber);
        });
    }
}
