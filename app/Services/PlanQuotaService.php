<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use DomainException;

/**
 * خدمة التحقق من حصص وحدود باقة المتجر (PlanQuotaService)
 * تتحقق تلقائياً قبل إنشاء فرع جديد أو مستخدم جديد أو منتج جديد
 * مما إذا كان المتجر قد وصل إلى الحد الأقصى المسموح به في باقته (max_branches, max_users, max_products)،
 * وترمي استثناءً واضحاً بالعربية عند بلوغ الحد دون إرهاق قاعدة البيانات.
 */
class PlanQuotaService
{
    /**
     * التحقق من إمكانية إنشاء فرع جديد ضمن حد باقة المتجر
     *
     * @param int $storeId معرّف المتجر
     */
    public function assertCanCreateBranch(int $storeId): void
    {
        $store = Store::query()->with('plan')->find($storeId);
        if ($store === null || $store->plan === null) {
            return;
        }

        $maxBranches = (int) $store->plan->max_branches;
        if ($maxBranches <= 0) {
            return;
        }

        $currentCount = Branch::withoutStoreScope()
            ->where('store_id', $storeId)
            ->count();

        if ($currentCount >= $maxBranches) {
            throw new DomainException(
                app()->getLocale() === 'en'
                    ? "Your store has reached the maximum branch limit ({$maxBranches}) for your plan ({$store->plan->name}). Please upgrade your plan."
                    : "وصل متجرك إلى الحد الأقصى المسموح به لعدد الفروع ({$maxBranches}) في باقتك ({$store->plan->name}) — يرجى الترقية لباقة أعلى."
            );
        }
    }

    /**
     * التحقق من إمكانية إضافة مستخدم/موظف جديد ضمن حد باقة المتجر
     *
     * @param int $storeId معرّف المتجر
     */
    public function assertCanCreateUser(int $storeId): void
    {
        $store = Store::query()->with('plan')->find($storeId);
        if ($store === null || $store->plan === null) {
            return;
        }

        $maxUsers = (int) $store->plan->max_users;
        if ($maxUsers <= 0) {
            return;
        }

        $currentCount = User::withoutStoreScope()
            ->where('store_id', $storeId)
            ->count();

        if ($currentCount >= $maxUsers) {
            throw new DomainException(
                app()->getLocale() === 'en'
                    ? "Your store has reached the maximum users limit ({$maxUsers}) for your plan ({$store->plan->name}). Please upgrade your plan."
                    : "وصل متجرك إلى الحد الأقصى المسموح به لعدد المستخدمين ({$maxUsers}) في باقتك ({$store->plan->name}) — يرجى الترقية لباقة أعلى."
            );
        }
    }

    /**
     * التحقق من إمكانية إضافة منتج جديد ضمن حد باقة المتجر
     *
     * @param int $storeId معرّف المتجر
     */
    public function assertCanCreateProduct(int $storeId): void
    {
        $store = Store::query()->with('plan')->find($storeId);
        if ($store === null || $store->plan === null) {
            return;
        }

        $maxProducts = (int) $store->plan->max_products;
        if ($maxProducts <= 0) {
            return;
        }

        $currentCount = Product::withoutStoreScope()
            ->where('store_id', $storeId)
            ->count();

        if ($currentCount >= $maxProducts) {
            throw new DomainException(
                app()->getLocale() === 'en'
                    ? "Your store has reached the maximum products limit ({$maxProducts}) for your plan ({$store->plan->name}). Please upgrade your plan."
                    : "وصل متجرك إلى الحد الأقصى المسموح به لعدد المنتجات ({$maxProducts}) في باقتك ({$store->plan->name}) — يرجى الترقية لباقة أعلى."
            );
        }
    }
}
