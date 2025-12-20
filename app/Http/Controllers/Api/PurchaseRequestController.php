<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\PurchaseRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class PurchaseRequestController extends Controller
{
    /**
     * Helper method to apply branch filtering
     */
    private function applyBranchFilter($query, $request, $user = null)
    {
        if (!$user) {
            $user = auth()->user();
        }
        
        if (!$user) {
            return $query;
        }
        
        // Super admins see all branches
        if ($user->isSuperAdmin()) {
            return $query;
        }
        
        // Get user's accessible branch IDs
        $accessibleBranchIds = $user->getAccessibleBranchIds();
        
        if (empty($accessibleBranchIds)) {
            // User has no branch access, return empty result
            $query->whereRaw('1 = 0');
        } else {
            // Filter by accessible branches
            $query->whereIn('branch_id', $accessibleBranchIds);
        }
        
        return $query;
    }
    
    /**
     * Get branch_id from property or user's default branch
     */
    private function getBranchIdForPurchaseRequest($propertyId = null): ?int
    {
        // Try to get branch from property's city
        if ($propertyId) {
            $property = \App\Models\Property::with('city.branch')->find($propertyId);
            if ($property && $property->city && $property->city->branch) {
                return $property->city->branch->id;
            }
        }
        
        // Fallback to user's default branch
        $user = auth()->user();
        if ($user && method_exists($user, 'getDefaultBranchId')) {
            return $user->getDefaultBranchId();
        }
        
        return null;
    }
    
    /**
     * Get validation rules for purchase request
     */
    private function getValidationRules(bool $isUpdate = false): array
    {
        $rules = [
            'requester_name' => $isUpdate ? 'sometimes|required|string|max:255' : 'required|string|max:255',
            'department' => 'nullable|string|max:255',
            'property_id' => 'nullable|exists:properties,id',
            'unit_id' => 'nullable|exists:units,id',
            'request_date' => 'nullable|date',
            'required_date' => $isUpdate ? 'sometimes|required|date' : 'required|date',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'status' => 'nullable|in:pending,approved,rejected',
            'currency' => 'nullable|string|max:10',
            'notes' => 'nullable|string',
            'item_description' => 'nullable|string',
            'reason' => 'nullable|string',
            'urgency_level' => 'nullable|in:routine,emergency',
            'cost_center' => 'nullable|string|max:255',
            'wbs_code' => 'nullable|string|max:255',
            'preferred_vendor_id' => 'nullable|exists:maintenance_vendors,id',
            'shipping_handling' => 'nullable|numeric|min:0',
            'supporting_docs' => 'nullable|array',
            'supporting_docs.*' => [
                'nullable',
                'file',
                'max:10240',
                'mimes:jpg,jpeg,png,pdf,doc,docx,xls,xlsx,csv,txt',
                'mimetypes:image/jpeg,image/png,image/gif,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain',
            ],
        ];

        if ($isUpdate) {
            $rules['requested_by'] = 'sometimes|required|exists:users,id';
            $rules['rejection_reason'] = 'nullable|string';
            $rules['items'] = 'sometimes|required|array|min:1';
            $rules['existing_supporting_docs'] = 'nullable|string';
        } else {
            $rules['requested_by'] = 'nullable|exists:users,id';
            $rules['items'] = 'required|array|min:1';
        }

        $rules['items.*.name'] = 'required|string|max:255';
        $rules['items.*.quantity'] = 'required|numeric|min:1';
        $rules['items.*.unit_price'] = 'required|numeric|min:0';

        return $rules;
    }

    /**
     * Get allowed MIME types for file uploads
     */
    private function getAllowedMimeTypes(): array
    {
        return [
            'image/jpeg', 'image/png', 'image/gif',
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'text/csv', 'text/plain'
        ];
    }

    /**
     * Process and upload supporting document files
     */
    private function processFileUploads(Request $request, int $purchaseRequestId): array
    {
        $uploadedDocs = [];
        $allFiles = $request->allFiles();
        
        // Debug: Log what Laravel actually receives
        Log::info('File upload detection', [
            'allFiles_keys' => array_keys($allFiles),
            'allFiles_count' => count($allFiles),
            'hasFile_supporting_docs' => $request->hasFile('supporting_docs'),
            'file_supporting_docs' => $request->file('supporting_docs') ? 'exists' : 'null',
            'request_method' => $request->method(),
            'content_type' => $request->header('Content-Type'),
        ]);
        
        $files = null;
        
        // Method 1: Try direct access (works for 'supporting_docs' without brackets)
        if ($request->hasFile('supporting_docs')) {
            $files = $request->file('supporting_docs');
            Log::info('Files found via hasFile(supporting_docs)', ['count' => is_array($files) ? count($files) : 1]);
        }
        // Method 2: Check allFiles() for array notation 'supporting_docs[]' or 'supporting_docs'
        elseif (!empty($allFiles)) {
            // Try 'supporting_docs' key first
            if (isset($allFiles['supporting_docs'])) {
                $files = $allFiles['supporting_docs'];
                if (!is_array($files)) {
                    $files = [$files];
                }
                Log::info('Files found via allFiles[supporting_docs]', ['count' => count($files)]);
            }
            // Method 3: Check all keys for any variation of supporting_docs
            else {
                $files = [];
                foreach ($allFiles as $key => $file) {
                    // Match 'supporting_docs', 'supporting_docs[]', 'supporting_docs[0]', etc.
                    if (preg_match('/^supporting_docs(\[\d*\])?$/', $key)) {
                        if (is_array($file)) {
                            $files = array_merge($files, $file);
                        } else {
                            $files[] = $file;
                        }
                    }
                }
                if (!empty($files)) {
                    Log::info('Files found via key pattern matching', ['count' => count($files), 'keys' => array_keys($allFiles)]);
                }
            }
        }
        
        if (!$files || (is_array($files) && empty($files))) {
            Log::warning('No files detected in request', [
                'allFiles_keys' => array_keys($allFiles),
                'request_method' => $request->method(),
                'content_type' => $request->header('Content-Type'),
                'request_input_keys' => array_keys($request->all()),
            ]);
            return $uploadedDocs;
        }
        
        // Handle both single file and array of files
        if (!is_array($files)) {
            $files = [$files];
        }
        
        $allowedMimes = $this->getAllowedMimeTypes();
        
        foreach ($files as $file) {
            if (!$file || !is_object($file) || !method_exists($file, 'isValid') || !$file->isValid()) {
                Log::warning('Skipping invalid file', [
                    'file' => is_object($file) ? get_class($file) : 'not object',
                    'isValid_method' => is_object($file) && method_exists($file, 'isValid') ? 'exists' : 'missing',
                ]);
                continue;
            }
            
            // Validate MIME type
            $mimeType = $file->getMimeType();
            if (!in_array($mimeType, $allowedMimes)) {
                throw new \Exception("File type not allowed: {$mimeType}");
            }
            
            // Sanitize and generate filename
            $originalName = $file->getClientOriginalName();
            $sanitizedName = preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
            $extension = pathinfo($originalName, PATHINFO_EXTENSION);
            $filename = time() . '_' . uniqid() . '_' . $sanitizedName . '.' . $extension;
            
            // Store file
            $path = $file->storeAs("purchase-requests/{$purchaseRequestId}", $filename, 'public');
            
            $uploadedDocs[] = [
                'name' => $originalName,
                'type' => $mimeType,
                'size' => $file->getSize(),
                'path' => $path,
                'url' => Storage::disk('public')->url($path),
                'uploaded_at' => now()->toIso8601String(),
                'uploaded_by' => Auth::id(),
            ];
            
            Log::info('File uploaded successfully', [
                'original_name' => $originalName,
                'stored_path' => $path,
                'size' => $file->getSize(),
                'mime_type' => $mimeType,
            ]);
        }
        
        return $uploadedDocs;
    }

    /**
     * Prepare purchase request data from request
     */
    private function preparePurchaseRequestData(array $data, bool $isUpdate = false): array
    {
        // Handle items if sent as JSON string (from FormData)
        if (isset($data['items']) && is_string($data['items'])) {
            $data['items'] = json_decode($data['items'], true);
        }
        
        // Set defaults for create
        if (!$isUpdate) {
            $data['request_date'] = $data['request_date'] ?? now()->toDateString();
            $data['status'] = $data['status'] ?? 'pending';
            $data['department'] = $data['department'] ?? 'Maintenance';
            $data['currency'] = $data['currency'] ?? 'AED';
            $data['shipping_handling'] = $data['shipping_handling'] ?? 0;
        }
        
        // Calculate total amount from items
        if (isset($data['items']) && is_array($data['items'])) {
            $totalAmount = 0;
            foreach ($data['items'] as $item) {
                $totalAmount += ($item['quantity'] * $item['unit_price']);
            }
            $data['total_amount'] = $totalAmount;
        }
        
        // Map urgency_level to priority if not set
        if (isset($data['urgency_level']) && !isset($data['priority'])) {
            $data['priority'] = $data['urgency_level'] === 'emergency' ? 'urgent' : 'medium';
        }
        
        // Set user tracking
        if (Auth::check()) {
            if (!$isUpdate) {
                $data['created_by'] = Auth::id();
            } else {
                $data['updated_by'] = Auth::id();
            }
        }
        
        return $data;
    }

    /**
     * Load common relationships for purchase request
     */
    private function loadRelationships(PurchaseRequest $purchaseRequest): PurchaseRequest
    {
        return $purchaseRequest->load([
            'requestedBy',
            'property',
            'unit',
            'preferredVendor',
            'createdBy',
            'updatedBy'
        ]);
    }

    /**
     * Display a listing of purchase requests
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = PurchaseRequest::with([
                'requestedBy',
                'property',
                'unit',
                'preferredVendor',
                'createdBy',
                'updatedBy'
            ]);
            
            // Apply branch filtering
            $this->applyBranchFilter($query, $request, $user);

            // Apply filters
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }
            if ($request->has('priority')) {
                $query->where('priority', $request->priority);
            }
            if ($request->has('property_id')) {
                $query->where('property_id', $request->property_id);
            }
            if ($request->has('requested_by')) {
                $query->where('requested_by', $request->requested_by);
            }
            if ($request->has('department')) {
                $query->where('department', $request->department);
            }
            if ($request->has('request_date_from') && $request->has('request_date_to')) {
                $query->whereBetween('request_date', [
                    $request->request_date_from,
                    $request->request_date_to
                ]);
            }
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('request_number', 'like', "%{$search}%")
                      ->orWhere('notes', 'like', "%{$search}%")
                      ->orWhereHas('requestedBy', function($userQuery) use ($search) {
                          $userQuery->where('name', 'like', "%{$search}%");
                      })
                      ->orWhereHas('property', function($propertyQuery) use ($search) {
                          $propertyQuery->where('name', 'like', "%{$search}%");
                      });
                });
            }

            // Sorting and pagination
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $perPage = $request->get('per_page', 15);
            
            $requests = $query->orderBy($sortBy, $sortOrder)->paginate($perPage);

            // Append computed properties and ensure relationships are serialized
            $requests->getCollection()->transform(function ($purchaseRequest) {
                $purchaseRequest->append(['status_color', 'priority_color', 'formatted_total_amount']);
                
                // Ensure preferredVendor relationship is loaded and accessible
                if ($purchaseRequest->preferred_vendor_id) {
                    // Force load if not already loaded
                    if (!$purchaseRequest->relationLoaded('preferredVendor')) {
                        $purchaseRequest->load('preferredVendor');
                    }
                    
                    Log::info('Purchase request vendor check', [
                        'request_id' => $purchaseRequest->id,
                        'request_number' => $purchaseRequest->request_number,
                        'preferred_vendor_id' => $purchaseRequest->preferred_vendor_id,
                        'has_preferredVendor' => $purchaseRequest->relationLoaded('preferredVendor'),
                        'preferredVendor' => $purchaseRequest->preferredVendor ? [
                            'id' => $purchaseRequest->preferredVendor->id,
                            'vendor_name' => $purchaseRequest->preferredVendor->vendor_name ?? null,
                            'name' => $purchaseRequest->preferredVendor->name ?? null,
                        ] : null,
                    ]);
                } else {
                    Log::info('Purchase request has no vendor', [
                        'request_id' => $purchaseRequest->id,
                        'request_number' => $purchaseRequest->request_number,
                        'preferred_vendor_id' => $purchaseRequest->preferred_vendor_id,
                    ]);
                }
                
                return $purchaseRequest;
            });

            // Debug: Check first item's structure
            $firstItem = $requests->items()[0] ?? null;
            if ($firstItem) {
                Log::info('First purchase request in response', [
                    'id' => $firstItem->id,
                    'request_number' => $firstItem->request_number,
                    'preferred_vendor_id' => $firstItem->preferred_vendor_id,
                    'preferredVendor_loaded' => $firstItem->relationLoaded('preferredVendor'),
                    'preferredVendor_data' => $firstItem->preferredVendor ? [
                        'id' => $firstItem->preferredVendor->id,
                        'vendor_name' => $firstItem->preferredVendor->vendor_name ?? null,
                        'name' => $firstItem->preferredVendor->name ?? null,
                    ] : null,
                ]);
                
                // Debug: Check if preferredVendor is in toArray()
                $firstItemArray = $firstItem->toArray();
                Log::info('First item toArray check', [
                    'has_preferredVendor_key' => isset($firstItemArray['preferred_vendor']),
                    'preferredVendor_in_array' => $firstItemArray['preferred_vendor'] ?? 'not in array',
                ]);
            }
            
            return response()->json([
                'success' => true,
                'data' => $requests->items(),
                'pagination' => [
                    'current_page' => $requests->currentPage(),
                    'last_page' => $requests->lastPage(),
                    'per_page' => $requests->perPage(),
                    'total' => $requests->total()
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch purchase requests',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created purchase request
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), $this->getValidationRules(false));

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $data = $request->all();
            $rawSupportingDocs = $data['supporting_docs'] ?? [];
            unset($data['supporting_docs']);

            $data = $this->preparePurchaseRequestData($data, false);
            
            // Auto-assign branch_id from property or user's default branch
            if (!isset($data['branch_id']) || empty($data['branch_id'])) {
                $data['branch_id'] = $this->getBranchIdForPurchaseRequest($data['property_id'] ?? null);
            }
            
            $purchaseRequest = PurchaseRequest::create($data);
            
            // Process file uploads
            $uploadedDocs = $this->processFileUploads($request, $purchaseRequest->id);
            
            // Merge and save supporting docs
            $allDocs = array_merge($rawSupportingDocs, $uploadedDocs);
            $validDocs = array_filter($allDocs, function($doc) {
                return !empty($doc['path']) || !empty($doc['url']);
            });
            
            $purchaseRequest->supporting_docs = array_values($validDocs);
            $purchaseRequest->save();

            // Create audit log
            $this->createAuditLog($purchaseRequest->id, [
                'action' => 'Purchase Request Created',
                'details' => "Purchase request {$purchaseRequest->request_number} was created",
                'user_name' => Auth::user()?->name ?? 'System',
                'user_role' => Auth::user()?->userRole?->name ?? 'System',
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Purchase request created successfully',
                'data' => $this->loadRelationships($purchaseRequest)
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create purchase request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified purchase request
     */
    public function show(string $id): JsonResponse
    {
        try {
            $purchaseRequest = PurchaseRequest::with([
                'requestedBy',
                'property',
                'unit',
                'preferredVendor',
                'createdBy',
                'updatedBy'
            ])->findOrFail($id);

            $purchaseRequest->append(['status_color', 'priority_color', 'formatted_total_amount']);

            return response()->json([
                'success' => true,
                'data' => $purchaseRequest
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Purchase request not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified purchase request
     */
    public function update(Request $request, string $id): JsonResponse
    {
        // Prepare request data - parse JSON strings from FormData before validation
        $requestData = $request->all();
        
        // Debug: Log raw request data
        Log::info('Update request received', [
            'request_method' => $request->method(),
            'content_type' => $request->header('Content-Type'),
            'data_keys' => array_keys($requestData),
            'items_type' => isset($requestData['items']) ? gettype($requestData['items']) : 'not set',
            'items_value' => isset($requestData['items']) ? (is_string($requestData['items']) ? substr($requestData['items'], 0, 100) : $requestData['items']) : null,
            'existing_supporting_docs_type' => isset($requestData['existing_supporting_docs']) ? gettype($requestData['existing_supporting_docs']) : 'not set',
            'existing_supporting_docs_value' => isset($requestData['existing_supporting_docs']) ? (is_string($requestData['existing_supporting_docs']) ? substr($requestData['existing_supporting_docs'], 0, 100) : $requestData['existing_supporting_docs']) : null,
            'has_files' => !empty($request->allFiles()),
            'files_keys' => array_keys($request->allFiles()),
        ]);
        
        // Parse items if sent as JSON string (from FormData)
        // Keep existing_supporting_docs as string for validation (validation expects string)
        if (isset($requestData['items']) && is_string($requestData['items'])) {
            $requestData['items'] = json_decode($requestData['items'], true) ?? [];
            Log::info('Parsed items from JSON', ['items_count' => count($requestData['items'])]);
        }
        
        // Get validation rules
        $rules = $this->getValidationRules(true);
        
        // Exclude supporting_docs from validation - we handle file validation separately in processFileUploads
        // This prevents issues with FormData array notation (supporting_docs[] vs supporting_docs.*)
        unset($rules['supporting_docs']);
        unset($rules['supporting_docs.*']);
        
        // Debug: Log validation rules and data being validated
        Log::info('Running validation', [
            'rules_keys' => array_keys($rules),
            'data_keys' => array_keys($requestData),
        ]);
        
        $validator = Validator::make($requestData, $rules);

        if ($validator->fails()) {
            Log::warning('Validation failed', [
                'errors' => $validator->errors()->toArray(),
                'request_data_keys' => array_keys($requestData),
                'request_files_keys' => array_keys($request->allFiles()),
                'items_type' => isset($requestData['items']) ? gettype($requestData['items']) : 'not set',
                'existing_supporting_docs_type' => isset($requestData['existing_supporting_docs']) ? gettype($requestData['existing_supporting_docs']) : 'not set',
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $purchaseRequest = PurchaseRequest::findOrFail($id);
            $data = $requestData; // Use already parsed data
            $oldStatus = $purchaseRequest->status;
            
            // Debug: Log what we're receiving for preferred_vendor_id
            Log::info('Update request data', [
                'request_id' => $id,
                'preferred_vendor_id_received' => $data['preferred_vendor_id'] ?? 'not set',
                'preferred_vendor_id_type' => isset($data['preferred_vendor_id']) ? gettype($data['preferred_vendor_id']) : 'not set',
                'preferred_vendor_id_current' => $purchaseRequest->preferred_vendor_id,
            ]);
            
            // Handle empty string for preferred_vendor_id (convert to null)
            if (isset($data['preferred_vendor_id']) && $data['preferred_vendor_id'] === '') {
                $data['preferred_vendor_id'] = null;
            }
            if (isset($data['preferred_vendor_id']) && is_string($data['preferred_vendor_id'])) {
                $data['preferred_vendor_id'] = $data['preferred_vendor_id'] ? (int)$data['preferred_vendor_id'] : null;
            }
            
            // Parse existing_supporting_docs AFTER validation (validation expects string)
            $existingDocs = [];
            if (isset($data['existing_supporting_docs'])) {
                if (is_string($data['existing_supporting_docs'])) {
                    $existingDocs = json_decode($data['existing_supporting_docs'], true) ?? [];
                    Log::info('Parsed existing_supporting_docs from JSON string', ['count' => count($existingDocs)]);
                } elseif (is_array($data['existing_supporting_docs'])) {
                    $existingDocs = $data['existing_supporting_docs'];
                    Log::info('Using existing_supporting_docs as array', ['count' => count($existingDocs)]);
                }
            } else {
                $existingDocs = $purchaseRequest->supporting_docs ?? [];
                Log::info('No existing_supporting_docs in request, using current', ['count' => count($existingDocs)]);
            }
            
            unset($data['existing_supporting_docs'], $data['supporting_docs']);

            $data = $this->preparePurchaseRequestData($data, true);
            
            // Debug: Log data before update
            Log::info('Data before update', [
                'preferred_vendor_id' => $data['preferred_vendor_id'] ?? 'not set',
                'preferred_vendor_id_type' => isset($data['preferred_vendor_id']) ? gettype($data['preferred_vendor_id']) : 'not set',
            ]);
            
            $purchaseRequest->update($data);
            
            // Debug: Log after update
            $purchaseRequest->refresh();
            Log::info('Data after update', [
                'preferred_vendor_id' => $purchaseRequest->preferred_vendor_id,
            ]);
            
            // Process new file uploads
            $uploadedDocs = $this->processFileUploads($request, $id);
            
            // Merge and save supporting docs
            $finalSupportingDocs = array_merge($existingDocs, $uploadedDocs);
            $validDocs = array_filter($finalSupportingDocs, function($doc) {
                return !empty($doc['path']) || !empty($doc['url']);
            });
            
            if (!empty($validDocs)) {
                $purchaseRequest->supporting_docs = array_values($validDocs);
            } elseif (empty($existingDocs) && empty($uploadedDocs)) {
                $purchaseRequest->supporting_docs = [];
            }
            $purchaseRequest->save();
            $purchaseRequest->refresh();

            // Create audit log for status changes
            if (isset($data['status']) && $data['status'] !== $oldStatus) {
                $action = match($data['status']) {
                    'approved' => 'Purchase Request Approved',
                    'rejected' => 'Purchase Request Rejected',
                    default => 'Purchase Request Updated',
                };
                
                $details = $action;
                if ($data['status'] === 'rejected' && isset($data['rejection_reason'])) {
                    $details .= ": {$data['rejection_reason']}";
                }
                
                $this->createAuditLog($purchaseRequest->id, [
                    'action' => $action,
                    'details' => $details,
                    'user_name' => Auth::user()?->name ?? 'System',
                    'user_role' => Auth::user()?->userRole?->name ?? 'System',
                ]);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Purchase request updated successfully',
                'data' => $this->loadRelationships($purchaseRequest)
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Update failed', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update purchase request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified purchase request
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            
            $purchaseRequest = PurchaseRequest::findOrFail($id);
            
            // Delete associated files
            if ($purchaseRequest->supporting_docs && is_array($purchaseRequest->supporting_docs)) {
                foreach ($purchaseRequest->supporting_docs as $doc) {
                    if (isset($doc['path']) && Storage::disk('public')->exists($doc['path'])) {
                        Storage::disk('public')->delete($doc['path']);
                    }
                }
            }
            
            // Delete the directory
            $directory = "purchase-requests/{$id}";
            if (Storage::disk('public')->exists($directory)) {
                Storage::disk('public')->deleteDirectory($directory);
            }
            
            $purchaseRequest->delete();
            
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Purchase request deleted successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete purchase request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get purchase request statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => [
                    'total' => PurchaseRequest::count(),
                    'pending' => PurchaseRequest::pending()->count(),
                    'approved' => PurchaseRequest::approved()->count(),
                    'rejected' => PurchaseRequest::rejected()->count(),
                    'total_value' => PurchaseRequest::sum('total_amount'),
                    'high_priority' => PurchaseRequest::highPriority()->count(),
                    'urgent' => PurchaseRequest::urgent()->count(),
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
     * Get audit trail for purchase request
     */
    public function getAuditTrail(string $id): JsonResponse
    {
        try {
            PurchaseRequest::findOrFail($id);
            
            $auditLogs = DB::table('purchase_request_audit_logs')
                ->where('purchase_request_id', $id)
                ->orderBy('log_date', 'desc')
                ->orderBy('log_time', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $auditLogs
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch audit trail',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create audit log entry
     */
    private function createAuditLog(int $purchaseRequestId, array $data): void
    {
        try {
            DB::table('purchase_request_audit_logs')->insert([
                'purchase_request_id' => $purchaseRequestId,
                'log_date' => now()->toDateString(),
                'log_time' => now()->toTimeString(),
                'user_name' => $data['user_name'] ?? 'System',
                'user_role' => $data['user_role'] ?? 'System',
                'action' => $data['action'],
                'details' => $data['details'],
                'references' => isset($data['references']) ? json_encode($data['references']) : null,
                'accounting_impact' => $data['accounting_impact'] ?? null,
                'category' => 'PURCHASE_REQUEST',
                'is_system_generated' => $data['is_system_generated'] ?? false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create audit log: ' . $e->getMessage());
        }
    }

    /**
     * Download a supporting document for a purchase request
     */
    public function downloadDocument(string $id, string $filename)
    {
        try {
            $purchaseRequest = PurchaseRequest::findOrFail($id);
            $decodedFilename = urldecode($filename);
            
            // Check supporting_docs first (most reliable)
            $supportingDocs = $purchaseRequest->supporting_docs ?? [];
            foreach ($supportingDocs as $doc) {
                if (isset($doc['name']) && ($doc['name'] === $decodedFilename || $doc['name'] === $filename)) {
                    if (isset($doc['path']) && Storage::disk('public')->exists($doc['path'])) {
                        return Storage::disk('public')->download($doc['path'], $decodedFilename);
                    }
                    if (isset($doc['url'])) {
                        $urlPath = parse_url($doc['url'], PHP_URL_PATH);
                        if ($urlPath) {
                            $storagePath = ltrim($urlPath, '/storage/');
                            if (Storage::disk('public')->exists($storagePath)) {
                                return Storage::disk('public')->download($storagePath, $decodedFilename);
                            }
                        }
                    }
                }
            }
            
            // Try standard paths
            $possiblePaths = [
                "purchase-requests/{$id}/{$decodedFilename}",
                "purchase-requests/{$id}/{$filename}",
            ];
            
            foreach ($possiblePaths as $path) {
                if (Storage::disk('public')->exists($path)) {
                    return Storage::disk('public')->download($path, $decodedFilename);
                }
            }
            
            // Search in directory by filename
            $purchaseRequestDir = "purchase-requests/{$id}";
            if (Storage::disk('public')->exists($purchaseRequestDir)) {
                $filesInDir = Storage::disk('public')->files($purchaseRequestDir);
                foreach ($filesInDir as $filePath) {
                    $basename = basename($filePath);
                    if ($basename === $decodedFilename || $basename === $filename || 
                        stripos($basename, $decodedFilename) !== false) {
                        return Storage::disk('public')->download($filePath, $decodedFilename);
                    }
                }
            }
            
            return response()->json([
                'success' => false,
                'message' => 'File not found. Please check if the file exists in storage.',
            ], 404);
            
        } catch (\Exception $e) {
            Log::error("Download error: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to download file',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
