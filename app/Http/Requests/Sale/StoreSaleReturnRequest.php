<?php

namespace App\Http\Requests\Sale;

use App\Models\SaleReturn;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * طلب التحقق من إنشاء مرتجع مبيعات (StoreSaleReturnRequest)
 * يتحقق من بنود الإرجاع ووسيلة رد المبلغ وخيار إعادة الكمية للمخزون.
 */
class StoreSaleReturnRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من صلاحية sales.return
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من بيانات المرتجع
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['nullable', 'uuid'],
            'reason' => ['nullable', 'string', 'max:255'],
            'refund_method' => [
                'required',
                'string',
                Rule::in([
                    SaleReturn::REFUND_CASH,
                    SaleReturn::REFUND_BANK_TRANSFER,
                    SaleReturn::REFUND_CREDIT_ADJUSTMENT,
                    SaleReturn::REFUND_CARD,
                ]),
            ],
            'restock_inventory' => ['nullable', 'boolean'],
            'client_created_at' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'exists:sale_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ];
    }
}
