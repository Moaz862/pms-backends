<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class RenewalController extends Controller
{
    /**
     * Get list of contracts that are expiring soon (renewals)
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        try {
            // Get days to expiry parameter (default: 60 days)
            $daysToExpiry = $request->get('daysToExpiry', 60);
            
            // Validate daysToExpiry
            if (!is_numeric($daysToExpiry) || $daysToExpiry < 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid daysToExpiry parameter',
                ], 400);
            }

            // Calculate date range
            $today = Carbon::today();
            $futureDate = Carbon::today()->addDays((int)$daysToExpiry);
            
            \Log::info('RenewalController::index - Fetching renewals', [
                'daysToExpiry' => $daysToExpiry,
                'today' => $today->format('Y-m-d'),
                'futureDate' => $futureDate->format('Y-m-d'),
            ]);

            // Debug: Check all contracts and their end dates
            $allContracts = Contract::query()
                ->select('id', 'reference', 'status', 'end_date', 'terminated_at')
                ->orderBy('end_date', 'asc')
                ->limit(20)
                ->get();
            
            \Log::info('RenewalController::index - All contracts (first 20)', [
                'count' => $allContracts->count(),
                'contracts' => $allContracts->toArray(),
            ]);

            // Debug: Check contracts with any status
            $contractStatuses = Contract::query()
                ->select('status')
                ->distinct()
                ->pluck('status')
                ->toArray();
            
            \Log::info('RenewalController::index - Contract statuses in DB', [
                'statuses' => $contractStatuses,
            ]);

            // Debug: Count contracts by various criteria
            $totalContracts = Contract::count();
            $contractsWithEndDate = Contract::whereNotNull('end_date')->count();
            $notTerminated = Contract::whereNull('terminated_at')->count();
            
            \Log::info('RenewalController::index - Contract counts', [
                'total' => $totalContracts,
                'with_end_date' => $contractsWithEndDate,
                'not_terminated' => $notTerminated,
            ]);

            // Debug: Check contracts expiring in next 60 days regardless of status
            $expiringContracts = Contract::query()
                ->whereNotNull('end_date')
                ->whereDate('end_date', '>=', $today)
                ->whereDate('end_date', '<=', $futureDate)
                ->select('id', 'reference', 'status', 'end_date', 'terminated_at')
                ->orderBy('end_date', 'asc')
                ->limit(20)
                ->get();
            
            \Log::info('RenewalController::index - Contracts expiring in date range (any status)', [
                'count' => $expiringContracts->count(),
                'contracts' => $expiringContracts->toArray(),
            ]);

            // Get active contracts expiring within the specified period
            // A contract is "active" if it's not terminated
            $query = Contract::query()
                ->whereNotNull('end_date')
                ->whereDate('end_date', '>=', $today)
                ->whereDate('end_date', '<=', $futureDate)
                ->whereNull('terminated_at')
                ->orderBy('end_date', 'asc');

            // Apply city filtering for non-super-admin users
            $user = auth()->user();
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                \Log::info('RenewalController::index - User city access', [
                    'user_id' => $user->id,
                    'accessible_cities' => $accessibleCityIds,
                ]);
                
                if (!empty($accessibleCityIds)) {
                    // Filter by property's city OR by city string field on contract
                    $query->where(function($q) use ($accessibleCityIds) {
                        $q->whereHas('property', function($pq) use ($accessibleCityIds) {
                            $pq->whereIn('city_id', $accessibleCityIds);
                        })
                        // Also check city_id directly on contract if it exists
                        ->orWhereIn('city_id', $accessibleCityIds);
                    });
                }
            }
            
            // Load relationships after filtering
            $query->with([
                'property:id,name,address,city_id',
                'unit:id,unit_number,rent_amount',
                'tenant:id,name,email,phone,id_number'
            ]);

            // Log the SQL query for debugging
            \Log::info('RenewalController::index - SQL Query', [
                'sql' => $query->toSql(),
                'bindings' => $query->getBindings(),
            ]);

            $renewals = $query->get();
            
            \Log::info('RenewalController::index - Query results', [
                'total_found' => $renewals->count(),
                'user_id' => $user->id ?? 'anonymous',
                'renewals_ids' => $renewals->pluck('id')->toArray(),
            ]);
            
            $renewals = $renewals->map(function ($contract) use ($today) {
                    // Calculate days until expiry - handle both Carbon and string dates
                    $endDate = $contract->end_date instanceof Carbon 
                        ? $contract->end_date 
                        : Carbon::parse($contract->end_date);
                    $daysUntilExpiry = $today->diffInDays($endDate, false);
                    
                    // Determine urgency level
                    $urgency = 'normal';
                    if ($daysUntilExpiry <= 7) {
                        $urgency = 'critical';
                    } elseif ($daysUntilExpiry <= 30) {
                        $urgency = 'high';
                    } elseif ($daysUntilExpiry <= 60) {
                        $urgency = 'medium';
                    }

                    return [
                        'id' => $contract->id,
                        'contract_id' => $contract->contract_id,
                        'reference' => $contract->reference,
                        'property_id' => $contract->property_id,
                        'property_name' => $contract->property_name ?? $contract->property?->name,
                        'unit_id' => $contract->unit_id,
                        'unit_number' => $contract->unit_number ?? $contract->unit?->unit_number,
                        'tenant_id' => $contract->tenant_id,
                        'tenant_name' => $contract->tenant_name ?? $contract->tenant?->name,
                        'tenant_email' => $contract->tenant_email ?? $contract->tenant?->email,
                        'tenant_contact' => $contract->tenant_contact ?? $contract->tenant?->phone,
                        'start_date' => $contract->start_date instanceof Carbon 
                            ? $contract->start_date->format('Y-m-d') 
                            : ($contract->start_date ? Carbon::parse($contract->start_date)->format('Y-m-d') : null),
                        'end_date' => $endDate->format('Y-m-d'),
                        'rent_amount' => $contract->rent_amount,
                        'status' => $contract->status,
                        'days_until_expiry' => max(0, $daysUntilExpiry),
                        'urgency' => $urgency,
                        'is_expired' => $daysUntilExpiry < 0,
                    ];
                });

            // Group by urgency for statistics
            $statistics = [
                'total' => $renewals->count(),
                'critical' => $renewals->where('urgency', 'critical')->count(),
                'high' => $renewals->where('urgency', 'high')->count(),
                'medium' => $renewals->where('urgency', 'medium')->count(),
                'normal' => $renewals->where('urgency', 'normal')->count(),
            ];

            return response()->json([
                'success' => true,
                'message' => 'Renewals retrieved successfully',
                'data' => [
                    'renewals' => $renewals->values(),
                    'statistics' => $statistics,
                ],
                // Debug info - remove after fixing
                'debug' => [
                    'date_range' => [
                        'from' => $today->format('Y-m-d'),
                        'to' => $futureDate->format('Y-m-d'),
                    ],
                    'user_info' => [
                        'id' => $user->id ?? null,
                        'is_super_admin' => ($user && $user instanceof \App\Models\User) ? $user->isSuperAdmin() : null,
                        'accessible_cities' => ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) ? $user->getAccessibleCityIds() : 'all',
                    ],
                    'contract_statuses_in_db' => $contractStatuses,
                    'contract_counts' => [
                        'total' => $totalContracts,
                        'with_end_date' => $contractsWithEndDate,
                        'not_terminated' => $notTerminated,
                    ],
                    'all_contracts_sample' => $allContracts->toArray(),
                    'expiring_contracts_any_status' => $expiringContracts->toArray(),
                ],
            ]);

        } catch (\Exception $e) {
            \Log::error('RenewalController::index - Error fetching renewals', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch renewals: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create a renewal for a contract
     * This is typically handled by the ContractController's renewal logic
     * This endpoint is here for compatibility with the frontend API client
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Please use the contract renewal endpoint: POST /api/contracts/{id}/renew',
        ], 400);
    }

    /**
     * Update a renewal
     * This is typically handled by the ContractController
     * This endpoint is here for compatibility with the frontend API client
     * 
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function update(Request $request, $id): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Please use the contract update endpoint: PUT /api/contracts/{id}',
        ], 400);
    }
}

