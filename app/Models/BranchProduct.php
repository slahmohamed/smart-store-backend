<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نموذج مخزون وسعر المنتج داخل فرع محدد (BranchProduct)
 * يفصل رصيد المخزون وحد التنبيه والسعر المخصص لكل فرع مع بقاء كتالوج المنتجات مشتركاً للمتجر.
 */
class BranchProduct extends Model
{
    use BelongsToStore;
    use HasFactory;

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'branch_id',
        'product_id',
        'stock_quantity',
        'custom_sell_price',
        'min_stock_alert',
    ];

    /**
     * تحويل أنواع الحقول المالية والكميات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stock_quantity' => 'decimal:3',
            'custom_sell_price' => 'decimal:2',
            'min_stock_alert' => 'decimal:3',
        ];
    }

    /**
     * الفرع التابع له هذا الرصيد
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * المنتج المشترك في كتالوج المتجر
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
