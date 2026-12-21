<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نموذج طلب فتح فرع جديد (BranchRequest)
 * يتيح لمالك المتجر تقديم طلب فتح فرع إضافي لإدارة المنصة (Super Admin)
 * بحيث يتم إنشاء الفرع الفعلي حصراً بعد موافقة صاحب المنصة من لوحة /admin.
 */
class BranchRequest extends Model
{
    use BelongsToStore;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'store_id',
        'requested_by',
        'name_ar',
        'name_en',
        'phone',
        'address_ar',
        'notes',
        'status',
        'admin_notes',
        'reviewed_by',
        'reviewed_at',
        'created_branch_id',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * المتجر صاحب الطلب
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * المالك الذي أرسل طلب فتح الفرع
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withoutStoreScope();
    }

    /**
     * المطور العام الذي راجع الطلب
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withoutStoreScope();
    }

    /**
     * الفرع الذي أُنشئ تلقائياً عند الموافقة على الطلب
     */
    public function createdBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'created_branch_id')->withoutStoreScope();
    }
}
