<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج بند فاتورة المبيعات (SaleItem)
 * يثبّت سعر التكلفة (cost_price) وسعر الاستبدال (replacement_price) واسم المنتج والوحدة وقت البيع
 * لضمان دقة تقارير الأرباح وذكاء رأس المال التاريخية حتى لو تغيرت الأسعار مستقبلاً.
 */
class SaleItem extends Model
{
    use BelongsToStore;
    use HasFactory;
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
        'sale_id',
        'product_id',
        'product_unit_id',
        'product_batch_id',
        'product_name_ar',
        'product_name_en',
        'unit_name_ar',
        'unit_name_en',
        'conversion_factor',
        'quantity',
        'base_quantity',
        'returned_quantity',
        'original_price',
        'unit_price',
        'cost_price',
        'cost_price_at_sale',
        'replacement_price',
        'replacement_cost_at_sale',
        'discount_amount',
        'tax_amount',
        'line_total',
        'line_cost',
        'line_profit',
    ];

    /**
     * تحويل أنواع البيانات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:4',
            'quantity' => 'decimal:3',
            'base_quantity' => 'decimal:3',
            'returned_quantity' => 'decimal:3',
            'original_price' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'cost_price_at_sale' => 'decimal:2',
            'replacement_price' => 'decimal:2',
            'replacement_cost_at_sale' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'line_cost' => 'decimal:2',
            'line_profit' => 'decimal:2',
        ];
    }

    /**
     * فاتورة البيع الأب
     *
     * @return BelongsTo
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    /**
     * المنتج المباع
     *
     * @return BelongsTo
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * وحدة القياس المستخدمة في البيع
     *
     * @return BelongsTo
     */
    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    /**
     * دفعة الصلاحية (FEFO) التي تم الخصم منها
     *
     * @return BelongsTo
     */
    public function productBatch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    /**
     * بنود المرتجعات المرتبطة بهذا البند
     *
     * @return HasMany
     */
    public function returnItems(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class, 'sale_item_id');
    }

    /**
     * حساب الكمية المتبقية القابلة للإرجاع من هذا البند
     *
     * @return float
     */
    public function getReturnableQuantityAttribute(): float
    {
        return max(0.0, round((float) $this->quantity - (float) $this->returned_quantity, 3));
    }
}
