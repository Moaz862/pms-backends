<?php

namespace App\Http\Controllers\API;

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
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:payment_categories,name',
            'account_code' => 'required|string|max:10',
            'account_name' => 'required|string|max:255',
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
                'is_active' => $request->input('is_active', true),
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

            $updateData = $request->only(['name', 'account_code', 'account_name', 'is_active']);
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
