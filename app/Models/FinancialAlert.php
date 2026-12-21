<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نموذج التنبيه المالي الاستباقي (FinancialAlert)
 * يخزّن تنبيهات محرك الذكاء المالي المعزولة لكل متجر وفرع:
 * - capital_erosion: إنذار تآكل رأس المال عند ارتفاع تكلفة الشراء السوقية.
 * - margin_compression: خطر تآكل هامش الربح (سعر البيع <= تكلفة الاستبدال أو هامش < 5%).
 * - liquidity_summary: ملخص السيولة اليومي وتوزيع الكاش (موردون / مصروفات / كاش حر).
 */
class FinancialAlert extends Model
{
    use BelongsToStore;

    public const TYPE_CAPITAL_EROSION = 'capital_erosion';
    public const TYPE_MARGIN_COMPRESSION = 'margin_compression';
    public const TYPE_LIQUIDITY_SUMMARY = 'liquidity_summary';

    public const SEVERITY_INFO = 'info';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_CRITICAL = 'critical';

    protected $fillable = [
        'store_id',
        'branch_id',
        'product_id',
        'type',
        'severity',
        'title',
        'message',
        'is_read',
    ];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
        ];
    }

    /**
     * المنتج المرتبط بالتنبيه (إن كان التنبيه خاصاً بصنف محدد)
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * الفرع المرتبط بالتنبيه (إن وُجد)
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }
}
