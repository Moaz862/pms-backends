<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PettyCashReplenishment;
use App\Models\PettyCashFund;
use App\Models\Payable;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class PettyCashReplenishmentsController extends Controller
{
    /**
     * Display a listing of replenishments
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = PettyCashReplenishment::with(['fund', 'payable', 'creator', 'approver']);

            // Apply filters
            if ($request->has('fund_id')) {
                $query->where('fund_id', $request->fund_id);
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('date_from')) {
                $query->where('request_date', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->where('request_date', '<=', $request->date_to);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('replenishment_number', 'like', "%{$search}%")
                      ->orWhere('reason', 'like', "%{$search}%");
                });
            }

            // Pagination
            $perPage = $request->get('per_page', 15);
            $replenishments = $query->orderBy('request_date', 'desc')->paginate($perPage);

            return response()->json([
                'success' => true,
                'data' => $replenishments
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch replenishments',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created replenishment request
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'fund_id' => 'required|exists:petty_cash_funds,id',
            'request_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'required|string|max:1000',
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
            $data['replenishment_number'] = PettyCashReplenishment::generateReplenishmentNumber();
            $data['created_by'] = auth()->id();

            $replenishment = PettyCashReplenishment::create($data);
            $replenishment->load(['fund', 'creator']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Replenishment request created successfully',
                'data' => $replenishment
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create replenishment request',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified replenishment
     */
    public function show(string $id): JsonResponse
    {
        try {
            $replenishment = PettyCashReplenishment::with(['fund', 'payable', 'creator', 'approver'])
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $replenishment
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Replenishment not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Update the specified replenishment
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'request_date' => 'sometimes|date',
            'amount' => 'sometimes|numeric|min:0.01',
            'reason' => 'sometimes|string|max:1000',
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

            $replenishment = PettyCashReplenishment::findOrFail($id);

            // Only allow updates if replenishment is pending
            if ($replenishment->status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot update approved, rejected, or processed replenishment'
                ], 400);
            }

            $replenishment->update($request->all());
            $replenishment->load(['fund', 'payable', 'creator', 'approver']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Replenishment updated successfully',
                'data' => $replenishment
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update replenishment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Approve the specified replenishment
     */
    public function approve(string $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $replenishment = PettyCashReplenishment::findOrFail($id);

            if (!$replenishment->canBeApproved()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Replenishment cannot be approved'
                ], 400);
            }

            $replenishment->approve(auth()->user());
            $replenishment->load(['fund', 'payable', 'creator', 'approver']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Replenishment approved successfully',
                'data' => $replenishment
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to approve replenishment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Reject the specified replenishment
     */
    public function reject(string $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $replenishment = PettyCashReplenishment::findOrFail($id);

            if (!$replenishment->canBeRejected()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Replenishment cannot be rejected'
                ], 400);
            }

            $replenishment->reject();
            $replenishment->load(['fund', 'payable', 'creator', 'approver']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Replenishment rejected successfully',
                'data' => $replenishment
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to reject replenishment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Process the specified replenishment (link to payable)
     */
    public function process(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'payable_id' => 'required|exists:payables,id',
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

            $replenishment = PettyCashReplenishment::findOrFail($id);
            $payable = Payable::findOrFail($request->payable_id);

            if (!$replenishment->canBeProcessed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Replenishment cannot be processed'
                ], 400);
            }

            $replenishment->process($payable);
            $replenishment->load(['fund', 'payable', 'creator', 'approver']);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Replenishment processed successfully',
                'data' => $replenishment
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to process replenishment',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified replenishment
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $replenishment = PettyCashReplenishment::findOrFail($id);

            // Only allow deletion if replenishment is pending
            if ($replenishment->status !== 'PENDING') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete approved, rejected, or processed replenishment'
                ], 400);
            }

            $replenishment->delete();

            return response()->json([
                'success' => true,
                'message' => 'Replenishment deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete replenishment',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}