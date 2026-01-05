<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContractUnit;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ContractUnitController extends Controller
{
    /**
     * Get contract units for a specific contract
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $contractId = $request->get('contract_id');
            
            if (!$contractId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contract ID is required'
                ], 400);
            }

            $contractUnits = ContractUnit::where('contract_id', $contractId)
                ->with(['unit', 'contract'])
                ->orderBy('is_primary', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $contractUnits
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch contract units',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
