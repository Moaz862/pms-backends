<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FeeItemAccountMapping;
use App\Models\FeeItem;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class FeeItemMappingController extends Controller
{
    /**
     * Get all branch mappings with fee items and branches
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = FeeItemAccountMapping::with(['feeItem', 'branch', 'chartOfAccount']);

            // Filter by fee item
            if ($request->has('fee_item_id')) {
                $query->where('fee_item_id', $request->fee_item_id);
            }

            // Filter by branch
            if ($request->has('branch_id')) {
                $query->where('branch_id', $request->branch_id);
            }

            // Filter by active status
            if ($request->has('active')) {
                $query->where('is_active', $request->boolean('active'));
            }

            $mappings = $query->orderBy('fee_item_id')->orderBy('branch_id')->get();

            return response()->json([
                'success' => true,
                'data' => $mappings
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch fee item mappings', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch fee item mappings',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get branch mapping matrix (all fee items × all branches)
     */
    public function matrix(Request $request): JsonResponse
    {
        try {
            // Get all active fee items
            $feeItems = FeeItem::active()->orderBy('name')->get();

            // Get all active branches
            $branches = Branch::where('is_active', true)->orderBy('id')->get();

            // Get existing mappings
            $mappings = FeeItemAccountMapping::with(['chartOfAccount'])
                ->whereIn('fee_item_id', $feeItems->pluck('id'))
                ->whereIn('branch_id', $branches->pluck('id'))
                ->get()
                ->groupBy(function($mapping) {
                    return $mapping->fee_item_id . '_' . $mapping->branch_id;
                });

            // Build matrix
            $matrix = [];
            foreach ($feeItems as $feeItem) {
                $row = [
                    'fee_item' => [
                        'id' => $feeItem->id,
                        'name' => $feeItem->name,
                        'default_account_code' => $feeItem->account_code,
                        'default_account_name' => $feeItem->account_name,
                        'belongs_to' => $feeItem->belongs_to,
                    ],
                    'branches' => []
                ];

                foreach ($branches as $branch) {
                    $key = $feeItem->id . '_' . $branch->id;
                    $mapping = $mappings->get($key)?->first();

                    $row['branches'][] = [
                        'branch_id' => $branch->id,
                        'branch_name' => $branch->name,
                        'has_override' => $mapping !== null,
                        'mapping' => $mapping ? [
                            'id' => $mapping->id,
                            'account_code' => $mapping->account_code,
                            'account_name' => $mapping->chartOfAccount?->account_name,
                            'chart_of_account_id' => $mapping->chart_of_account_id,
                            'description' => $mapping->description,
                            'is_active' => $mapping->is_active,
                        ] : null
                    ];
                }

                $matrix[] = $row;
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'matrix' => $matrix,
                    'branches' => $branches,
                    'fee_items_count' => $feeItems->count(),
                    'branches_count' => $branches->count(),
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch fee item mapping matrix', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch mapping matrix',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create or update branch mapping
     */
    public function upsert(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'fee_item_id' => 'required|exists:fee_items,id',
            'branch_id' => 'required|exists:branches,id',
            'chart_of_account_id' => 'required|exists:chart_of_accounts,id',
            'description' => 'nullable|string|max:255',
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
            DB::beginTransaction();

            $account = ChartOfAccount::findOrFail($request->chart_of_account_id);
            $feeItem = FeeItem::findOrFail($request->fee_item_id);

            // Check if mapping exists
            $mapping = FeeItemAccountMapping::where('fee_item_id', $request->fee_item_id)
                ->where('branch_id', $request->branch_id)
                ->first();

            if ($mapping) {
                // Update existing mapping
                $mapping->update([
                    'chart_of_account_id' => $request->chart_of_account_id,
                    'account_code' => $account->account_code,
                    'fee_item' => $feeItem->name, // For backward compatibility
                    'description' => $request->input('description'),
                    'is_active' => $request->input('is_active', true),
                    'updated_by' => auth()->id(),
                ]);

                $message = 'Branch mapping updated successfully';
            } else {
                // Create new mapping
                $mapping = FeeItemAccountMapping::create([
                    'fee_item_id' => $request->fee_item_id,
                    'fee_item' => $feeItem->name, // For backward compatibility
                    'branch_id' => $request->branch_id,
                    'chart_of_account_id' => $request->chart_of_account_id,
                    'account_code' => $account->account_code,
                    'description' => $request->input('description'),
                    'is_active' => $request->input('is_active', true),
                    'created_by' => auth()->id(),
                ]);

                $message = 'Branch mapping created successfully';
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $mapping->load(['feeItem', 'branch', 'chartOfAccount'])
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to save fee item mapping', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to save mapping',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete branch mapping (revert to default)
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $mapping = FeeItemAccountMapping::findOrFail($id);
            $mapping->delete();

            return response()->json([
                'success' => true,
                'message' => 'Branch mapping deleted successfully. Fee item will now use default account.'
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to delete fee item mapping', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete mapping',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Bulk update mappings for a fee item across multiple branches
     */
    public function bulkUpdate(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'fee_item_id' => 'required|exists:fee_items,id',
            'mappings' => 'required|array',
            'mappings.*.branch_id' => 'required|exists:branches,id',
            'mappings.*.chart_of_account_id' => 'nullable|exists:chart_of_accounts,id',
            'mappings.*.use_default' => 'required|boolean',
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

            $feeItem = FeeItem::findOrFail($request->fee_item_id);
            $updated = 0;
            $deleted = 0;

            foreach ($request->mappings as $mappingData) {
                if ($mappingData['use_default']) {
                    // Delete override (use default)
                    $deleted += FeeItemAccountMapping::where('fee_item_id', $request->fee_item_id)
                        ->where('branch_id', $mappingData['branch_id'])
                        ->delete();
                } else {
                    // Create or update override
                    if (!isset($mappingData['chart_of_account_id'])) {
                        continue; // Skip if no account selected
                    }

                    $account = ChartOfAccount::findOrFail($mappingData['chart_of_account_id']);

                    FeeItemAccountMapping::updateOrCreate(
                        [
                            'fee_item_id' => $request->fee_item_id,
                            'branch_id' => $mappingData['branch_id'],
                        ],
                        [
                            'fee_item' => $feeItem->name,
                            'chart_of_account_id' => $mappingData['chart_of_account_id'],
                            'account_code' => $account->account_code,
                            'is_active' => true,
                            'updated_by' => auth()->id(),
                            'created_by' => auth()->id(),
                        ]
                    );

                    $updated++;
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Updated {$updated} overrides, removed {$deleted} overrides",
                'data' => [
                    'updated' => $updated,
                    'deleted' => $deleted,
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to bulk update fee item mappings', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to bulk update mappings',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
