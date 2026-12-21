<?php

namespace App\Http\Requests\Purchase;

use App\Models\Purchase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * طلب التحقق من إنشاء فاتورة مشتريات جديدة (StorePurchaseRequest - شاشة 9 و 10)
 * يتحقق من المورد والبنود وتواريخ الصلاحية وأرقام الدفعات والمبلغ المدفوع.
 */
class StorePurchaseRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد فحص صلاحية purchases.create
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من بيانات فاتورة الشراء
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['nullable', 'uuid'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            // ربط فاتورة المشتريات بالمورد إلزامياً لتتبع كشف حساب المورد والمتبقي له بدقة
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'invoice_number' => ['nullable', 'string', 'max:80'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:80'],
            'purchase_date' => ['nullable', 'date'],
            'status' => ['nullable', 'string', Rule::in([Purchase::STATUS_RECEIVED, Purchase::STATUS_ORDERED])],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'string', 'in:cash,bank_transfer,credit,card'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'client_created_at' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'exists:product_units,id'],
            // دعم فك الوحدات التلقائي: الشراء بوحدة الشراء (كرتونة/شوال) ومعامل التحويل إلى حبات
            'items.*.use_purchase_unit' => ['nullable', 'boolean'],
            'items.*.conversion_factor' => ['nullable', 'numeric', 'gt:0'],
            'items.*.batch_number' => ['nullable', 'string', 'max:80'],
            'items.*.expiry_date' => ['nullable', 'date'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.cost_price' => ['required', 'numeric', 'min:0'],
            'items.*.sale_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.replacement_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_amount' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
