<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreContactRequest;
use App\Http\Requests\UpdateContactRequest;
use App\Models\Contact;
use App\Models\BankAccount;
use App\Models\City;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class ContactController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $query = Contact::with(['bankAccounts', 'contactType']);

            Log::info('ContactController::index - Starting', [
                'user' => $user ? $user->id : 'null',
                'authenticated' => auth()->check(),
            ]);

            // Apply city-based access control (route now requires authentication)
            if ($user && $user instanceof \App\Models\User) {
                try {
                    // Load userRole relationship if not already loaded
                    if (!$user->relationLoaded('userRole')) {
                        $user->load('userRole');
                    }
                    
                    if (!$user->isSuperAdmin()) {
                        $accessibleCityIds = $user->getAccessibleCityIds();
                        
                        Log::info('ContactController::index - City filtering', [
                            'user_id' => $user->id,
                            'accessible_city_ids' => $accessibleCityIds,
                            'city_count' => count($accessibleCityIds)
                        ]);
                        
                        if (empty($accessibleCityIds)) {
                            // User has no cities assigned, return empty result
                            Log::warning('ContactController::index - User has no accessible cities', [
                                'user_id' => $user->id
                            ]);
                            return response()->json([
                                'success' => true,
                                'data' => Contact::query()->whereRaw('1 = 0')->paginate($request->get('per_page', 15)),
                                'message' => 'Contacts retrieved successfully'
                            ]);
                        }
                        
                        // Filter contacts by city_id (same approach as PropertyController)
                        $query->whereIn('city_id', $accessibleCityIds);
                        
                        Log::info('ContactController::index - Applied city filter', [
                            'city_ids' => $accessibleCityIds,
                            'query_sql' => $query->toSql()
                        ]);
                    } else {
                        Log::info('ContactController::index - Super admin, showing all contacts');
                    }
                } catch (\Exception $e) {
                    Log::error('Error applying city filter to contacts: ' . $e->getMessage(), [
                        'user_id' => $user->id ?? 'unknown',
                        'exception' => $e->getTraceAsString()
                    ]);
                    // If there's an error with filtering, return empty result for security
                    return response()->json([
                        'success' => true,
                        'data' => Contact::query()->whereRaw('1 = 0')->paginate($request->get('per_page', 15)),
                        'message' => 'Contacts retrieved successfully'
                    ]);
                }
            } else {
                // No authenticated user - this shouldn't happen as route requires auth
                Log::warning('ContactController::index - No authenticated user but route requires auth', [
                    'auth_check' => auth()->check(),
                    'user_type' => $user ? get_class($user) : 'null'
                ]);
                // Return empty for security
                return response()->json([
                    'success' => true,
                    'data' => Contact::query()->whereRaw('1 = 0')->paginate($request->get('per_page', 15)),
                    'message' => 'Contacts retrieved successfully'
                ]);
            }

            // Add search functionality
            if ($request->has('search')) {
                $search = $request->get('search');
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%")
                      ->orWhere('id_number', 'like', "%{$search}%");
                });
            }

            // Add type filter
            if ($request->has('type')) {
                $query->where('type', $request->get('type'));
            }

            // Add city filter (additional filter on top of permission-based filtering)
            // Support both city_id (integer) and city name (string) for backward compatibility
            if ($request->has('city') && $request->get('city') !== 'all' && $request->get('city') !== '') {
                $cityFilter = $request->get('city');
                // If $cityFilter is numeric, treat it as city_id
                if (is_numeric($cityFilter)) {
                    $query->where('city_id', $cityFilter);
                } else {
                    // Otherwise, treat it as city name and find the city_id
                    $city = City::whereRaw('LOWER(TRIM(name)) = LOWER(?)', [trim($cityFilter)])->first();
                    if ($city) {
                        $query->where('city_id', $city->id);
                    } else {
                        // If city not found, return empty result
                        $query->whereRaw('1 = 0');
                    }
                }
            }

            // Add pagination
            $perPage = $request->get('per_page', 15);
            $contacts = $query->paginate($perPage);

            Log::info('ContactController::index - Results', [
                'total' => $contacts->total(),
                'count' => $contacts->count(),
                'current_page' => $contacts->currentPage(),
                'per_page' => $perPage
            ]);

            return response()->json([
                'success' => true,
                'data' => $contacts,
                'message' => 'Contacts retrieved successfully'
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching contacts: ' . $e->getMessage(), [
                'exception' => $e,
                'user' => auth()->user() ? auth()->user()->id : 'not authenticated'
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve contacts',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while fetching contacts'
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreContactRequest $request): JsonResponse
    {
        try {
            DB::beginTransaction();
            
            $data = $request->validated();
            
            // Extract bank accounts if present
            $bankAccounts = $data['bank_accounts'] ?? [];
            unset($data['bank_accounts']);
            
            // Normalize type if provided (convert "gov/legal" to "gov_legal")
            if (isset($data['type'])) {
                $data['type'] = strtolower(str_replace(['/', ' '], '_', $data['type']));
            }
            
            // Handle contact_type_id: if provided, get the type code from contact_types table
            if (isset($data['contact_type_id']) && !isset($data['type'])) {
                $contactType = \App\Models\ContactType::find($data['contact_type_id']);
                if ($contactType) {
                    $data['type'] = $contactType->code;
                }
            }
            
            // If type is provided but contact_type_id is not, try to find contact_type_id
            if (isset($data['type']) && !isset($data['contact_type_id'])) {
                $contactType = \App\Models\ContactType::where('code', $data['type'])->first();
                if ($contactType) {
                    $data['contact_type_id'] = $contactType->id;
                }
            }
            
            $contact = Contact::create($data);
            
            // Create bank accounts if provided
            if (!empty($bankAccounts)) {
                foreach ($bankAccounts as $bankAccount) {
                    $contact->bankAccounts()->create([
                        'bank_name' => $bankAccount['bank_name'],
                        'account_number' => $bankAccount['account_number'],
                    ]);
                }
            }
            
            $contact->load(['bankAccounts', 'contactType']);
            
            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $contact,
                'message' => 'Contact created successfully'
            ], 201);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error creating contact: ' . $e->getMessage(), [
                'exception' => $e,
                'request_data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to create contact',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while creating the contact'
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Contact $contact): JsonResponse
    {
        $contact->load('bankAccounts');

        return response()->json([
            'success' => true,
            'data' => $contact,
            'message' => 'Contact retrieved successfully'
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateContactRequest $request, Contact $contact): JsonResponse
    {
        try {
            DB::beginTransaction();
            
            $data = $request->validated();
            
            // Extract bank accounts if present
            $bankAccounts = $data['bank_accounts'] ?? null;
            unset($data['bank_accounts']);
            
            // Normalize type if provided (convert "gov/legal" to "gov_legal")
            if (isset($data['type'])) {
                $data['type'] = strtolower(str_replace(['/', ' '], '_', $data['type']));
            }
            
            // Handle contact_type_id: if provided, get the type code from contact_types table
            if (isset($data['contact_type_id']) && !isset($data['type'])) {
                $contactType = \App\Models\ContactType::find($data['contact_type_id']);
                if ($contactType) {
                    $data['type'] = $contactType->code;
                }
            }
            
            // If type is provided but contact_type_id is not, try to find contact_type_id
            if (isset($data['type']) && !isset($data['contact_type_id'])) {
                $contactType = \App\Models\ContactType::where('code', $data['type'])->first();
                if ($contactType) {
                    $data['contact_type_id'] = $contactType->id;
                }
            }
            
            $contact->update($data);
            
            // Handle bank accounts update if provided
            if ($bankAccounts !== null) {
                // Get existing bank account IDs from the request
                $providedBankAccountIds = collect($bankAccounts)
                    ->pluck('id')
                    ->filter()
                    ->toArray();
                
                // Delete bank accounts that are not in the provided list
                $contact->bankAccounts()
                    ->whereNotIn('id', $providedBankAccountIds)
                    ->delete();
                
                // Update or create bank accounts
                foreach ($bankAccounts as $bankAccountData) {
                    if (isset($bankAccountData['id'])) {
                        // Update existing bank account
                        $bankAccount = BankAccount::where('id', $bankAccountData['id'])
                            ->where('contact_id', $contact->id)
                            ->first();
                        
                        if ($bankAccount) {
                            $bankAccount->update([
                                'bank_name' => $bankAccountData['bank_name'],
                                'account_number' => $bankAccountData['account_number'],
                            ]);
                        }
                    } else {
                        // Create new bank account
                        $contact->bankAccounts()->create([
                            'bank_name' => $bankAccountData['bank_name'],
                            'account_number' => $bankAccountData['account_number'],
                        ]);
                    }
                }
            }
            
            $contact->load(['bankAccounts', 'contactType']);
            
            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $contact,
                'message' => 'Contact updated successfully'
            ]);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error updating contact: ' . $e->getMessage(), [
                'exception' => $e,
                'contact_id' => $contact->id,
                'request_data' => $request->all()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update contact',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred while updating the contact'
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Contact $contact): JsonResponse
    {
        $contact->delete();

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Contact deleted successfully'
        ]);
    }
}
