<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateUnitRequest extends FormRequest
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
        return [
            'property_id' => 'sometimes|required|integer|exists:properties,id',
            'unit_number' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                // Unit number must be unique within the property, excluding current unit
                'unique:units,unit_number,' . $this->route('unit') . ',id,property_id,' . ($this->property_id ?? $this->unit?->property_id)
            ],
            'type' => 'sometimes|required|in:flat,villa,shop,retail,office,land,warehouse,studio',
            'status' => 'sometimes|in:vacant,occupied,reserved,under_maintenance,sold,for_rent,for_sale',
            'area' => 'sometimes|nullable|numeric|min:0|max:999999.99',
            'bedrooms' => 'sometimes|nullable|integer|min:0|max:20',
            'bathrooms' => 'sometimes|nullable|integer|min:0|max:20',
            'floor' => 'sometimes|nullable|integer|min:-10|max:200',
            'is_furnished' => 'sometimes|nullable|boolean',
            'description' => 'sometimes|nullable|string|max:1000',
            'amenities' => 'sometimes|nullable|array',
            'amenities.*' => 'string|max:100',
            'rent_amount' => 'sometimes|nullable|numeric|min:0|max:999999999.99',
            'sale_price' => 'sometimes|nullable|numeric|min:0|max:999999999.99',
            'service_charge' => 'sometimes|nullable|numeric|min:0|max:99999.99',
            'primary_image_url' => 'sometimes|nullable|url|max:500',
            'is_active' => 'sometimes|nullable|boolean',
        ];
    }

    /**
     * Get custom attribute names for validation errors.
     */
    public function attributes(): array
    {
        return [
            'property_id' => 'property',
            'unit_number' => 'unit number',
            'is_furnished' => 'furnished status',
            'rent_amount' => 'rent amount',
            'sale_price' => 'sale price',
            'service_charge' => 'service charge',
            'primary_image_url' => 'primary image URL',
            'is_active' => 'active status',
        ];
    }

    /**
     * Get custom validation messages.
     */
    public function messages(): array
    {
        return [
            'property_id.exists' => 'The selected property does not exist.',
            'unit_number.unique' => 'A unit with this number already exists in the selected property.',
            'type.in' => 'The unit type must be one of: flat, villa, shop, retail, office, land, warehouse, studio.',
            'status.in' => 'The unit status must be one of: vacant, occupied, reserved, under_maintenance, sold, for_rent, for_sale.',
            'area.max' => 'The area cannot exceed 999,999.99 square meters.',
            'bedrooms.max' => 'The number of bedrooms cannot exceed 20.',
            'bathrooms.max' => 'The number of bathrooms cannot exceed 20.',
            'floor.min' => 'The floor cannot be below -10 (basement levels).',
            'floor.max' => 'The floor cannot exceed 200.',
            'description.max' => 'The description cannot exceed 1,000 characters.',
            'amenities.*.max' => 'Each amenity cannot exceed 100 characters.',
            'rent_amount.max' => 'The rent amount cannot exceed 999,999,999.99.',
            'sale_price.max' => 'The sale price cannot exceed 999,999,999.99.',
            'service_charge.max' => 'The service charge cannot exceed 99,999.99.',
            'primary_image_url.url' => 'The primary image URL must be a valid URL.',
            'primary_image_url.max' => 'The primary image URL cannot exceed 500 characters.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Additional custom validation if needed
        });
    }
}
