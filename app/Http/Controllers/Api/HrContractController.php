<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\HrContract;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;

class HrContractController extends Controller
{
    /**
     * Display a listing of HR contracts
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = HrContract::query();
            
            // Apply city-based access control via employee relationship
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                if (empty($accessibleCityIds)) {
                    // User has no cities assigned, return empty result
                    return response()->json([
                        'success' => true,
                        'data' => [
                            'data' => [],
                            'current_page' => 1,
                            'last_page' => 1,
                            'per_page' => 15,
                            'total' => 0
                        ],
                        'message' => 'No HR contracts found'
                    ]);
                }
                
                // Filter HR contracts by employee's city_id
                $query->whereHas('employee', function($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
            }

            // Filter by employee
            if ($request->has('employee_id')) {
                $query->where('employee_id', $request->employee_id);
            }

            // Filter by department
            if ($request->has('department')) {
                $query->where('department', $request->department);
            }

            // Filter by visa status
            if ($request->has('visa_status')) {
                $query->where('visa_status', $request->visa_status);
            }

            // Filter by contract date range
            if ($request->has('contract_start_from')) {
                $query->where('contract_start_date', '>=', $request->contract_start_from);
            }

            if ($request->has('contract_end_to')) {
                $query->where('contract_end_date', '<=', $request->contract_end_to);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('employee_code', 'like', "%{$search}%")
                      ->orWhere('job_title', 'like', "%{$search}%")
                      ->orWhere('department', 'like', "%{$search}%")
                      ->orWhereHas('employee', function($empQuery) use ($search) {
                          $empQuery->where('name', 'like', "%{$search}%");
                      });
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'contract_start_date');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Load relationships
            $query->with(['employee', 'creator']);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $contracts = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $contracts,
                'message' => 'HR contracts retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving HR contracts: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created HR contract
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'employee_id' => 'required|exists:contacts,id',
                'employee_code' => 'nullable|string|max:255',
                'job_title' => 'nullable|string|max:255',
                'department' => 'nullable|string|max:255',
                'contract_start_date' => 'required|date',
                'contract_end_date' => 'required|date|after_or_equal:contract_start_date',
                'visa_expiry_date' => 'nullable|date',
                'emirates_id_expiry_date' => 'nullable|date',
                'passport_expiry_date' => 'nullable|date',
                'visa_status' => 'nullable|in:active,expiring_soon,expired,in_process',
                'nationality' => 'nullable|string|max:255',
                'emergency_contact_name' => 'nullable|string|max:255',
                'emergency_contact_phone' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $contract = HrContract::create([
                'employee_id' => $request->employee_id,
                'employee_code' => $request->employee_code,
                'job_title' => $request->job_title,
                'department' => $request->department,
                'contract_start_date' => $request->contract_start_date,
                'contract_end_date' => $request->contract_end_date,
                'visa_expiry_date' => $request->visa_expiry_date,
                'emirates_id_expiry_date' => $request->emirates_id_expiry_date,
                'passport_expiry_date' => $request->passport_expiry_date,
                'visa_status' => $request->visa_status ?? 'active',
                'nationality' => $request->nationality,
                'emergency_contact_name' => $request->emergency_contact_name,
                'emergency_contact_phone' => $request->emergency_contact_phone,
                'notes' => $request->notes,
                'created_by' => Auth::id(),
            ]);

            $contract->load(['employee', 'creator']);

            return response()->json([
                'success' => true,
                'data' => $contract,
                'message' => 'HR contract created successfully'
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error creating HR contract: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified HR contract
     */
    public function show(string $id): JsonResponse
    {
        try {
            $contract = HrContract::with(['employee', 'creator'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $contract,
                'message' => 'HR contract retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving HR contract: ' . $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified HR contract
     */
    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $contract = HrContract::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'employee_id' => 'sometimes|exists:contacts,id',
                'employee_code' => 'nullable|string|max:255',
                'job_title' => 'nullable|string|max:255',
                'department' => 'nullable|string|max:255',
                'contract_start_date' => 'sometimes|date',
                'contract_end_date' => 'sometimes|date|after_or_equal:contract_start_date',
                'visa_expiry_date' => 'nullable|date',
                'emirates_id_expiry_date' => 'nullable|date',
                'passport_expiry_date' => 'nullable|date',
                'visa_status' => 'nullable|in:active,expiring_soon,expired,in_process',
                'nationality' => 'nullable|string|max:255',
                'emergency_contact_name' => 'nullable|string|max:255',
                'emergency_contact_phone' => 'nullable|string|max:255',
                'notes' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $contract->update($request->only([
                'employee_id',
                'employee_code',
                'job_title',
                'department',
                'contract_start_date',
                'contract_end_date',
                'visa_expiry_date',
                'emirates_id_expiry_date',
                'passport_expiry_date',
                'visa_status',
                'nationality',
                'emergency_contact_name',
                'emergency_contact_phone',
                'notes',
            ]));

            $contract->load(['employee', 'creator']);

            return response()->json([
                'success' => true,
                'data' => $contract,
                'message' => 'HR contract updated successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error updating HR contract: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified HR contract
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $contract = HrContract::findOrFail($id);
            $contract->delete();

            return response()->json([
                'success' => true,
                'message' => 'HR contract deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error deleting HR contract: ' . $e->getMessage()
            ], 500);
        }
    }
}
