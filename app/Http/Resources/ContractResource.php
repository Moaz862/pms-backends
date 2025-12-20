<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContractResource extends JsonResource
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
            'contract_id' => $this->contract_id,
            'reference' => $this->reference,
            
            // Property Information
            'property' => [
                'id' => $this->property_id,
                'name' => $this->property_name,
                'type' => $this->property_type,
                'address' => $this->address,
            ],
            
            // Unit Information
            'unit' => [
                'id' => $this->unit_id,
                'number' => $this->unit_number,
            ],
            
            // Tenant Information
            'tenant' => [
                'id' => $this->tenant_id,
                'name' => $this->tenant_name,
                'contact' => $this->tenant_contact,
                'email' => $this->tenant_email,
                'id_number' => $this->tenant_id_number,
            ],
            
            // Contract Dates
            'dates' => [
                'start_date' => $this->start_date?->format('Y-m-d'),
                'end_date' => $this->end_date?->format('Y-m-d'),
                'contract_period' => $this->contract_period,
                'duration_months' => $this->duration_months,
                'days_until_expiry' => $this->days_until_expiry,
            ],
            
            // Financial Information
            'financial' => [
                'rent_amount' => (float) $this->rent_amount,
                'security_deposit' => (float) $this->security_deposit,
                'parking_fees' => (float) $this->parking_fees,
                'ejari_registration_fees' => (float) $this->ejari_registration_fees,
                'administration_fees' => (float) $this->administration_fees,
                'attestation_fees' => (float) $this->attestation_fees,
                'booking_fees' => (float) $this->booking_fees,
                'guarantee_cheque' => (float) $this->guarantee_cheque,
                'commission_fees' => (float) $this->commission_fees,
                'sewerage_fees' => (float) $this->sewerage_fees,
                'agent_commission' => (float) $this->agent_commission,
                'vat_percent' => (float) $this->vat_percent,
                'vat_amount' => (float) $this->vat_amount,
                'total_value' => (float) $this->total_value,
            ],
            
            // Payment Information
            'payment' => [
                'frequency' => $this->payment_frequency,
                'number_of_installments' => $this->number_of_installments,
                'fees_installments' => $this->fees_installments,
            ],
            
            // Commission Information
            'commission' => [
                'company' => (float) $this->commission_company,
                'sales_person' => (float) $this->commission_sales_person,
                'agent' => (float) $this->commission_agent,
            ],
            
            // Inclusions
            'inclusions' => [
                'utilities' => $this->include_utilities,
                'internet' => $this->include_internet,
                'cleaning' => $this->include_cleaning,
                'parking' => $this->include_parking,
            ],
            
            // Status and Flags
            'status' => $this->status,
            'is_active' => $this->is_active,
            'is_expired' => $this->is_expired,
            
            // Schedules and Details (JSON fields)
            'installment_schedule' => $this->installment_schedule,
            'manual_installments' => $this->manual_installments,
            'cheque_details' => $this->cheque_details,
            
            // Notes
            'notes' => $this->notes,
            
            // Relationships (when loaded)
            'tenant_details' => $this->whenLoaded('tenant'),
            'property_details' => $this->whenLoaded('property'),
            'unit_details' => $this->whenLoaded('unit'),
            'cheques' => ChequeResource::collection($this->whenLoaded('cheques')),
            'pending_cheques' => ChequeResource::collection($this->whenLoaded('pendingCheques')),
            'cleared_cheques' => ChequeResource::collection($this->whenLoaded('clearedCheques')),
            'bounced_cheques' => ChequeResource::collection($this->whenLoaded('bouncedCheques')),
            
            // Timestamps
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
