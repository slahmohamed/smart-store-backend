<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * مورد JSON للمصروف التشغيلي (ExpenseResource)
 */
class ExpenseResource extends JsonResource
{
    /**
     * تحويل نموذج المصروف إلى مصفوفة JSON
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
            'shift_id' => $this->shift_id,
            'expense_type' => $this->expense_type ?? 'daily',
            'category_ar' => $this->category_ar,
            'category_en' => $this->category_en,
            'localized_category' => $this->localized_category,
            'title_ar' => $this->title_ar,
            'title_en' => $this->title_en,
            'localized_title' => $this->localized_title,
            'amount' => (float) $this->amount,
            'payment_method' => $this->payment_method,
            'reference_number' => $this->reference_number,
            'expense_date' => $this->expense_date?->toDateString(),
            'notes' => $this->notes,
            'receipt_path' => $this->receipt_path,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
