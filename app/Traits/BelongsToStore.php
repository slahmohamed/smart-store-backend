<?php

namespace App\Traits;

use App\Models\Store;
use App\Support\StoreContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * سمة عزل البيانات حسب المتجر (BelongsToStore Trait)
 * تضمن عزل بيانات كل متجر بشكل صارم (Multi-Tenancy) عبر:
 * 1. تطبيق نطاق عام (Global Scope) لتصفية جميع الاستعلامات بـ store_id تلقائياً.
 * 2. تعبئة store_id تلقائياً عند إنشاء أي سجل جديد.
 * 3. منع تغيير store_id لسجل قائم لحماية سلامة العزل المالي والتشغيلي.
 */
trait BelongsToStore
{
    /**
     * دالة التهيئة التلقائية للسمة عند تشغيل النموذج (Laravel Trait Booting)
     * تقوم بتسجيل النطاق العام (Global Scope) وأحداث الإنشاء والتحديث.
     */
    protected static function bootBelongsToStore(): void
    {
        // 1. إضافة نطاق عام لتصفية كافة الاستعلامات تلقائياً حسب المتجر النشط
        // استخدام auth()->hasUser() يمنع الاستدعاء المتكرر (Infinite Recursion) أثناء تحميل المستخدم من الجلسة.
        // يُستثنى المطور العام (is_super_admin = true) ليتمكن من استعراض الإحصائيات العامة لكافة المتاجر.
        static::addGlobalScope('store', function (Builder $builder): void {
            $authUser = auth()->hasUser() ? auth()->user() : null;
            if ($authUser !== null && (bool) ($authUser->is_super_admin ?? false)) {
                return;
            }

            $storeId = StoreContext::getStoreId() ?? ($authUser?->store_id !== null ? (int) $authUser->store_id : null);

            if ($storeId !== null) {
                $table = $builder->getModel()->getTable();
                $builder->where("{$table}.store_id", $storeId);
            }
        });

        // 2. تعبئة حقل store_id تلقائياً عند إنشاء سجل جديد إن لم يكن محدداً مسبقاً
        static::creating(function (Model $model): void {
            if (empty($model->store_id)) {
                $authUser = auth()->hasUser() ? auth()->user() : null;
                $storeId = StoreContext::getStoreId() ?? ($authUser?->store_id !== null ? (int) $authUser->store_id : null);

                if ($storeId !== null) {
                    $model->store_id = $storeId;
                }
            }
        });

        // 3. حماية صارمة: منع نقل أو تعديل ملكية سجل من متجر إلى متجر آخر بعد إنشائه
        static::updating(function (Model $model): void {
            if ($model->isDirty('store_id') && $model->getOriginal('store_id') !== null) {
                throw new RuntimeException(
                    'غير مسموح بتغيير معرّف المتجر (store_id) لسجل قائم حفاظاً على عزل البيانات.'
                );
            }
        });
    }

    /**
     * العلاقة مع جدول المتاجر (كل سجل ينتمي إلى متجر واحد)
     *
     * @return BelongsTo
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    /**
     * نطاق محلي للاستعلام عن سجلات متجر محدد بشكل صريح مع تجاوز النطاق العام
     *
     * @param Builder $query كائن الاستعلام
     * @param int $storeId معرّف المتجر المطلوب
     * @return Builder
     */
    public function scopeForStore(Builder $query, int $storeId): Builder
    {
        return $query->withoutGlobalScope('store')
            ->where($this->getTable() . '.store_id', $storeId);
    }

    /**
     * نطاق محلي لتعطيل عزل المتاجر مؤقتاً في استعلام محدد (للمشرف العام أو التقارير الشاملة فقط)
     *
     * @param Builder $query كائن الاستعلام
     * @return Builder
     */
    public function scopeWithoutStoreScope(Builder $query): Builder
    {
        return $query->withoutGlobalScope('store');
    }
}
