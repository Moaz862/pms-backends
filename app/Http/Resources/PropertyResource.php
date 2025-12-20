<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PropertyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'reference' => $this->reference,
            'type' => $this->type,
            'type_label' => $this->getTypeLabel(),
            'building_name' => $this->building_name,
            'address' => $this->address,
            'city' => $this->city, // String field for backward compatibility
            'city_id' => $this->city_id,
            'city_data' => $this->when($this->relationLoaded('city') && $this->getRelation('city'), function() {
                $cityRelation = $this->getRelation('city');
                return [
                    'id' => $cityRelation->id,
                    'name' => $cityRelation->name,
                    'code' => $cityRelation->code,
                    'country' => $cityRelation->country,
                ];
            }),
            'branch_name' => $this->when($this->relationLoaded('city') && $this->getRelation('city'), function() {
                $cityRelation = $this->getRelation('city');
                if ($cityRelation && $cityRelation->relationLoaded('branch') && $cityRelation->branch) {
                    return $cityRelation->branch->name;
                }
                return null;
            }),
            'branch_code' => $this->when($this->relationLoaded('city') && $this->getRelation('city'), function() {
                $cityRelation = $this->getRelation('city');
                if ($cityRelation && $cityRelation->relationLoaded('branch') && $cityRelation->branch) {
                    return $cityRelation->branch->code;
                }
                return null;
            }),
            'map_url' => $this->map_url,
            'state' => $this->state,
            'postal_code' => $this->postal_code,
            'country' => $this->country,
            'formatted_address' => $this->formatted_address,
            'plot_id' => $this->plot_id,
            'basin_no' => $this->basin_no,
            'total_area' => $this->total_area,
            'built_up_area' => $this->built_up_area,
            'description' => $this->description,
            'property_type_detail' => $this->property_type_detail,
            'model' => $this->model,
            'year_built' => $this->year_built,
            'status' => $this->status,
            'status_label' => $this->getStatusLabel(),
            'purchase_price' => $this->purchase_price,
            'market_value' => $this->market_value,
            'amenities' => $this->amenities ?? [],
            'is_active' => $this->is_active,
            'is_available' => $this->is_available,
            
            // Relationships
            'owner' => $this->whenLoaded('owner', function () {
                return [
                    'id' => $this->owner->id,
                    'name' => $this->owner->name,
                    'email' => $this->owner->email,
                    'phone' => $this->owner->phone,
                    'bankAccounts' => $this->owner->relationLoaded('bankAccounts') 
                        ? $this->owner->bankAccounts->map(function ($account) {
                            return [
                                'id' => $account->id,
                                'bank_name' => $account->bank_name,
                                'account_number' => $account->account_number,
                            ];
                        })
                        : [],
                ];
            }),

            'realEstate' => $this->whenLoaded('realEstate', function () {
                return [
                    'id' => $this->realEstate->id,
                    'name' => $this->realEstate->name,
                    'email' => $this->realEstate->email,
                    'phone' => $this->realEstate->phone,
                    'bankAccounts' => $this->realEstate->relationLoaded('bankAccounts') 
                        ? $this->realEstate->bankAccounts->map(function ($account) {
                            return [
                                'id' => $account->id,
                                'bank_name' => $account->bank_name,
                                'account_number' => $account->account_number,
                            ];
                        })
                        : [],
                ];
            }),

            'serviceProvider' => $this->whenLoaded('serviceProvider', function () {
                return [
                    'id' => $this->serviceProvider->id,
                    'name' => $this->serviceProvider->name,
                    'email' => $this->serviceProvider->email,
                    'phone' => $this->serviceProvider->phone,
                    'bankAccounts' => $this->serviceProvider->relationLoaded('bankAccounts') 
                        ? $this->serviceProvider->bankAccounts->map(function ($account) {
                            return [
                                'id' => $account->id,
                                'bank_name' => $account->bank_name,
                                'account_number' => $account->account_number,
                            ];
                        })
                        : [],
                ];
            }),
            
            'units' => $this->whenLoaded('units'),
            'images' => $this->whenLoaded('images'),
            
            // Units count (if loaded)
            'units_count' => $this->when(
                isset($this->units_count),
                $this->units_count
            ),
            'unit_count' => $this->when(
                isset($this->units_count),
                $this->units_count
            ),
            
            // Available units count (if loaded)
            'available_units_count' => $this->when(
                isset($this->available_units_count),
                $this->available_units_count
            ),
            'vacant_unit_count' => $this->when(
                isset($this->available_units_count),
                $this->available_units_count
            ),
            
            // Timestamps
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
