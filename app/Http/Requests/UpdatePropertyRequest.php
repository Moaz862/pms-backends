<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePropertyRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $propertyId = $this->route('property');
        
        return [
            'name' => 'sometimes|required|string|max:255',
            'reference' => 'sometimes|nullable|string|max:255|unique:properties,reference,' . $propertyId,
            'type' => 'sometimes|required|string|in:residential,commercial,industrial,land,mixed_use',
            'building_name' => 'sometimes|nullable|string|max:255',
            'address' => 'sometimes|required|string|max:500',
            'city' => 'sometimes|nullable|string|max:255', // Auto-populated from city_id
            'city_id' => 'sometimes|required|integer|exists:cities,id',
            'map_url' => 'sometimes|nullable|string|url|max:500',
            'state' => 'sometimes|nullable|string|max:255',
            'postal_code' => 'sometimes|nullable|string|max:20',
            'country' => 'sometimes|nullable|string|max:255', // Auto-populated from city_id
            'plot_id' => 'sometimes|nullable|string|max:255',
            'basin_no' => 'sometimes|nullable|string|max:255',
            'total_area' => 'sometimes|nullable|numeric|min:0|max:999999999999.99',
            'built_up_area' => 'sometimes|nullable|numeric|min:0|max:999999999999.99',
            'description' => 'sometimes|nullable|string',
            'property_type_detail' => 'sometimes|nullable|string|max:255',
            'model' => 'sometimes|nullable|string|max:255',
            'year_built' => 'sometimes|nullable|integer|min:1800|max:' . date('Y'),
            'status' => 'sometimes|required|string|in:available,fully_occupied,partially_occupied,under_maintenance,under_construction,for_sale',
            'purchase_price' => 'sometimes|nullable|numeric|min:0|max:999999999999.99',
            'market_value' => 'sometimes|nullable|numeric|min:0|max:999999999999.99',
            'amenities' => 'sometimes|nullable|array',
            'amenities.*' => 'string|max:255',
            'owner_id' => 'sometimes|nullable|string|exists:contacts,id',
            'real_estate_id' => 'sometimes|nullable|string|exists:contacts,id',
            'service_provider_id' => 'sometimes|nullable|string|exists:contacts,id',
            'is_active' => 'sometimes|boolean',
        ];
    }

    /**
     * Get custom error messages for validation rules.
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Property name is required.',
            'type.required' => 'Property type is required.',
            'type.in' => 'Invalid property type. Must be one of: residential, commercial, industrial, land, mixed_use.',
            'address.required' => 'Property address is required.',
            'city_id.required' => 'City is required.',
            'city_id.exists' => 'Selected city does not exist.',
            'status.required' => 'Property status is required.',
            'status.in' => 'Invalid status. Must be one of: available, fully_occupied, partially_occupied, under_maintenance, under_construction, for_sale.',
            'reference.unique' => 'This reference is already in use.',
            'year_built.min' => 'Year built must be 1800 or later.',
            'year_built.max' => 'Year built cannot be in the future.',
            'owner_id.string' => 'Owner ID must be a valid string (UUID).',
            'owner_id.exists' => 'Selected owner does not exist.',
            'amenities.array' => 'Amenities must be an array of strings.',
            'total_area.min' => 'Total area must be greater than or equal to 0.',
            'built_up_area.min' => 'Built-up area must be greater than or equal to 0.',
            'purchase_price.min' => 'Purchase price must be greater than or equal to 0.',
            'market_value.min' => 'Market value must be greater than or equal to 0.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Convert boolean strings to actual booleans
        if ($this->has('is_active')) {
            $this->merge([
                'is_active' => filter_var($this->is_active, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true,
            ]);
        }

        // Clean amenities array if provided
        if ($this->has('amenities') && is_array($this->amenities)) {
            $this->merge([
                'amenities' => array_filter(array_map('trim', $this->amenities)),
            ]);
        }

        // If city_id is provided, automatically set city and country from cities table
        if ($this->has('city_id') && !$this->has('city')) {
            $city = \App\Models\City::find($this->city_id);
            if ($city) {
                $this->merge([
                    'city' => $city->name,
                    'country' => $city->country,
                ]);
            }
        }
    }
}
