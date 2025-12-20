<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use Illuminate\Http\JsonResponse;

class PermissionController extends Controller
{
    /**
     * Display a listing of permissions
     */
    public function index(): JsonResponse
    {
        try {
            $permissions = Permission::orderBy('module')->orderBy('name')->get();

            // Group by module and convert to array with string keys
            $grouped = $permissions->groupBy('module')->map(function ($group) {
                return $group->values();
            })->toArray();

            return response()->json([
                'success' => true,
                'data' => [
                    'all' => $permissions,
                    'by_module' => $grouped,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch permissions',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get permissions by module
     */
    public function byModule(string $module): JsonResponse
    {
        try {
            $permissions = Permission::where('module', $module)->get();

            return response()->json([
                'success' => true,
                'data' => $permissions,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch permissions',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
