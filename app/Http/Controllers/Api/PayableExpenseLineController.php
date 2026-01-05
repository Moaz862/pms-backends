<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PayableExpenseLine;
use App\Models\VendorInvoice;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PayableExpenseLineController extends Controller
{
    /**
     * Get expense lines for a payable (advance)
     */
    public function index(string $payableId): JsonResponse
    {
        try {
            $payable = VendorInvoice::findOrFail($payableId);
            
            // Verify it's an advance that requires settlement
            if (!$payable->requiresSettlement()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This payable does not require settlement'
                ], 400);
            }
            
            $expenseLines = $payable->expenseLines()
                ->with(['expenseAccount', 'approver', 'creator'])
                ->orderBy('line_number')
                ->get();
            
            return response()->json([
                'success' => true,
                'data' => $expenseLines
            ]);
            
        } catch (\Exception $e) {
            Log::error("Failed to fetch expense lines", [
                'payable_id' => $payableId,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch expense lines',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a new expense line (receipt)
     */
    public function store(Request $request, string $payableId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'expense_date' => 'required|date',
            'vendor_name' => 'nullable|string|max:255',
            'receipt_number' => 'nullable|string|max:100',
            'category' => 'required|string|max:100',
            'expense_account_id' => 'required|exists:chart_of_accounts,id',
            'amount' => 'required|numeric|min:0.01',
            'tax_amount' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'receipt_image' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120', // 5MB max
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
            $payable = VendorInvoice::findOrFail($payableId);
            
            // Verify it's an advance that requires settlement
            if (!$payable->requiresSettlement()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This payable does not require settlement'
                ], 400);
            }
            
            // Check if advance is still open for settlement
            if ($payable->settlement_status === VendorInvoice::SETTLEMENT_FULLY_SETTLED) {
                return response()->json([
                    'success' => false,
                    'message' => 'This advance has already been settled'
                ], 400);
            }
            
            // Calculate total expenses so far
            $currentExpenses = $payable->getTotalExpenses();
            $newExpense = $request->amount + ($request->tax_amount ?? 0);
            
            // Check if adding this expense exceeds advance amount
            if (($currentExpenses + $newExpense) > $payable->total_amount) {
                return response()->json([
                    'success' => false,
                    'message' => "Total expenses would exceed advance amount. Available: " . 
                                ($payable->total_amount - $currentExpenses)
                ], 400);
            }
            
            // Get next line number
            $lastLine = $payable->expenseLines()->orderBy('line_number', 'desc')->first();
            $lineNumber = $lastLine ? $lastLine->line_number + 1 : 1;
            
            // Handle receipt image upload
            $receiptImagePath = null;
            if ($request->hasFile('receipt_image')) {
                $file = $request->file('receipt_image');
                $receiptImagePath = $file->store('receipts', 'public');
            }
            
            // Create expense line
            $expenseLine = PayableExpenseLine::create([
                'payable_id' => $payable->id,
                'line_number' => $lineNumber,
                'expense_date' => $request->expense_date,
                'vendor_name' => $request->vendor_name,
                'receipt_number' => $request->receipt_number,
                'category' => $request->category,
                'expense_account_id' => $request->expense_account_id,
                'amount' => $request->amount,
                'tax_amount' => $request->tax_amount ?? 0,
                'description' => $request->description,
                'receipt_image' => $receiptImagePath,
                'status' => 'PENDING',
                'created_by' => auth()->id() ?? 1,
            ]);
            
            // Update payable settlement status
            $totalExpenses = $payable->getTotalExpenses();
            if ($totalExpenses > 0 && $totalExpenses < $payable->total_amount) {
                $payable->update([
                    'settlement_status' => VendorInvoice::SETTLEMENT_PARTIALLY_SETTLED,
                    'settled_amount' => $totalExpenses
                ]);
            }
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Expense line created successfully',
                'data' => $expenseLine->load(['expenseAccount', 'creator'])
            ], 201);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to create expense line", [
                'payable_id' => $payableId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create expense line',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update an expense line
     */
    public function update(Request $request, string $payableId, string $lineId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'expense_date' => 'required|date',
            'vendor_name' => 'nullable|string|max:255',
            'receipt_number' => 'nullable|string|max:100',
            'category' => 'required|string|max:100',
            'expense_account_id' => 'required|exists:chart_of_accounts,id',
            'amount' => 'required|numeric|min:0.01',
            'tax_amount' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'receipt_image' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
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
            $expenseLine = PayableExpenseLine::where('id', $lineId)
                ->where('payable_id', $payableId)
                ->firstOrFail();
            
            // Can only edit pending or rejected lines
            if ($expenseLine->status === 'APPROVED') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot edit approved expense line'
                ], 403);
            }
            
            // Handle receipt image upload
            if ($request->hasFile('receipt_image')) {
                // Delete old image if exists
                if ($expenseLine->receipt_image) {
                    Storage::disk('public')->delete($expenseLine->receipt_image);
                }
                
                $file = $request->file('receipt_image');
                $receiptImagePath = $file->store('receipts', 'public');
                $expenseLine->receipt_image = $receiptImagePath;
            }
            
            // Update expense line
            $expenseLine->update([
                'expense_date' => $request->expense_date,
                'vendor_name' => $request->vendor_name,
                'receipt_number' => $request->receipt_number,
                'category' => $request->category,
                'expense_account_id' => $request->expense_account_id,
                'amount' => $request->amount,
                'tax_amount' => $request->tax_amount ?? 0,
                'description' => $request->description,
                'status' => 'PENDING', // Reset to pending on edit
            ]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Expense line updated successfully',
                'data' => $expenseLine->load(['expenseAccount', 'creator'])
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to update expense line", [
                'line_id' => $lineId,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update expense line',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete an expense line
     */
    public function destroy(string $payableId, string $lineId): JsonResponse
    {
        DB::beginTransaction();
        
        try {
            $expenseLine = PayableExpenseLine::where('id', $lineId)
                ->where('payable_id', $payableId)
                ->firstOrFail();
            
            // Can only delete pending or rejected lines
            if ($expenseLine->status === 'APPROVED') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete approved expense line'
                ], 403);
            }
            
            // Delete receipt image if exists
            if ($expenseLine->receipt_image) {
                Storage::disk('public')->delete($expenseLine->receipt_image);
            }
            
            $expenseLine->delete();
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Expense line deleted successfully'
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to delete expense line", [
                'line_id' => $lineId,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete expense line',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve an expense line
     */
    public function approve(Request $request, string $payableId, string $lineId): JsonResponse
    {
        DB::beginTransaction();
        
        try {
            $expenseLine = PayableExpenseLine::where('id', $lineId)
                ->where('payable_id', $payableId)
                ->firstOrFail();
            
            if ($expenseLine->status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only pending expense lines can be approved'
                ], 400);
            }
            
            $expenseLine->update([
                'status' => 'APPROVED',
                'approved_by' => auth()->id() ?? 1,
                'approved_at' => now(),
            ]);
            
            // Update payable settlement tracking
            $payable = $expenseLine->payable;
            $totalExpenses = $payable->getTotalExpenses();
            $payable->update(['settled_amount' => $totalExpenses]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Expense line approved successfully',
                'data' => $expenseLine->load(['expenseAccount', 'approver'])
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to approve expense line", [
                'line_id' => $lineId,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve expense line',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject an expense line
     */
    public function reject(Request $request, string $payableId, string $lineId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'rejection_reason' => 'required|string|max:500',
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
            $expenseLine = PayableExpenseLine::where('id', $lineId)
                ->where('payable_id', $payableId)
                ->firstOrFail();
            
            if ($expenseLine->status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'Only pending expense lines can be rejected'
                ], 400);
            }
            
            $expenseLine->update([
                'status' => 'REJECTED',
                'approved_by' => auth()->id() ?? 1,
                'approved_at' => now(),
                'rejection_reason' => $request->rejection_reason,
            ]);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Expense line rejected successfully',
                'data' => $expenseLine->load(['expenseAccount', 'approver'])
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to reject expense line", [
                'line_id' => $lineId,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject expense line',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}

