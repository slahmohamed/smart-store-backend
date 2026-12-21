<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasLocalizedAttributes;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج المنتج (Product)
 * يمثل الصنف التجاري مع التسعير الثلاثي (التكلفة، البيع، سعر الاستبدال لذكاء رأس المال)،
 * وتعدد الوحدات (product_units)، ودفعات الصلاحية بنظام FEFO (product_batches).
 */
class Product extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasLocalizedAttributes;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'store_id',
        'category_id',
        'sku',
        'barcode',
        'name_ar',
        'name_en',
        'description_ar',
        'description_en',
        'base_unit_ar',
        'base_unit_en',
        // حقول فك الوحدات التلقائي (وحدة الشراء، وحدة البيع، ومعامل التحويل)
        'purchase_unit',
        'sell_unit',
        'conversion_factor',
        'weight',
        'weight_unit',
        'cost_price',
        'sale_price',
        // حقول العروض والخصومات التلقائية المجدولة على المنتج
        'discount_percent',
        'discount_start_date',
        'discount_end_date',
        // سعر وتكلفة الاستبدال في السوق لحماية رأس المال من التضخم بدقة DECIMAL(15, 2)
        'replacement_price',
        'replacement_cost',
        'min_stock_level',
        'tax_rate',
        'track_expiry',
        'track_inventory',
        'image_path',
        'is_active',
    ];

    /**
     * تحويل أنواع البيانات بدقة مالية وكمية صارمة
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:3',
            'weight' => 'decimal:3',
            'cost_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'discount_start_date' => 'date',
            'discount_end_date' => 'date',
            'replacement_price' => 'decimal:2',
            'replacement_cost' => 'decimal:2',
            'min_stock_level' => 'decimal:3',
            'tax_rate' => 'decimal:2',
            'track_expiry' => 'boolean',
            'track_inventory' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * خاصية محسوبة لإرجاع اسم الوحدة الأساسية حسب لغة التطبيق الحالية
     *
     * @return string|null
     */
    public function getLocalizedBaseUnitAttribute(): ?string
    {
        return $this->getLocalizedValue('base_unit');
    }

    /**
     * الفئة التي ينتمي إليها المنتج
     *
     * @return BelongsTo
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * وحدات القياس المتعددة للمنتج (قطعة، دستة، كرتونة...)
     *
     * @return HasMany
     */
    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class, 'product_id');
    }

    /**
     * دفعات الصلاحية والمخزون للمنتج عبر جميع الفروع
     *
     * @return HasMany
     */
    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class, 'product_id');
    }

    /**
     * بنود المبيعات التي شملت هذا المنتج
     *
     * @return HasMany
     */
    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'product_id');
    }

    /**
     * بنود المشتريات التي شملت هذا المنتج
     *
     * @return HasMany
     */
    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class, 'product_id');
    }

    /**
     * حركات المخزون المسجّلة لهذا المنتج
     *
     * @return HasMany
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'product_id');
    }

    /**
     * سجل تاريخ تغيّر أسعار الشراء والبيع للمنتج
     *
     * @return HasMany
     */
    public function priceHistories(): HasMany
    {
        return $this->hasMany(ProductPriceHistory::class, 'product_id')->latest('created_at');
    }

    /**
     * التحقق مما إذا كان للمنتج عرض/خصم نشط حالياً حسب نسبة الخصم ونطاق التاريخ
     *
     * @return bool
     */
    public function hasActiveDiscount(): bool
    {
        $percent = (float) ($this->discount_percent ?? 0);
        if ($percent <= 0) {
            return false;
        }

        $today = now()->startOfDay();
        if ($this->discount_start_date !== null && $today->lt($this->discount_start_date->copy()->startOfDay())) {
            return false;
        }
        if ($this->discount_end_date !== null && $today->gt($this->discount_end_date->copy()->startOfDay())) {
            return false;
        }

        return true;
    }

    /**
     * حساب نسبة الخصم الفعالة حالياً (0 إذا لم يكن العرض سارياً)
     *
     * @return float
     */
    public function getActiveDiscountPercentAttribute(): float
    {
        return $this->hasActiveDiscount() ? round((float) $this->discount_percent, 2) : 0.0;
    }

    /**
     * حساب سعر البيع النهائي بعد خصم العرض النشط تلقائياً
     *
     * @return float
     */
    public function getEffectiveSalePriceAttribute(): float
    {
        $base = (float) $this->sale_price;
        $pct = $this->active_discount_percent;
        if ($pct <= 0) {
            return round($base, 2);
        }

        return round(max(0.0, $base * (1 - ($pct / 100))), 2);
    }

    /**
     * حساب إجمالي الكمية المتاحة حالياً من المنتج في فرع محدد (أو كل الفروع إن لم يحدد فرع)
     *
     * @param int|null $branchId معرّف الفرع اختيارياً
     * @return float إجمالي الكمية المتبقية بالوحدة الأساسية
     */
    public function availableStock(?int $branchId = null): float
    {
        $query = $this->batches()
            ->where('is_active', true)
            ->where('remaining_quantity', '>', 0);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return (float) $query->sum('remaining_quantity');
    }

    /**
     * أرصدة وأسعار المنتج المخصصة لكل فرع في جدول branch_products
     *
     * @return HasMany
     */
    public function branchProducts(): HasMany
    {
        return $this->hasMany(BranchProduct::class, 'product_id');
    }

    /**
     * إجمالي المخزون المتاح للمنتج في فرع محدد (واجهة مساعدة واضحة لتعدد الفروع)
     *
     * @param int $branchId معرّف الفرع
     * @return float
     */
    public function totalStockForBranch(int $branchId): float
    {
        return $this->availableStock($branchId);
    }
}
