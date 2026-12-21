<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لحركة الراتب (SalaryAdjustmentResource)
 * يُرجع تفاصيل الخصم أو الحافز مع التصنيف والسبب والتاريخ واسم المدير/المالك المسجّل للحركة.
 */
class SalaryAdjustmentResource extends JsonResource
{
    /**
     * تحويل نموذج حركة الراتب إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'user_id' => $this->user_id,
            'created_by' => $this->created_by,
            'created_by_name' => $this->whenLoaded('creator', fn () => $this->creator?->name, null),
            'type' => $this->type,
            'category' => $this->category,
            'amount' => (float) $this->amount,
            'reason' => $this->reason,
            'adjustment_date' => $this->adjustment_date?->toDateString(),
            'month_year' => $this->month_year,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
