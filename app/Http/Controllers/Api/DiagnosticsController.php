<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\City;
use App\Models\Property;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\Cheque;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DiagnosticsController extends Controller
{
    /**
     * Diagnose city filtering for a user
     */
    public function diagnoseCityFiltering(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if (!$user) {
                return response()->json([
                    'error' => 'No authenticated user'
                ], 401);
            }

            // Get user's assigned cities
            $userCities = $user->cities()->get();
            $accessibleCityIds = $user->getAccessibleCityIds();
            
            // Get all active cities
            $allCities = City::where('is_active', true)->get();
            
            // Count records by city
            $propertiesByCityId = Property::select('city_id', DB::raw('count(*) as count'))
                ->whereNotNull('city_id')
                ->groupBy('city_id')
                ->get()
                ->keyBy('city_id');
                
            $contactsByCityId = Contact::select('city_id', DB::raw('count(*) as count'))
                ->whereNotNull('city_id')
                ->groupBy('city_id')
                ->get()
                ->keyBy('city_id');
                
            // Get sample properties with city info (without relationship to avoid errors)
            $sampleProperties = Property::select('id', 'name', 'reference', 'city_id', 'city', 'country')
                ->limit(10)
                ->get();
                
            // Get sample contacts with city info (without relationship to avoid errors)
            $sampleContacts = Contact::select('id', 'name', 'email', 'city_id', 'city', 'country')
                ->limit(10)
                ->get();

            $diagnostics = [
                'user_info' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_super_admin' => $user->isSuperAdmin(),
                    'role' => $user->userRole?->name ?? 'No role',
                ],
                'user_assigned_cities' => $userCities->map(function($city) {
                    return [
                        'id' => $city->id,
                        'name' => $city->name,
                        'code' => $city->code,
                        'country' => $city->country,
                        'is_active' => $city->is_active,
                    ];
                }),
                'accessible_city_ids' => $accessibleCityIds,
                'all_active_cities' => $allCities->map(function($city) {
                    return [
                        'id' => $city->id,
                        'name' => $city->name,
                        'code' => $city->code,
                        'country' => $city->country,
                    ];
                }),
                'properties_by_city_id' => $propertiesByCityId->map(function($item) use ($allCities) {
                    $city = $allCities->firstWhere('id', $item->city_id);
                    return [
                        'city_id' => $item->city_id,
                        'city_name' => $city ? $city->name : 'Unknown (ID: ' . $item->city_id . ')',
                        'count' => $item->count,
                    ];
                })->values(),
                'contacts_by_city_id' => $contactsByCityId->map(function($item) use ($allCities) {
                    $city = $allCities->firstWhere('id', $item->city_id);
                    return [
                        'city_id' => $item->city_id,
                        'city_name' => $city ? $city->name : 'Unknown (ID: ' . $item->city_id . ')',
                        'count' => $item->count,
                    ];
                })->values(),
                'sample_properties' => $sampleProperties->map(function($prop) use ($allCities) {
                    $cityRel = $allCities->firstWhere('id', $prop->city_id);
                    return [
                        'id' => $prop->id,
                        'name' => $prop->name,
                        'reference' => $prop->reference,
                        'city_id' => $prop->city_id,
                        'city_name_string' => $prop->city,
                        'city_from_database' => $cityRel ? [
                            'id' => $cityRel->id,
                            'name' => $cityRel->name,
                            'code' => $cityRel->code,
                        ] : null,
                    ];
                }),
                'sample_contacts' => $sampleContacts->map(function($contact) use ($allCities) {
                    $cityRel = $allCities->firstWhere('id', $contact->city_id);
                    return [
                        'id' => $contact->id,
                        'name' => $contact->name,
                        'email' => $contact->email,
                        'city_id' => $contact->city_id,
                        'city_name_string' => $contact->city,
                        'city_from_database' => $cityRel ? [
                            'id' => $cityRel->id,
                            'name' => $cityRel->name,
                            'code' => $cityRel->code,
                        ] : null,
                    ];
                }),
                'filtering_test' => [
                    'accessible_properties' => Property::whereIn('city_id', $accessibleCityIds)->count(),
                    'accessible_contacts' => Contact::whereIn('city_id', $accessibleCityIds)->count(),
                    'total_properties' => Property::count(),
                    'total_contacts' => Contact::count(),
                    'properties_with_null_city_id' => Property::whereNull('city_id')->count(),
                    'contacts_with_null_city_id' => Contact::whereNull('city_id')->count(),
                ],
            ];

            return response()->json([
                'success' => true,
                'data' => $diagnostics
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], 500);
        }
    }
}
