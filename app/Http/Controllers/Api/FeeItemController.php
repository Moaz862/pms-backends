<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FeeItem;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class FeeItemController extends Controller
{
    /**
     * Display a listing of fee items.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = FeeItem::query();

            // Filter by active status
            if ($request->has('active')) {
                $query->where('is_active', $request->boolean('active'));
            }

            // Search by name or account code
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('account_code', 'like', "%{$search}%")
                      ->orWhere('account_name', 'like', "%{$search}%");
                });
            }

            $feeItems = $query->orderBy('name')->get();

            // Add usage statistics if requested (default: always include)
            if ($request->get('with_usage', true)) {
                $feeItems = $feeItems->map(function($item) {
                    // Count usage in financial vouchers (receipts)
                    // fee_item column contains the fee item name
                    $voucherCount = \DB::table('financial_vouchers')
                        ->where('fee_item', 'like', '%' . $item->name . '%')
                        ->count();
                    
                    $item->usage_count = $voucherCount;
                    return $item;
                });
            }

            return response()->json([
                'success' => true,
                'data' => $feeItems
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch fee items', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch fee items',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created fee item.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:fee_items,name',
            'account_code' => 'required|string|max:10',
            'account_name' => 'required|string|max:255',
            'belongs_to' => 'nullable|string|in:LANDLORD,MANAGEMENT',
            'default_account_role' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $feeItem = FeeItem::create([
                'name' => $request->name,
                'account_code' => $request->account_code,
                'account_name' => $request->account_name,
                'belongs_to' => $request->input('belongs_to', 'LANDLORD'),
                'default_account_role' => $request->input('default_account_role'),
                'is_active' => $request->input('is_active', true),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Fee item created successfully',
                'data' => $feeItem
            ], 201);

        } catch (\Exception $e) {
            Log::error('Failed to create fee item', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create fee item',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified fee item.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $feeItem = FeeItem::findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $feeItem
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Fee item not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified fee item.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255|unique:fee_items,name,' . $id,
            'account_code' => 'sometimes|required|string|max:10',
            'account_name' => 'sometimes|required|string|max:255',
            'belongs_to' => 'nullable|string|in:LANDLORD,MANAGEMENT',
            'default_account_role' => 'nullable|string|max:255',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $feeItem = FeeItem::findOrFail($id);

            $updateData = $request->only(['name', 'account_code', 'account_name', 'belongs_to', 'default_account_role', 'is_active']);
            $feeItem->update($updateData);

            return response()->json([
                'success' => true,
                'message' => 'Fee item updated successfully',
                'data' => $feeItem
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to update fee item', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update fee item',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified fee item.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $feeItem = FeeItem::findOrFail($id);
            $feeItem->delete();

            return response()->json([
                'success' => true,
                'message' => 'Fee item deleted successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to delete fee item', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete fee item',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
