<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UnitResource extends JsonResource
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
            'property_id' => $this->property_id,
            'unit_number' => $this->unit_number,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'status' => $this->status,
            'status_label' => $this->status_label,
            
            // Physical details
            'area' => $this->area,
            'bedrooms' => $this->bedrooms,
            'bathrooms' => $this->bathrooms,
            'floor' => $this->floor,
            'is_furnished' => $this->is_furnished,
            'description' => $this->description,
            'amenities' => $this->amenities,
            
            // Financial information
            'rent_amount' => $this->rent_amount,
            'sale_price' => $this->sale_price,
            'service_charge' => $this->service_charge,
            
            // Images
            'primary_image_url' => $this->primary_image_url,
            
            // Status
            'is_active' => $this->is_active,
            
            // Computed attributes
            'full_name' => $this->full_name,
            
            // Relationships
            'property' => $this->whenLoaded('property', function () {
                return [
                    'id' => $this->property->id,
                    'name' => $this->property->name,
                    'reference' => $this->property->reference,
                    'address' => $this->property->address ?? null,
                    'city' => $this->property->city ?? null,
                    'country' => $this->property->country ?? null,
                    'city_id' => $this->property->city_id ?? null,
                ];
            }),
            
            // Timestamps
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
