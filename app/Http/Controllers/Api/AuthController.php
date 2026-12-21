<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\AppConfig;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Device;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Store;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\DeviceAuthorizationService;
use App\Support\StoreContext;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * متحكم المصادقة وإدارة الجلسة (AuthController - شاشة 1 تسجيل الدخول)
 * يدير تسجيل الدخول عبر Sanctum (بالبريد الإلكتروني أو الهاتف)، إنشاء متجر وحساب جديد متكامل،
 * جلب بيانات المستخدم النشط مع المتجر والإعدادات، تفعيل الدخول بالبصمة، وتسجيل الخروج.
 */
class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly DeviceAuthorizationService $deviceAuthService
    ) {
    }

    /**
     * تسجيل الدخول وإصدار رمز Sanctum Bearer Token مع التحقق الصارم من تفعيل الجهاز (Hardware Licensing)
     *
     * @param LoginRequest $request بيانات الدخول المتحقق منها
     * @return JsonResponse
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $identifier = trim((string) ($request->input('login') ?? $request->input('email')));

        // البحث بالبريد الإلكتروني أو رقم الهاتف مع تعطيل عزل المتجر قبل تسجيل الدخول
        $user = User::withoutStoreScope()
            ->where('email', $identifier)
            ->orWhere('phone', $identifier)
            ->first();

        if ($user === null || !Hash::check((string) $request->input('password'), $user->password)) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'Invalid credentials. Please check your email/phone and password.'
                    : 'بيانات الدخول غير صحيحة، يرجى التحقق من البريد/الهاتف وكلمة المرور.',
                401
            );
        }

        if (!$user->is_active) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'Your account is currently inactive.'
                    : 'حسابك غير نشط حالياً، يرجى التواصل مع الإدارة.',
                403
            );
        }

        // التحقق الصارم من بصمة الجهاز (device_uuid) قبل إصدار الـ Token
        // إذا كان الجهاز جديداً يُسجَّل بحالة pending ويرجع 403 device_pending، وإذا كان موقوفاً يرجع 403 device_revoked
        $deviceCheck = $this->deviceAuthService->verifyForUser($user, $request, createIfMissing: true);
        if (!$deviceCheck['allowed'] && $deviceCheck['response'] !== null) {
            return $deviceCheck['response'];
        }

        $devicePayload = $this->deviceAuthService->extractDevicePayload($request);
        $deviceName = $devicePayload['device_name'] !== 'جهاز غير معرّف'
            ? $devicePayload['device_name']
            : (string) ($request->input('device_name') ?: 'smart-store-app');
        $deviceUuid = $deviceCheck['device_uuid'];

        // تحديث آخر وقت دخول وإصدار رمز مصادقة Sanctum مربوط ببصمة الجهاز الفريدة (device_uuid)
        $user->update(['last_login_at' => now()]);
        $tokenName = $deviceUuid !== '' ? "device:{$deviceUuid}|{$deviceName}" : $deviceName;
        $token = $user->createToken($tokenName)->plainTextToken;

        // تسجيل أو تحديث جهاز نقطة البيع إن تم تزويد رمز الجهاز
        if ($request->filled('device_code') && $user->store_id && $user->branch_id) {
            StoreContext::runForStore($user->store_id, function () use ($request, $user, $deviceName, $devicePayload): void {
                Device::query()->firstOrCreate(
                    [
                        'store_id' => $user->store_id,
                        'branch_id' => $user->branch_id,
                        'device_code' => $request->input('device_code'),
                    ],
                    [
                        'name' => $deviceName,
                        'platform' => $devicePayload['platform'],
                        'is_active' => true,
                    ]
                );
            });
        }

        AuditLog::record(
            action: 'login',
            auditable: $user,
            metadata: ['device_name' => $deviceName, 'device_uuid' => $deviceUuid],
            storeId: $user->store_id,
            branchId: $user->branch_id,
            userId: $user->id
        );

        $user->load(['store.setting', 'store.branches', 'branch', 'roles']);

        return $this->successResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'device_status' => 'approved',
            'device_uuid' => $deviceUuid !== '' ? $deviceUuid : null,
            'user' => new UserResource($user),
            // إرجاع الأدوار والصلاحيات أيضاً في المستوى الأعلى لسهولة القراءة والاعتماد في Flutter
            'roles' => $user->roles->pluck('name')->values(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
        ], app()->getLocale() === 'en' ? 'Logged in successfully.' : 'تم تسجيل الدخول بنجاح.');
    }

    /**
     * إنشاء حساب مالك ومتجر جديد متكامل (المتجر + الإعدادات + الفرع الرئيسي + طرق الدفع + العميل الافتراضي)
     *
     * @param RegisterRequest $request بيانات التسجيل
     * @return JsonResponse
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $result = DB::transaction(function () use ($request): array {
            $storeNameAr = (string) $request->input('store_name_ar');
            $storeNameEn = (string) ($request->input('store_name_en') ?: $storeNameAr);
            $timezone = (string) ($request->input('timezone') ?: 'Africa/Khartoum');
            $country = (string) ($request->input('country') ?: 'السودان');
            $currencyCode = (string) ($request->input('currency_code') ?: 'SDG');

            // ربط المتجر الجديد تلقائياً بأول باقة أساسية متاحة مع فترة تجريبية 14 يوماً
            $defaultPlan = Plan::query()->orderBy('monthly_price')->orderBy('id')->first();
            $slugBase = Str::slug($storeNameEn ?: 'store');
            if ($slugBase === '') {
                $slugBase = 'store';
            }

            $store = Store::query()->create([
                'plan_id' => $defaultPlan?->id,
                'status' => Store::STATUS_ACTIVE,
                'subscription_ends_at' => now()->addDays(14)->toDateString(),
                'grace_period_days' => 3,
                'name_ar' => $storeNameAr,
                'name_en' => $storeNameEn,
                'slug' => $slugBase . '-' . Str::lower(Str::random(6)),
                'phone' => $request->input('phone'),
                'email' => $request->input('email'),
                'currency_code' => $currencyCode,
                'currency_symbol_ar' => $currencyCode === 'SDG' ? 'ج.س' : $currencyCode,
                'currency_symbol_en' => $currencyCode,
                'default_locale' => 'ar',
                'timezone' => $timezone,
                'is_active' => true,
            ]);

            $user = null;
            StoreContext::runForStore($store->id, function () use ($store, $request, $country, $timezone, $currencyCode, &$user): void {
                // تهيئة إعدادات المتجر الافتراضية
                StoreSetting::query()->create([
                    'store_id' => $store->id,
                    'country' => $country,
                    'timezone' => $timezone,
                    'locale' => 'ar',
                    'currency_code' => $currencyCode,
                    'currency_symbol_ar' => $currencyCode === 'SDG' ? 'ج.س' : $currencyCode,
                    'currency_symbol_en' => $currencyCode,
                ]);

                // إنشاء الفرع الرئيسي وجهاز افتراضي
                $branch = Branch::query()->create([
                    'store_id' => $store->id,
                    'code' => 'BR01',
                    'name_ar' => 'الفرع الرئيسي',
                    'name_en' => 'Main Branch',
                    'is_main' => true,
                    'is_active' => true,
                ]);

                Device::query()->create([
                    'store_id' => $store->id,
                    'branch_id' => $branch->id,
                    'device_code' => 'POS01',
                    'name' => $request->input('device_name', 'الجهاز الرئيسي'),
                    'platform' => 'android',
                    'is_active' => true,
                ]);

                // إنشاء طرق الدفع القياسية
                foreach ([
                    ['code' => 'cash', 'name_ar' => 'نقداً', 'name_en' => 'Cash', 'type' => PaymentMethod::TYPE_CASH, 'is_default' => true, 'sort_order' => 1],
                    ['code' => 'bank_transfer', 'name_ar' => 'تحويل بنكي', 'name_en' => 'Bank Transfer', 'type' => PaymentMethod::TYPE_BANK_TRANSFER, 'is_default' => false, 'sort_order' => 2],
                    ['code' => 'credit', 'name_ar' => 'آجل', 'name_en' => 'Credit', 'type' => PaymentMethod::TYPE_CREDIT, 'is_default' => false, 'sort_order' => 3],
                    ['code' => 'card', 'name_ar' => 'بطاقة', 'name_en' => 'Card', 'type' => PaymentMethod::TYPE_CARD, 'is_default' => false, 'sort_order' => 4],
                ] as $pm) {
                    PaymentMethod::query()->create($pm + ['store_id' => $store->id, 'is_active' => true]);
                }

                // إنشاء العميل النقدي الافتراضي
                Customer::query()->create([
                    'store_id' => $store->id,
                    'branch_id' => $branch->id,
                    'name_ar' => 'عميل نقدي افتراضي',
                    'name_en' => 'Walk-in Cash Customer',
                    'is_default' => true,
                    'is_active' => true,
                ]);

                // إنشاء حساب مالك المتجر ومنحه دور owner
                $user = User::query()->create([
                    'store_id' => $store->id,
                    'branch_id' => $branch->id,
                    'name' => $request->input('name'),
                    'email' => $request->input('email'),
                    'phone' => $request->input('phone'),
                    'password' => Hash::make((string) $request->input('password')),
                    'locale' => 'ar',
                    'is_active' => true,
                    'last_login_at' => now(),
                ]);

                $user->assignRole('owner');
            });

            $devicePayload = $this->deviceAuthService->extractDevicePayload($request);
            $user->load(['store.plan', 'store.setting', 'store.branches', 'branch', 'roles']);

            return ['user' => $user, 'device_payload' => $devicePayload];
        });

        // في حال إرسال بصمة الجهاز عند إنشاء المتجر، يُسجَّل الجهاز كـ pending بانتظار موافقة المطور
        $deviceCheck = $this->deviceAuthService->verifyForUser($result['user'], $request, createIfMissing: true);
        if (!$deviceCheck['allowed'] && $deviceCheck['response'] !== null) {
            return $deviceCheck['response'];
        }

        $deviceUuid = $deviceCheck['device_uuid'];
        $deviceName = (string) ($request->input('device_name') ?: $result['device_payload']['device_name']);
        $tokenName = $deviceUuid !== '' ? "device:{$deviceUuid}|{$deviceName}" : $deviceName;
        $token = $result['user']->createToken($tokenName)->plainTextToken;

        return $this->createdResponse([
            'token' => $token,
            'token_type' => 'Bearer',
            'device_status' => 'approved',
            'user' => new UserResource($result['user']),
            'roles' => $result['user']->roles->pluck('name')->values(),
            'permissions' => $result['user']->getAllPermissions()->pluck('name')->values(),
        ], app()->getLocale() === 'en' ? 'Store account created successfully.' : 'تم إنشاء حساب المتجر بنجاح.');
    }

    /**
     * استرجاع بيانات المستخدم المصادق عليه حالياً مع صلاحياته وإعدادات متجره
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['store.setting', 'store.branches', 'branch', 'roles']);

        return $this->successResponse(new UserResource($user));
    }

    /**
     * تفعيل أو تعطيل خيار تسجيل الدخول بالبصمة لحساب المستخدم الحالي
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function toggleBiometric(Request $request): JsonResponse
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        $user = $request->user();
        $user->update(['biometric_enabled' => $validated['enabled']]);

        return $this->successResponse([
            'biometric_enabled' => (bool) $user->biometric_enabled,
        ]);
    }

    /**
     * تسجيل الخروج وإبطال رمز Sanctum الحالي فقط
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        AuditLog::record(
            action: 'logout',
            auditable: $user,
            storeId: $user->store_id,
            branchId: $user->branch_id,
            userId: $user->id
        );

        $user->currentAccessToken()?->delete();

        return $this->successResponse(
            null,
            app()->getLocale() === 'en' ? 'Logged out successfully.' : 'تم تسجيل الخروج بنجاح.'
        );
    }

    /**
     * تسجيل طلب استعادة كلمة المرور (POST /api/auth/forgot-password)
     * يوثّق الطلب في سجل التدقيق (AuditLog) للمطور العام ومالك المتجر ويرجع رقم الدعم الفني المعتمد.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string', 'max:150'],
        ]);

        $identifier = trim((string) $validated['login']);
        $user = User::withoutStoreScope()
            ->where('email', $identifier)
            ->orWhere('phone', $identifier)
            ->first();

        if ($user !== null) {
            AuditLog::record(
                action: 'password_reset_requested',
                auditable: $user,
                metadata: ['login' => $identifier, 'ip' => $request->ip()],
                storeId: $user->store_id,
                branchId: $user->branch_id,
                userId: $user->id
            );
        }

        $supportPhone = AppConfig::getValue('support_phone', '+249129414463');

        return $this->successResponse([
            'support_phone' => $supportPhone,
            'recorded' => $user !== null,
        ], app()->getLocale() === 'en'
            ? "Your password reset request has been logged. Contact your store owner or platform support ({$supportPhone})."
            : "تم توثيق طلب إعادة تعيين كلمة المرور بنجاح. إذا كنت موظفاً راجع مالك المتجر، أو تواصل مع دعم المنصة ({$supportPhone}) لإعادة التعيين الفوري.");
    }
}
