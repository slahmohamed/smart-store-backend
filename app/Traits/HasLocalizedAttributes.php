<?php

namespace App\Traits;

/**
 * سمة دعم تعدد اللغات للحقول النصية (HasLocalizedAttributes Trait)
 * توفر استرجاع النصوص المترجمة (عربي / إنجليزي) تلقائياً بناءً على لغة التطبيق الحالية
 * التي يتم ضبطها من ترويسة Accept-Language (مع اللغة العربية كافتراضي).
 */
trait HasLocalizedAttributes
{
    /**
     * استرجاع قيمة حقل متعدد اللغات حسب اللغة النشطة في التطبيق
     * يبحث أولاً عن {field}_{locale} (مثل name_ar أو name_en)، وفي حال فراغه يعود للغة البديلة.
     *
     * @param string $baseAttribute الاسم الأساسي للحقل بدون لاحقة اللغة (مثل: name, description, address, title)
     * @param string|null $locale اللغة المطلوبة اختيارياً (افتراضياً لغة التطبيق الحالية)
     * @return string|null القيمة المترجمة أو null
     */
    public function getLocalizedValue(string $baseAttribute, ?string $locale = null): ?string
    {
        // تحديد اللغة المستهدفة مع اعتماد العربية كخيار افتراضي للنظام
        $activeLocale = $locale ?? app()->getLocale();
        $isArabic = str_starts_with(strtolower($activeLocale), 'ar');

        $primaryColumn = $baseAttribute . ($isArabic ? '_ar' : '_en');
        $fallbackColumn = $baseAttribute . ($isArabic ? '_en' : '_ar');

        // إرجاع القيمة باللغة المطلوبة إن وجدت، وإلا إرجاع اللغة البديلة لضمان عدم ظهور نص فارغ في الواجهة
        $primaryValue = $this->getAttribute($primaryColumn);
        if (!empty($primaryValue)) {
            return (string) $primaryValue;
        }

        $fallbackValue = $this->getAttribute($fallbackColumn);

        return !empty($fallbackValue) ? (string) $fallbackValue : null;
    }

    /**
     * خاصية محسوبة (Accessor) لإرجاع الاسم المترجم مباشرةً عبر $model->localized_name
     *
     * @return string|null
     */
    public function getLocalizedNameAttribute(): ?string
    {
        return $this->getLocalizedValue('name');
    }

    /**
     * خاصية محسوبة (Accessor) لإرجاع الوصف المترجم مباشرةً عبر $model->localized_description
     *
     * @return string|null
     */
    public function getLocalizedDescriptionAttribute(): ?string
    {
        return $this->getLocalizedValue('description');
    }

    /**
     * خاصية محسوبة (Accessor) لإرجاع العنوان المترجم مباشرةً عبر $model->localized_address
     *
     * @return string|null
     */
    public function getLocalizedAddressAttribute(): ?string
    {
        return $this->getLocalizedValue('address');
    }
}
