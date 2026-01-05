<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContractStat;
use App\Models\ChequeStat;
use App\Models\FinanceStat;
use App\Models\LegalStat;
use App\Models\MaintenanceStat;
use App\Models\PropertyStat;
use App\Services\ContractSummaryService;
use App\Services\ChequeSummaryService;
use App\Services\FinanceSummaryService;
use App\Services\LegalSummaryService;
use App\Services\MaintenanceSummaryService;
use App\Services\PropertySummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DashboardSummaryController extends Controller
{
    public function financeSummary(Request $request, FinanceSummaryService $financeSummaryService): JsonResponse
    {
        $propertyIdParam = $request->query('property_id');
        $propertyId = $this->normalizePropertyId($propertyIdParam);
        $realtime = $request->query('realtime', false);

        // If realtime is requested, calculate directly from GL accounts
        if ($realtime) {
            $summary = $financeSummaryService->getRealTimeSummary();
            $summary['property_id'] = $propertyId;
            
            return response()->json([
                'success' => true,
                'data' => $summary,
            ]);
        }

        $cacheKey = sprintf('dashboard:finance_summary:%s', $propertyId ?? 'all');

        $summary = Cache::remember($cacheKey, 60, function () use ($propertyId, $financeSummaryService) {
            $stat = $this->resolveStat($propertyId, $financeSummaryService);

            return [
                'property_id' => $propertyId,
                'monthly_income' => (float) ($stat?->monthly_income ?? 0),
                'monthly_expenses' => (float) ($stat?->monthly_expenses ?? 0),
                'yearly_income' => (float) ($stat?->yearly_income ?? 0),
                'yearly_expenses' => (float) ($stat?->yearly_expenses ?? 0),
                'generated_at' => $stat?->generated_at?->toISOString(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    public function contractSummary(Request $request, ContractSummaryService $contractSummaryService): JsonResponse
    {
        $propertyIdParam = $request->query('property_id');
        $propertyId = $this->normalizePropertyId($propertyIdParam);

        $cacheKey = sprintf('dashboard:contract_summary:%s', $propertyId ?? 'all');

        $summary = Cache::remember($cacheKey, 60, function () use ($propertyId, $contractSummaryService) {
            $stat = $this->resolveContractStat($propertyId, $contractSummaryService);

            return [
                'property_id' => $propertyId,
                'active_contracts' => (int) ($stat?->active_contracts ?? 0),
                'expired_contracts' => (int) ($stat?->expired_contracts ?? 0),
                'expiring_soon_contracts' => (int) ($stat?->expiring_soon_contracts ?? 0),
                'created_this_month_contracts' => (int) ($stat?->created_this_month_contracts ?? 0),
                'generated_at' => $stat?->generated_at?->toISOString(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    public function propertySummary(Request $request, PropertySummaryService $propertySummaryService): JsonResponse
    {
        $propertyIdParam = $request->query('property_id');
        $propertyId = $this->normalizePropertyId($propertyIdParam);

        $cacheKey = sprintf('dashboard:property_summary:%s', $propertyId ?? 'all');

        $summary = Cache::remember($cacheKey, 60, function () use ($propertyId, $propertySummaryService) {
            $stat = $this->resolvePropertyStat($propertyId, $propertySummaryService);

            return [
                'property_id' => $propertyId,
                'total_properties' => (int) ($stat?->total_properties ?? 0),
                'total_units' => (int) ($stat?->total_units ?? 0),
                'occupied_units' => (int) ($stat?->occupied_units ?? 0),
                'vacant_units' => (int) ($stat?->vacant_units ?? 0),
                'occupancy_rate' => (float) ($stat?->occupancy_rate ?? 0),
                'generated_at' => $stat?->updated_at?->toISOString(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    public function chequeSummary(Request $request, ChequeSummaryService $chequeSummaryService): JsonResponse
    {
        $propertyIdParam = $request->query('property_id');
        $propertyId = $this->normalizePropertyId($propertyIdParam);

        $cacheKey = sprintf('dashboard:cheque_summary:%s', $propertyId ?? 'all');

        $summary = Cache::remember($cacheKey, 60, function () use ($propertyId, $chequeSummaryService) {
            $stat = $this->resolveChequeStat($propertyId, $chequeSummaryService);

            return [
                'property_id' => $propertyId,
                'upcoming_cheques_count' => (int) ($stat?->upcoming_cheques_count ?? 0),
                'upcoming_cheques_amount' => (float) ($stat?->upcoming_cheques_amount ?? 0),
                'next_cheque_date' => $stat?->next_cheque_date?->toISOString(),
                'next_cheque_amount' => (float) ($stat?->next_cheque_amount ?? 0),
                'generated_at' => $stat?->updated_at?->toISOString(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    public function maintenanceSummary(Request $request, MaintenanceSummaryService $maintenanceSummaryService): JsonResponse
    {
        $propertyIdParam = $request->query('property_id');
        $propertyId = $this->normalizePropertyId($propertyIdParam);

        $cacheKey = sprintf('dashboard:maintenance_summary:%s', $propertyId ?? 'all');

        $summary = Cache::remember($cacheKey, 60, function () use ($propertyId, $maintenanceSummaryService) {
            $stat = $this->resolveMaintenanceStat($propertyId, $maintenanceSummaryService);

            return [
                'property_id' => $propertyId,
                'pending_maintenance_count' => (int) ($stat?->pending_maintenance_count ?? 0),
                'in_progress_maintenance_count' => (int) ($stat?->in_progress_maintenance_count ?? 0),
                'completed_maintenance_count' => (int) ($stat?->completed_maintenance_count ?? 0),
                'pending_maintenance_cost' => (float) ($stat?->pending_maintenance_cost ?? 0),
                'in_progress_maintenance_cost' => (float) ($stat?->in_progress_maintenance_cost ?? 0),
                'completed_maintenance_cost' => (float) ($stat?->completed_maintenance_cost ?? 0),
                'next_maintenance_date' => $stat?->next_maintenance_date?->toISOString(),
                'next_maintenance_cost' => (float) ($stat?->next_maintenance_cost ?? 0),
                'generated_at' => $stat?->updated_at?->toISOString(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    public function legalSummary(Request $request, LegalSummaryService $legalSummaryService): JsonResponse
    {
        $propertyIdParam = $request->query('property_id');
        $propertyId = $this->normalizePropertyId($propertyIdParam);

        $cacheKey = sprintf('dashboard:legal_summary:%s', $propertyId ?? 'all');

        $summary = Cache::remember($cacheKey, 60, function () use ($propertyId, $legalSummaryService) {
            $stat = $this->resolveLegalStat($propertyId, $legalSummaryService);

            return [
                'property_id' => $propertyId,
                'active_legal_cases_count' => (int) ($stat?->active_legal_cases_count ?? 0),
                'pending_legal_cases_count' => (int) ($stat?->pending_legal_cases_count ?? 0),
                'resolved_legal_cases_count' => (int) ($stat?->resolved_legal_cases_count ?? 0),
                'active_legal_cases_cost' => (float) ($stat?->active_legal_cases_cost ?? 0),
                'pending_legal_cases_cost' => (float) ($stat?->pending_legal_cases_cost ?? 0),
                'resolved_legal_cases_cost' => (float) ($stat?->resolved_legal_cases_cost ?? 0),
                'next_legal_hearing_date' => $stat?->next_legal_hearing_date?->toISOString(),
                'next_legal_case_cost' => (float) ($stat?->next_legal_case_cost ?? 0),
                'generated_at' => $stat?->updated_at?->toISOString(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    protected function normalizePropertyId($propertyIdParam): ?int
    {
        if ($propertyIdParam === null || $propertyIdParam === '' || $propertyIdParam === 'all') {
            return null;
        }

        return (int) $propertyIdParam;
    }

    protected function resolveStat(?int $propertyId, FinanceSummaryService $financeSummaryService): ?FinanceStat
    {
        $statQuery = FinanceStat::query();

        if ($propertyId === null) {
            $statQuery->whereNull('property_id');
        } else {
            $statQuery->where('property_id', $propertyId);
        }

        $stat = $statQuery->first();

        if ($stat) {
            return $stat;
        }

        $financeSummaryService->recalculateForProperty($propertyId);

        return $statQuery->first();
    }

    protected function resolveContractStat(?int $propertyId, ContractSummaryService $contractSummaryService): ?ContractStat
    {
        $statQuery = ContractStat::query();

        if ($propertyId === null) {
            $statQuery->whereNull('property_id');
        } else {
            $statQuery->where('property_id', $propertyId);
        }

        $stat = $statQuery->first();

        if ($stat) {
            return $stat;
        }

        $contractSummaryService->recalculateForProperty($propertyId);

        return $statQuery->first();
    }

    protected function resolvePropertyStat(?int $propertyId, PropertySummaryService $propertySummaryService): ?PropertyStat
    {
        $statQuery = PropertyStat::query();

        if ($propertyId === null) {
            $statQuery->whereNull('property_id');
        } else {
            $statQuery->where('property_id', $propertyId);
        }

        $stat = $statQuery->first();

        if ($stat) {
            return $stat;
        }

        $propertySummaryService->recalculateForProperty($propertyId ?? 0);

        return $statQuery->first();
    }

    protected function resolveChequeStat(?int $propertyId, ChequeSummaryService $chequeSummaryService): ?ChequeStat
    {
        $statQuery = ChequeStat::query();

        if ($propertyId === null) {
            $statQuery->whereNull('property_id');
        } else {
            $statQuery->where('property_id', $propertyId);
        }

        $stat = $statQuery->first();

        if ($stat) {
            return $stat;
        }

        $chequeSummaryService->recalculateForProperty($propertyId ?? 0);

        return $statQuery->first();
    }

    protected function resolveMaintenanceStat(?int $propertyId, MaintenanceSummaryService $maintenanceSummaryService): ?MaintenanceStat
    {
        $statQuery = MaintenanceStat::query();

        if ($propertyId === null) {
            $statQuery->whereNull('property_id');
        } else {
            $statQuery->where('property_id', $propertyId);
        }

        $stat = $statQuery->first();

        if ($stat) {
            return $stat;
        }

        $maintenanceSummaryService->recalculateForProperty($propertyId ?? 0);

        return $statQuery->first();
    }

    protected function resolveLegalStat(?int $propertyId, LegalSummaryService $legalSummaryService): ?LegalStat
    {
        $statQuery = LegalStat::query();

        if ($propertyId === null) {
            $statQuery->whereNull('property_id');
        } else {
            $statQuery->where('property_id', $propertyId);
        }

        $stat = $statQuery->first();

        if ($stat) {
            return $stat;
        }

        $legalSummaryService->recalculateForProperty($propertyId ?? 0);

        return $statQuery->first();
    }
}
