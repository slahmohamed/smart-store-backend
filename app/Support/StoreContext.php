<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/**
 * كلاس إدارة سياق المتجر والفرع الحالي (StoreContext)
 * يُستخدم لتخزين واسترجاع معرّف المتجر النشط (store_id) ومعرّف الفرع (branch_id)
 * على مستوى الطلب (HTTP Request) أو المهام الخلفية (Jobs) أو بذور البيانات (Seeders).
 * يمنع هذا الكلاس مشكلة الاستدعاء اللانهائي عند التحقق من المستخدم أثناء المصادقة.
 */
class StoreContext
{
    /**
     * معرّف المتجر المحدد يدوياً للسياق الحالي (يتجاوز معرّف المستخدم المسجّل عند الحاجة)
     */
    protected static ?int $storeId = null;

    /**
     * معرّف الفرع المحدد يدوياً للسياق الحالي
     */
    protected static ?int $branchId = null;

    /**
     * تعيين معرّف المتجر النشط في الذاكرة للطلب أو العملية الحالية
     *
     * @param int|null $storeId معرّف المتجر المطلوب تفعيله أو null لإلغاء التعيين
     */
    public static function setStoreId(?int $storeId): void
    {
        static::$storeId = $storeId;
    }

    /**
     * استرجاع معرّف المتجر النشط حالياً
     * الأولوية للمعرّف المعيّن يدوياً في السياق، ثم معرّف المتجر التابع للمستخدم المسجّل حالياً.
     *
     * @return int|null معرّف المتجر النشط أو null إذا لم يكن هناك متجر محدد
     */
    public static function getStoreId(): ?int
    {
        // إذا تم تعيين معرّف متجر صراحةً (في Middleware أو Job أو Seeder)، نُعيده مباشرةً
        if (static::$storeId !== null) {
            return static::$storeId;
        }

        // نستخدم hasUser() بدلاً من check() لتفادي استعلام قاعدة البيانات وتجنب التكرار اللانهائي مع جدول المستخدمين
        if (Auth::hasUser()) {
            $user = Auth::user();

            return $user?->store_id ? (int) $user->store_id : null;
        }

        return null;
    }

    /**
     * تعيين معرّف الفرع النشط في السياق الحالي
     *
     * @param int|null $branchId معرّف الفرع
     */
    public static function setBranchId(?int $branchId): void
    {
        static::$branchId = $branchId;
    }

    /**
     * استرجاع معرّف الفرع النشط حالياً
     *
     * @return int|null معرّف الفرع النشط أو null
     */
    public static function getBranchId(): ?int
    {
        if (static::$branchId !== null) {
            return static::$branchId;
        }

        if (Auth::hasUser()) {
            $user = Auth::user();

            return $user?->branch_id ? (int) $user->branch_id : null;
        }

        return null;
    }

    /**
     * تنفيذ دالة معينة ضمن سياق متجر محدد ثم إعادة السياق السابق تلقائياً
     * مفيد جداً للمهام الخلفية (Queues) وعمليات المزامنة وملفات الـ Seeders.
     *
     * @param int $storeId معرّف المتجر المستهدف
     * @param callable $callback الدالة المراد تنفيذها داخل سياق المتجر
     * @return mixed ناتج تنفيذ الدالة
     */
    public static function runForStore(int $storeId, callable $callback): mixed
    {
        // حفظ السياق السابق لضمان استعادته حتى في حالة حدوث استثناء (Exception)
        $previousStoreId = static::$storeId;
        static::$storeId = $storeId;

        try {
            return $callback();
        } finally {
            static::$storeId = $previousStoreId;
        }
    }

    /**
     * مسح سياق المتجر والفرع بالكامل (يُستخدم بعد انتهاء الطلب أو في الاختبارات)
     */
    public static function clear(): void
    {
        static::$storeId = null;
        static::$branchId = null;
    }
}
