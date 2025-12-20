<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class RoleController extends Controller
{
    /**
     * Display a listing of roles
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Role::with('permissions:id,name,display_name,module');

            if ($request->has('is_active') && $request->is_active !== 'all') {
                $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
            }

            $roles = $query->orderBy('id', 'asc')->get();

            return response()->json([
                'success' => true,
                'data' => $roles,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch roles',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Display the specified role
     */
    public function show(string $id): JsonResponse
    {
        try {
            $role = Role::with('permissions')->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $role,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Role not found',
                'error' => $e->getMessage(),
            ], 404);
        }
    }

    /**
     * Update role permissions
     */
    public function updatePermissions(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'permission_ids' => 'required|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $role = Role::findOrFail($id);

            // Prevent modifying super_admin role
            if ($role->name === 'super_admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot modify Super Admin role permissions',
                ], 403);
            }

            $role->syncPermissions($request->permission_ids);
            $role->load('permissions');

            return response()->json([
                'success' => true,
                'message' => 'Role permissions updated successfully',
                'data' => $role,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update role permissions',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get role statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $stats = [];
            $roles = Role::withCount('users')->get();

            foreach ($roles as $role) {
                $stats[] = [
                    'role_id' => $role->id,
                    'role_name' => $role->display_name,
                    'user_count' => $role->users_count,
                ];
            }

            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch role statistics',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
