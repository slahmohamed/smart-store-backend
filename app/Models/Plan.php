<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * نموذج باقة الاشتراك (Plan) في نظام تعدد المستأجرين (SaaS Multi-Tenancy)
 * يحدد حدود المتجر (أقصى عدد للفروع، المستخدمين، المنتجات)، والميزات المفعّلة (JSON)، والسعر الشهري.
 */
class Plan extends Model
{
    use HasFactory;

    /**
     * كتالوج الميزات القابلة للتشغيل والإيقاف على مستوى الباقة أو المتجر الفردي (عربي + إنجليزي)
     *
     * @var array<string, array{label_ar: string, desc_ar: string, label_en: string, desc_en: string, icon: string}>
     */
    public const AVAILABLE_FEATURES = [
        'multi_branch' => [
            'label_ar' => 'تعدد الفروع والتحويل المخزني',
            'desc_ar' => 'إضافة فروع متعددة وتحويل البضاعة بينها مع تقارير كل الفروع',
            'label_en' => 'Multi-Branch & Stock Transfers',
            'desc_en' => 'Multiple branches, inter-branch stock transfers, and consolidated reports',
            'icon' => 'bi-buildings',
        ],
        'stocktake' => [
            'label_ar' => 'وحدة جرد المخزون',
            'desc_ar' => 'جلسات الجرد الفعلي وتسوية العجز والفائض وأرشيف الجرد',
            'label_en' => 'Inventory Stocktake & Audit',
            'desc_en' => 'Physical count sessions, shortage/surplus reconciliation, and audit archive',
            'icon' => 'bi-clipboard2-check',
        ],
        'hr_salaries' => [
            'label_ar' => 'الموظفون والرواتب (HR Lite)',
            'desc_ar' => 'ملفات الموظفين والهويات وكشوفات الرواتب والخصومات والحوافز',
            'label_en' => 'Employees & Payroll (HR Lite)',
            'desc_en' => 'Staff profiles, IDs, payroll sheets, deductions, and bonuses',
            'icon' => 'bi-person-badge',
        ],
        'bulk_price_update' => [
            'label_ar' => 'التحديث الجماعي للأسعار',
            'desc_ar' => 'تعديل الأسعار بنسبة مئوية مع المعاينة والتقريب التلقائي',
            'label_en' => 'Bulk Price Management',
            'desc_en' => 'Percentage price adjustments with live preview and smart rounding',
            'icon' => 'bi-tags',
        ],
        'capital_intelligence' => [
            'label_ar' => 'ذكاء رأس المال والدولار والتضخم',
            'desc_ar' => 'تقييم المخزون بالعملة الصعبة وحساب صافي الربح الحقيقي بعد التضخم',
            'label_en' => 'Capital & Inflation Intelligence',
            'desc_en' => 'Replacement cost alerts, real net profit split, and liquidity guide',
            'icon' => 'bi-graph-up-arrow',
        ],
        'offers_discounts' => [
            'label_ar' => 'العروض والخصومات التلقائية',
            'desc_ar' => 'جدولة عروض الخصم على المنتجات وتطبيقها تلقائياً في نقطة البيع',
            'label_en' => 'Auto Offers & Discounts',
            'desc_en' => 'Schedule promotional discounts applied automatically at POS',
            'icon' => 'bi-percent',
        ],
    ];

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'max_branches',
        'max_users',
        'max_products',
        'max_devices',
        'features',
        'monthly_price',
        'is_active',
    ];

    /**
     * تحويل أنواع الحقول
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_branches' => 'integer',
            'max_users' => 'integer',
            'max_products' => 'integer',
            'max_devices' => 'integer',
            'features' => 'array',
            'monthly_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * المتاجر المشتركة على هذه الباقة
     *
     * @return HasMany
     */
    public function stores(): HasMany
    {
        return $this->hasMany(Store::class, 'plan_id');
    }

    /**
     * التحقق من تفعيل ميزة معينة داخل باقة المتجر (مثل الجرد أو الرواتب أو تعدد الفروع)
     *
     * @param string $featureKey مفتاح الميزة
     * @return bool
     */
    public function hasFeature(string $featureKey): bool
    {
        $features = $this->features ?? [];

        return (bool) ($features[$featureKey] ?? false);
    }
}
