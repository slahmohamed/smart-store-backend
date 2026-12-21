<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لدفعة الصلاحية بنظام FEFO (ProductBatchResource)
 */
class ProductBatchResource extends JsonResource
{
    /**
     * تحويل نموذج دفعة الصلاحية إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canViewCosts = $request->user()?->canViewFinancialCosts() ?? true;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'branch_id' => $this->branch_id,
            'product_id' => $this->product_id,
            'batch_number' => $this->batch_number,
            'manufacture_date' => $this->manufacture_date?->toDateString(),
            'expiry_date' => $this->expiry_date?->toDateString(),
            'alert_before_days' => (int) ($this->alert_before_days ?: 60),
            'days_remaining' => $this->daysUntilExpiry(),
            'is_expired' => $this->isExpired(),
            'is_within_alert' => $this->isWithinAlertWindow(),
            'initial_quantity' => (float) $this->initial_quantity,
            'remaining_quantity' => (float) $this->remaining_quantity,
            'cost_price' => $this->when($canViewCosts, (float) $this->cost_price),
            'replacement_price' => $this->when($canViewCosts, (float) $this->replacement_price),
            'received_at' => $this->received_at?->toIso8601String(),
            'is_active' => (bool) $this->is_active,
        ];
    }
}
