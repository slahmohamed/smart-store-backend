<?php

namespace App\Http\Requests\Sync;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * طلب التحقق من حزمة المزامنة المجمّعة الأوفلاين (BatchSyncRequest -> POST /api/sync/batch)
 * - يفرض حداً أقصى صارماً وهو 50 عملية في الطلب الواحد لحماية ذاكرة وموارد الخادم.
 * - يدعم معرّف local_uuid الفريد (مع التوافق التام مع حقل uuid) لكل فاتورة ومصروف وعميل جديد.
 * - يتحقق من توقيت ساعة الجهاز (client_timestamp) لاكتشاف Clock Skew.
 */
class BatchSyncRequest extends FormRequest
{
    /**
     * الحد الأقصى لعدد العمليات المسموح بها في دفعة مزامنة واحدة (50 عملية)
     */
    public const MAX_OPERATIONS_PER_BATCH = 50;

    /**
     * السماح لأي مستخدم مصادق عليه بمزامنة عمليات جهازه
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * توحيد حقلي local_uuid و uuid قبل التحقق لدعم كلا التنسيقين بسلاسة
     */
    protected function prepareForValidation(): void
    {
        $buckets = [
            'products',
            'shifts',
            'customers',
            'sales',
            'sale_returns',
            'purchases',
            'stock_adjustments',
            'debt_payments',
            'expenses',
        ];

        $normalized = [];
        foreach ($buckets as $bucket) {
            $items = $this->input($bucket);
            if (!is_array($items)) {
                continue;
            }
            $normalized[$bucket] = array_map(function ($item) {
                if (!is_array($item)) {
                    return $item;
                }
                $resolvedUuid = $item['local_uuid'] ?? $item['uuid'] ?? null;
                if ($resolvedUuid !== null) {
                    $item['uuid'] = (string) $resolvedUuid;
                    $item['local_uuid'] = (string) $resolvedUuid;
                }
                return $item;
            }, $items);
        }

        if (!empty($normalized)) {
            $this->merge($normalized);
        }
    }

    /**
     * قواعد التحقق من بنية حزمة المزامنة المجمعة
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'device_code' => ['required', 'string', 'max:20'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'platform' => ['nullable', 'string', 'in:android,ios,web,desktop'],
            'client_timestamp' => ['required', 'date'],

            'shifts' => ['nullable', 'array', 'max:50'],
            'shifts.*.uuid' => ['required', 'uuid'],

            // دعم مزامنة المنتجات المضافة أوفلاين من المناطق النائية
            'products' => ['nullable', 'array', 'max:50'],
            'products.*.uuid' => ['required', 'uuid'],
            'products.*.name_ar' => ['required', 'string', 'max:200'],
            'products.*.sale_price' => ['required', 'numeric', 'min:0'],

            'customers' => ['nullable', 'array', 'max:50'],
            'customers.*.uuid' => ['required', 'uuid'],
            'customers.*.name_ar' => ['required', 'string', 'max:160'],
            'customers.*.name_en' => ['nullable', 'string', 'max:160'],
            'customers.*.phone' => ['nullable', 'string', 'max:40'],

            'sales' => ['nullable', 'array', 'max:50'],
            'sales.*.uuid' => ['required', 'uuid'],
            'sales.*.local_uuid' => ['nullable', 'uuid'],
            'sales.*.items' => ['required', 'array', 'min:1'],
            'sales.*.payments' => ['required', 'array', 'min:1'],

            'sale_returns' => ['nullable', 'array', 'max:50'],
            'sale_returns.*.uuid' => ['required', 'uuid'],
            'sale_returns.*.items' => ['required', 'array', 'min:1'],

            'purchases' => ['nullable', 'array', 'max:50'],
            'purchases.*.uuid' => ['required', 'uuid'],
            'purchases.*.items' => ['required', 'array', 'min:1'],

            'stock_adjustments' => ['nullable', 'array', 'max:50'],
            'stock_adjustments.*.uuid' => ['required', 'uuid'],
            'stock_adjustments.*.product_id' => ['required', 'integer'],

            'debt_payments' => ['nullable', 'array', 'max:50'],
            'debt_payments.*.uuid' => ['required', 'uuid'],
            'debt_payments.*.amount' => ['required', 'numeric', 'gt:0'],

            'expenses' => ['nullable', 'array', 'max:50'],
            'expenses.*.uuid' => ['required', 'uuid'],
            'expenses.*.local_uuid' => ['nullable', 'uuid'],
            'expenses.*.amount' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * التحقق من عدم تجاوز إجمالي العمليات في جميع القوائم الحد الأقصى (50 عملية في الطلب الواحد)
     *
     * @param Validator $validator
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $buckets = [
                'products',
                'shifts',
                'customers',
                'sales',
                'sale_returns',
                'purchases',
                'stock_adjustments',
                'debt_payments',
                'expenses',
            ];

            $totalOperations = 0;
            foreach ($buckets as $bucket) {
                $items = $this->input($bucket);
                if (is_array($items)) {
                    $totalOperations += count($items);
                }
            }

            if ($totalOperations > self::MAX_OPERATIONS_PER_BATCH) {
                $v->errors()->add(
                    'batch',
                    app()->getLocale() === 'en'
                        ? 'Maximum allowed operations per sync batch is ' . self::MAX_OPERATIONS_PER_BATCH . '.'
                        : 'الحد الأقصى للعمليات في دفعة المزامنة الواحدة هو ' . self::MAX_OPERATIONS_PER_BATCH . ' عملية فقط.'
                );
            }
        });
    }
}
