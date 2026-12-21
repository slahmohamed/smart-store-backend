<?php

namespace App\Traits;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * سمة دعم العمل أوفلاين والمزامنة ومنع التكرار (HasOfflineSync Trait)
 * تتولى هذه السمة المهام التالية لكل جدول يدعم المزامنة:
 * 1. توليد معرّف عالمي فريد (UUID v4) تلقائياً عند إنشاء السجل لمنع تكرار العمليات أثناء المزامنة.
 * 2. حساب فرق التوقيت (clock_drift_seconds) بين ساعة جهاز العميل (client_created_at) ووقت المزامنة في الخادم (synced_at).
 * 3. توفير دوال مساعدة للبحث والتحقق من وجود العملية مسبقاً بواسطة UUID.
 */
trait HasOfflineSync
{
    /**
     * دالة التهيئة التلقائية للسمة عند تشغيل النموذج
     * تولّد UUID عند الإنشاء وتضبط وقت المزامنة وحساب انحراف الساعة إن وُجدت الحقول.
     */
    protected static function bootHasOfflineSync(): void
    {
        static::creating(function (Model $model): void {
            // توحيد حقلي local_uuid و uuid تلقائياً لمنع التكرار عند المزامنة
            $supportsLocalUuid = in_array('local_uuid', $model->getFillable(), true);
            $localUuid = $supportsLocalUuid ? $model->getAttribute('local_uuid') : null;

            if (empty($model->uuid) && !empty($localUuid)) {
                $model->uuid = (string) $localUuid;
            } elseif (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }

            if ($supportsLocalUuid && empty($model->getAttribute('local_uuid'))) {
                $model->setAttribute('local_uuid', (string) $model->uuid);
            }

            // حساب فرق ساعة الهاتف بالثواني تلقائياً فقط للنماذج التي تحتوي على عمود clock_drift_seconds ضمن fillable
            if (
                in_array('clock_drift_seconds', $model->getFillable(), true)
                && $model->getAttribute('client_created_at') !== null
                && $model->getAttribute('synced_at') !== null
                && $model->getAttribute('clock_drift_seconds') === null
            ) {
                $model->setAttribute(
                    'clock_drift_seconds',
                    static::calculateClockDriftSeconds(
                        $model->getAttribute('client_created_at'),
                        $model->getAttribute('synced_at')
                    )
                );
            }
        });
    }

    /**
     * حساب فرق التوقيت بالثواني بين ساعة جهاز الهاتف وساعة الخادم
     * القيمة الموجبة تعني أن ساعة الهاتف متأخرة عن الخادم، والسالبة تعني أنها متقدمة.
     *
     * @param CarbonInterface|string $clientCreatedAt وقت إنشاء العملية المسجّل في جهاز الهاتف
     * @param CarbonInterface|string|null $serverSyncedAt وقت وصول ومزامنة العملية في الخادم (افتراضياً الآن)
     * @return int الفرق بالثواني
     */
    public static function calculateClockDriftSeconds(
        CarbonInterface|string $clientCreatedAt,
        CarbonInterface|string|null $serverSyncedAt = null
    ): int {
        $clientTime = $clientCreatedAt instanceof CarbonInterface
            ? $clientCreatedAt
            : Carbon::parse($clientCreatedAt);

        $serverTime = $serverSyncedAt instanceof CarbonInterface
            ? $serverSyncedAt
            : ($serverSyncedAt !== null ? Carbon::parse($serverSyncedAt) : Carbon::now());

        // الفرق الصحيح بالثواني بين توقيت الخادم وتوقيت العميل
        return (int) ($serverTime->getTimestamp() - $clientTime->getTimestamp());
    }

    /**
     * نطاق محلي للبحث عن سجل معين باستخدام المعرّف الفريد (UUID)
     *
     * @param Builder $query كائن الاستعلام
     * @param string $uuid المعرّف الفريد للعملية
     * @return Builder
     */
    public function scopeWhereUuid(Builder $query, string $uuid): Builder
    {
        return $query->where($this->getTable() . '.uuid', $uuid);
    }

    /**
     * التحقق من وجود سجل بنفس الـ UUID لمنع إعادة تنفيذ نفس العملية عند إعادة إرسالها أوفلاين
     *
     * @param string $uuid المعرّف الفريد للعملية
     * @return bool true إذا كانت العملية مسجّلة مسبقاً
     */
    public static function existsByUuid(string $uuid): bool
    {
        return static::query()->where('uuid', $uuid)->exists();
    }

    /**
     * البحث عن سجل واحد بواسطة الـ UUID
     *
     * @param string $uuid المعرّف الفريد للعملية
     * @return static|null
     */
    public static function findByUuid(string $uuid): ?static
    {
        return static::query()->where('uuid', $uuid)->first();
    }
}
