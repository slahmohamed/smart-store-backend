<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج حركة المخزون (StockMovement)
 * يسجل تاريخياً كل عملية زيادة أو نقصان على رصيد أي منتج ودفعة في أي فرع،
 * ويغذّي قائمة "أحدث الحركات" في شاشة المخزون (5) وكارت حركة الصنف.
 */
class StockMovement extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasOfflineSync;
    use SoftDeletes;

    /**
     * ثوابت أنواع حركات المخزون المعتمدة في النظام
     */
    public const TYPE_PURCHASE = 'purchase';
    public const TYPE_SALE = 'sale';
    public const TYPE_SALE_RETURN = 'sale_return';
    public const TYPE_ADJUSTMENT_IN = 'adjustment_in';
    public const TYPE_ADJUSTMENT_OUT = 'adjustment_out';
    public const TYPE_TRANSFER_IN = 'transfer_in';
    public const TYPE_TRANSFER_OUT = 'transfer_out';
    public const TYPE_DAMAGE = 'damage';
    public const TYPE_OPENING_STOCK = 'opening_stock';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'store_id',
        'branch_id',
        'product_id',
        'product_batch_id',
        'user_id',
        'type',
        'quantity_change',
        // المخزون قبل الحركة وبعد الحركة بدقة DECIMAL(15, 2)
        'stock_before',
        'stock_after',
        'unit_cost',
        'reference_type',
        'reference_id',
        'notes',
        'client_created_at',
        'synced_at',
    ];

    /**
     * تحويل أنواع البيانات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_change' => 'decimal:3',
            'stock_before' => 'decimal:2',
            'stock_after' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'client_created_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * الفرع الذي حدثت فيه الحركة المخزنية
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * المنتج المتأثر بالحركة
     *
     * @return BelongsTo
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * الدفعة المتأثرة بالحركة
     *
     * @return BelongsTo
     */
    public function productBatch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    /**
     * المستخدم الذي نفّذ الحركة
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * المستند المرجعي الذي تسبب في الحركة (Sale أو Purchase أو SaleReturn)
     *
     * @return MorphTo
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
