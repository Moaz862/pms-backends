<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Contract;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BookingController extends Controller
{
    /**
     * Display a listing of bookings
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            
            $query = Booking::query();
            
            // Apply city-based access control
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                $accessibleCityIds = $user->getAccessibleCityIds();
                
                if (empty($accessibleCityIds)) {
                    // User has no cities assigned, return empty result
                    return response()->json([
                        'success' => true,
                        'data' => [
                            'data' => [],
                            'pagination' => [
                                'current_page' => 1,
                                'last_page' => 1,
                                'per_page' => 15,
                                'total' => 0
                            ]
                        ]
                    ]);
                }
                
                // Filter bookings by property's city_id
                $query->whereHas('property', function($q) use ($accessibleCityIds) {
                    $q->whereIn('city_id', $accessibleCityIds);
                });
            }

            // Apply filters
            if ($request->has('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            if ($request->has('property_id') && $request->property_id) {
                $query->where('property_id', $request->property_id);
            }

            if ($request->has('unit_id') && $request->unit_id) {
                $query->where('unit_id', $request->unit_id);
            }

            if ($request->has('tenant_id') && $request->tenant_id) {
                $query->where('tenant_id', $request->tenant_id);
            }

            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('booking_number', 'like', "%{$search}%")
                      ->orWhere('tenant_name', 'like', "%{$search}%")
                      ->orWhere('property_name', 'like', "%{$search}%")
                      ->orWhere('unit_number', 'like', "%{$search}%");
                });
            }

            // Date range filter
            if ($request->has('start_date') && $request->has('end_date')) {
                $query->whereBetween('booking_date', [$request->start_date, $request->end_date]);
            }

            // Pagination
            $perPage = $request->get('per_page', 15);
            $bookings = $query
                ->with('property:id,city,country')
                ->orderBy('created_at', 'desc')
                ->paginate($perPage);

            // Format response to include city and country from property
            $formattedBookings = $bookings->getCollection()->map(function ($booking) {
                $bookingData = $booking->toArray();
                if ($booking->property) {
                    $bookingData['city'] = $booking->property->city;
                    $bookingData['country'] = $booking->property->country;
                }
                return $bookingData;
            });

            $bookings->setCollection($formattedBookings);

            return response()->json([
                'success' => true,
                'data' => [
                    'data' => $bookings->items(),
                    'pagination' => [
                        'current_page' => $bookings->currentPage(),
                        'last_page' => $bookings->lastPage(),
                        'per_page' => $bookings->perPage(),
                        'total' => $bookings->total()
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch bookings',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created booking
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'property_id' => 'required|numeric|exists:properties,id',
                'unit_id' => 'required|string|exists:units,id',
                'tenant_id' => 'required|string|exists:contacts,id',
                'owner_id' => 'nullable|string|exists:contacts,id',
                'booking_date' => 'required|date',
                'expected_move_in_date' => 'nullable|date',
                'booking_amount' => 'required|numeric|min:0',
                'paid_amount' => 'nullable|numeric|min:0',
                'payment_method' => 'nullable|string|in:Cash,Bank Transfer,Cheque',
                'receipt_number' => 'nullable|string',
                'payment_date' => 'nullable|date',
                'expiry_date' => 'nullable|date',
                'notes' => 'nullable|string',
                'terms_and_conditions' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            // Get property and unit details (validation already ensures they exist)
            $property = \App\Models\Property::find($request->property_id);
            if (!$property) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Property not found',
                    'error' => 'Property with ID ' . $request->property_id . ' does not exist'
                ], 404);
            }

            $unit = Unit::find($request->unit_id);
            if (!$unit) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Unit not found',
                    'error' => 'Unit with ID ' . $request->unit_id . ' does not exist'
                ], 404);
            }

            $tenant = \App\Models\Contact::find($request->tenant_id);
            if (!$tenant) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Tenant not found',
                    'error' => 'Tenant with ID ' . $request->tenant_id . ' does not exist'
                ], 404);
            }

            // Check if unit is available for booking
            if ($unit->status !== 'vacant') {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Unit is not available for booking. Current status: ' . $unit->status
                ], 400);
            }

            // Get owner from property if not provided
            $ownerId = $request->owner_id ?? $property->owner_id;
            $owner = $ownerId ? \App\Models\Contact::find($ownerId) : null;

            // Create booking (tenant_id and owner_id are UUIDs, property_id is integer)
            $booking = Booking::create([
                'property_id' => (int) $request->property_id,
                'property_name' => $property->name ?? $property->building_name,
                'unit_id' => $request->unit_id,
                'unit_number' => $unit->unit_number,
                'tenant_id' => $request->tenant_id, // UUID string
                'tenant_name' => $tenant->name,
                'owner_id' => $ownerId ? $ownerId : null, // UUID string
                'owner_name' => $owner ? $owner->name : null,
                'booking_date' => $request->booking_date,
                'expected_move_in_date' => $request->expected_move_in_date,
                'booking_amount' => $request->booking_amount,
                'paid_amount' => $request->paid_amount ?? 0,
                'balance_amount' => $request->booking_amount - ($request->paid_amount ?? 0),
                'payment_method' => $request->payment_method,
                'receipt_number' => $request->receipt_number,
                'payment_date' => $request->payment_date,
                'status' => $request->status ?? 'pending',
                'expiry_date' => $request->expiry_date,
                'notes' => $request->notes,
                'terms_and_conditions' => $request->terms_and_conditions,
                'created_by' => auth()->id() ?? 1,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Booking created successfully',
                'data' => $booking
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Booking creation error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'request' => $request->all()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create booking',
                'error' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ], 500);
        }
    }

    /**
     * Display the specified booking
     */
    public function show($id): JsonResponse
    {
        try {
            $booking = Booking::with('property:id,city,country')->find($id);

            if (!$booking) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking not found'
                ], 404);
            }

            // Format response to include city and country from property
            $bookingData = $booking->toArray();
            if ($booking->property) {
                $bookingData['city'] = $booking->property->city;
                $bookingData['country'] = $booking->property->country;
            }
            
            return response()->json([
                'success' => true,
                'data' => $bookingData
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch booking',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Update the specified booking
     */
    public function update(Request $request, $id): JsonResponse
    {
        try {
            $booking = Booking::find($id);

            if (!$booking) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking not found'
                ], 404);
            }

            // Prevent updating converted bookings
            if ($booking->status === 'converted') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot update a converted booking'
                ], 400);
            }

            $validator = Validator::make($request->all(), [
                'property_id' => 'sometimes|required|numeric|exists:properties,id',
                'unit_id' => 'sometimes|required|string|exists:units,id',
                'tenant_id' => 'sometimes|required|string|exists:contacts,id',
                'owner_id' => 'nullable|string|exists:contacts,id',
                'booking_date' => 'sometimes|required|date',
                'expected_move_in_date' => 'nullable|date',
                'booking_amount' => 'sometimes|required|numeric|min:0',
                'paid_amount' => 'nullable|numeric|min:0',
                'payment_method' => 'nullable|string|in:Cash,Bank Transfer,Cheque',
                'receipt_number' => 'nullable|string',
                'payment_date' => 'nullable|date',
                'expiry_date' => 'nullable|date',
                'status' => 'sometimes|required|string|in:pending,confirmed,expired,cancelled',
                'notes' => 'nullable|string',
                'terms_and_conditions' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            // Update property and unit details if changed (validation ensures they exist)
            if ($request->has('property_id') || $request->has('unit_id')) {
                $property = \App\Models\Property::find($request->property_id ?? $booking->property_id);
                $unit = Unit::find($request->unit_id ?? $booking->unit_id);

                if ($property) {
                    $booking->property_name = $property->name ?? $property->building_name;
                }
                if ($unit) {
                    $booking->unit_number = $unit->unit_number;
                }
            }

            // Update tenant details if changed (validation ensures it exists)
            if ($request->has('tenant_id')) {
                $tenant = \App\Models\Contact::find($request->tenant_id);
                if ($tenant) {
                    $booking->tenant_name = $tenant->name;
                }
            }

            // Update owner details if changed (validation ensures it exists)
            if ($request->has('owner_id')) {
                $owner = \App\Models\Contact::find($request->owner_id);
                if ($owner) {
                    $booking->owner_name = $owner->name;
                }
            }

            // Update booking fields (convert numeric strings to integers)
            $updateData = $request->only([
                'property_id',
                'unit_id',
                'tenant_id',
                'owner_id',
                'booking_date',
                'expected_move_in_date',
                'booking_amount',
                'paid_amount',
                'payment_method',
                'receipt_number',
                'payment_date',
                'status',
                'expiry_date',
                'notes',
                'terms_and_conditions',
            ]);
            
            // Convert property_id to integer (tenant_id and owner_id are UUIDs)
            if (isset($updateData['property_id'])) {
                $updateData['property_id'] = (int) $updateData['property_id'];
            }
            // tenant_id and owner_id are UUIDs (strings), no conversion needed
            
            $booking->fill($updateData);

            // Recalculate balance
            if ($request->has('booking_amount') || $request->has('paid_amount')) {
                $booking->balance_amount = $booking->booking_amount - $booking->paid_amount;
            }

            $booking->updated_by = auth()->id() ?? 1;
            $booking->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Booking updated successfully',
                'data' => $booking
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update booking',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified booking
     */
    public function destroy($id): JsonResponse
    {
        try {
            $booking = Booking::find($id);

            if (!$booking) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking not found'
                ], 404);
            }

            // Prevent deleting converted bookings
            if ($booking->status === 'converted') {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot delete a converted booking'
                ], 400);
            }

            DB::beginTransaction();

            // Update status to cancelled instead of deleting
            $booking->status = 'cancelled';
            $booking->updated_by = auth()->id() ?? 1;
            $booking->save();

            // Change unit status back to vacant
            if ($booking->unit_id) {
                $unit = Unit::find($booking->unit_id);
                if ($unit && $unit->status === 'reserved') {
                    try {
                        $unit->changeStatus(
                            'vacant',
                            'booking_cancelled',
                            null,
                            auth()->id(),
                            "Unit status changed to vacant due to booking cancellation: {$booking->booking_number}"
                        );
                    } catch (\Exception $e) {
                        \Log::error('Failed to change unit status after booking cancellation: ' . $e->getMessage());
                    }
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Booking cancelled successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to cancel booking',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Convert booking to contract
     */
    public function convertToContract(Request $request, $id): JsonResponse
    {
        try {
            $booking = Booking::find($id);

            if (!$booking) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking not found'
                ], 404);
            }

            if (!$booking->canBeConverted()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Booking cannot be converted to contract. Status: ' . $booking->status
                ], 400);
            }

            $validator = Validator::make($request->all(), [
                'start_date' => 'required|date',
                'end_date' => 'required|date|after:start_date',
                'rent_amount' => 'required|numeric|min:0',
                'security_deposit' => 'nullable|numeric|min:0',
                'payment_frequency' => 'required|string|in:MONTHLY,QUARTERLY,YEARLY',
                'number_of_installments' => 'required|integer|min:1',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            DB::beginTransaction();

            // Convert booking to contract
            // Note: The rent_amount will be automatically adjusted (deducted by paid booking amount) in the model
            $contract = $booking->convertToContract([
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'rent_amount' => $request->rent_amount, // Original rent amount (will be deducted in model)
                'security_deposit' => $request->security_deposit ?? 0,
                'payment_frequency' => $request->payment_frequency,
                'number_of_installments' => $request->number_of_installments,
                'status' => 'draft',
                'notes' => $request->notes ?? $booking->notes,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Booking converted to contract successfully',
                'data' => [
                    'booking' => $booking->fresh(),
                    'contract' => $contract
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to convert booking to contract',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get total count of bookings
     */
    public function count(Request $request): JsonResponse
    {
        try {
            $query = Booking::query();

            if ($request->has('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            $count = $query->count();

            return response()->json([
                'success' => true,
                'count' => $count
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get booking count',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}

