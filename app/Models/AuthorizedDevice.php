<?php

namespace App\Models;

use App\Traits\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * نموذج الجهاز المصرّح له بالعمل على المتجر (AuthorizedDevice)
 * يتحكم في الربط العتادي (Hardware Licensing) لكل هاتف أو كمبيوتر عبر بصمته الفريدة (device_uuid)
 * وحالاته الثلاث: pending (قيد الانتظار)، approved (مفعّل)، revoked (موقوف).
 */
class AuthorizedDevice extends Model
{
    use BelongsToStore;
    use HasFactory;

    /** الحالات المعتمدة للأجهزة المربوطة */
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REVOKED = 'revoked';

    /** المنصات المدعومة */
    public const PLATFORM_ANDROID = 'android';
    public const PLATFORM_WINDOWS = 'windows';
    public const PLATFORM_IOS = 'ios';

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'user_id',
        'device_uuid',
        'device_name',
        'platform',
        'status',
        'approved_at',
        'last_seen_at',
    ];

    /**
     * تحويل أنواع الحقول والتواريخ
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * المتجر المرتبط بهذا الجهاز
     *
     * @return BelongsTo
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    /**
     * آخر مستخدم سجّل الدخول أو استخدم التطبيق من هذا الجهاز
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * هل الجهاز مفعّل ومصرّح له حالياً بالعمل والمزامنة
     *
     * @return bool
     */
    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * هل الجهاز موقوف من قبل إدارة المنصة
     *
     * @return bool
     */
    public function isRevoked(): bool
    {
        return $this->status === self::STATUS_REVOKED;
    }
}
