<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PaymentController extends Controller
{
    /**
     * Display a listing of payments
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Payment::with(['contract', 'tenant', 'property']);

            // Apply search filter
            if ($request->has('search') && $request->search) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('contract_reference', 'like', "%{$search}%")
                      ->orWhere('tenant_name', 'like', "%{$search}%")
                      ->orWhere('property_name', 'like', "%{$search}%")
                      ->orWhere('fee_item', 'like', "%{$search}%")
                      ->orWhere('receipt_number', 'like', "%{$search}%");
                });
            }

            // Apply status filter
            if ($request->has('status') && $request->status && $request->status !== 'ALL') {
                $query->where('status', $request->status);
            }

            // Apply payment method filter
            if ($request->has('payment_method') && $request->payment_method && $request->payment_method !== 'ALL') {
                $query->where('payment_method', $request->payment_method);
            }

            // Apply date range filter
            if ($request->has('payment_date_start') && $request->payment_date_start) {
                $query->whereDate('payment_date', '>=', $request->payment_date_start);
            }
            if ($request->has('payment_date_end') && $request->payment_date_end) {
                $query->whereDate('payment_date', '<=', $request->payment_date_end);
            }

            // Apply sorting
            $sortBy = $request->get('sort_by', 'payment_date');
            $sortDirection = $request->get('sort_direction', 'desc');
            $query->orderBy($sortBy, $sortDirection);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $payments = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $payments->items(),
                'pagination' => [
                    'current_page' => $payments->currentPage(),
                    'last_page' => $payments->lastPage(),
                    'per_page' => $payments->perPage(),
                    'total' => $payments->total(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch payments',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified payment
     */
    public function show(string $id): JsonResponse
    {
        try {
            $payment = Payment::with(['contract', 'tenant', 'property'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $payment
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Payment not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified payment
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $payment = Payment::findOrFail($id);
            $payment->update($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Payment updated successfully',
                'data' => $payment->fresh()
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update payment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified payment
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $payment = Payment::findOrFail($id);
            $payment->delete();

            return response()->json([
                'success' => true,
                'message' => 'Payment deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete payment',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
