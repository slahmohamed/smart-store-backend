<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateStoreSettingsRequest;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\PaymentMethodResource;
use App\Http\Resources\StoreResource;
use App\Http\Resources\StoreSettingResource;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Store;
use App\Models\StoreSetting;
use App\Models\Supplier;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * متحكم الإعدادات واللغة والنسخ الاحتياطي وسجل التدقيق (SettingsController - شاشات 15 و 17 و 18)
 * يدير معلومات المتجر، إعدادات store_settings (timezone, country, locale, currency, dark_mode)،
 * طرق الدفع، إنشاء وعرض النسخ الاحتياطية الفعلية للمتجر، وعرض سجل التدقيق.
 */
class SettingsController extends Controller
{
    use ApiResponse;

    /**
     * جلب بيانات المتجر وإعداداته وفروعه وطرق الدفع المعتمدة (شاشة 15)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function show(Request $request): JsonResponse
    {
        $store = Store::query()
            ->with(['setting', 'branches'])
            ->findOrFail($request->user()->store_id);

        $paymentMethods = PaymentMethod::query()->orderBy('sort_order')->get();

        return $this->successResponse([
            'store' => new StoreResource($store),
            'settings' => $store->setting ? new StoreSettingResource($store->setting) : null,
            'payment_methods' => PaymentMethodResource::collection($paymentMethods),
        ]);
    }

    /**
     * تحديث المعلومات الأساسية للمتجر (الاسم، الهاتف، العنوان، الرقم الضريبي)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function updateStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_ar' => ['sometimes', 'string', 'max:150'],
            'name_en' => ['sometimes', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'address_ar' => ['nullable', 'string', 'max:255'],
            'address_en' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:60'],
            'commercial_register' => ['nullable', 'string', 'max:60'],
            'logo_path' => ['nullable', 'string', 'max:255'],
        ]);

        $store = Store::query()->findOrFail($request->user()->store_id);
        $store->update($validated);

        return $this->successResponse(new StoreResource($store->load(['setting', 'branches'])));
    }

    /**
     * رفع صورة شعار المتجر (Multipart Upload) وحفظ مسارها في جدول stores (شاشة 15)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function uploadLogo(Request $request): JsonResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'max:2048'],
        ]);

        $store = Store::query()->findOrFail($request->user()->store_id);
        $path = $request->file('logo')->store("logos/store_{$store->id}", 'public');
        $store->update(['logo_path' => $path]);

        AuditLog::record(
            action: 'store_logo_updated',
            auditable: $store,
            newValues: ['logo_path' => $path]
        );

        return $this->successResponse([
            'logo_path' => $path,
            'store' => new StoreResource($store->load(['setting', 'branches'])),
        ]);
    }

    /**
     * تحديث إعدادات المتجر في جدول store_settings (المنطقة الزمنية، البلد، اللغة، العملة، الضرائب، المظهر الداكن)
     *
     * @param UpdateStoreSettingsRequest $request
     * @return JsonResponse
     */
    public function updateSettings(UpdateStoreSettingsRequest $request): JsonResponse
    {
        $data = $request->validated();
        $storeId = (int) $request->user()->store_id;

        $setting = StoreSetting::query()->firstOrCreate(
            ['store_id' => $storeId],
            ['country' => 'السودان', 'timezone' => 'Africa/Khartoum']
        );

        $oldValues = $setting->only(array_keys($data));
        $setting->update($data);

        // مزامنة المنطقة الزمنية واللغة والعملة مع جدول stores الرئيسي لتوحيد البيانات
        $storeSync = array_filter([
            'timezone' => $data['timezone'] ?? null,
            'default_locale' => $data['locale'] ?? null,
            'currency_code' => $data['currency_code'] ?? null,
            'currency_symbol_ar' => $data['currency_symbol_ar'] ?? null,
            'currency_symbol_en' => $data['currency_symbol_en'] ?? null,
            'default_tax_rate' => $data['default_tax_rate'] ?? null,
        ], fn ($v) => $v !== null);

        if (!empty($storeSync)) {
            Store::query()->whereKey($storeId)->update($storeSync);
        }

        // تحديث لغة المستخدم الحالي أيضاً إذا اختار تغيير اللغة من شاشة 18
        if (isset($data['locale'])) {
            $request->user()->update(['locale' => $data['locale']]);
        }

        AuditLog::record(
            action: 'settings_updated',
            auditable: $setting,
            oldValues: $oldValues,
            newValues: $data
        );

        return $this->successResponse(new StoreSettingResource($setting->fresh()));
    }

    /**
     * قائمة طرق الدفع في المتجر
     *
     * @return JsonResponse
     */
    public function paymentMethods(): JsonResponse
    {
        return $this->successResponse(
            PaymentMethodResource::collection(PaymentMethod::query()->orderBy('sort_order')->get())
        );
    }

