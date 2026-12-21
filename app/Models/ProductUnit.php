<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasLocalizedAttributes;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج وحدة القياس للمنتج (ProductUnit)
 * يتيح بيع وشراء المنتج بوحدات متعددة (مثل: قطعة، كرتونة، شوال) مع معامل تحويل دقيق
 * إلى الوحدة الأساسية (conversion_factor) وباركود وأسعار مستقلة لكل وحدة.
 */
class ProductUnit extends Model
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
        'product_id',
        'name_ar',
        'name_en',
        'barcode',
        'conversion_factor',
        'cost_price',
        'sale_price',
        'replacement_price',
        'is_base_unit',
        'is_default_sale',
        'is_default_purchase',
        'is_active',
    ];

    /**
     * تحويل أنواع البيانات بدقة عالية لمعامل التحويل والأسعار
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:4',
            'cost_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'replacement_price' => 'decimal:2',
            'is_base_unit' => 'boolean',
            'is_default_sale' => 'boolean',
            'is_default_purchase' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * المنتج التابع له هذه الوحدة
     *
     * @return BelongsTo
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * تحويل كمية بهذه الوحدة إلى ما يعادلها بالوحدة الأساسية للمنتج
     *
     * @param float $quantity الكمية بوحدة البيع/الشراء الحالية
     * @return float الكمية المكافئة بالوحدة الأساسية
     */
    public function toBaseQuantity(float $quantity): float
    {
        return round($quantity * (float) $this->conversion_factor, 3);
    }
}
