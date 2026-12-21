<?php

namespace App\Models;

use App\Traits\HasLocalizedAttributes;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج المتجر (Store)
 * يمثل المستأجر الرئيسي (Tenant) في نظام "المتجر الذكي"، ويحتوي على إعدادات العملة واللغة والضرائب
 * وباقة الاشتراك وحالة التفعيل/الإيقاف وتاريخ انتهاء الاشتراك وفترة السماح.
 */
class Store extends Model
{
    use HasFactory;
    use HasLocalizedAttributes;
    use HasOfflineSync;
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_EXPIRED = 'expired';

    /**
     * الحقول المسموح بتعبئتها جماعياً
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'plan_id',
        'name_ar',
        'name_en',
        'slug',
        'phone',
        'email',
        'address_ar',
        'address_en',
        'tax_number',
        'commercial_register',
        'currency_code',
        'currency_symbol_ar',
        'currency_symbol_en',
        'default_locale',
        'timezone',
        'default_tax_rate',
        'logo_path',
        'settings',
        'is_active',
        'status',
        'subscription_ends_at',
        'grace_period_days',
        'suspension_reason',
        'feature_overrides',
    ];

    /**
     * تحويل أنواع البيانات لضمان الدقة المالية والمنطقية
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_tax_rate' => 'decimal:2',
            'settings' => 'array',
            'is_active' => 'boolean',
            'subscription_ends_at' => 'date',
            'grace_period_days' => 'integer',
            'feature_overrides' => 'array',
        ];
    }

    /**
     * الباقة المشترك عليها المتجر
     *
     * @return BelongsTo
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    /**
     * حساب الحالة الفعلية لاشتراك المتجر مع احتساب فترة السماح (grace_period_days)
     *
     * @return string active | suspended | expired
     */
    public function effectiveSubscriptionStatus(): string
    {
        if (!$this->is_active || $this->status === self::STATUS_SUSPENDED) {
            return self::STATUS_SUSPENDED;
        }

        if ($this->status === self::STATUS_EXPIRED) {
            return self::STATUS_EXPIRED;
        }

        if ($this->subscription_ends_at !== null) {
            $graceDays = max(0, (int) ($this->grace_period_days ?? 3));
            $deadline = $this->subscription_ends_at->copy()->endOfDay()->addDays($graceDays);
            if (now()->greaterThan($deadline)) {
                return self::STATUS_EXPIRED;
            }
        }

        return self::STATUS_ACTIVE;
    }

    /**
     * هل يُسمح للمتجر باستخدام النظام حالياً أم أن اشتراكه موقوف أو منتهٍ
     */
    public function isSubscriptionAccessible(): bool
    {
        return $this->effectiveSubscriptionStatus() === self::STATUS_ACTIVE;
    }

    /**
     * احتساب خريطة الميزات النهائية للمتجر بدمج إعدادات الباقة مع التخصيص الفردي (feature_overrides):
     * - إذا لم يكن للمتجر باقة محددة بعد، تُفعّل جميع الميزات افتراضياً لعدم تعطيل المتاجر القائمة.
     * - أي قيمة صريحة (true/false) في feature_overrides تتغلب على إعداد الباقة لهذا المتجر وحده.
     *
     * @return array<string, bool>
     */
    public function resolvedFeatures(): array
    {
        $plan = $this->relationLoaded('plan') ? $this->plan : $this->plan()->first();
        $planFeatures = $plan?->features;
        $overrides = is_array($this->feature_overrides) ? $this->feature_overrides : [];

        $resolved = [];
        foreach (array_keys(Plan::AVAILABLE_FEATURES) as $key) {
            if (array_key_exists($key, $overrides) && $overrides[$key] !== null) {
                $resolved[$key] = (bool) $overrides[$key];
            } elseif (is_array($planFeatures) && array_key_exists($key, $planFeatures)) {
                $resolved[$key] = (bool) $planFeatures[$key];
            } else {
                // القيمة الافتراضية عند عدم ربط باقة بعد هي true حفاظاً على توافق الاختبارات والمتاجر القائمة
                $resolved[$key] = $plan === null;
            }
        }

        return $resolved;
    }

    /**
     * التحقق مما إذا كانت ميزة معينة مفعّلة لهذا المتجر حالياً (بعد دمج الباقة والتخصيص الفردي)
     *
     * @param string $featureKey مفتاح الميزة
     * @return bool
     */
    public function hasFeature(string $featureKey): bool
    {
        $features = $this->resolvedFeatures();

        return (bool) ($features[$featureKey] ?? true);
    }

    /**
     * استرجاع رمز العملة المناسب حسب لغة التطبيق الحالية (ج.س للعربية أو SDG للإنجليزية)
     *
     * @return string
     */
    public function getLocalizedCurrencySymbolAttribute(): string
    {
        return str_starts_with(strtolower(app()->getLocale()), 'ar')
            ? $this->currency_symbol_ar
            : $this->currency_symbol_en;
    }

    /**
     * إعدادات المتجر المخصصة (جدول store_settings)
     *
     * @return HasOne
     */
    public function setting(): HasOne
    {
        return $this->hasOne(StoreSetting::class, 'store_id');
    }

    /**
     * الفروع التابعة للمتجر
     *
     * @return HasMany
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class, 'store_id');
    }

    /**
     * الفرع الرئيسي للمتجر
     *
     * @return HasOne
     */
    public function mainBranch(): HasOne
    {
        return $this->hasOne(Branch::class, 'store_id')->where('is_main', true);
    }

    /**
     * جميع المستخدمين التابعين للمتجر
     *
     * @return HasMany
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'store_id');
    }

    /**
     * الأجهزة ونقاط البيع المسجّلة للمتجر
     *
     * @return HasMany
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'store_id');
    }

    /**
     * طرق الدفع المعتمدة في المتجر
     *
     * @return HasMany
     */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class, 'store_id');
    }

    /**
     * فئات المنتجات في المتجر
     *
     * @return HasMany
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class, 'store_id');
    }

    /**
     * منتجات المتجر
     *
     * @return HasMany
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'store_id');
    }

    /**
     * عملاء المتجر
     *
     * @return HasMany
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'store_id');
    }

    /**
     * موردو المتجر
     *
     * @return HasMany
     */
    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class, 'store_id');
    }

    /**
     * فواتير المبيعات الخاصة بالمتجر
     *
     * @return HasMany
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'store_id');
    }

    /**
     * فواتير المشتريات الخاصة بالمتجر
     *
     * @return HasMany
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'store_id');
    }

    /**
     * ورديات الكاشير الخاصة بالمتجر
     *
     * @return HasMany
     */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'store_id');
    }

    /**
     * مصروفات المتجر
     *
     * @return HasMany
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'store_id');
    }

    /**
     * سجلات التدقيق الخاصة بالمتجر
     *
     * @return HasMany
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'store_id');
    }
}
