<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PettyCashFund;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PettyCashFundsController extends Controller
{
    /**
     * Display a listing of petty cash funds
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = PettyCashFund::with(['custodian', 'glAccount']);

            // Filter by status
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            // Filter by custodian
            if ($request->has('custodian_id')) {
                $query->where('custodian_id', $request->custodian_id);
            }

            // Get results
            $funds = $query->orderBy('created_at', 'desc')->get();

            return response()->json([
                'success' => true,
                'data' => $funds
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch petty cash funds', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch petty cash funds',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a new petty cash fund
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'fund_name' => 'required|string|max:255',
            'custodian_id' => 'required|exists:users,id',
            'initial_amount' => 'required|numeric|min:0',
            'max_limit' => 'nullable|numeric|min:0',
            'location' => 'nullable|string|max:100',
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

            $fund = PettyCashFund::create([
                'fund_name' => $request->fund_name,
                'custodian_id' => $request->custodian_id,
                'initial_amount' => $request->initial_amount,
                'current_balance' => $request->initial_amount,
                'max_limit' => $request->max_limit ?? 20000.00,
                'location' => $request->location,
                'status' => 'ACTIVE',
                'created_by' => auth()->id(),
            ]);

            $fund->load(['custodian', 'glAccount']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Petty cash fund created successfully',
                'data' => $fund
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to create petty cash fund', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create petty cash fund',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified petty cash fund
     */
    public function show($id): JsonResponse
    {
        try {
            $fund = PettyCashFund::with(['custodian', 'glAccount', 'replenishments', 'expenses'])
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $fund
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Petty cash fund not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified petty cash fund
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'fund_name' => 'sometimes|string|max:255',
            'custodian_id' => 'sometimes|exists:users,id',
            'max_limit' => 'sometimes|numeric|min:0',
            'location' => 'nullable|string|max:100',
            'status' => 'sometimes|in:ACTIVE,INACTIVE,CLOSED',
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

            $fund = PettyCashFund::findOrFail($id);

            $fund->update(array_merge(
                $request->only(['fund_name', 'custodian_id', 'max_limit', 'location', 'status']),
                ['updated_by' => auth()->id()]
            ));

            $fund->load(['custodian', 'glAccount']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Petty cash fund updated successfully',
                'data' => $fund
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Failed to update petty cash fund', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update petty cash fund',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified petty cash fund
     */
    public function destroy($id): JsonResponse
    {
        try {
            $fund = PettyCashFund::findOrFail($id);

            // Check if fund has balance
            if ($fund->current_balance > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete fund with balance. Please transfer or spend the remaining balance first.'
                ], 400);
            }

            $fund->delete();

            return response()->json([
                'success' => true,
                'message' => 'Petty cash fund deleted successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to delete petty cash fund', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete petty cash fund',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}

