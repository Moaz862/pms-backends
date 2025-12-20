<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Bank;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class BankController extends Controller
{
    /**
     * Get all banks
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Bank::query();

            // Filter by active status
            if ($request->has('active')) {
                $query->where('is_active', filter_var($request->active, FILTER_VALIDATE_BOOLEAN));
            }

            // Search
            if ($request->has('search')) {
                $query->where('name', 'like', '%' . $request->search . '%');
            }

            $banks = $query->orderBy('name')->get();

            return response()->json([
                'success' => true,
                'data' => $banks
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch banks',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create bank (Super Admin only)
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:banks,name',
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
            $bank = Bank::create([
                'name' => $request->name,
                'is_active' => $request->has('is_active') ? $request->is_active : true,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Bank created successfully',
                'data' => $bank
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create bank',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update bank (Super Admin only)
     */
    public function update(Request $request, $id): JsonResponse
    {
        $bank = Bank::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => 'string|max:255|unique:banks,name,' . $id,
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
            $bank->update($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Bank updated successfully',
                'data' => $bank
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update bank',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete bank (Super Admin only)
     */
    public function destroy($id): JsonResponse
    {
        try {
            $bank = Bank::findOrFail($id);
            
            // Check if bank is used in bank accounts
            $bankAccountsCount = \App\Models\BankAccount::where('bank_name', $bank->name)->count();
            if ($bankAccountsCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete bank that is used in bank accounts'
                ], 400);
            }

            $bank->delete();

            return response()->json([
                'success' => true,
                'message' => 'Bank deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete bank',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}

