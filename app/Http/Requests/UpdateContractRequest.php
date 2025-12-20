<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateContractRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Add proper authorization logic here
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $contractId = $this->route('contract');
        
        return [
            // Basic Information
            'reference' => [
                'sometimes',
                'string',
                'max:255',
                Rule::unique('contracts', 'reference')->ignore($contractId)
            ],
            'property_type' => 'sometimes|string|in:Residential,Commercial,Industrial,Land,Mixed Used',
            'address' => 'sometimes|string|max:500',
            
            // Property and Unit
            'property_id' => 'sometimes|exists:properties,id',
            'property_name' => 'sometimes|string|max:255',
            'unit_id' => 'sometimes|exists:units,id',
            'unit_number' => 'sometimes|string|max:50',
            
            // Tenant Information
            'tenant_id' => 'sometimes|exists:contacts,id',
            'tenant_name' => 'sometimes|string|max:255',
            'tenant_contact' => 'sometimes|string|max:20',
            'tenant_email' => 'sometimes|email|max:255',
            'tenant_id_number' => 'sometimes|string|max:50',
            
            // Contract Dates
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date|after:start_date',
            
            // Financial Information
            'rent_amount' => 'sometimes|numeric|min:0|max:999999999.99',
            'security_deposit' => 'sometimes|numeric|min:0|max:999999999.99',
            'parking_fees' => 'sometimes|numeric|min:0|max:999999999.99',
            'ejari_registration_fees' => 'sometimes|numeric|min:0|max:999999999.99',
            'administration_fees' => 'sometimes|numeric|min:0|max:999999999.99',
            'attestation_fees' => 'sometimes|numeric|min:0|max:999999999.99',
            'booking_fees' => 'sometimes|numeric|min:0|max:999999999.99',
            'guarantee_cheque' => 'sometimes|numeric|min:0|max:999999999.99',
            'commission_fees' => 'sometimes|numeric|min:0|max:999999999.99',
            'sewerage_fees' => 'sometimes|numeric|min:0|max:999999999.99',
            'agent_commission' => 'sometimes|numeric|min:0|max:999999999.99',
            'vat_percent' => 'sometimes|numeric|min:0|max:100',
            
            // Payment Information
            'payment_frequency' => 'sometimes|string|in:MONTHLY,QUARTERLY,SEMI_ANNUAL,ANNUAL',
            'number_of_installments' => 'sometimes|integer|min:1|max:12',
            'fees_installments' => 'sometimes|integer|min:1|max:12',
            
            // Commission Information
            'commission_company' => 'sometimes|numeric|min:0|max:999999999.99',
            'commission_sales_person' => 'sometimes|numeric|min:0|max:999999999.99',
            'commission_agent' => 'sometimes|numeric|min:0|max:999999999.99',
            
            // Inclusions (Boolean flags)
            'include_utilities' => 'sometimes|boolean',
            'include_internet' => 'sometimes|boolean',
            'include_cleaning' => 'sometimes|boolean',
            'include_parking' => 'sometimes|boolean',
            
            // Status
            'status' => 'sometimes|string|in:draft,active,expired,pending,terminated',
            
            // JSON Fields
            'installment_schedule' => 'sometimes|json',
            'manual_installments' => 'sometimes|json',
            'cheque_details' => 'sometimes|json',
            
            // Notes
            'notes' => 'sometimes|string|max:2000',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'end_date.after' => 'The contract end date must be after the start date.',
            'rent_amount.min' => 'The rent amount must be greater than or equal to 0.',
            'property_type.in' => 'Please select a valid property type.',
            'payment_frequency.in' => 'Please select a valid payment frequency.',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Convert string booleans to actual booleans
        $booleanFields = [
            'include_utilities', 'include_internet', 
            'include_cleaning', 'include_parking'
        ];

        $data = [];
        foreach ($booleanFields as $field) {
            if ($this->has($field)) {
                $data[$field] = filter_var($this->input($field), FILTER_VALIDATE_BOOLEAN);
            }
        }

        if (!empty($data)) {
            $this->merge($data);
        }
    }
}
