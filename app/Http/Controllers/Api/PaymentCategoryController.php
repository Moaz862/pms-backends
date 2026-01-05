<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentCategory;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class PaymentCategoryController extends Controller
{
    /**
     * Display a listing of payment categories.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = PaymentCategory::query();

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

            $paymentCategories = $query->orderBy('name')->get();

            return response()->json([
                'success' => true,
                'data' => $paymentCategories
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch payment categories', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payment categories',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created payment category.
     */
    /**
     * Store a newly created payment category.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:payment_categories,name',
            'account_code' => 'required|string|max:10',
            'account_name' => 'required|string|max:255',
            'routing_type' => 'nullable|in:PAYABLE,PAYOUT',
            'payable_type' => 'nullable|in:VENDOR_INVOICE,OWNER_DISTRIBUTION,TENANT_REFUND,EMPLOYEE_ADVANCE',
            'requires_settlement' => 'boolean',
            'description' => 'nullable|string',
            'display_order' => 'integer',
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
            $paymentCategory = PaymentCategory::create([
                'name' => $request->name,
                'account_code' => $request->account_code,
                'account_name' => $request->account_name,
                'routing_type' => $request->routing_type ?? 'PAYOUT',
                'payable_type' => $request->payable_type,
                'requires_settlement' => $request->boolean('requires_settlement'),
                'description' => $request->description,
                'display_order' => $request->display_order ?? 0,
                'is_active' => $request->boolean('is_active', true),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Payment category created successfully',
                'data' => $paymentCategory
            ], 201);

        } catch (\Exception $e) {
            Log::error('Failed to create payment category', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create payment category',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified payment category.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $paymentCategory = PaymentCategory::findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $paymentCategory
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Payment category not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified payment category.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255|unique:payment_categories,name,' . $id,
            'account_code' => 'sometimes|required|string|max:10',
            'account_name' => 'sometimes|required|string|max:255',
            'routing_type' => 'nullable|in:PAYABLE,PAYOUT',
            'payable_type' => 'nullable|in:VENDOR_INVOICE,OWNER_DISTRIBUTION,TENANT_REFUND,EMPLOYEE_ADVANCE',
            'requires_settlement' => 'boolean',
            'description' => 'nullable|string',
            'display_order' => 'integer',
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
            $paymentCategory = PaymentCategory::findOrFail($id);

            // Use only() to get validated fields that are present in the request
            // This prevents overwriting fields with null if they are not provided (though update usually uses all fields from form)
            // But we specifically want to capture the new fields now.
            $updateData = $request->only([
                'name', 
                'account_code', 
                'account_name', 
                'routing_type',
                'payable_type',
                'requires_settlement',
                'description',
                'display_order',
                'is_active'
            ]);
            
            // Handle booleans explicitly if needed, but only if present in request (update usually sends everything)
            if ($request->has('requires_settlement')) {
                $updateData['requires_settlement'] = $request->boolean('requires_settlement');
            }
            if ($request->has('is_active')) {
                $updateData['is_active'] = $request->boolean('is_active');
            }

            $paymentCategory->update($updateData);

            return response()->json([
                'success' => true,
                'message' => 'Payment category updated successfully',
                'data' => $paymentCategory
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to update payment category', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update payment category',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified payment category.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $paymentCategory = PaymentCategory::findOrFail($id);
            $paymentCategory->delete();

            return response()->json([
                'success' => true,
                'message' => 'Payment category deleted successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to delete payment category', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete payment category',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
