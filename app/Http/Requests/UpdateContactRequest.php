<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateContactRequest extends FormRequest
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
        $contactId = $this->route('contact')->id ?? null;
        
        return [
            'name' => 'sometimes|required|string|max:255',
            'company_name' => 'nullable|string|max:255',
            'email' => 'sometimes|required|email|unique:contacts,email,' . $contactId,
            'company_email' => 'nullable|email|max:255',
            'phone' => 'sometimes|required|string|max:20',
            'secondary_phone' => 'nullable|string|max:20',
            'type' => 'nullable|string|max:50',
            'contact_type_id' => 'nullable|exists:contact_types,id',
            'vat_number' => 'nullable|string|max:50',
            'language' => 'sometimes|required|string|max:10',
            'gender' => 'nullable|string|max:20',
            'nationality' => 'nullable|string|max:50',
            'passport_expiry' => 'nullable|date',
            'visa_number' => 'nullable|string|max:50',
            'visa_expiry' => 'nullable|date',
            'marital_status' => 'nullable|string|max:30',
            'marriage_certificate' => 'nullable|string|max:255',
            'po_box' => 'nullable|string|max:20',
            'trn_number' => 'nullable|string|max:50',
            'date_of_birth' => 'nullable|date',
            'number_of_children' => 'nullable|integer|min:0',
            'id_number' => 'sometimes|required|string|unique:contacts,id_number,' . $contactId . '|max:50',
            'address' => 'nullable|string',
            'company_address' => 'nullable|string',
            'city' => 'nullable|string|max:100',
            'city_id' => 'nullable|exists:cities,id',
            'country' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'profile_complete' => 'nullable|boolean',
            // Bank accounts validation
            'bank_accounts' => 'nullable|array',
            'bank_accounts.*.id' => 'nullable|exists:bank_accounts,id',
            'bank_accounts.*.bank_name' => 'required_with:bank_accounts|string|max:255',
            'bank_accounts.*.account_number' => 'required_with:bank_accounts|string|max:255',
        ];
    }
}
