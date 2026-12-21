<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * نموذج إعدادات التطبيق العامة للمنصة (AppConfig)
 * يُخزّن إعدادات المطور العامة مثل أقل إصدار مسموح للتطبيق (min_app_version) ورسالة التحديث ورقم الدعم.
 */
class AppConfig extends Model
{
    /**
     * الحقول القابلة للتعبئة الجماعية
     *
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * قراءة قيمة إعداد عام بالمفتاح مع قيمة افتراضية آمنة
     *
     * @param string $key مفتاح الإعداد
     * @param string|null $default القيمة الافتراضية
     * @return string|null
     */
    public static function getValue(string $key, ?string $default = null): ?string
    {
        $row = static::query()->where('key', $key)->first();

        return $row?->value ?? $default;
    }

    /**
     * حفظ أو تحديث قيمة إعداد عام بالمفتاح
     *
     * @param string $key مفتاح الإعداد
     * @param string|null $value القيمة الجديدة
     * @return self
     */
    public static function setValue(string $key, ?string $value): self
    {
        return static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }
}
