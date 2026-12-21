<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON لوردية الكاشير (ShiftResource)
 */
class ShiftResource extends JsonResource
{
    /**
     * تحويل نموذج الوردية إلى مصفوفة JSON
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'branch_id' => $this->branch_id,
            'device_id' => $this->device_id,
            'user_id' => $this->user_id,
            'shift_number' => $this->shift_number,
            'status' => $this->status,
            'opening_cash' => (float) $this->opening_cash,
            'expected_cash' => (float) $this->expected_cash,
            'actual_cash' => $this->actual_cash !== null ? (float) $this->actual_cash : null,
            'cash_difference' => (float) $this->cash_difference,
            'total_sales_cash' => (float) $this->total_sales_cash,
            'total_sales_bank' => (float) $this->total_sales_bank,
            'total_sales_card' => (float) $this->total_sales_card,
            'total_sales_credit' => (float) $this->total_sales_credit,
            'total_returns' => (float) $this->total_returns,
            'total_expenses' => (float) $this->total_expenses,
            'total_debt_collections' => (float) $this->total_debt_collections,
            'opened_at' => $this->opened_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'notes' => $this->notes,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'branch' => new BranchResource($this->whenLoaded('branch')),
        ];
    }
}
