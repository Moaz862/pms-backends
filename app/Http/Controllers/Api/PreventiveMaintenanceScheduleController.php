<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\PreventiveMaintenanceSchedule;
use App\Models\PreventiveMaintenanceAuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class PreventiveMaintenanceScheduleController extends Controller
{
    /**
     * Display a listing of preventive maintenance schedules
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = PreventiveMaintenanceSchedule::with([
                'property',
                'unit',
                'assignedToUser',
                'assignedVendor',
                'createdByUser',
                'updatedByUser'
            ]);

            // Apply filters
            if ($request->has('status')) {
                if ($request->status === 'overdue') {
                    $query->overdue();
                } elseif ($request->status === 'completed') {
                    $query->completed();
                } else {
                    $query->where('status', $request->status);
                }
            }

            if ($request->has('priority')) {
                $query->where('priority', $request->priority);
            }

            if ($request->has('frequency')) {
                $query->where('frequency', $request->frequency);
            }

            if ($request->has('property_id')) {
                $query->where('property_id', $request->property_id);
            }

            if ($request->has('assigned_to')) {
                $query->where('assigned_to', $request->assigned_to);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('schedule_number', 'like', "%{$search}%")
                      ->orWhere('title', 'like', "%{$search}%")
                      ->orWhere('asset_name', 'like', "%{$search}%")
                      ->orWhere('asset_tag', 'like', "%{$search}%")
                      ->orWhereHas('assignedToUser', function($userQuery) use ($search) {
                          $userQuery->where('name', 'like', "%{$search}%");
                      })
                      ->orWhereHas('property', function($propertyQuery) use ($search) {
                          $propertyQuery->where('name', 'like', "%{$search}%");
                      });
                });
            }

            // Sorting
            $sortBy = $request->get('sort_by', 'next_due_date');
            $sortOrder = $request->get('sort_order', 'asc');
            $query->orderBy($sortBy, $sortOrder);

            // Pagination
            $perPage = $request->get('per_page', 15);
            $schedules = $query->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $schedules->items(),
                'pagination' => [
                    'current_page' => $schedules->currentPage(),
                    'last_page' => $schedules->lastPage(),
                    'per_page' => $schedules->perPage(),
                    'total' => $schedules->total()
                ]
            ]);

        } catch (\Illuminate\Database\QueryException $e) {
            Log::error('Preventive Maintenance Schedule Query Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Database error. Please ensure migrations have been run.',
                'error' => config('app.debug') ? $e->getMessage() : 'Database connection error'
            ], 500);
        } catch (\Exception $e) {
            Log::error('Preventive Maintenance Schedule Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch preventive maintenance schedules',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Store a newly created preventive maintenance schedule
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'property_id' => 'nullable|exists:properties,id',
            'unit_id' => 'nullable|exists:units,id',
            'asset_name' => 'nullable|string|max:255',
            'asset_tag' => 'nullable|string|max:255',
            'frequency' => 'required|in:daily,weekly,monthly,quarterly,bi-annual,annual',
            'start_date' => 'required|date',
            'next_due_date' => 'required|date',
            'assigned_to' => 'nullable|exists:users,id',
            'assigned_vendor_id' => 'nullable|exists:maintenance_vendors,id',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'status' => 'nullable|in:scheduled,in_progress,completed,overdue,paused,cancelled',
            'estimated_duration_hours' => 'nullable|integer|min:0',
            'estimated_cost' => 'nullable|numeric|min:0',
            'checklist_items' => 'nullable|array',
            'notes' => 'nullable|string',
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

            $schedule = PreventiveMaintenanceSchedule::create([
                'title' => $request->title,
                'description' => $request->description,
                'property_id' => $request->property_id,
                'unit_id' => $request->unit_id,
                'asset_name' => $request->asset_name,
                'asset_tag' => $request->asset_tag,
                'frequency' => $request->frequency,
                'start_date' => $request->start_date,
                'next_due_date' => $request->next_due_date,
                'assigned_to' => $request->assigned_to,
                'assigned_vendor_id' => $request->assigned_vendor_id,
                'priority' => $request->priority ?? 'medium',
                'status' => $request->status ?? 'scheduled',
                'estimated_duration_hours' => $request->estimated_duration_hours,
                'estimated_cost' => $request->estimated_cost,
                'checklist_items' => $request->checklist_items ?? [],
                'notes' => $request->notes,
                'created_by' => Auth::id(),
            ]);

            // Create audit log
            $this->createAuditLog($schedule->id, 'created', 'Preventive maintenance schedule created', [
                'schedule_number' => $schedule->schedule_number,
                'title' => $schedule->title,
            ]);

            DB::commit();

            $schedule->load(['property', 'unit', 'assignedToUser', 'assignedVendor']);

            return response()->json([
                'success' => true,
                'message' => 'Preventive maintenance schedule created successfully',
                'data' => $schedule
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create preventive maintenance schedule',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified preventive maintenance schedule
     */
    public function show($id): JsonResponse
    {
        try {
            $schedule = PreventiveMaintenanceSchedule::with([
                'property',
                'unit',
                'assignedToUser',
                'assignedVendor',
                'createdByUser',
                'updatedByUser'
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $schedule
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Preventive maintenance schedule not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified preventive maintenance schedule
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'property_id' => 'nullable|exists:properties,id',
            'unit_id' => 'nullable|exists:units,id',
            'asset_name' => 'nullable|string|max:255',
            'asset_tag' => 'nullable|string|max:255',
            'frequency' => 'sometimes|in:daily,weekly,monthly,quarterly,bi-annual,annual',
            'start_date' => 'sometimes|date',
            'next_due_date' => 'sometimes|date',
            'assigned_to' => 'nullable|exists:users,id',
            'assigned_vendor_id' => 'nullable|exists:maintenance_vendors,id',
            'priority' => 'nullable|in:low,medium,high,urgent',
            'status' => 'nullable|in:scheduled,in_progress,completed,overdue,paused,cancelled',
            'estimated_duration_hours' => 'nullable|integer|min:0',
            'estimated_cost' => 'nullable|numeric|min:0',
            'checklist_items' => 'nullable|array',
            'notes' => 'nullable|string',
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

            $schedule = PreventiveMaintenanceSchedule::findOrFail($id);
            $oldStatus = $schedule->status;

            $schedule->update(array_merge(
                $request->only([
                    'title', 'description', 'property_id', 'unit_id', 'asset_name', 'asset_tag',
                    'frequency', 'start_date', 'next_due_date', 'assigned_to', 'assigned_vendor_id',
                    'priority', 'estimated_duration_hours', 'estimated_cost', 'checklist_items', 'notes'
                ]),
                [
                    'status' => $request->status ?? $schedule->status,
                    'updated_by' => Auth::id(),
                ]
            ));

            // Create audit log for status change
            if ($request->has('status') && $request->status !== $oldStatus) {
                $this->createAuditLog($schedule->id, 'status_changed', "Status changed from {$oldStatus} to {$request->status}", [
                    'old_status' => $oldStatus,
                    'new_status' => $request->status,
                ]);
            } else {
                $this->createAuditLog($schedule->id, 'updated', 'Preventive maintenance schedule updated');
            }

            DB::commit();

            $schedule->load(['property', 'unit', 'assignedToUser', 'assignedVendor']);

            return response()->json([
                'success' => true,
                'message' => 'Preventive maintenance schedule updated successfully',
                'data' => $schedule
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update preventive maintenance schedule',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified preventive maintenance schedule
     */
    public function destroy($id): JsonResponse
    {
        try {
            $schedule = PreventiveMaintenanceSchedule::findOrFail($id);
            $schedule->delete();

            $this->createAuditLog($schedule->id, 'deleted', 'Preventive maintenance schedule deleted');

            return response()->json([
                'success' => true,
                'message' => 'Preventive maintenance schedule deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete preventive maintenance schedule',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Start a task
     */
    public function startTask($id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $schedule = PreventiveMaintenanceSchedule::findOrFail($id);
            $schedule->startTask();

            $this->createAuditLog($schedule->id, 'task_started', 'Maintenance task started');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Task started successfully',
                'data' => $schedule->fresh()
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to start task',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Pause a task
     */
    public function pauseTask($id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $schedule = PreventiveMaintenanceSchedule::findOrFail($id);
            $schedule->pauseTask();

            $this->createAuditLog($schedule->id, 'task_paused', 'Maintenance task paused');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Task paused successfully',
                'data' => $schedule->fresh()
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to pause task',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Complete a task
     */
    public function completeTask($id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $schedule = PreventiveMaintenanceSchedule::findOrFail($id);
            $schedule->markAsCompleted();

            $this->createAuditLog($schedule->id, 'task_completed', 'Maintenance task completed', [
                'completed_date' => $schedule->last_completed_date,
                'next_due_date' => $schedule->next_due_date,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Task completed successfully',
                'data' => $schedule->fresh()
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to complete task',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $total = PreventiveMaintenanceSchedule::count();
            $scheduled = PreventiveMaintenanceSchedule::scheduled()->count();
            $inProgress = PreventiveMaintenanceSchedule::inProgress()->count();
            $completed = PreventiveMaintenanceSchedule::completed()->count();
            $overdue = PreventiveMaintenanceSchedule::overdue()->count();
            $paused = PreventiveMaintenanceSchedule::where('status', 'paused')->count();

            // Due this week
            $dueThisWeek = PreventiveMaintenanceSchedule::whereBetween('next_due_date', [
                now()->startOfWeek(),
                now()->endOfWeek()
            ])->where('status', '!=', 'completed')->count();

            // Completion rate this month
            $completedThisMonth = PreventiveMaintenanceSchedule::completed()
                ->whereMonth('completed_at', now()->month)
                ->whereYear('completed_at', now()->year)
                ->count();
            
            $totalThisMonth = PreventiveMaintenanceSchedule::whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count();
            
            $completionRate = $totalThisMonth > 0 ? round(($completedThisMonth / $totalThisMonth) * 100, 1) : 0;

            return response()->json([
                'success' => true,
                'data' => [
                    'total' => $total,
                    'scheduled' => $scheduled,
                    'in_progress' => $inProgress,
                    'completed' => $completed,
                    'overdue' => $overdue,
                    'paused' => $paused,
                    'due_this_week' => $dueThisWeek,
                    'completion_rate' => $completionRate,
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
     * Get audit trail for a schedule
     */
    public function getAuditTrail($id): JsonResponse
    {
        try {
            $schedule = PreventiveMaintenanceSchedule::findOrFail($id);
            $auditLogs = PreventiveMaintenanceAuditLog::where('preventive_maintenance_schedule_id', $id)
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
    private function createAuditLog($scheduleId, $action, $details, $references = null)
    {
        $user = Auth::user();
        
        PreventiveMaintenanceAuditLog::create([
            'preventive_maintenance_schedule_id' => $scheduleId,
            'log_date' => now()->toDateString(),
            'log_time' => now()->toTimeString(),
            'user_name' => $user ? $user->name : 'System',
            'user_role' => $user && $user->role ? $user->role->name : null,
            'action' => $action,
            'details' => $details,
            'references' => $references,
            'category' => 'general',
            'is_system_generated' => !$user,
        ]);
    }
}

