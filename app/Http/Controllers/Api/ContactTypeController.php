<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContactType;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ContactTypeController extends Controller
{
    /**
     * Display a listing of contact types.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = ContactType::query();

            // Filter by active status
            if ($request->has('active')) {
                $query->where('is_active', filter_var($request->active, FILTER_VALIDATE_BOOLEAN));
            }

            // Filter by vendor types
            if ($request->has('vendor_types_only')) {
                $query->where('is_vendor_type', true);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('code', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%");
                });
            }

            // Pagination
            $perPage = $request->get('per_page', 15);
            $contactTypes = $query->ordered()->paginate($perPage);

            // Add contact count for each type
            $contactTypes->getCollection()->transform(function ($type) {
                $type->contacts_count = $type->contacts()->count();
                return $type;
            });

            return response()->json([
                'success' => true,
                'data' => $contactTypes,
                'message' => 'Contact types retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching contact types: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve contact types',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while fetching contact types'
            ], 500);
        }
    }

    /**
     * Store a newly created contact type.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|max:50|unique:contact_types,code',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'is_vendor_type' => 'boolean',
            'is_active' => 'boolean',
            'display_order' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $contactType = ContactType::create([
                'code' => strtolower($request->code),
                'name' => $request->name,
                'description' => $request->description,
                'is_vendor_type' => $request->input('is_vendor_type', false),
                'is_active' => $request->input('is_active', true),
                'display_order' => $request->input('display_order', 0),
            ]);

            return response()->json([
                'success' => true,
                'data' => $contactType,
                'message' => 'Contact type created successfully'
            ], 201);
        } catch (\Exception $e) {
            Log::error('Error creating contact type: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create contact type',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while creating the contact type'
            ], 500);
        }
    }

    /**
     * Display the specified contact type.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $contactType = ContactType::withCount('contacts')->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $contactType,
                'message' => 'Contact type retrieved successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Contact type not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified contact type.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => 'sometimes|string|max:50|unique:contact_types,code,' . $id,
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'is_vendor_type' => 'boolean',
            'is_active' => 'boolean',
            'display_order' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $contactType = ContactType::findOrFail($id);
            $contactType->update($request->only([
                'code', 'name', 'description', 'is_vendor_type', 'is_active', 'display_order'
            ]));

            if ($request->has('code')) {
                $contactType->code = strtolower($request->code);
                $contactType->save();
            }

            return response()->json([
                'success' => true,
                'data' => $contactType,
                'message' => 'Contact type updated successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error updating contact type: ' . $e->getMessage(), [
                'exception' => $e,
                'id' => $id
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update contact type',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while updating the contact type'
            ], 500);
        }
    }

    /**
     * Remove the specified contact type.
     * 
     * IMPORTANT: Preserves approval workflow by preventing deletion if used in approved payables.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $contactType = ContactType::findOrFail($id);

            // Check if contact type is used by any contacts
            $contactsCount = $contactType->contacts()->count();
            if ($contactsCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot delete contact type. It is used by {$contactsCount} contact(s).",
                    'contacts_count' => $contactsCount
                ], 422);
            }

            // Check if contact type is used in approved payables (preserve approval workflow)
            $approvedPayablesCount = DB::table('payables')
                ->join('contacts', 'payables.contractor_id', '=', 'contacts.id')
                ->where('contacts.contact_type_id', $id)
                ->where('payables.approval_status', 'APPROVED')
                ->count();

            if ($approvedPayablesCount > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot delete contact type. It is used in {$approvedPayablesCount} approved payable(s).",
                    'approved_payables_count' => $approvedPayablesCount
                ], 422);
            }

            $contactType->delete();

            return response()->json([
                'success' => true,
                'message' => 'Contact type deleted successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error deleting contact type: ' . $e->getMessage(), [
                'exception' => $e,
                'id' => $id
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete contact type',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while deleting the contact type'
            ], 500);
        }
    }

    /**
     * Get only vendor-related contact types.
     */
    public function getVendorTypes(): JsonResponse
    {
        try {
            $vendorTypes = ContactType::vendorTypes()
                ->active()
                ->ordered()
                ->get();

            return response()->json([
                'success' => true,
                'data' => $vendorTypes,
                'message' => 'Vendor types retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching vendor types: ' . $e->getMessage(), [
                'exception' => $e
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve vendor types',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while fetching vendor types'
            ], 500);
        }
    }
}

