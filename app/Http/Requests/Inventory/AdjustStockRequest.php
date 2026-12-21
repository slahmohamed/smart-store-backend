<?php

namespace App\Http\Requests\Inventory;

use App\Models\StockMovement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * طلب التحقق من عملية تسوية وتعديل المخزون اليدوية (AdjustStockRequest - شاشة 5)
 * يدعم الزيادة (adjustment_in)، النقصان (adjustment_out)، وتسجيل التالف (damage).
 */
class AdjustStockRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد فحص صلاحية inventory.adjust
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من بيانات تعديل المخزون
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['nullable', 'uuid'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'type' => [
                'required',
                'string',
                Rule::in([
                    StockMovement::TYPE_ADJUSTMENT_IN,
                    StockMovement::TYPE_ADJUSTMENT_OUT,
                    StockMovement::TYPE_DAMAGE,
                ]),
            ],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'batch_number' => ['nullable', 'string', 'max:80'],
            'manufacture_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date'],
            'alert_before_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
