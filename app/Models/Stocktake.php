<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * نموذج جلسة جرد المخزون (Stocktake)
 * يمثل جلسة جرد شاملة أو جزئية لقسم محدد مع تتبع إجمالي قيمة العجز والفائض بالتكلفة
 * وتوثيق تاريخ الاعتماد والمسؤول عن الجرد داخل نطاق المتجر (store_id).
 */
class Stocktake extends Model
{
    use BelongsToStore;
    use HasFactory;

    // حالات جلسة الجرد
    public const STATUS_DRAFT = 'draft';
    public const STATUS_COMPLETED = 'completed';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'branch_id',
        'user_id',
        'category_id',
        'status',
        'total_shortage_value',
        'total_surplus_value',
        'notes',
        'completed_at',
    ];

    /**
     * تحويل أنواع البيانات التلقائي
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_shortage_value' => 'decimal:2',
            'total_surplus_value' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * المسؤول الذي أنشأ أو اعتمد جلسة الجرد
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * القسم المستهدف في حال الجرد الجزئي (null = جرد شامل)
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * الفرع الذي أُجري فيه الجرد
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * بنود الأصناف المجردة داخل هذه الجلسة
     */
    public function items(): HasMany
    {
        return $this->hasMany(StocktakeItem::class, 'stocktake_id');
    }
}
