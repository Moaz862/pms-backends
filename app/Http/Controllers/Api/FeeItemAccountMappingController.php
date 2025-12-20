<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FeeItemAccountMapping;
use App\Models\ChartOfAccount;
use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class FeeItemAccountMappingController extends Controller
{
    /**
     * Get all fee item account mappings
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = FeeItemAccountMapping::with(['chartOfAccount', 'branch', 'createdBy', 'updatedBy']);

            // Filter by branch if provided
            if ($request->has('branch_id')) {
                $query->where('branch_id', $request->branch_id);
            }

            // Filter by active status
            if ($request->has('is_active')) {
                $query->where('is_active', $request->boolean('is_active'));
            }

            $mappings = $query->orderBy('fee_item')->get();

            return response()->json([
                'success' => true,
                'data' => $mappings,
                'fee_items' => FeeItemAccountMapping::FEE_ITEMS,
            ]);
        } catch (\Exception $e) {
            Log::error('FeeItemAccountMapping index error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch fee item mappings',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a new fee item account mapping
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'fee_item' => 'required|string|max:100',
                'account_code' => 'required|string|max:20',
                'chart_of_account_id' => 'nullable|exists:chart_of_accounts,id',
                'branch_id' => 'required|exists:branches,id',
                'description' => 'nullable|string|max:255',
                'is_active' => 'boolean',
            ]);

            // Check for duplicate
            $existing = FeeItemAccountMapping::where('fee_item', $validated['fee_item'])
                ->where('branch_id', $validated['branch_id'])
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'A mapping for this fee item already exists for this branch',
                ], 422);
            }

            // If chart_of_account_id not provided, try to find it from account_code
            if (empty($validated['chart_of_account_id']) && !empty($validated['account_code'])) {
                $coa = ChartOfAccount::where('account_code', $validated['account_code'])
                    ->where('branch_id', $validated['branch_id'])
                    ->first();
                if ($coa) {
                    $validated['chart_of_account_id'] = $coa->id;
                }
            }

            $validated['created_by'] = auth()->id();
            $validated['updated_by'] = auth()->id();

            $mapping = FeeItemAccountMapping::create($validated);
            $mapping->load(['chartOfAccount', 'branch']);

            Log::info('Fee item mapping created', [
                'id' => $mapping->id,
                'fee_item' => $mapping->fee_item,
                'account_code' => $mapping->account_code,
                'branch_id' => $mapping->branch_id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Fee item mapping created successfully',
                'data' => $mapping,
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('FeeItemAccountMapping store error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create fee item mapping',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update a fee item account mapping
     */
    public function update(Request $request, $id): JsonResponse
    {
        try {
            $mapping = FeeItemAccountMapping::findOrFail($id);

            $validated = $request->validate([
                'fee_item' => 'sometimes|string|max:100',
                'account_code' => 'sometimes|string|max:20',
                'chart_of_account_id' => 'nullable|exists:chart_of_accounts,id',
                'branch_id' => 'sometimes|exists:branches,id',
                'description' => 'nullable|string|max:255',
                'is_active' => 'boolean',
            ]);

            // Check for duplicate if fee_item or branch_id is changing
            if (isset($validated['fee_item']) || isset($validated['branch_id'])) {
                $feeItem = $validated['fee_item'] ?? $mapping->fee_item;
                $branchId = $validated['branch_id'] ?? $mapping->branch_id;

                $existing = FeeItemAccountMapping::where('fee_item', $feeItem)
                    ->where('branch_id', $branchId)
                    ->where('id', '!=', $id)
                    ->first();

                if ($existing) {
                    return response()->json([
                        'success' => false,
                        'message' => 'A mapping for this fee item already exists for this branch',
                    ], 422);
                }
            }

            // If account_code is changing, try to update chart_of_account_id
            if (isset($validated['account_code'])) {
                $branchId = $validated['branch_id'] ?? $mapping->branch_id;
                $coa = ChartOfAccount::where('account_code', $validated['account_code'])
                    ->where('branch_id', $branchId)
                    ->first();
                if ($coa) {
                    $validated['chart_of_account_id'] = $coa->id;
                }
            }

            $validated['updated_by'] = auth()->id();

            $mapping->update($validated);
            $mapping->load(['chartOfAccount', 'branch']);

            Log::info('Fee item mapping updated', [
                'id' => $mapping->id,
                'fee_item' => $mapping->fee_item,
                'account_code' => $mapping->account_code,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Fee item mapping updated successfully',
                'data' => $mapping,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Fee item mapping not found',
            ], 404);
        } catch (\Exception $e) {
            Log::error('FeeItemAccountMapping update error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to update fee item mapping',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete a fee item account mapping
     */
    public function destroy($id): JsonResponse
    {
        try {
            $mapping = FeeItemAccountMapping::findOrFail($id);
            
            Log::info('Fee item mapping deleted', [
                'id' => $mapping->id,
                'fee_item' => $mapping->fee_item,
            ]);

            $mapping->delete();

            return response()->json([
                'success' => true,
                'message' => 'Fee item mapping deleted successfully',
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Fee item mapping not found',
            ], 404);
        } catch (\Exception $e) {
            Log::error('FeeItemAccountMapping destroy error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete fee item mapping',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get list of available fee items for dropdown
     */
    public function getFeeItems(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => FeeItemAccountMapping::FEE_ITEMS,
        ]);
    }
}