    /**
     * تفعيل أو تعطيل طريقة دفع معينة من شاشة الإعدادات
     *
     * @param Request $request
     * @param PaymentMethod $paymentMethod
     * @return JsonResponse
     */
    public function togglePaymentMethod(Request $request, PaymentMethod $paymentMethod): JsonResponse
    {
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $paymentMethod->update(['is_active' => $validated['is_active']]);

        return $this->successResponse(new PaymentMethodResource($paymentMethod));
    }

    /**
     * إنشاء نسخة احتياطية حقيقية لبيانات المتجر المعزولة بصيغة JSON داخل التخزين المحلي (شاشة النسخ الاحتياطي)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function createBackup(Request $request): JsonResponse
    {
        $storeId = (int) $request->user()->store_id;
        $timestamp = now()->format('Y-m-d_H-i-s');
        $relativePath = "backups/store_{$storeId}/backup_{$timestamp}.json";

        // تجميع لقطة كاملة لبيانات المتجر المعزولة فقط
        $snapshot = [
            'store_id' => $storeId,
            'created_at' => now()->toIso8601String(),
            'created_by' => $request->user()->name,
            'settings' => StoreSetting::query()->first(),
            'categories' => Category::query()->get(),
            'products' => Product::query()->with('units')->get(),
            'product_batches' => ProductBatch::query()->get(),
            'customers' => Customer::query()->get(),
            'suppliers' => Supplier::query()->get(),
            'payment_methods' => PaymentMethod::query()->get(),
        ];

        $encoded = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        Storage::disk('local')->put($relativePath, (string) $encoded);

        // تحديث وقت آخر نسخة احتياطية في store_settings
        StoreSetting::query()->where('store_id', $storeId)->update(['last_backup_at' => now()]);

        AuditLog::record(
            action: 'backup_created',
            newValues: ['file' => basename($relativePath), 'size_bytes' => strlen((string) $encoded)]
        );

        return $this->createdResponse([
            'file_name' => basename($relativePath),
            'size_kb' => round(strlen((string) $encoded) / 1024, 2),
            'created_at' => now()->toIso8601String(),
        ], app()->getLocale() === 'en' ? 'Backup created successfully.' : 'تم إنشاء النسخة الاحتياطية بنجاح.');
    }

    /**
     * استعراض النسخ الاحتياطية السابقة المخزّنة للمتجر (شاشة النسخ الاحتياطي)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function listBackups(Request $request): JsonResponse
    {
        $storeId = (int) $request->user()->store_id;
        $directory = "backups/store_{$storeId}";
        $files = Storage::disk('local')->exists($directory)
            ? Storage::disk('local')->files($directory)
            : [];

        $backups = collect($files)
            ->map(fn (string $path): array => [
                'file_name' => basename($path),
                'size_kb' => round(Storage::disk('local')->size($path) / 1024, 2),
                'created_at' => date('c', Storage::disk('local')->lastModified($path)),
            ])
            ->sortByDesc('created_at')
            ->values();

        $lastBackupAt = StoreSetting::query()->where('store_id', $storeId)->value('last_backup_at');

        return $this->successResponse([
            'last_backup_at' => $lastBackupAt,
            'backups' => $backups,
        ]);
    }

    /**
     * تنزيل ملف نسخة احتياطية محددة للمتجر بصيغة JSON لحفظها على الهاتف أو الفلاش الخارجي (OTG / PC)
     * محمي بعزل المتجر والتحقق الصارم من اسم الملف لمنع أي اختراق للمسارات (Path Traversal).
     *
     * @param Request $request
     * @param string $fileName اسم ملف النسخة الاحتياطية
     * @return \Symfony\Component\HttpFoundation\StreamedResponse|JsonResponse
     */
    public function downloadBackup(Request $request, string $fileName): mixed
    {
        $storeId = (int) $request->user()->store_id;
        $safeName = basename($fileName);

        // السماح فقط بملفات النسخ الاحتياطي القياسية الخاصة بالنظام
        if (!preg_match('/^backup_[A-Za-z0-9_-]+\.json$/', $safeName)) {
            return $this->errorResponse(
                app()->getLocale() === 'en' ? 'Invalid backup file name.' : 'اسم ملف النسخة الاحتياطية غير صالح.',
                422
            );
        }

        $relativePath = "backups/store_{$storeId}/{$safeName}";
        if (!Storage::disk('local')->exists($relativePath)) {
            return $this->errorResponse(
                app()->getLocale() === 'en' ? 'Backup file not found.' : 'ملف النسخة الاحتياطية غير موجود.',
                404
            );
        }

        AuditLog::record(
            action: 'backup_downloaded',
            newValues: ['file' => $safeName]
        );

        return Storage::disk('local')->download(
            $relativePath,
            $safeName,
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    /**
     * استعراض سجل التدقيق الشامل للمتجر (Audit Logs)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function auditLogs(Request $request): JsonResponse
    {
        $paginator = AuditLog::query()
            ->with('user:id,name')
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->query('action')))
            ->latest('id')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 30))));

        return $this->paginatedResponse(AuditLogResource::collection($paginator), $paginator);
    }
}
