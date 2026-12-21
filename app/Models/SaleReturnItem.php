<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج بند مرتجع المبيعات (SaleReturnItem)
 * يربط كل صنف مرتجع بالبند الأصلي في فاتورة البيع وبالدفعة التي يجب إعادة الكمية إليها.
 */
class SaleReturnItem extends Model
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
        'sale_return_id',
        'sale_item_id',
        'product_id',
        'product_unit_id',
        'product_batch_id',
        'quantity',
        'base_quantity',
        'unit_price',
        'cost_price',
        'line_total',
        'restocked',
    ];

    /**
     * تحويل أنواع البيانات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'base_quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'restocked' => 'boolean',
        ];
    }

    /**
     * مستند المرتجع الأب
     *
     * @return BelongsTo
     */
    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class, 'sale_return_id');
    }

    /**
     * البند الأصلي في فاتورة المبيعات
     *
     * @return BelongsTo
     */
    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class, 'sale_item_id');
    }

    /**
     * المنتج المرتجع
     *
     * @return BelongsTo
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * وحدة القياس المستخدمة في الإرجاع
     *
     * @return BelongsTo
     */
    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    /**
     * دفعة الصلاحية التي أُعيد إليها الصنف المرتجع
     *
     * @return BelongsTo
     */
    public function productBatch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }
}
