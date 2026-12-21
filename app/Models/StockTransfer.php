<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * نموذج أمر التحويل المخزني بين الفروع (StockTransfer)
 * يضبط دورة حياة تحويل البضاعة بين فرعين داخل نفس المتجر:
 * - pending: تم الإرسال والخصم من الفرع المُرسل (from_branch_id) بانتظار الاستلام.
 * - received: تم تأكيد الاستلام وإضافة الكميات إلى الفرع المستلم (to_branch_id).
 * - cancelled: تم إلغاء التحويل وإرجاع الكميات إلى الفرع المُرسل.
 */
class StockTransfer extends Model
{
    use BelongsToStore;
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_CANCELLED = 'cancelled';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'from_branch_id',
        'to_branch_id',
        'created_by',
        'received_by',
        'status',
        'notes',
        'received_at',
    ];

    /**
     * تحويل أنواع الحقول
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
        ];
    }

    /**
     * الفرع المُرسل منه البضاعة
     */
    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /**
     * الفرع المُستلم للبضاعة
     */
    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    /**
     * الموظف أو المالك الذي أنشأ أمر التحويل
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * الموظف أو المالك الذي أكد استلام البضاعة في الفرع المستلم
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * بنود المنتجات والكميات ضمن أمر التحويل
     */
    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class, 'transfer_id');
    }
}
