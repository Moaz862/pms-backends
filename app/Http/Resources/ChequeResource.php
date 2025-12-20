<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChequeResource extends JsonResource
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
            'cheque_number' => $this->cheque_number,
            'amount' => (float) $this->amount,
            'currency' => $this->currency ?? 'AED',
            'formatted_amount' => $this->formatted_amount,
            
            // Dates
            'dates' => [
                'issue_date' => $this->issue_date?->format('Y-m-d'),
                'due_date' => $this->due_date?->format('Y-m-d'),
                'submission_date' => $this->submission_date?->format('Y-m-d'),
                'deposit_date' => $this->deposit_date?->format('Y-m-d'),
                'clearance_date' => $this->clearance_date?->format('Y-m-d'),
                'bounce_date' => $this->bounce_date?->format('Y-m-d'),
                'return_date' => $this->return_date?->format('Y-m-d'),
                'status_date' => $this->status_date?->toISOString(),
            ],
            
            // Bank Information
            'bank' => [
                'name' => $this->bank_name,
                'account_number' => $this->account_number,
            ],
            
            // Status Information
            'status' => [
                'current' => $this->status,
                'normalized' => $this->normalized_status,
                'display' => $this->status_display,
                'color' => $this->status_color,
            ],
            
            // Additional Fields
            'receipt' => $this->receipt,
            'received_from' => $this->received_from,
            'fee_item' => $this->fee_item,
            'pay_to' => $this->pay_to,
            'method' => $this->method,
            
            // Contract Information
            'contract' => [
                'id' => $this->contract_id,
                'reference' => $this->contract_reference,
            ],
            
            // Property Information
            'property' => [
                'id' => $this->property_id,
                'name' => $this->property_name,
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
                'status' => $this->tenant_status,
            ],
            
            // Replacement Information
            'replacement' => [
                'status' => $this->replacement_status,
                'replaced_by_cheque_id' => $this->replaced_by_cheque_id,
                'partial_paid_amount' => (float) $this->partial_paid_amount,
                'replaced_info' => $this->replaced,
            ],
            
            // Operational Flags
            'flags' => [
                'is_on_hold' => $this->is_on_hold,
                'is_overdue' => $this->is_overdue,
            ],
            
            // Computed Properties
            'computed' => [
                'days_until_due' => $this->days_until_due,
                'days_overdue' => $this->days_overdue,
            ],
            
            // Voucher Information
            'voucher_number' => $this->voucher_number,
            'processing_days' => $this->processing_days,
            
            // Reasons and Notes
            'reasons' => [
                'hold_reason' => $this->hold_reason,
                'cancel_reason' => $this->cancel_reason,
                'return_reason' => $this->return_reason,
                'reverse_reason' => $this->reverse_reason,
                'bounce_reason' => $this->bounce_reason,
            ],
            
            'notes' => $this->notes,
            'metadata' => $this->metadata,
            
            // Relationships (when loaded)
            'contract_details' => new ContractResource($this->whenLoaded('contract')),
            'tenant_details' => $this->whenLoaded('tenant'),
            'property_details' => $this->whenLoaded('property'),
            'unit_details' => $this->whenLoaded('unit'),
            'payment_plan' => $this->whenLoaded('paymentPlan'),
            'replaced_by' => new ChequeResource($this->whenLoaded('replacedBy')),
            'events' => $this->whenLoaded('events'),
            'vouchers' => $this->whenLoaded('vouchers'),
            
            // Timestamps
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
