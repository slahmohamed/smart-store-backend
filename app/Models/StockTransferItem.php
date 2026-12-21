<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نموذج بند منتج داخل أمر التحويل المخزني بين الفروع (StockTransferItem)
 * يحفظ المنتج والكمية المحوّلة ومتوسط تكلفة الوحدة المحوّلة للحفاظ على دقة التكلفة بين الفروع.
 */
class StockTransferItem extends Model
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
        'transfer_id',
        'product_id',
        'quantity',
        'unit_cost',
    ];

    /**
     * تحويل أنواع الحقول الرقمية
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:2',
        ];
    }

    /**
     * أمر التحويل الأب
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'transfer_id');
    }

    /**
     * المنتج المحوّل
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
