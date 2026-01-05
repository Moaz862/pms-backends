<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaintenanceRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MaintenanceRequestController extends Controller
{
    /**
     * Display a listing of maintenance requests
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = MaintenanceRequest::with([
                'property',
                'unit',
                'city',
                'tenant',
                'assignedContact',
                'contract',
                'vendor',
                'assignedStaff',
                'createdBy'
            ]);

            // Apply filters
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('priority')) {
                $query->where('priority', $request->priority);
            }

            if ($request->has('category')) {
                $query->where('category', $request->category);
            }

            if ($request->has('property_id')) {
                $query->where('property_id', $request->property_id);
            }

            if ($request->has('unit_id')) {
                $query->where('unit_id', $request->unit_id);
            }

            if ($request->has('tenant_id')) {
                $query->where('tenant_id', $request->tenant_id);
            }

            if ($request->has('assigned_vendor_id')) {
                $query->where('assigned_vendor_id', $request->assigned_vendor_id);
            }

            if ($request->has('is_emergency')) {
                $query->where('is_emergency', $request->is_emergency === 'true');
            }

            if ($request->has('overdue') && $request->overdue === 'true') {
                $query->overdue();
            }

            if ($request->has('requested_date_from') && $request->has('requested_date_to')) {
                $query->whereBetween('requested_date', [
                    $request->requested_date_from,
                    $request->requested_date_to
                ]);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('request_number', 'like', "%{$search}%")
                      ->orWhere('title', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhereHas('property', function($propertyQuery) use ($search) {
                          $propertyQuery->where('property_name', 'like', "%{$search}%");
                      });
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'created_at');
            $sortOrder = $request->get('sort_order', 'desc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $requests = $query->paginate($perPage);

            // Append computed properties
            $requests->getCollection()->transform(function ($maintenanceRequest) {
                $maintenanceRequest->append([
                    'status_color',
                    'priority_color',
                    'is_overdue',
                    'days_overdue',
                    'formatted_estimated_cost',
                    'formatted_actual_cost'
                ]);
                return $maintenanceRequest;
            });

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
                'message' => 'Failed to fetch maintenance requests',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created maintenance request
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'property_id' => 'required|exists:properties,id',
            'unit_id' => 'nullable|exists:units,id',
            'city_id' => 'nullable|exists:cities,id',
            'tenant_id' => 'nullable|exists:contacts,id',
            'assigned_contact_id' => 'nullable|string|exists:contacts,id',
            'contract_id' => 'nullable|exists:contracts,id',
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'category' => 'required|in:plumbing,electrical,hvac,appliances,carpentry,painting,pest_control,cleaning,landscaping,security,general,other',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'request_type' => 'nullable|in:tenant,landlord,internal,inspection',
            'requested_date' => 'nullable|date',
            'scheduled_date' => 'nullable|date',
            'preferred_time' => 'nullable|date_format:H:i',
            'estimated_cost' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|max:10',
            'tenant_notes' => 'nullable|string',
            'internal_notes' => 'nullable|string',
            'requires_tenant_access' => 'nullable|boolean',
            'is_emergency' => 'nullable|boolean',
            'attachments' => 'nullable|array',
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

            $data = $request->all();
            $data['requested_date'] = $data['requested_date'] ?? now()->toDateString();
            $data['status'] = 'pending';
            
            // Set created_by if authenticated
            if (Auth::check()) {
                $data['created_by'] = Auth::id();
            }

            $maintenanceRequest = MaintenanceRequest::create($data);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Maintenance request created successfully',
                'data' => $maintenanceRequest->load([
                    'property',
                    'unit',
                    'city',
                    'tenant',
                    'assignedContact',
                    'contract'
                ])
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create maintenance request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified maintenance request
     */
    public function show(string $id): JsonResponse
    {
        try {
            $maintenanceRequest = MaintenanceRequest::with([
                'property',
                'unit',
                'city',
                'tenant',
                'assignedContact',
                'contract',
                'vendor',
                'assignedStaff',
                'createdBy',
                'updatedBy'
            ])->findOrFail($id);

            $maintenanceRequest->append([
                'status_color',
                'priority_color',
                'is_overdue',
                'days_overdue',
                'formatted_estimated_cost',
                'formatted_actual_cost'
            ]);

            return response()->json([
                'success' => true,
                'data' => $maintenanceRequest
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Maintenance request not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified maintenance request
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'property_id' => 'sometimes|required|exists:properties,id',
            'unit_id' => 'nullable|exists:units,id',
            'city_id' => 'nullable|exists:cities,id',
            'tenant_id' => 'nullable|exists:contacts,id',
            'assigned_contact_id' => 'nullable|string|exists:contacts,id',
            'contract_id' => 'nullable|exists:contracts,id',
            'assigned_vendor_id' => 'nullable|exists:maintenance_vendors,id',
            'assigned_to' => 'nullable|exists:users,id',
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
            'category' => 'sometimes|required|in:plumbing,electrical,hvac,appliances,carpentry,painting,pest_control,cleaning,landscaping,security,general,other',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'status' => 'nullable|in:pending,assigned,in_progress,on_hold,completed,cancelled,rejected',
            'request_type' => 'nullable|in:tenant,landlord,internal,inspection',
            'scheduled_date' => 'nullable|date',
            'completed_date' => 'nullable|date',
            'preferred_time' => 'nullable|date_format:H:i',
            'estimated_cost' => 'nullable|numeric|min:0',
            'actual_cost' => 'nullable|numeric|min:0',
            'currency' => 'nullable|string|max:10',
            'tenant_notes' => 'nullable|string',
            'internal_notes' => 'nullable|string',
            'resolution_notes' => 'nullable|string',
            'requires_tenant_access' => 'nullable|boolean',
            'is_emergency' => 'nullable|boolean',
            'attachments' => 'nullable|array',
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

            $maintenanceRequest = MaintenanceRequest::findOrFail($id);
            
            $data = $request->all();
            
            // Log the incoming data for debugging
            \Log::info('Maintenance Request Update', [
                'id' => $id,
                'incoming_data' => $data,
                'assigned_contact_id' => $data['assigned_contact_id'] ?? 'not set',
                'assigned_contact_id_type' => gettype($data['assigned_contact_id'] ?? null),
                'request_all' => $request->all(),
                'request_json' => $request->getContent()
            ]);
            
            // Set updated_by if authenticated
            if (Auth::check()) {
                $data['updated_by'] = Auth::id();
            }

            // Track status changes with timestamps
            if (isset($data['status']) && $data['status'] !== $maintenanceRequest->status) {
                switch ($data['status']) {
                    case 'assigned':
                        $data['assigned_at'] = now();
                        break;
                    case 'in_progress':
                        $data['started_at'] = now();
                        break;
                    case 'completed':
                        $data['completed_at'] = now();
                        $data['completed_date'] = now()->toDateString();
                        break;
                }
            }

            // Log before update
            \Log::info('Before update', [
                'current_assigned_contact_id' => $maintenanceRequest->assigned_contact_id,
                'new_assigned_contact_id' => $data['assigned_contact_id'] ?? null,
                'data_keys' => array_keys($data),
                'has_assigned_contact_id_key' => array_key_exists('assigned_contact_id', $data)
            ]);
            
            // Update the model - Laravel's update() should handle null values correctly
            $maintenanceRequest->fill($data);
            $maintenanceRequest->save();
            
            // Log after update
            \Log::info('After update', [
                'assigned_contact_id' => $maintenanceRequest->fresh()->assigned_contact_id
            ]);
            
            // Refresh the model to ensure relationships are loaded
            $maintenanceRequest->refresh();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Maintenance request updated successfully',
                'data' => $maintenanceRequest->load([
                    'property',
                    'unit',
                    'city',
                    'tenant',
                    'assignedContact',
                    'contract',
                    'vendor',
                    'assignedStaff'
                ])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update maintenance request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified maintenance request
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $maintenanceRequest = MaintenanceRequest::findOrFail($id);
            $maintenanceRequest->delete();

            return response()->json([
                'success' => true,
                'message' => 'Maintenance request deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete maintenance request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Assign vendor to maintenance request
     */
    public function assignVendor(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'vendor_id' => 'required|exists:maintenance_vendors,id',
            'scheduled_date' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $maintenanceRequest = MaintenanceRequest::findOrFail($id);
            
            $maintenanceRequest->update([
                'assigned_vendor_id' => $request->vendor_id,
                'scheduled_date' => $request->scheduled_date ?? $maintenanceRequest->scheduled_date,
                'status' => 'assigned',
                'assigned_at' => now(),
                'updated_by' => Auth::id() ?? null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Vendor assigned successfully',
                'data' => $maintenanceRequest->load('vendor')
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to assign vendor',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get maintenance request statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            // Compute base statistics
            $total = MaintenanceRequest::count();
            $pending = MaintenanceRequest::pending()->count();
            $inProgress = MaintenanceRequest::inProgress()->count();
            $completed = MaintenanceRequest::completed()->count();
            $urgent = MaintenanceRequest::urgent()->count();
            $emergency = MaintenanceRequest::emergency()->count();
            $overdue = MaintenanceRequest::overdue()->count();
            $totalEstimatedCost = MaintenanceRequest::sum('estimated_cost');
            $totalActualCost = MaintenanceRequest::sum('actual_cost');

            // Return both naming conventions for compatibility with different frontend pages
            $stats = [
                // Short keys (used by maintenance page)
                'total' => $total,
                'pending' => $pending,
                'in_progress' => $inProgress,
                'completed' => $completed,
                'urgent' => $urgent,
                'emergency' => $emergency,
                'overdue' => $overdue,
                'total_estimated_cost' => $totalEstimatedCost,
                'total_actual_cost' => $totalActualCost,

                // Verbose keys (used by dashboard)
                'total_requests' => $total,
                'pending_requests' => $pending,
                'in_progress_requests' => $inProgress,
                'completed_requests' => $completed,
                'urgent_requests' => $urgent,
                'emergency_requests' => $emergency,
                'overdue_requests' => $overdue,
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

    /**
     * Get comprehensive analytics for maintenance reports
     */
    public function analytics(Request $request): JsonResponse
    {
        try {
            $dateFrom = $request->get('date_from', now()->subMonths(6)->startOfMonth());
            $dateTo = $request->get('date_to', now()->endOfMonth());
            
            $query = MaintenanceRequest::whereBetween('created_at', [$dateFrom, $dateTo]);
            
            // Overview Statistics
            $totalWorkOrders = $query->count();
            $completedOrders = $query->where('status', 'completed')->count();
            $pendingOrders = $query->where('status', 'pending')->count();
            $inProgressOrders = $query->where('status', 'in_progress')->count();
            
            // Calculate average resolution time (in days)
            $completedRequests = MaintenanceRequest::where('status', 'completed')
                ->whereBetween('created_at', [$dateFrom, $dateTo])
                ->whereNotNull('completed_date')
                ->get();
            
            $avgResolutionTime = 0;
            if ($completedRequests->count() > 0) {
                $totalDays = $completedRequests->sum(function($request) {
                    return $request->created_at->diffInDays($request->completed_date);
                });
                $avgResolutionTime = round($totalDays / $completedRequests->count(), 1);
            }
            
            // Total costs
            $totalEstimatedCost = $query->sum('estimated_cost') ?? 0;
            $totalActualCost = $query->sum('actual_cost') ?? 0;
            $totalCost = $totalActualCost > 0 ? $totalActualCost : $totalEstimatedCost;
            
            // Cost Analysis by Category
            $costByCategory = MaintenanceRequest::whereBetween('created_at', [$dateFrom, $dateTo])
                ->select('category', DB::raw('SUM(COALESCE(actual_cost, estimated_cost, 0)) as total_cost'), DB::raw('COUNT(*) as count'))
                ->groupBy('category')
                ->get()
                ->map(function($item) use ($totalCost) {
                    return [
                        'category' => ucfirst($item->category ?? 'General'),
                        'cost' => (float) $item->total_cost,
                        'count' => $item->count,
                        'percentage' => $totalCost > 0 ? round(($item->total_cost / $totalCost) * 100, 1) : 0
                    ];
                })
                ->sortByDesc('cost')
                ->values();
            
            // Monthly Trends (last 6 months)
            $monthlyTrends = [];
            for ($i = 5; $i >= 0; $i--) {
                $monthStart = now()->subMonths($i)->startOfMonth();
                $monthEnd = now()->subMonths($i)->endOfMonth();
                $monthName = $monthStart->format('M');
                
                $monthRequests = MaintenanceRequest::whereBetween('created_at', [$monthStart, $monthEnd])->count();
                $monthCost = MaintenanceRequest::whereBetween('created_at', [$monthStart, $monthEnd])
                    ->sum(DB::raw('COALESCE(actual_cost, estimated_cost, 0)')) ?? 0;
                
                $monthlyTrends[] = [
                    'month' => $monthName,
                    'count' => $monthRequests,
                    'cost' => (float) $monthCost
                ];
            }
            
            // Technician Performance
            $technicianPerformance = MaintenanceRequest::whereBetween('created_at', [$dateFrom, $dateTo])
                ->whereNotNull('assigned_contact_id')
                ->whereHas('assignedContact', function($q) {
                    $q->where('type', 'technician');
                })
                ->with('assignedContact')
                ->get()
                ->groupBy('assigned_contact_id')
                ->map(function($requests, $contactId) {
                    $contact = $requests->first()->assignedContact;
                    $completed = $requests->where('status', 'completed')->count();
                    $completedWithDate = $requests->where('status', 'completed')->whereNotNull('completed_date');
                    
                    $avgTime = 0;
                    if ($completedWithDate->count() > 0) {
                        $totalDays = $completedWithDate->sum(function($req) {
                            return $req->created_at->diffInDays($req->completed_date);
                        });
                        $avgTime = round($totalDays / $completedWithDate->count(), 1);
                    }
                    
                    // Calculate rating based on completion rate and average time
                    $completionRate = $requests->count() > 0 ? ($completed / $requests->count()) * 100 : 0;
                    $rating = min(5, max(3, 4 + ($completionRate / 100) - ($avgTime / 10)));
                    
                    return [
                        'name' => $contact->name ?? 'Unknown',
                        'completed' => $completed,
                        'total' => $requests->count(),
                        'avgTime' => $avgTime,
                        'rating' => round($rating, 1)
                    ];
                })
                ->sortByDesc('completed')
                ->take(10)
                ->values();
            
            // Recurring Issues
            $recurringIssues = MaintenanceRequest::whereBetween('created_at', [$dateFrom, $dateTo])
                ->select('title', DB::raw('COUNT(*) as frequency'), 
                    DB::raw('AVG(COALESCE(actual_cost, estimated_cost, 0)) as avg_cost'))
                ->groupBy('title')
                ->having('frequency', '>', 1)
                ->orderByDesc('frequency')
                ->get()
                ->map(function($item) {
                    return [
                        'issue' => $item->title,
                        'frequency' => $item->frequency,
                        'avgCost' => (float) ($item->avg_cost ?? 0),
                        'totalCost' => (float) ($item->frequency * ($item->avg_cost ?? 0))
                    ];
                })
                ->take(10)
                ->values();
            
            return response()->json([
                'success' => true,
                'data' => [
                    'overview' => [
                        'totalWorkOrders' => $totalWorkOrders,
                        'completedOrders' => $completedOrders,
                        'pendingOrders' => $pendingOrders,
                        'inProgressOrders' => $inProgressOrders,
                        'avgResolutionTime' => $avgResolutionTime,
                        'totalCost' => $totalCost,
                        'totalEstimatedCost' => $totalEstimatedCost,
                        'totalActualCost' => $totalActualCost,
                    ],
                    'monthlyTrends' => $monthlyTrends,
                    'costAnalysis' => $costByCategory,
                    'technicianPerformance' => $technicianPerformance,
                    'recurringIssues' => $recurringIssues,
                ]
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch analytics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Add comment to maintenance request
     */
    public function addComment(Request $request, $id): JsonResponse
    {
        try {
            $maintenanceRequest = MaintenanceRequest::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'comment' => 'required|string',
                'comment_type' => 'nullable|in:note,status_change,cost_update,vendor_update,general',
                'is_internal' => 'nullable|boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $comment = $maintenanceRequest->comments()->create([
                'comment' => $request->comment,
                'comment_type' => $request->comment_type ?? 'general',
                'commented_by' => Auth::id() ?? null,
                'is_internal' => $request->is_internal ?? false,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Comment added successfully',
                'data' => $comment->load('commentedBy')
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to add comment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get comments for maintenance request
     */
    public function getComments($id): JsonResponse
    {
        try {
            $maintenanceRequest = MaintenanceRequest::findOrFail($id);
            $comments = $maintenanceRequest->comments()->with('commentedBy')->get();

            return response()->json([
                'success' => true,
                'data' => $comments
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch comments',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Upload images for maintenance request (before/after images)
     * Optimized to handle up to 5 images efficiently
     */
    public function uploadImages(Request $request, $id): JsonResponse
    {
        try {
            $maintenanceRequest = MaintenanceRequest::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'images' => 'required|array|max:5',
                'images.*' => 'required|image|mimes:jpeg,jpg,png,webp|max:2048', // 2MB max per image
                'image_type' => 'nullable|in:before,after',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $imageType = $request->input('image_type', 'before');
            $uploadedImages = [];
            $currentAttachments = $maintenanceRequest->attachments ?? [];

            // Process images efficiently
            foreach ($request->file('images') as $image) {
                // Generate unique filename to prevent conflicts
                $filename = time() . '_' . uniqid() . '.' . $image->getClientOriginalExtension();
                $path = $image->storeAs('maintenance-requests/' . $id, $filename, 'public');
                
                // Store image metadata with web route URL (accessible without API middleware)
                $imageData = [
                    'path' => $path,
                    'url' => url("/maintenance-images/{$id}/{$filename}"),
                    'type' => $imageType,
                    'original_name' => $image->getClientOriginalName(),
                    'size' => $image->getSize(),
                    'mime_type' => $image->getMimeType(),
                    'uploaded_at' => now()->toISOString(),
                    'uploaded_by' => Auth::id(),
                ];

                $uploadedImages[] = $imageData;
            }

            // Merge with existing attachments
            $updatedAttachments = array_merge($currentAttachments, $uploadedImages);

            // Update maintenance request
            $maintenanceRequest->attachments = $updatedAttachments;
            $maintenanceRequest->save();

            return response()->json([
                'success' => true,
                'message' => 'Images uploaded successfully',
                'data' => [
                    'uploaded_images' => $uploadedImages,
                    'total_images' => count($updatedAttachments)
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload images',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Serve maintenance request image
     */
    public function serveImage($id, $filename)
    {
        try {
            $maintenanceRequest = MaintenanceRequest::findOrFail($id);
            $attachments = $maintenanceRequest->attachments ?? [];
            
            // Find the image in attachments
            $image = null;
            foreach ($attachments as $attachment) {
                if (isset($attachment['path']) && str_contains($attachment['path'], $filename)) {
                    $image = $attachment;
                    break;
                }
            }

            if (!$image || !isset($image['path'])) {
                abort(404, 'Image not found');
            }

            $path = $image['path'];
            
            if (!Storage::disk('public')->exists($path)) {
                abort(404, 'Image file not found');
            }

            return Storage::disk('public')->response($path);
        } catch (\Exception $e) {
            abort(404, 'Image not found');
        }
    }

    /**
     * Delete an image from maintenance request
     */
    public function deleteImage(Request $request, $id): JsonResponse
    {
        try {
            $maintenanceRequest = MaintenanceRequest::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'image_path' => 'required|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $imagePath = $request->input('image_path');
            $attachments = $maintenanceRequest->attachments ?? [];

            // Find and remove the image
            $attachments = array_filter($attachments, function($attachment) use ($imagePath) {
                return isset($attachment['path']) && $attachment['path'] !== $imagePath;
            });

            // Delete file from storage
            if (Storage::disk('public')->exists($imagePath)) {
                Storage::disk('public')->delete($imagePath);
            }

            // Update maintenance request
            $maintenanceRequest->attachments = array_values($attachments);
            $maintenanceRequest->save();

            return response()->json([
                'success' => true,
                'message' => 'Image deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete image',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
