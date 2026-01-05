<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LegalCase;
use App\Models\LegalCaseComment;
use App\Models\LegalCaseExpense;
use App\Models\LegalCaseDocument;
use App\Models\Contract;
use App\Models\Property;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class LegalCaseController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        try {
            $user = auth()->user();
            
            $query = LegalCase::with([
                'cheque',
                'contract.property', // Include property through contract
                'contract',
                'property',
                'unit',
                'tenant',
                'creator',
                'assignedUser',
                'city',
                'comments.creator',
                'expenses',
                'documents'
            ]);
            
            // Apply city-based access control
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                if (empty($accessibleCityIds)) {
                    // User has no cities assigned, return empty result
                    return response()->json([
                        'success' => true,
                        'data' => [],
                        'pagination' => [
                            'current_page' => 1,
                            'last_page' => 1,
                            'per_page' => 10,
                            'total' => 0
                        ]
                    ]);
                }
                
                // Filter legal cases by city_id
                $query->whereIn('city_id', $accessibleCityIds);
            }

            // Filter by status
            if ($request->has('status') && $request->status !== 'ALL') {
                $query->where('status', $request->status);
            }

            // Filter by type
            if ($request->has('type') && $request->type !== 'ALL') {
                $query->where('type', $request->type);
            }

            // Filter by priority
            if ($request->has('priority') && $request->priority !== 'ALL') {
                $query->where('priority', $request->priority);
            }

            // Filter by city (for multi-city access control)
            if ($request->has('city_id')) {
                $query->where('city_id', $request->city_id);
            }

            // Search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('case_number', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('tenant_name', 'like', "%{$search}%")
                        ->orWhere('property_name', 'like', "%{$search}%")
                        ->orWhere('cheque_number', 'like', "%{$search}%");
                });
            }

            // Sorting
            $sortField = $request->get('sort_field', 'created_at');
            $sortDirection = $request->get('sort_direction', 'desc');
            $query->orderBy($sortField, $sortDirection);

            // Pagination
            $perPage = $request->get('per_page', 10);
            $legalCases = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $legalCases->items(),
                'pagination' => [
                    'total' => $legalCases->total(),
                    'per_page' => $legalCases->perPage(),
                    'current_page' => $legalCases->currentPage(),
                    'last_page' => $legalCases->lastPage(),
                    'from' => $legalCases->firstItem(),
                    'to' => $legalCases->lastItem(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch legal cases',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // Log incoming request for debugging
        Log::info('LegalCase::store - Incoming request', [
            'request_data' => $request->all(),
            'user_id' => auth()->id(),
            'user_authenticated' => auth()->check()
        ]);

        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:bounced_cheque,eviction,rent_dispute,property_damage,contract_breach,other',
            'status' => 'nullable|in:open,in_progress,under_review,settled,closed,dismissed',
            'priority' => 'required|in:low,medium,high,urgent',
            'file_number' => 'nullable|string|max:255',
            'cheque_id' => 'nullable|exists:cheques,id',
            'cheque_number' => 'nullable|string',
            'contract_id' => 'nullable|exists:contracts,id',
            'contract_reference' => 'nullable|string',
            'property_id' => 'nullable|exists:properties,id',
            'property_name' => 'nullable|string',
            'unit_id' => 'nullable|exists:units,id',
            'unit_name' => 'nullable|string',
            'tenant_id' => 'nullable|exists:contacts,id',
            'tenant_name' => 'nullable|string',
            'lawyer_name' => 'nullable|string',
            'lawyer_contact' => 'nullable|string',
            'court_name' => 'nullable|string',
            'case_reference' => 'nullable|string',
            'claim_amount' => 'nullable|numeric|min:0',
            'expected_resolution' => 'nullable|date',
            'assigned_to' => 'nullable|exists:users,id',
            'city_id' => 'nullable|exists:cities,id',
        ]);

        if ($validator->fails()) {
            Log::warning('LegalCase::store - Validation failed', [
                'errors' => $validator->errors()->toArray(),
                'request_data' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $data = $validator->validated();
            
            Log::info('LegalCase::store - Validated data', [
                'validated_data' => $data
            ]);
            
            // Clean up empty strings and convert to null
            foreach ($data as $key => $value) {
                if ($value === '' || $value === 'undefined' || $value === 'null') {
                    $data[$key] = null;
                }
            }
            
            // Ensure property_id and unit_id are integers (handle string conversion)
            if (!empty($data['property_id'])) {
                $data['property_id'] = (int) $data['property_id'];
            } else {
                $data['property_id'] = null;
            }
            
            // Handle unit_id - it might be a UUID string, but legal_cases.unit_id is unsignedBigInteger
            if (isset($data['unit_id']) && !empty($data['unit_id'])) {
                $originalUnitId = $data['unit_id'];
                Log::info('LegalCase::store - Processing unit_id', [
                    'original_unit_id' => $originalUnitId,
                    'is_numeric' => is_numeric($originalUnitId),
                    'type' => gettype($originalUnitId)
                ]);
                
                if (is_numeric($originalUnitId)) {
                    // It's a numeric ID, use it
                    $data['unit_id'] = (int) $originalUnitId;
                    Log::info('LegalCase::store - Unit ID is numeric, converted to integer', [
                        'converted_unit_id' => $data['unit_id']
                    ]);
                } else {
                    // It's a UUID string - units table uses UUIDs, but legal_cases.unit_id is integer
                    // We can't store UUID in integer column, so set to null
                    // The unit_name will be preserved for reference
                    Log::info('LegalCase::store - Unit ID is UUID, setting to null (unit_name preserved)', [
                        'unit_id_uuid' => $originalUnitId,
                        'unit_name' => $data['unit_name'] ?? null
                    ]);
                    $data['unit_id'] = null;
                }
            } else {
                $data['unit_id'] = null;
                Log::info('LegalCase::store - Unit ID is empty, set to null');
            }
            
            // Auto-fill property_name and unit_name from property_id/unit_id if not provided
            if (!empty($data['property_id']) && empty($data['property_name'])) {
                try {
                    $property = Property::find($data['property_id']);
                    if ($property) {
                        $data['property_name'] = $property->name;
                    }
                } catch (\Exception $e) {
                    // Log but don't fail
                    Log::warning('Failed to get property name: ' . $e->getMessage());
                }
            }

            if (!empty($data['unit_id']) && empty($data['unit_name'])) {
                try {
                    $unit = Unit::find($data['unit_id']);
                    if ($unit) {
                        $data['unit_name'] = $unit->unit_number ?? $unit->name ?? null;
                    }
                } catch (\Exception $e) {
                    // Log but don't fail
                    Log::warning('Failed to get unit name: ' . $e->getMessage());
                }
            }
            
            // Add created_by only if user is authenticated
            if (auth()->check()) {
                $data['created_by'] = auth()->id();
            }

            // Final check - ensure unit_id is not a UUID string
            if (isset($data['unit_id']) && !empty($data['unit_id']) && !is_numeric($data['unit_id'])) {
                Log::warning('LegalCase::store - unit_id is still a UUID string, forcing to null', [
                    'unit_id' => $data['unit_id']
                ]);
                $data['unit_id'] = null;
            }
            
            Log::info('LegalCase::store - Attempting to create', [
                'final_data' => $data,
                'unit_id_type' => isset($data['unit_id']) ? gettype($data['unit_id']) : 'not set',
                'unit_id_value' => $data['unit_id'] ?? null
            ]);

            try {
                $legalCase = LegalCase::create($data);
                
                Log::info('LegalCase::store - Created successfully', [
                    'legal_case_id' => $legalCase->id,
                    'case_number' => $legalCase->case_number
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                Log::error('LegalCase::store - Database error during create', [
                    'error' => $e->getMessage(),
                    'sql' => $e->getSql(),
                    'bindings' => $e->getBindings(),
                    'data' => $data
                ]);
                throw $e; // Re-throw to be caught by outer catch
            } catch (\Exception $e) {
                Log::error('LegalCase::store - General error during create', [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'data' => $data
                ]);
                throw $e; // Re-throw to be caught by outer catch
            }

            $legalCase->load([
                'cheque',
                'contract',
                'property',
                'unit',
                'tenant',
                'creator',
                'assignedUser',
                'city'
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Legal case created successfully',
                'data' => $legalCase
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            
            // Log the full error for debugging
            Log::error('Error creating legal case: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'data' => $data ?? null,
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to create legal case',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while creating the legal case'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        try {
            $legalCase = LegalCase::with([
                'cheque',
                'contract',
                'property',
                'unit',
                'tenant',
                'creator',
                'assignedUser',
                'city',
                'comments.creator',
                'expenses.approver',
                'documents.uploader'
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $legalCase
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Legal case not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'sometimes|required|in:bounced_cheque,eviction,rent_dispute,property_damage,contract_breach,other',
            'status' => 'nullable|in:open,in_progress,under_review,settled,closed,dismissed',
            'priority' => 'sometimes|required|in:low,medium,high,urgent',
            'file_number' => 'nullable|string|max:255',
            'cheque_id' => 'nullable|exists:cheques,id',
            'cheque_number' => 'nullable|string',
            'contract_id' => 'nullable|exists:contracts,id',
            'contract_reference' => 'nullable|string',
            'property_id' => 'nullable|exists:properties,id',
            'property_name' => 'nullable|string',
            'unit_id' => 'nullable|exists:units,id',
            'unit_name' => 'nullable|string',
            'tenant_id' => 'nullable|exists:contacts,id',
            'tenant_name' => 'nullable|string',
            'lawyer_name' => 'nullable|string',
            'lawyer_contact' => 'nullable|string',
            'court_name' => 'nullable|string',
            'case_reference' => 'nullable|string',
            'claim_amount' => 'nullable|numeric|min:0',
            'expected_resolution' => 'nullable|date',
            'assigned_to' => 'nullable|exists:users,id',
            'city_id' => 'nullable|exists:cities,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $legalCase = LegalCase::findOrFail($id);
            
            $data = $validator->validated();
            
            // Clean up empty strings and convert to null
            foreach ($data as $key => $value) {
                if ($value === '' || $value === 'undefined' || $value === 'null') {
                    $data[$key] = null;
                }
            }
            
            // Ensure property_id and unit_id are integers (handle string conversion)
            if (isset($data['property_id']) && !empty($data['property_id'])) {
                $data['property_id'] = (int) $data['property_id'];
            } elseif (isset($data['property_id'])) {
                $data['property_id'] = null;
            }
            
            // Handle unit_id - it might be a UUID string, but legal_cases.unit_id is unsignedBigInteger
            if (isset($data['unit_id']) && !empty($data['unit_id'])) {
                $originalUnitId = $data['unit_id'];
                Log::info('LegalCase::update - Processing unit_id', [
                    'original_unit_id' => $originalUnitId,
                    'is_numeric' => is_numeric($originalUnitId),
                    'type' => gettype($originalUnitId)
                ]);
                
                if (is_numeric($originalUnitId)) {
                    // It's a numeric ID, use it
                    $data['unit_id'] = (int) $originalUnitId;
                    Log::info('LegalCase::update - Unit ID is numeric, converted to integer', [
                        'converted_unit_id' => $data['unit_id']
                    ]);
                } else {
                    // It's a UUID string - units table uses UUIDs, but legal_cases.unit_id is integer
                    // We can't store UUID in integer column, so set to null
                    // The unit_name will be preserved for reference
                    Log::info('LegalCase::update - Unit ID is UUID, setting to null (unit_name preserved)', [
                        'unit_id_uuid' => $originalUnitId,
                        'unit_name' => $data['unit_name'] ?? null
                    ]);
                    $data['unit_id'] = null;
                }
            } elseif (isset($data['unit_id'])) {
                $data['unit_id'] = null;
                Log::info('LegalCase::update - Unit ID is empty, set to null');
            }
            
            // Auto-fill property_name and unit_name from property_id/unit_id if not provided
            if (!empty($data['property_id']) && empty($data['property_name'])) {
                try {
                    $property = Property::find($data['property_id']);
                    if ($property) {
                        $data['property_name'] = $property->name;
                    }
                } catch (\Exception $e) {
                    // Log but don't fail
                    Log::warning('Failed to get property name: ' . $e->getMessage());
                }
            }

            if (!empty($data['unit_id']) && empty($data['unit_name'])) {
                try {
                    $unit = Unit::find($data['unit_id']);
                    if ($unit) {
                        $data['unit_name'] = $unit->unit_number ?? $unit->name ?? null;
                    }
                } catch (\Exception $e) {
                    // Log but don't fail
                    Log::warning('Failed to get unit name: ' . $e->getMessage());
                }
            }
            
            // Final check - ensure unit_id is not a UUID string
            if (isset($data['unit_id']) && !empty($data['unit_id']) && !is_numeric($data['unit_id'])) {
                Log::warning('LegalCase::update - unit_id is still a UUID string, forcing to null', [
                    'unit_id' => $data['unit_id']
                ]);
                $data['unit_id'] = null;
            }
            
            Log::info('LegalCase::update - Attempting to update', [
                'legal_case_id' => $id,
                'final_data' => $data,
                'unit_id_type' => isset($data['unit_id']) ? gettype($data['unit_id']) : 'not set',
                'unit_id_value' => $data['unit_id'] ?? null
            ]);
            
            $legalCase->update($data);

            $legalCase->load([
                'cheque',
                'contract',
                'property',
                'unit',
                'tenant',
                'creator',
                'assignedUser',
                'city',
                'comments.creator',
                'expenses',
                'documents'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Legal case updated successfully',
                'data' => $legalCase
            ]);
        } catch (\Exception $e) {
            // Log the full error for debugging
            Log::error('Error updating legal case: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'legal_case_id' => $id ?? null,
                'data' => $data ?? null,
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to update legal case',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while updating the legal case'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        try {
            $legalCase = LegalCase::findOrFail($id);
            $legalCase->delete();

            return response()->json([
                'success' => true,
                'message' => 'Legal case deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete legal case',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get statistics for legal cases
     */
    public function statistics(Request $request)
    {
        try {
            $query = LegalCase::query();

            // Filter by city if provided
            if ($request->has('city_id')) {
                $query->where('city_id', $request->city_id);
            }

            $totalCases = $query->count();
            $activeCases = (clone $query)->whereIn('status', ['open', 'in_progress', 'under_review'])->count();
            $settledCases = (clone $query)->where('status', 'settled')->count();
            $closedCases = (clone $query)->where('status', 'closed')->count();
            $totalClaimAmount = (clone $query)->sum('claim_amount');
            $totalExpenses = (clone $query)->sum('total_expenses');

            // Cases by type
            $casesByType = (clone $query)->select('type', DB::raw('count(*) as count'))
                ->groupBy('type')
                ->get();

            // Cases by priority
            $casesByPriority = (clone $query)->select('priority', DB::raw('count(*) as count'))
                ->groupBy('priority')
                ->get();

            // Cases by status
            $casesByStatus = (clone $query)->select('status', DB::raw('count(*) as count'))
                ->groupBy('status')
                ->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'total_cases' => $totalCases,
                    'active_cases' => $activeCases,
                    'settled_cases' => $settledCases,
                    'closed_cases' => $closedCases,
                    'total_claim_amount' => $totalClaimAmount,
                    'total_expenses' => $totalExpenses,
                    'cases_by_type' => $casesByType,
                    'cases_by_priority' => $casesByPriority,
                    'cases_by_status' => $casesByStatus,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add a comment to a legal case
     */
    public function addComment(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'comment' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $legalCase = LegalCase::findOrFail($id);

            $commentData = [
                'legal_case_id' => $legalCase->id,
                'comment' => $request->comment,
                'created_by' => auth()->id(),
            ];

            $comment = LegalCaseComment::create($commentData);

            $comment->load('creator');

            return response()->json([
                'success' => true,
                'message' => 'Comment added successfully',
                'data' => $comment
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add comment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add an expense to a legal case
     */
    public function addExpense(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'description' => 'required|string',
            'amount' => 'required|numeric|min:0',
            'category' => 'nullable|string',
            'expense_date' => 'required|date',
            'receipt' => 'nullable|file|max:5120', // 5MB
            'approved_by' => 'nullable|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $legalCase = LegalCase::findOrFail($id);

            $data = $validator->validated();

            // Handle file upload
            if ($request->hasFile('receipt')) {
                $file = $request->file('receipt');
                $path = $file->store('legal-cases/receipts', 'public');
                $data['receipt'] = $path;
            }

            $expense = LegalCaseExpense::create([
                'legal_case_id' => $legalCase->id,
                ...$data
            ]);

            // Update total expenses
            $legalCase->total_expenses = $legalCase->expenses()->sum('amount');
            $legalCase->save();

            $expense->load('approver');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Expense added successfully',
                'data' => $expense
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to add expense',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Upload a document to a legal case
     */
    public function uploadDocument(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'document' => 'required|file|max:10240', // 10MB
            'name' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $legalCase = LegalCase::findOrFail($id);

            $file = $request->file('document');
            $path = $file->store('legal-cases/documents', 'public');

            $documentData = [
                'legal_case_id' => $legalCase->id,
                'name' => $request->name ?? $file->getClientOriginalName(),
                'type' => $file->getClientOriginalExtension(),
                'file_path' => $path,
                'size' => $file->getSize(),
                'uploaded_by' => auth()->id(),
            ];

            $document = LegalCaseDocument::create($documentData);

            $document->load('uploader');

            return response()->json([
                'success' => true,
                'message' => 'Document uploaded successfully',
                'data' => $document
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload document',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update case status
     */
    public function updateStatus(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:open,in_progress,under_review,settled,closed,dismissed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $legalCase = LegalCase::findOrFail($id);
            $legalCase->update(['status' => $request->status]);

            $legalCase->load([
                'cheque',
                'contract',
                'property',
                'unit',
                'tenant',
                'creator',
                'assignedUser',
                'city'
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Status updated successfully',
                'data' => $legalCase
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update status',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
