<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\ChartOfAccount;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class BudgetController extends Controller
{
    /**
     * List all budgets
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Budget::with(['account', 'approvedBy', 'createdByUser', 'branch']);

            // Apply branch filter
            $user = auth()->user();
            if ($user && !$user->isSuperAdmin()) {
                $accessibleBranchIds = $user->getAccessibleBranchIds();
                if (!empty($accessibleBranchIds)) {
                    $query->whereIn('branch_id', $accessibleBranchIds);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }

            // Filters
            if ($request->has('fiscal_year')) {
                $query->where('fiscal_year', $request->fiscal_year);
            }

            if ($request->has('period_type')) {
                $query->where('period_type', $request->period_type);
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('account_id')) {
                $query->where('account_id', $request->account_id);
            }

            if ($request->has('branch_id')) {
                $query->where('branch_id', $request->branch_id);
            }

            $budgets = $query->orderBy('fiscal_year', 'desc')
                ->orderBy('start_date', 'desc')
                ->paginate($request->get('per_page', 20));

            return response()->json([
                'success' => true,
                'data' => $budgets
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch budgets', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch budgets',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create a new budget
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'budget_name' => 'required|string|max:255',
            'budget_type' => 'required|in:INCOME,EXPENSE,BOTH',
            'period_type' => 'required|in:MONTH,QUARTER,YEAR',
            'fiscal_year' => 'required|integer|min:2000|max:2100',
            'period_number' => 'nullable|integer|min:1|max:12',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'account_id' => 'nullable|exists:chart_of_accounts,id',
            'branch_id' => 'nullable|exists:branches,id',
            'budgeted_amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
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

            $budget = Budget::create([
                'budget_name' => $request->budget_name,
                'budget_type' => $request->budget_type,
                'period_type' => $request->period_type,
                'fiscal_year' => $request->fiscal_year,
                'period_number' => $request->period_number,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'account_id' => $request->account_id,
                'branch_id' => $request->branch_id,
                'budgeted_amount' => $request->budgeted_amount,
                'notes' => $request->notes,
                'status' => 'DRAFT',
                'created_by' => auth()->id(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Budget created successfully',
                'data' => $budget->load(['account', 'branch', 'createdByUser'])
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create budget', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create budget',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve a budget
     */
    public function approve(Request $request, $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $budget = Budget::findOrFail($id);

            if ($budget->isApproved()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Budget is already approved'
                ], 422);
            }

            $budget->update([
                'status' => 'APPROVED',
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Budget approved successfully',
                'data' => $budget->fresh(['approvedBy'])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to approve budget', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve budget',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Activate a budget
     */
    public function activate($id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $budget = Budget::findOrFail($id);

            if (!$budget->isApproved()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Budget must be approved before activation'
                ], 422);
            }

            $budget->update([
                'status' => 'ACTIVE',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Budget activated successfully',
                'data' => $budget->fresh()
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to activate budget', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to activate budget',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get budget vs actual report
     */
    public function budgetVsActual(Request $request): JsonResponse
    {
        try {
            $fiscalYear = $request->input('fiscal_year', Carbon::now()->year);
            $periodType = $request->input('period_type', 'MONTH');
            $branchId = $request->input('branch_id');

            $query = Budget::where('fiscal_year', $fiscalYear)
                ->where('period_type', $periodType)
                ->where('status', 'ACTIVE');

            if ($branchId) {
                $query->where('branch_id', $branchId);
            }

            $budgets = $query->with(['account', 'branch'])->get();

            $reportData = [];

            foreach ($budgets as $budget) {
                $actualAmount = $budget->getActualAmount();
                $variance = $budget->getVariance();
                $variancePercentage = $budget->getVariancePercentage();

                $reportData[] = [
                    'budget_id' => $budget->id,
                    'budget_name' => $budget->budget_name,
                    'account_code' => $budget->account ? $budget->account->account_code : 'N/A',
                    'account_name' => $budget->account ? $budget->account->account_name : 'General',
                    'period' => $budget->period_name,
                    'start_date' => $budget->start_date->format('Y-m-d'),
                    'end_date' => $budget->end_date->format('Y-m-d'),
                    'budgeted_amount' => (float) $budget->budgeted_amount,
                    'actual_amount' => $actualAmount,
                    'variance' => $variance,
                    'variance_percentage' => $variancePercentage,
                    'status' => $variancePercentage > 10 ? 'OVER_BUDGET' : ($variancePercentage < -10 ? 'UNDER_BUDGET' : 'ON_TRACK'),
                ];
            }

            // Calculate totals
            $totals = [
                'total_budgeted' => array_sum(array_column($reportData, 'budgeted_amount')),
                'total_actual' => array_sum(array_column($reportData, 'actual_amount')),
                'total_variance' => array_sum(array_column($reportData, 'variance')),
            ];
            $totals['total_variance_percentage'] = $totals['total_budgeted'] > 0 
                ? ($totals['total_variance'] / $totals['total_budgeted']) * 100 
                : 0;

            return response()->json([
                'success' => true,
                'data' => $reportData,
                'totals' => $totals,
                'filters' => [
                    'fiscal_year' => $fiscalYear,
                    'period_type' => $periodType,
                    'branch_id' => $branchId,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to generate budget vs actual report', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate report',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
