<?php

namespace App\Http\Requests\Sale;

use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\SalePayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * طلب التحقق من إنشاء فاتورة مبيعات جديدة في نقطة البيع (StoreSaleRequest - شاشات 6 و 7 و 8)
 * يدعم الدفع المختلط، وتعدد الوحدات، والخصومات، وحقول المزامنة الأوفلاين (UUID و client_created_at).
 */
class StoreSaleRequest extends FormRequest
{
    /**
     * السماح بتمرير الطلب بعد التحقق من الصلاحيات
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * قواعد التحقق من بنود السلة وطرق الدفع المختلط
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['nullable', 'uuid'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
            'device_code' => ['nullable', 'string', 'max:20'],
            'shift_id' => ['nullable', 'integer', 'exists:shifts,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'invoice_number' => ['nullable', 'string', 'max:80'],
            'sequence_number' => ['nullable', 'integer', 'min:1'],
            'discount_type' => ['nullable', 'string', 'in:fixed,percentage'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_offline' => ['nullable', 'boolean'],
            'client_created_at' => ['nullable', 'date'],
            // بنود السلة (يجب وجود صنف واحد على الأقل)
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_unit_id' => ['nullable', 'integer', 'exists:product_units,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            // دفعات الفاتورة (الدفع المختلط)
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'payments.*.method_type' => [
                'required',
                'string',
                Rule::in([
                    PaymentMethod::TYPE_CASH,
                    PaymentMethod::TYPE_BANK_TRANSFER,
                    PaymentMethod::TYPE_CREDIT,
                    PaymentMethod::TYPE_CARD,
                    PaymentMethod::TYPE_MOBILE_WALLET,
                ]),
            ],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.reference_number' => ['nullable', 'string', 'max:100'],
            'payments.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * تحقق إضافي صارم عند الدفع الآجل (credit):
     * يمنع إتمام البيع الآجل لـ "عميل عام" ويلزم وجود عميل حقيقي مسجل له اسم ورقم هاتف.
     *
     * @param Validator $validator
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $payments = $this->input('payments', []);
            if (!is_array($payments)) {
                return;
            }

            // 1. إلزام رقم عملية بنكك (لا يقل عن 4 خانات بعد التطبيع) عند اختيار الدفع بالتحويل البنكي
            $seenBankRefs = [];
            foreach ($payments as $idx => $p) {
                if (!is_array($p) || ($p['method_type'] ?? null) !== PaymentMethod::TYPE_BANK_TRANSFER) {
                    continue;
                }
                $normalized = SalePayment::normalizeReference(isset($p['reference_number']) ? (string) $p['reference_number'] : null);
                if ($normalized === null || strlen($normalized) < 4) {
                    $v->errors()->add(
                        "payments.{$idx}.reference_number",
                        app()->getLocale() === 'en'
                            ? 'Bank transfer (Bankak) requires a valid transaction reference number (at least 4 characters).'
                            : 'يرجى إدخال رقم عملية بنكك (رقم الإشعار لا يقل عن 4 أرقام) لإتمام الدفع بالتحويل البنكي.'
                    );
                    continue;
                }
                if (isset($seenBankRefs[$normalized])) {
                    $v->errors()->add(
                        "payments.{$idx}.reference_number",
                        app()->getLocale() === 'en'
                            ? "Duplicate Bankak reference number ({$p['reference_number']}) in the same invoice."
                            : "رقم عملية بنكك ({$p['reference_number']}) مكرر داخل نفس الفاتورة."
                    );
                }
                $seenBankRefs[$normalized] = true;
            }

            // 2. التحقق الصارم عند الدفع الآجل (credit)
            $hasCredit = collect($payments)->contains(
                fn ($p) => is_array($p) && ($p['method_type'] ?? null) === PaymentMethod::TYPE_CREDIT
            );

            if (!$hasCredit) {
                return;
            }

            $customerId = $this->input('customer_id');
            $customer = $customerId ? Customer::query()->find($customerId) : null;

            $isInvalidCreditCustomer = $customer === null
                || $customer->is_default
                || trim((string) $customer->name_ar) === ''
                || trim((string) $customer->phone) === '';

            if ($isInvalidCreditCustomer) {
                $v->errors()->add(
                    'customer_id',
                    app()->getLocale() === 'en'
                        ? 'Credit sale requires a registered customer with name and phone number (walk-in customer is not allowed).'
                        : 'البيع الآجل يتطلب اختيار عميل مسجّل (الاسم ورقم الهاتف) ولا يُسمح بالبيع الآجل لعميل عام.'
                );
            }
        });
    }
}
