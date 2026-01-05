<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VendorInvoice;
use App\Models\Contact;
use App\Models\ChartOfAccount;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class VendorInvoiceController extends Controller
{
    /**
     * Display a listing of vendor invoices
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = VendorInvoice::with(['vendor', 'property', 'unit', 'expenseAccount', 'payableAccount', 'creator', 'approver']);
            
            // Apply branch filtering
            if ($user && !$user->isSuperAdmin()) {
                $accessibleBranchIds = $user->getAccessibleBranchIds();
                if (empty($accessibleBranchIds)) {
                    return response()->json([
                        'success' => true,
                        'data' => []
                    ]);
                }
                $query->whereIn('branch_id', $accessibleBranchIds);
            }

            // Filters
            if ($request->has('vendor_id')) {
                $query->where('vendor_id', $request->vendor_id);
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('approval_status')) {
                $query->where('approval_status', $request->approval_status);
            }

            if ($request->has('category')) {
                $query->where('category', $request->category);
            }

            if ($request->has('property_id')) {
                $query->where('property_id', $request->property_id);
            }

            if ($request->has('start_date')) {
                $query->whereDate('invoice_date', '>=', $request->start_date);
            }

            if ($request->has('end_date')) {
                $query->whereDate('invoice_date', '<=', $request->end_date);
            }

            // Unpaid filter
            if ($request->has('unpaid') && $request->unpaid) {
                $query->unpaid();
            }

            // Overdue filter
            if ($request->has('overdue') && $request->overdue) {
                $query->overdue();
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('invoice_number', 'like', "%{$search}%")
                      ->orWhere('vendor_invoice_ref', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhereHas('vendor', function($vendorQuery) use ($search) {
                          $vendorQuery->where('name', 'like', "%{$search}%");
                      });
                });
            }

            // Sorting
            $sortField = $request->get('sort_by', 'invoice_date');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortField, $sortOrder);

            $perPage = $request->get('per_page', 20);
            $invoices = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $invoices
            ]);

        } catch (\Exception $e) {
            \Log::error('Failed to fetch vendor invoices', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch vendor invoices',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created vendor invoice
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'vendor_id' => 'nullable|exists:contacts,id',
            'payable_type' => 'nullable|string',
            'payee_id' => 'nullable|integer',
            'payee_type' => 'nullable|string',
            'payee_name' => 'nullable|string',
            'invoice_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:invoice_date',
            'subtotal_amount' => 'required|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'total_amount' => 'required|numeric|min:0',
            'category' => 'required|in:MAINTENANCE,UTILITIES,INSURANCE,LEGAL,MANAGEMENT,SUPPLIES,SERVICES,CONTRACTOR,OTHER',
            'expense_account_id' => 'nullable|exists:chart_of_accounts,id',
            'payable_account_id' => 'nullable|exists:chart_of_accounts,id',
            'description' => 'nullable|string',
            'notes' => 'nullable|string',
            'payment_terms' => 'nullable|string',
            'property_id' => 'nullable|exists:properties,id',
            'unit_id' => 'nullable|exists:units,id',
            'priority' => 'nullable|in:LOW,MEDIUM,HIGH,URGENT',
            'vendor_invoice_ref' => 'nullable|string|max:255',
            'received_date' => 'nullable|date',
            'tax_type' => 'nullable|string',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'withholding_tax_amount' => 'nullable|numeric|min:0',
            'requires_settlement' => 'nullable|boolean',
            'settlement_status' => 'nullable|string',
            'approval_status' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $data = $request->all();
            $data['invoice_number'] = VendorInvoice::generateInvoiceNumber();
            $data['status'] = VendorInvoice::STATUS_DRAFT;
            $data['approval_status'] = VendorInvoice::APPROVAL_PENDING;
            $data['paid_amount'] = 0;
            $data['outstanding_amount'] = $data['total_amount'];
            $data['created_by'] = auth()->id() ?? 1; // Fallback to user ID 1 if not authenticated
            $data['branch_id'] = $data['branch_id'] ?? $this->getBranchIdForInvoice($data['property_id'] ?? null);

            // Removed automatic vendor payable account assignment
            // Accountant must manually select payable_account_id from Chart of Accounts

            $invoice = VendorInvoice::create($data);
            
            // Load relationships (vendor might be null for employee advances)
            $invoice->load(['property', 'unit', 'expenseAccount', 'payableAccount', 'creator']);
            if ($invoice->vendor_id) {
                $invoice->load('vendor');
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Vendor invoice created successfully',
                'data' => $invoice
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to create vendor invoice', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create vendor invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified vendor invoice
     */
    public function show($id): JsonResponse
    {
        try {
            $invoice = VendorInvoice::with([
                'vendor',
                'property',
                'unit',
                'contract',
                'expenseAccount',
                'payableAccount',
                'creator',
                'updater',
                'approver',
                'branch',
                'journalEntry.lines',
                'invoicePayments.payment',
                'payments'
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $invoice
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Vendor invoice not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified vendor invoice
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'vendor_id' => 'sometimes|exists:contacts,id',
            'invoice_date' => 'sometimes|date',
            'due_date' => 'sometimes|date',
            'subtotal_amount' => 'sometimes|numeric|min:0',
            'tax_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'total_amount' => 'sometimes|numeric|min:0',
            'category' => 'sometimes|in:MAINTENANCE,UTILITIES,INSURANCE,LEGAL,MANAGEMENT,SUPPLIES,SERVICES,CONTRACTOR,OTHER',
            'expense_account_id' => 'sometimes|exists:chart_of_accounts,id',
            'description' => 'nullable|string',
            'notes' => 'nullable|string',
            'priority' => 'nullable|in:LOW,MEDIUM,HIGH,URGENT',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $invoice = VendorInvoice::findOrFail($id);

            if (!$invoice->canEdit()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot edit invoice in current status'
                ], 403);
            }

            DB::beginTransaction();

            $data = $request->all();
            $data['updated_by'] = auth()->id();

            $invoice->update($data);
            
            // Load relationships (vendor might be null for employee advances)
            $invoice->load(['property', 'unit', 'expenseAccount', 'payableAccount']);
            if ($invoice->vendor_id) {
                $invoice->load('vendor');
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Vendor invoice updated successfully',
                'data' => $invoice
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to update vendor invoice', [
                'error' => $e->getMessage(),
                'invoice_id' => $id
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update vendor invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified vendor invoice
     */
    public function destroy($id): JsonResponse
    {
        try {
            $invoice = VendorInvoice::findOrFail($id);

            if (!$invoice->canEdit()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete invoice in current status'
                ], 403);
            }

            if ($invoice->paid_amount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete invoice with payments'
                ], 403);
            }

            $invoice->delete();

            return response()->json([
                'success' => true,
                'message' => 'Vendor invoice deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete vendor invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Submit invoice for approval
     */
    public function submitForApproval($id): JsonResponse
    {
        try {
            $invoice = VendorInvoice::findOrFail($id);

            if (!$invoice->submitForApproval()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot submit invoice in current status'
                ], 400);
            }

            return response()->json([
                'success' => true,
                'message' => 'Invoice submitted for approval',
                'data' => $invoice
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve invoice
     */
    public function approve(Request $request, $id): JsonResponse
    {
        $request->validate([
            'remarks' => 'nullable|string'
        ]);

        try {
            DB::beginTransaction();

            $invoice = VendorInvoice::findOrFail($id);

            if (!$invoice->approve(auth()->id(), $request->remarks)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot approve invoice in current status'
                ], 400);
            }

            DB::commit();

            // Load relationships (vendor might be null for employee advances)
            $invoice->load(['journalEntry.lines']);
            if ($invoice->vendor_id) {
                $invoice->load('vendor');
            }

            return response()->json([
                'success' => true,
                'message' => 'Invoice approved successfully',
                'data' => $invoice
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Failed to approve invoice', [
                'error' => $e->getMessage(),
                'invoice_id' => $id
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to approve invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject invoice
     */
    public function reject(Request $request, $id): JsonResponse
    {
        $request->validate([
            'remarks' => 'required|string'
        ]);

        try {
            $invoice = VendorInvoice::findOrFail($id);

            if (!$invoice->reject(auth()->id(), $request->remarks)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot reject invoice in current status'
                ], 400);
            }

            return response()->json([
                'success' => true,
                'message' => 'Invoice rejected',
                'data' => $invoice
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject invoice',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get unpaid invoices for a vendor
     */
    public function getUnpaidForVendor(Request $request, $vendorId): JsonResponse
    {
        try {
            $invoices = VendorInvoice::where('vendor_id', $vendorId)
                ->unpaid()
                ->with(['property', 'unit'])
                ->orderBy('due_date', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $invoices
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch unpaid invoices',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Helper method to get branch ID for invoice
     */
    private function getBranchIdForInvoice($propertyId = null): int
    {
        if ($propertyId) {
            $property = \App\Models\Property::find($propertyId);
            if ($property && $property->branch_id) {
                return $property->branch_id;
            }
        }
        
        // Default to user's first accessible branch
        $user = auth()->user();
        if ($user) {
            $branchIds = $user->getAccessibleBranchIds();
            if (!empty($branchIds)) {
                return $branchIds[0];
            }
        }
        
        return 1; // Fallback to default branch
    }

    // ========================================
    // SETTLEMENT ENDPOINTS (EMPLOYEE ADVANCES)
    // ========================================

    /**
     * Submit advance for settlement
     * This finalizes all approved expense lines and creates settlement journal entry
     */
    public function settleAdvance(Request $request, string $id): JsonResponse
    {
        DB::beginTransaction();
        
        try {
            $advance = VendorInvoice::findOrFail($id);
            
            // Validate it's an employee advance
            if (!$advance->isEmployeeAdvance()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only employee advances can be settled'
                ], 400);
            }
            
            // Check if can be settled
            if (!$advance->canBeSettled()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Advance cannot be settled. Status: ' . $advance->settlement_status
                ], 400);
            }
            
            // Check if there are approved expense lines
            $approvedLines = $advance->expenseLines()->where('status', 'APPROVED')->count();
            if ($approvedLines === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'No approved expense lines found. Please approve at least one expense line before settling.'
                ], 400);
            }
            
            // Create settlement journal entry via AccountingService
            $accountingService = app(\App\Services\AccountingService::class);
            $journalEntry = $accountingService->createAdvanceSettlementJournalEntry($advance);
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'Advance settled successfully',
                'data' => [
                    'advance' => $advance->fresh(['expenseLines', 'settlementJournalEntry']),
                    'journal_entry' => $journalEntry->load('lines')
                ]
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error("Failed to settle advance", [
                'advance_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to settle advance',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get settlement summary for an advance
     */
    public function getSettlementSummary(string $id): JsonResponse
    {
        try {
            $advance = VendorInvoice::with([
                'expenseLines.expenseAccount',
                'expenseLines.approver'
            ])->findOrFail($id);
            
            if (!$advance->isEmployeeAdvance()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only employee advances have settlement summaries'
                ], 400);
            }
            
            $expenseLines = $advance->expenseLines;
            
            $summary = [
                // Advance details
                'invoice_number' => $advance->invoice_number,
                'payee_name' => $advance->payee_name,
                'employee_name' => $advance->payee_name,
                'approval_status' => $advance->approval_status,
                'status' => $advance->status,
                'invoice_date' => $advance->invoice_date,
                'due_date' => $advance->due_date,
                'category' => $advance->category,
                
                // Settlement amounts
                'advance_amount' => $advance->total_amount,
                'total_expenses' => $advance->getTotalExpenses(),
                'expected_cash_return' => $advance->getExpectedCashReturn(),
                'settlement_status' => $advance->settlement_status,
                
                // Expense lines summary
                'expense_lines' => [
                    'total' => $expenseLines->count(),
                    'approved' => $expenseLines->where('status', 'APPROVED')->count(),
                    'pending' => $expenseLines->where('status', 'PENDING')->count(),
                    'rejected' => $expenseLines->where('status', 'REJECTED')->count(),
                ],
                'can_settle' => $advance->canBeSettled(),
                'expense_lines_detail' => $expenseLines
            ];
            
            return response()->json([
                'success' => true,
                'data' => $summary
            ]);
            
        } catch (\Exception $e) {
            \Log::error("Failed to get settlement summary", [
                'advance_id' => $id,
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to get settlement summary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get advances requiring settlement (for dashboard/reports)
     */
    public function getPendingSettlements(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = VendorInvoice::employeeAdvances()
                ->pendingSettlement()
                ->with(['expenseLines', 'creator']);
            
            // Apply branch filtering
            if ($user && !$user->isSuperAdmin()) {
                $accessibleBranchIds = $user->getAccessibleBranchIds();
                if (empty($accessibleBranchIds)) {
                    return response()->json([
                        'success' => true,
                        'data' => []
                    ]);
                }
                $query->whereIn('branch_id', $accessibleBranchIds);
            }
            
            // Filter by employee if requested
            if ($request->has('payee_id')) {
                $query->where('payee_id', $request->payee_id);
            }
            
            $advances = $query->orderBy('invoice_date', 'asc')->get();
            
            // Enrich with summary data
            $advances = $advances->map(function($advance) {
                return [
                    'id' => $advance->id,
                    'invoice_number' => $advance->invoice_number,
                    'payee_name' => $advance->payee_name,
                    'invoice_date' => $advance->invoice_date,
                    'total_amount' => $advance->total_amount,
                    'total_expenses' => $advance->getTotalExpenses(),
                    'expected_return' => $advance->getExpectedCashReturn(),
                    'settlement_status' => $advance->settlement_status,
                    'expense_lines_count' => $advance->expenseLines->count(),
                    'approved_lines_count' => $advance->expenseLines->where('status', 'APPROVED')->count(),
                    'pending_lines_count' => $advance->expenseLines->where('status', 'PENDING')->count(),
                ];
            });
            
            return response()->json([
                'success' => true,
                'data' => $advances
            ]);
            
        } catch (\Exception $e) {
            \Log::error("Failed to get pending settlements", [
                'error' => $e->getMessage()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to get pending settlements',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}

