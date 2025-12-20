<?php

namespace App\Http\Requests;

use App\Models\Cheque;
use Illuminate\Foundation\Http\FormRequest;

class StoreChequeRequest extends FormRequest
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
        return [
            // Basic Cheque Information
            'cheque_number' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0.01|max:999999999.99',
            'currency' => 'sometimes|string|max:3|in:AED,USD,EUR,GBP',
            'method' => 'sometimes|string|max:255',
            
            // Dates
            'issue_date' => 'sometimes|date',
            'issued_date' => 'sometimes|date', // Legacy field
            'due_date' => 'required|date',
            'submission_date' => 'sometimes|date',
            'deposit_date' => 'sometimes|date',
            'clearance_date' => 'sometimes|date',
            'bounce_date' => 'sometimes|date',
            'return_date' => 'sometimes|date',
            
            // Bank Information
            'bank_name' => 'required|string|max:255',
            'account_number' => 'sometimes|string|max:255',
            
            // Status
            'status' => [
                'sometimes',
                'string',
                'in:new,submitted,cleared,bounced,on_hold,cancelled,pending,returned,deposited,replaced,hold_cheque,unhold_cheque,change_date,change_bank,change_number'
            ],
            
            // Additional Information
            'receipt' => 'sometimes|string|max:255',
            'received_from' => 'sometimes|string|max:255',
            'fee_item' => 'sometimes|string|max:255',
            'pay_to' => 'sometimes|string|max:255',
            'replaced' => 'sometimes|string|max:1000',
            
            // Foreign Keys
            'contract_id' => 'sometimes|exists:contracts,id',
            'contract_reference' => 'sometimes|string|max:255',
            'property_id' => 'sometimes|exists:properties,id',
            'property_name' => 'sometimes|string|max:255',
            'unit_id' => 'sometimes|exists:units,id',
            'unit_number' => 'sometimes|string|max:50',
            'tenant_id' => 'sometimes|exists:contacts,id',
            'tenant_name' => 'sometimes|string|max:255',
            'payment_plan_id' => 'sometimes|exists:payment_plans,id',
            
            // Replacement Information
            'replaced_by_cheque_id' => 'sometimes|exists:cheques,id',
            'replacement_status' => 'sometimes|string|in:pending,partial,replaced',
            'partial_paid_amount' => 'sometimes|numeric|min:0|max:999999999.99',
            
            // Operational Information
            'voucher_number' => 'sometimes|string|max:255',
            'processing_days' => 'sometimes|integer|min:0',
            
            // Flags
            'is_on_hold' => 'sometimes|boolean',
            
            // Reasons and Notes
            'hold_reason' => 'sometimes|string|max:1000',
            'cancel_reason' => 'sometimes|string|max:1000',
            'return_reason' => 'sometimes|string|max:1000',
            'reverse_reason' => 'sometimes|string|max:1000',
            'bounce_reason' => 'sometimes|string|max:1000',
            'tenant_status' => 'sometimes|string|max:255',
            'notes' => 'sometimes|string|max:2000',
            
            // Metadata
            'metadata' => 'sometimes|json',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'cheque_number.required' => 'The cheque number is required.',
            'amount.required' => 'The cheque amount is required.',
            'amount.min' => 'The cheque amount must be greater than 0.',
            'due_date.required' => 'The due date is required.',
            'bank_name.required' => 'The bank name is required.',
            'status.in' => 'Please select a valid cheque status.',
            'currency.in' => 'Please select a valid currency.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Custom validation: ensure partial_paid_amount doesn't exceed amount
            if ($this->has('partial_paid_amount') && $this->has('amount')) {
                if ($this->partial_paid_amount > $this->amount) {
                    $validator->errors()->add('partial_paid_amount', 'Partial paid amount cannot exceed the total cheque amount.');
                }
            }
            
            // Custom validation: ensure due_date is not too far in the past for new cheques
            if ($this->has('due_date') && !$this->has('status') || $this->status === Cheque::STATUS_NEW) {
                $dueDate = \Carbon\Carbon::parse($this->due_date);
                if ($dueDate->isPast() && $dueDate->diffInDays(now()) > 30) {
                    $validator->errors()->add('due_date', 'Due date cannot be more than 30 days in the past for new cheques.');
                }
            }
        });
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Set default values
        if (!$this->has('currency')) {
            $this->merge(['currency' => 'AED']);
        }
        
        if (!$this->has('status')) {
            $this->merge(['status' => Cheque::STATUS_NEW]);
        }
        
        if (!$this->has('issue_date')) {
            $this->merge(['issue_date' => now()->toDateString()]);
        }
        
        // Convert boolean flags
        if ($this->has('is_on_hold')) {
            $this->merge(['is_on_hold' => filter_var($this->is_on_hold, FILTER_VALIDATE_BOOLEAN)]);
        }
    }
}
