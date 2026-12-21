<?php

namespace App\Models;

use App\Support\StoreContext;
use App\Traits\BelongsToStore;
use App\Traits\HasOfflineSync;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * نموذج سجل التدقيق الشامل (AuditLog)
 * يمثل سجلاً رقابياً غير قابل للتعديل أو الحذف (Immutable / Append-Only)
 * يوثّق كافة الإجراءات المالية والإدارية وتغييرات الأسعار والمخزون وانحراف ساعة الأجهزة.
 */
class AuditLog extends Model
{
    use BelongsToStore;
    use HasFactory;
    use HasOfflineSync;

    /**
     * تعطيل عمود updated_at لأن سجل التدقيق يُضاف فقط ولا يُعدّل أبداً
     */
    public const UPDATED_AT = null;

    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'store_id',
        'branch_id',
        'user_id',
        'action',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
        'metadata',
        'created_at',
    ];

    /**
     * تحويل أنواع البيانات
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * حماية صارمة تمنع تعديل أو حذف أي سجل تدقيق بعد إنشائه لضمان النزاهة المحاسبية
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new RuntimeException('لا يُسمح بتعديل سجلات التدقيق (Audit Logs) بعد إنشائها.');
        });

        static::deleting(function (): void {
            throw new RuntimeException('لا يُسمح بحذف سجلات التدقيق (Audit Logs) حفاظاً على الأثر الرقابي.');
        });
    }

    /**
     * الفرع المرتبط بالحدث
     *
     * @return BelongsTo
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    /**
     * المستخدم الذي قام بالعملية
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * الكيان الذي وقع عليه الإجراء (منتج، فاتورة، مستخدم، وردية...)
     *
     * @return MorphTo
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * دالة مساعدة سريعة لتسجيل حدث تدقيق جديد بشكل موحد من أي مكان في التطبيق
     *
     * @param string $action اسم الإجراء (مثل: created, price_changed, shift_closed)
     * @param Model|null $auditable النموذج المتأثر بالإجراء (اختياري)
     * @param array<string, mixed>|null $oldValues القيم قبل التعديل
     * @param array<string, mixed>|null $newValues القيم بعد التعديل
     * @param array<string, mixed>|null $metadata بيانات إضافية سياقية
     * @param int|null $storeId معرّف المتجر اختيارياً
     * @param int|null $branchId معرّف الفرع اختيارياً
     * @param int|null $userId معرّف المستخدم اختيارياً
     * @return static سجل التدقيق المنشأ
     */
    public static function record(
        string $action,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?array $metadata = null,
        ?int $storeId = null,
        ?int $branchId = null,
        ?int $userId = null
    ): static {
        $request = app()->bound('request') ? request() : null;

        return static::query()->create([
            'store_id' => $storeId ?? StoreContext::getStoreId(),
            'branch_id' => $branchId ?? StoreContext::getBranchId(),
            'user_id' => $userId ?? (Auth::hasUser() ? Auth::id() : null),
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
