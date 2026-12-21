<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لفاتورة المبيعات وإيصال البيع (SaleResource - شاشة 6 و 7 و 8)
 */
class SaleResource extends JsonResource
{
    /**
     * تحويل نموذج فاتورة البيع إلى مصفوفة JSON كاملة للعرض والطباعة
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // إخفاء إجمالي التكلفة والربح عن الكاشير مع الإبقاء على بيانات الإيصال المطلوبة
        $canViewCosts = $request->user()?->canViewFinancialCosts() ?? true;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'branch_id' => $this->branch_id,
            'device_id' => $this->device_id,
            'shift_id' => $this->shift_id,
            'invoice_number' => $this->invoice_number,
            'sequence_number' => (int) $this->sequence_number,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'subtotal' => (float) $this->subtotal,
            'discount_type' => $this->discount_type,
            'discount_value' => (float) $this->discount_value,
            'discount_amount' => (float) $this->discount_amount,
            'tax_amount' => (float) $this->tax_amount,
            'total_amount' => (float) $this->total_amount,
            'paid_amount' => (float) $this->paid_amount,
            'change_amount' => (float) $this->change_amount,
            'remaining_amount' => (float) $this->remaining_amount,
            'total_cost' => $this->when($canViewCosts, (float) $this->total_cost),
            'total_replacement_cost' => $this->when($canViewCosts, (float) $this->total_replacement_cost),
            'profit_amount' => $this->when($canViewCosts, (float) $this->profit_amount),
            'notes' => $this->notes,
            'is_offline' => (bool) $this->is_offline,
            'client_created_at' => $this->client_created_at?->toIso8601String(),
            'synced_at' => $this->synced_at?->toIso8601String(),
            'clock_drift_seconds' => $this->clock_drift_seconds,
            'cashier' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'branch' => new BranchResource($this->whenLoaded('branch')),
            'items' => SaleItemResource::collection($this->whenLoaded('items')),
            'payments' => SalePaymentResource::collection($this->whenLoaded('payments')),
            'returns' => SaleReturnResource::collection($this->whenLoaded('returns')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
