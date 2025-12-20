<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\FinanceAuditLog;
use Illuminate\Http\JsonResponse;

class FinanceAuditLogController extends Controller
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
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $user = auth()->user();
        
        $query = FinanceAuditLog::query();
        
        // Apply branch filtering
        $this->applyBranchFilter($query, $request, $user);

        // Filters
        if ($request->has('transaction_type')) {
            $query->where('transaction_type', $request->transaction_type);
        }

        if ($request->has('transaction_id')) {
            $query->where('transaction_id', $request->transaction_id);
        }

        if ($request->has('action')) {
            $query->where('action', $request->action);
        }

        if ($request->has('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('transaction_id', 'like', "%{$search}%")
                  ->orWhere('user_name', 'like', "%{$search}%")
                  ->orWhere('details', 'like', "%{$search}%");
            });
        }

        $logs = $query->orderBy('created_at', 'desc')->paginate($request->get('per_page', 20));

        return response()->json($logs);
    }
}
