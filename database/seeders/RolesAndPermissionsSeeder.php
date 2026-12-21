<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * باذر الأدوار والصلاحيات (RolesAndPermissionsSeeder)
 * يُنشئ جميع الصلاحيات التفصيلية المطابقة لشاشة "صلاحيات المستخدم" في التصميم (شاشة 17)
 * ويربطها بالأدوار القياسية (مالك المتجر، مدير فرع، كاشير، محاسب، أمين مخزن) عبر Spatie.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * تنفيذ زرع الصلاحيات والأدوار في قاعدة البيانات
     */
    public function run(): void
    {
        // تفريغ ذاكرة التخزين المؤقت لصلاحيات Spatie قبل التحديث لضمان عدم تعارضها
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // قائمة الصلاحيات التفصيلية للنظام بالكامل
        $permissions = [
            // نقطة البيع والمبيعات والمرتجعات والخصومات
            'pos.access',
            'sales.view',
            'sales.create',
            'sales.delete',
            'sales.return',
            'apply_discount',

            // المنتجات والأسعار
            'products.view',
            'products.create',
            'products.edit',
            'products.edit_prices',
            'products.delete',

            // المخزون والدفعات والتعديلات الجردية
            'inventory.view',
            'inventory.adjust',

            // المشتريات والموردين
            'purchases.view',
            'purchases.create',
            'purchases.edit',
            'purchases.delete',

            // العملاء والموردون والديون
            'customers.manage',
            'suppliers.manage',
            'debts.manage',

            // الورديات والمصروفات
            'shifts.manage',
            'expenses.manage',

            // التقارير وذكاء رأس المال
            'reports.view',
            'reports.capital_intelligence',
            'reports.export',

            // الإدارة والمستخدمون والنسخ الاحتياطي وسجل التدقيق والمزامنة والرواتب
            'users.manage',
            'employees.manage',
            'settings.manage',
            'backups.manage',
            'audit_logs.view',
            'sync.access',
        ];

        // إنشاء جميع الصلاحيات بشكل آمن (دون تكرار عند إعادة التشغيل)
        foreach ($permissions as $permissionName) {
            Permission::findOrCreate($permissionName, 'web');
        }

        // 1. دور مالك المتجر (owner): يمتلك كافة الصلاحيات دون استثناء
        $ownerRole = Role::findOrCreate('owner', 'web');
        $ownerRole->syncPermissions($permissions);

        // 2. دور مدير الفرع (manager): الإدارة والمخزون والمشتريات والتقارير بدون إعدادات المتجر والمستخدمين والنسخ الاحتياطي
        $managerRole = Role::findOrCreate('manager', 'web');
        $managerRole->syncPermissions([
            'pos.access',
            'sales.view',
            'sales.create',
            'sales.return',
            'apply_discount',
            'products.view',
            'products.create',
            'products.edit',
            'products.edit_prices',
            'products.delete',
            'inventory.view',
            'inventory.adjust',
            'purchases.view',
            'purchases.create',
            'purchases.edit',
            'customers.manage',
            'suppliers.manage',
            'debts.manage',
            'shifts.manage',
            'expenses.manage',
            'reports.view',
            'reports.capital_intelligence',
            'reports.export',
            'employees.manage',
            'audit_logs.view',
            'sync.access',
        ]);

        // 3. دور الكاشير (cashier): نقطة البيع، إنشاء فاتورة، عرض المنتجات والمخزون المتوفر، المزامنة، وعرض مبيعاته فقط
        // ملاحظة: صلاحية apply_discount غير مفعّلة للكاشير افتراضياً ويمكن للمالك تفعيلها له من شاشة الصلاحيات
        $cashierRole = Role::findOrCreate('cashier', 'web');
        $cashierRole->syncPermissions([
            'pos.access',
            'sales.view',
            'sales.create',
            'sales.return',
            'products.view',
            'shifts.manage',
            'customers.manage',
            'sync.access',
        ]);

        // 4. دور المحاسب (accountant): عرض التقارير المالية والمخزون والمشتريات فقط
        $accountantRole = Role::findOrCreate('accountant', 'web');
        $accountantRole->syncPermissions([
            'products.view',
            'sales.view',
            'purchases.view',
            'inventory.view',
            'reports.view',
            'reports.capital_intelligence',
            'reports.export',
            'audit_logs.view',
            'sync.access',
        ]);

        // 5. دور أمين المخزن (inventory_clerk): إدارة المنتجات والمخزون وفواتير المشتريات
        $inventoryClerkRole = Role::findOrCreate('inventory_clerk', 'web');
        $inventoryClerkRole->syncPermissions([
            'products.view',
            'products.create',
            'products.edit',
            'inventory.view',
            'inventory.adjust',
            'purchases.view',
            'purchases.create',
            'suppliers.manage',
            'sync.access',
        ]);
    }
}
