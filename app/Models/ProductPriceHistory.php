<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نموذج سجل تغيّر أسعار المنتج (ProductPriceHistory)
 * يوثّق تلقائياً كل تغيير في سعر الشراء/التكلفة (cost_price) أو سعر البيع (sale_price)
 * مع المستخدم المنفذ وسبب التغيير وتوقيته لحماية الشفافية ورأس المال التاريخي.
 */
class ProductPriceHistory extends Model
{
    use BelongsToStore;

    /**
     * تعطيل updated_at والاكتفاء بـ created_at فقط كسجل تاريخي غير قابل للتعديل
     */
    public const UPDATED_AT = null;

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'product_id',
        'user_id',
        'old_cost_price',
        'new_cost_price',
        'old_sell_price',
        'new_sell_price',
        'reason',
        'created_at',
    ];

    /**
     * تحويل أنواع البيانات المالية والزمنية بدقة
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_cost_price' => 'decimal:2',
            'new_cost_price' => 'decimal:2',
            'old_sell_price' => 'decimal:2',
            'new_sell_price' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /**
     * المنتج الذي تغير سعره
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * المستخدم الذي أجرى تعديل السعر
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
