<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PettyCashExpense;
use App\Models\PettyCashFund;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class PettyCashExpensesController extends Controller
{
    /**
     * Display a listing of expenses
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = PettyCashExpense::with(['fund', 'creator', 'approver']);

            // Apply filters
            if ($request->has('fund_id')) {
                $query->where('fund_id', $request->fund_id);
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('category')) {
                $query->where('category', $request->category);
            }

            if ($request->has('date_from')) {
                $query->where('expense_date', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->where('expense_date', '<=', $request->date_to);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('expense_number', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhere('receipt_number', 'like', "%{$search}%");
                });
            }

            // Pagination
            $perPage = $request->get('per_page', 15);
            $expenses = $query->orderBy('expense_date', 'desc')->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $expenses
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch expenses',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created expense
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'fund_id' => 'required|exists:petty_cash_funds,id',
            'expense_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'category' => 'required|in:OFFICE_SUPPLIES,MEALS,TRANSPORT,UTILITIES,MAINTENANCE,OTHER',
            'description' => 'required|string|max:1000',
            'receipt_number' => 'nullable|string|max:50',
            'receipt_file' => 'nullable|string|max:255',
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

            $fund = PettyCashFund::findOrFail($request->fund_id);

            // Check if fund has sufficient balance
            if (!$fund->hasSufficientBalance($request->amount)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Insufficient petty cash balance'
                ], 400);
            }

            $data = $request->all();
            $data['expense_number'] = PettyCashExpense::generateExpenseNumber();
            $data['created_by'] = auth()->id();

            $expense = PettyCashExpense::create($data);
            $expense->load(['fund', 'creator']);

            // Auto-approve if fund has sufficient balance
            if ($fund->hasSufficientBalance($request->amount)) {
                $expense->approve(auth()->user());
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Expense created successfully',
                'data' => $expense
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create expense',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified expense
     */
    public function show(string $id): JsonResponse
    {
        try {
            $expense = PettyCashExpense::with(['fund', 'creator', 'approver'])
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $expense
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Expense not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified expense
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'expense_date' => 'sometimes|date',
            'amount' => 'sometimes|numeric|min:0.01',
            'category' => 'sometimes|in:OFFICE_SUPPLIES,MEALS,TRANSPORT,UTILITIES,MAINTENANCE,OTHER',
            'description' => 'sometimes|string|max:1000',
            'receipt_number' => 'nullable|string|max:50',
            'receipt_file' => 'nullable|string|max:255',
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

            $expense = PettyCashExpense::findOrFail($id);

            // Only allow updates if expense is pending
            if ($expense->status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot update approved or rejected expense'
                ], 400);
            }

            $expense->update($request->all());
            $expense->load(['fund', 'creator', 'approver']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Expense updated successfully',
                'data' => $expense
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update expense',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve the specified expense
     */
    public function approve(string $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $expense = PettyCashExpense::findOrFail($id);

            if (!$expense->canBeApproved()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Expense cannot be approved'
                ], 400);
            }

            $expense->approve(auth()->user());
            $expense->load(['fund', 'creator', 'approver']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Expense approved successfully',
                'data' => $expense
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve expense',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject the specified expense
     */
    public function reject(string $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $expense = PettyCashExpense::findOrFail($id);

            if (!$expense->canBeRejected()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Expense cannot be rejected'
                ], 400);
            }

            $expense->reject();
            $expense->load(['fund', 'creator', 'approver']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Expense rejected successfully',
                'data' => $expense
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject expense',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified expense
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $expense = PettyCashExpense::findOrFail($id);

            // Only allow deletion if expense is pending
            if ($expense->status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete approved or rejected expense'
                ], 400);
            }

            $expense->delete();

            return response()->json([
                'success' => true,
                'message' => 'Expense deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete expense',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get expense categories
     */
    public function getCategories(): JsonResponse
    {
        $categories = [
            'OFFICE_SUPPLIES' => 'Office Supplies',
            'MEALS' => 'Meals',
            'TRANSPORT' => 'Transport',
            'UTILITIES' => 'Utilities',
            'MAINTENANCE' => 'Maintenance',
            'OTHER' => 'Other',
        ];

        return response()->json([
            'success' => true,
            'data' => $categories
        ]);
    }
}