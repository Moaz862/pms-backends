<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceVendor;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class MaintenanceVendorController extends Controller
{
    /**
     * Display a listing of vendors
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = MaintenanceVendor::with(['creator', 'updater']);

            // Apply filters
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('category')) {
                $query->where('category', $request->category);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('contact_person', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%");
                });
            }

            if ($request->has('rating_min')) {
                $query->where('rating', '>=', $request->rating_min);
            }

            // Contract status filters
            if ($request->has('contract_status')) {
                switch ($request->contract_status) {
                    case 'expiring':
                        $query->expiringContracts();
                        break;
                    case 'expired':
                        $query->expiredContracts();
                        break;
                    case 'active':
                        $query->where('contract_expiry_date', '>', now());
                        break;
                }
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'name');
            $sortOrder = $request->get('sort_order', 'asc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $vendors = $query->paginate($perPage);

            // Append computed properties
            $vendors->getCollection()->transform(function ($vendor) {
                $vendor->append(['contract_status', 'formatted_total_value']);
                return $vendor;
            });

            return response()->json([
                'success' => true,
                'data' => $vendors->items(),
                'pagination' => [
                    'current_page' => $vendors->currentPage(),
                    'last_page' => $vendors->lastPage(),
                    'per_page' => $vendors->perPage(),
                    'total' => $vendors->total()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch vendors',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created vendor
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'contact_person' => 'required|string|max:255',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'required|string',
            'rating' => 'nullable|numeric|min:0|max:5',
            'total_orders' => 'nullable|integer|min:0',
            'total_value' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:Active,Inactive',
            'contract_start_date' => 'nullable|date',
            'contract_expiry_date' => 'nullable|date|after:contract_start_date',
            'payment_terms' => 'nullable|string|max:100',
            'last_order_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'license_number' => 'nullable|string|max:255',
            'trade_license' => 'nullable|string|max:255',
            'insurance_policy' => 'nullable|string|max:255',
            'insurance_expiry' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $data = $request->all();
            $data['created_by'] = auth()->id();
            
            $vendor = MaintenanceVendor::create($data);
            $vendor->load(['creator', 'updater']);
            $vendor->append(['contract_status', 'formatted_total_value']);

            return response()->json([
                'success' => true,
                'message' => 'Vendor created successfully',
                'data' => $vendor
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create vendor',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified vendor
     */
    public function show(string $id): JsonResponse
    {
        try {
            $vendor = MaintenanceVendor::with(['creator', 'updater', 'maintenanceRequests'])->findOrFail($id);
            
            $vendor->append(['contract_status', 'formatted_total_value']);

            return response()->json([
                'success' => true,
                'data' => $vendor
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Vendor not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'category' => 'sometimes|required|string|max:100',
            'contact_person' => 'sometimes|required|string|max:255',
            'phone' => 'sometimes|required|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'sometimes|required|string',
            'rating' => 'nullable|numeric|min:0|max:5',
            'total_orders' => 'nullable|integer|min:0',
            'total_value' => 'nullable|numeric|min:0',
            'status' => 'nullable|in:Active,Inactive',
            'contract_start_date' => 'nullable|date',
            'contract_expiry_date' => 'nullable|date|after:contract_start_date',
            'payment_terms' => 'nullable|string|max:100',
            'last_order_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'license_number' => 'nullable|string|max:255',
            'trade_license' => 'nullable|string|max:255',
            'insurance_policy' => 'nullable|string|max:255',
            'insurance_expiry' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $vendor = MaintenanceVendor::findOrFail($id);
            $data = $request->all();
            $data['updated_by'] = auth()->id();
            
            $vendor->update($data);
            $vendor->load(['creator', 'updater']);
            $vendor->append(['contract_status', 'formatted_total_value']);

            return response()->json([
                'success' => true,
                'message' => 'Vendor updated successfully',
                'data' => $vendor
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update vendor',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified vendor
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $vendor = MaintenanceVendor::findOrFail($id);
            $vendor->delete();

            return response()->json([
                'success' => true,
                'message' => 'Vendor deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete vendor',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get vendors by category
     */
    public function byCategory(Request $request, string $category): JsonResponse
    {
        try {
            $vendors = MaintenanceVendor::active()
                ->byCategory($category)
                ->orderBy('rating', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $vendors
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch vendors',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get vendor statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $stats = [
                'total_vendors' => MaintenanceVendor::count(),
                'active_vendors' => MaintenanceVendor::active()->count(),
                'inactive_vendors' => MaintenanceVendor::where('status', 'Inactive')->count(),
                'high_rated_vendors' => MaintenanceVendor::highRated()->count(),
                'average_rating' => MaintenanceVendor::avg('rating'),
                'total_orders' => MaintenanceVendor::sum('total_orders'),
                'total_value' => MaintenanceVendor::sum('total_value'),
                'expiring_contracts' => MaintenanceVendor::expiringContracts()->count(),
                'expired_contracts' => MaintenanceVendor::expiredContracts()->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
