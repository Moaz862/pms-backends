<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BranchController extends Controller
{
    /**
     * Display a listing of branches.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $query = Branch::query()->with(['cities']);

            // Filter by user's accessible branches if not super admin
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleBranchIds = $user->getAccessibleBranchIds();
                $query->whereIn('id', $accessibleBranchIds);
            }

            // Filter by active status
            if ($request->has('active')) {
                $query->where('is_active', $request->boolean('active'));
            }

            // Search by name or code
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('code', 'like', "%{$search}%");
                });
            }

            $branches = $query->orderBy('name')->get();

            return response()->json([
                'success' => true,
                'data' => $branches
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch branches', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch branches',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created branch.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:10|unique:branches,code',
            'description' => 'nullable|string',
            'address' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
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
            $branch = Branch::create([
                'name' => $request->name,
                'code' => strtoupper($request->code),
                'description' => $request->description,
                'address' => $request->address,
                'phone' => $request->phone,
                'email' => $request->email,
                'is_active' => $request->input('is_active', true),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Branch created successfully',
                'data' => $branch
            ], 201);

        } catch (\Exception $e) {
            Log::error('Failed to create branch', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create branch',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified branch.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $branch = Branch::with(['cities', 'users'])->findOrFail($id);

            // Check if user has access to this branch
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                if (!$user->hasAccessToBranch($branch->id)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You do not have access to this branch'
                    ], 403);
                }
            }

            return response()->json([
                'success' => true,
                'data' => $branch
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Branch not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified branch.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'code' => 'sometimes|required|string|max:10|unique:branches,code,' . $id,
            'description' => 'nullable|string',
            'address' => 'nullable|string|max:500',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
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
            $branch = Branch::findOrFail($id);

            $updateData = $request->only(['name', 'description', 'address', 'phone', 'email', 'is_active']);
            if ($request->has('code')) {
                $updateData['code'] = strtoupper($request->code);
            }

            $branch->update($updateData);

            return response()->json([
                'success' => true,
                'message' => 'Branch updated successfully',
                'data' => $branch
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to update branch', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to update branch',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified branch.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $branch = Branch::findOrFail($id);

            // Check if branch has associated data
            $hasData = $branch->chartOfAccounts()->exists() ||
                       $branch->journalEntries()->exists() ||
                       $branch->financialVouchers()->exists() ||
                       $branch->payables()->exists();

            if ($hasData) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete branch with associated financial data. Please deactivate instead.'
                ], 422);
            }

            $branch->delete();

            return response()->json([
                'success' => true,
                'message' => 'Branch deleted successfully'
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to delete branch', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete branch',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get branches assigned to the authenticated user.
     */
    public function getUserBranches(): JsonResponse
    {
        try {
            $user = auth()->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ], 401);
            }

            if ($user->isSuperAdmin()) {
                $branches = Branch::active()->orderBy('name')->get();
            } else {
                $branches = $user->branches()->where('is_active', true)->orderBy('name')->get();
            }

            return response()->json([
                'success' => true,
                'data' => $branches
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch user branches', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user branches',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get branches for a specific user by ID.
     */
    public function getUserBranchesById(string $userId): JsonResponse
    {
        try {
            $user = User::findOrFail($userId);

            if ($user->isSuperAdmin()) {
                $branches = Branch::active()->orderBy('name')->get();
            } else {
                $branches = $user->branches()->where('is_active', true)->orderBy('name')->get();
            }

            return response()->json([
                'success' => true,
                'data' => $branches
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'User not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Assign branches to a user.
     */
    public function assignBranchesToUser(Request $request, string $userId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'branch_ids' => 'required|array',
            'branch_ids.*' => 'exists:branches,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = User::findOrFail($userId);

            // Sync branches (replaces all existing assignments)
            $user->branches()->sync($request->branch_ids);

            return response()->json([
                'success' => true,
                'message' => 'Branches assigned successfully',
                'data' => $user->branches
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to assign branches to user', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to assign branches',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get branch statistics.
     */
    public function statistics(): JsonResponse
    {
        try {
            $user = auth()->user();
            $query = Branch::query();

            // Filter by user's accessible branches if not super admin
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleBranchIds = $user->getAccessibleBranchIds();
                $query->whereIn('id', $accessibleBranchIds);
            }

            $stats = [
                'total_branches' => $query->count(),
                'active_branches' => (clone $query)->where('is_active', true)->count(),
                'inactive_branches' => (clone $query)->where('is_active', false)->count(),
            ];

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch branch statistics', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
