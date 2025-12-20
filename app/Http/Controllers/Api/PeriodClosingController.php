<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Period;
use App\Models\JournalEntry;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class PeriodClosingController extends Controller
{
    /**
     * List all periods
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Period::with(['closedBy', 'reopenedBy', 'branch']);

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
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('period_type')) {
                $query->where('period_type', $request->period_type);
            }

            if ($request->has('fiscal_year')) {
                $query->whereYear('start_date', $request->fiscal_year);
            }

            if ($request->has('branch_id')) {
                $query->where('branch_id', $request->branch_id);
            }

            $periods = $query->orderBy('start_date', 'desc')->paginate($request->get('per_page', 20));

            return response()->json([
                'success' => true,
                'data' => $periods
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch periods', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch periods',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create a new period
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'period_name' => 'required|string|max:255',
            'period_type' => 'required|in:MONTH,QUARTER,YEAR',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'branch_id' => 'nullable|exists:branches,id',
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

            // Check for overlapping periods
            $overlapping = Period::where('branch_id', $request->branch_id)
                ->where(function($q) use ($request) {
                    $q->whereBetween('start_date', [$request->start_date, $request->end_date])
                      ->orWhereBetween('end_date', [$request->start_date, $request->end_date])
                      ->orWhere(function($q2) use ($request) {
                          $q2->where('start_date', '<=', $request->start_date)
                             ->where('end_date', '>=', $request->end_date);
                      });
                })
                ->exists();

            if ($overlapping) {
                return response()->json([
                    'success' => false,
                    'message' => 'Period overlaps with an existing period'
                ], 422);
            }

            $period = Period::create([
                'period_name' => $request->period_name,
                'period_type' => $request->period_type,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'status' => 'OPEN',
                'branch_id' => $request->branch_id,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Period created successfully',
                'data' => $period->load(['branch'])
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create period', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create period',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Close a period
     */
    public function close(Request $request, $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $period = Period::findOrFail($id);

            if ($period->isClosed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Period is already closed'
                ], 422);
            }

            // Check for unposted journal entries in this period
            $unpostedEntries = JournalEntry::whereBetween('entry_date', [$period->start_date, $period->end_date])
                ->where('is_posted', false)
                ->count();

            if ($unpostedEntries > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot close period. There are {$unpostedEntries} unposted journal entries in this period."
                ], 422);
            }

            // Set status to CLOSING first
            $period->update([
                'status' => 'CLOSING'
            ]);

            // Perform closing calculations (opening balances, etc.)
            // This is where you would calculate opening balances for the next period

            // Mark as closed
            $period->update([
                'status' => 'CLOSED',
                'closed_by' => auth()->id(),
                'closed_at' => now(),
                'closing_notes' => $request->closing_notes,
            ]);

            DB::commit();

            Log::info('Period closed', [
                'period_id' => $period->id,
                'period_name' => $period->period_name,
                'closed_by' => auth()->id()
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Period closed successfully',
                'data' => $period->load(['closedBy', 'branch'])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to close period', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to close period',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reopen a closed period
     */
    public function reopen(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reopening_reason' => 'required|string|min:10',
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

            $period = Period::findOrFail($id);

            if (!$period->isClosed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Period is not closed'
                ], 422);
            }

            $period->update([
                'status' => 'OPEN',
                'reopened_by' => auth()->id(),
                'reopened_at' => now(),
                'reopening_reason' => $request->reopening_reason,
            ]);

            DB::commit();

            Log::warning('Period reopened', [
                'period_id' => $period->id,
                'period_name' => $period->period_name,
                'reopened_by' => auth()->id(),
                'reason' => $request->reopening_reason
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Period reopened successfully',
                'data' => $period->load(['reopenedBy', 'branch'])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to reopen period', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to reopen period',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get period for a specific date
     */
    public function getPeriodForDate(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $date = Carbon::parse($request->date);
            $query = Period::forDate($date);

            if ($request->branch_id) {
                $query->where('branch_id', $request->branch_id);
            }

            $period = $query->first();

            if (!$period) {
                return response()->json([
                    'success' => false,
                    'message' => 'No period found for the specified date'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'data' => $period->load(['branch'])
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to get period for date', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to get period',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
