<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * نموذج دفعة الصلاحية (ProductBatch)
 * يدير أرصدة المخزون على مستوى الفرع والدفعة وفق نظام الأول انتهاءً يخرج أولاً (FEFO)،
 * مع توفير نطاقات استعلام (Scopes) جاهزة للعمل مع lockForUpdate() داخل المعاملات المالية.
 */
class ProductBatch extends Model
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
        'branch_id',
        'product_id',
        'batch_number',
        'manufacture_date',
        'expiry_date',
        'alert_before_days',
        'initial_quantity',
        'remaining_quantity',
        'cost_price',
        'replacement_price',
        'received_at',
        'is_active',
    ];

    /**
     * تحويل أنواع البيانات بدقة عالية للكميات والتكاليف والتواريخ
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'manufacture_date' => 'date',
            'expiry_date' => 'date',
            'alert_before_days' => 'integer',
            'initial_quantity' => 'decimal:3',
            'remaining_quantity' => 'decimal:3',
            'cost_price' => 'decimal:2',
            'replacement_price' => 'decimal:2',
            'received_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * الفرع الذي توجد به هذه الدفعة
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * المنتج المرتبط بهذه الدفعة
     *
     * @return BelongsTo
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * بنود المبيعات التي تم صرفها من هذه الدفعة
     *
     * @return HasMany
     */
    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'product_batch_id');
    }

    /**
     * حركات المخزون المرتبطة بهذه الدفعة
     *
     * @return HasMany
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'product_batch_id');
    }

    /**
     * نطاق استعلام لجلب الدفعات المتاحة للصرف بترتيب FEFO (الأقرب انتهاءً أولاً، ثم الأقدم استلاماً)
     * يضع الدفعات التي ليس لها تاريخ صلاحية (NULL) في نهاية الترتيب ليعمل بتوافق كامل على MySQL و PostgreSQL و SQLite.
     *
     * @param Builder $query كائن الاستعلام
     * @param int $branchId معرّف الفرع
     * @param int $productId معرّف المنتج
     * @param bool $excludeExpired استبعاد الدفعات المنتهية صلاحيتها افتراضياً
     * @return Builder
     */
    public function scopeAvailableFefo(
        Builder $query,
        int $branchId,
        int $productId,
        bool $excludeExpired = true
    ): Builder {
        $query->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->where('is_active', true)
            ->where('remaining_quantity', '>', 0);

        // استبعاد الدفعات التي انتهت صلاحيتها قبل اليوم إن طُلب ذلك
        if ($excludeExpired) {
            $query->where(function (Builder $q): void {
                $q->whereNull('expiry_date')
                    ->orWhereDate('expiry_date', '>=', now()->toDateString());
            });
        }

        // ترتيب FEFO القياسي المتوافق مع كافة قواعد البيانات
        return $query->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('expiry_date', 'asc')
            ->orderBy('received_at', 'asc')
            ->orderBy('id', 'asc');
    }

    /**
     * نطاق استعلام لجلب الدفعات القريبة من انتهاء الصلاحية خلال عدد أيام محدد (لتنبيهات شاشة 14)
     *
     * @param Builder $query كائن الاستعلام
     * @param int $days عدد الأيام للتحذير المسبق (افتراضياً 30 يوماً)
     * @return Builder
     */
    public function scopeExpiringSoon(Builder $query, int $days = 30): Builder
    {
        return $query->where('is_active', true)
            ->where('remaining_quantity', '>', 0)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays($days)->toDateString())
            ->orderBy('expiry_date', 'asc');
    }

    /**
     * التحقق مما إذا كانت هذه الدفعة منتهية الصلاحية حالياً
     *
     * @return bool
     */
    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->isPast();
    }

    /**
     * حساب عدد الأيام المتبقية حتى انتهاء الصلاحية (سالبة إن كانت منتهية)
     *
     * @return int|null
     */
    public function daysUntilExpiry(): ?int
    {
        if ($this->expiry_date === null) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->expiry_date->copy()->startOfDay(), false);
    }

    /**
     * التحقق مما إذا كانت الدفعة دخلت فترة التنبيه المحددة لها (alert_before_days، الافتراضي 60 يوماً)
     *
     * @return bool
     */
    public function isWithinAlertWindow(): bool
    {
        $days = $this->daysUntilExpiry();
        if ($days === null) {
            return false;
        }

        $threshold = (int) ($this->alert_before_days ?: 60);

        return $days <= $threshold;
    }
}
