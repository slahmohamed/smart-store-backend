<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نموذج بند جرد لصنف واحد (StocktakeItem)
 * يحفظ الكمية المسجلة في النظام والكمية الفعلية على الرف، ويحسب الفرق والأثر المالي بالتكلفة
 * مع توثيق سبب الفرق (تالف، منتهي الصلاحية، خطأ بيع، عجز غير مبرر، أو فائض).
 */
class StocktakeItem extends Model
{
    use BelongsToStore;
    use HasFactory;

    // أسباب فروقات الجرد المعتمدة
    public const REASON_DAMAGED = 'damaged';
    public const REASON_EXPIRED = 'expired';
    public const REASON_SALE_ERROR = 'sale_error';
    public const REASON_UNEXPLAINED = 'unexplained';
    public const REASON_SURPLUS = 'surplus';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'stocktake_id',
        'product_id',
        'system_quantity',
        'actual_quantity',
        'difference',
        'unit_cost',
        'financial_impact',
        'reason',
    ];

    /**
     * تحويل أنواع البيانات التلقائي
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'system_quantity' => 'decimal:3',
            'actual_quantity' => 'decimal:3',
            'difference' => 'decimal:3',
            'unit_cost' => 'decimal:2',
            'financial_impact' => 'decimal:2',
        ];
    }

    /**
     * جلسة الجرد الأب
     */
    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(Stocktake::class, 'stocktake_id');
    }

    /**
     * المنتج الذي تم جرده
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
