<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppConfig;
use App\Models\AuditLog;
use App\Models\AuthorizedDevice;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\BranchRequest;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreSetting;
use App\Models\User;
use App\Services\DeviceAuthorizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * متحكم لوحة تحكم المطور العام (SuperAdminDashboardController - /admin)
 * يمنح المطور تحكماً كاملاً في نظام الـ Multi-Tenancy:
 * - إحصائيات المتاجر (الإجمالي، النشطة، الموقوفة، التي ينتهي اشتراكها خلال 7 أيام).
 * - إنشاء متجر جديد مع المالك والفرع الرئيسي والبيانات التأسيسية تلقائياً.
 * - تغيير الباقة، تمديد الاشتراك، والإيقاف/التفعيل الفوري (Kill Switch).
 * - تعديل حدود الباقات وضبط أقل إصدار مسموح للتطبيق (min_app_version).
 */
class SuperAdminDashboardController extends Controller
{
    /**
     * الصفحة الرئيسية للوحة المطور مع بطاقات الإحصائيات والمتاجر القريبة من الانتهاء
     *
     * @return View
     */
    public function index(): View
    {
        $totalStores = Store::query()->count();
        $activeStores = Store::query()
            ->where('is_active', true)
            ->where('status', Store::STATUS_ACTIVE)
            ->count();
        $suspendedStores = Store::query()
            ->where(fn ($q) => $q->where('is_active', false)->orWhere('status', Store::STATUS_SUSPENDED))
            ->count();
        $expiringSoonStores = Store::query()
            ->with('plan')
            ->where('status', Store::STATUS_ACTIVE)
            ->whereNotNull('subscription_ends_at')
            ->whereBetween('subscription_ends_at', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->orderBy('subscription_ends_at')
            ->get();

        $recentStores = Store::query()
            ->with('plan')
            ->withCount(['branches', 'users', 'products'])
            ->latest('id')
            ->limit(10)
            ->get();

        $pendingBranchRequestsCount = BranchRequest::withoutStoreScope()
            ->where('status', BranchRequest::STATUS_PENDING)
            ->count();

        $pendingDevicesCount = AuthorizedDevice::withoutStoreScope()
            ->where('status', AuthorizedDevice::STATUS_PENDING)
            ->count();

        $approvedDevicesCount = AuthorizedDevice::withoutStoreScope()
            ->where('status', AuthorizedDevice::STATUS_APPROVED)
            ->count();

        $planBreakdown = Plan::query()
            ->withCount('stores')
            ->orderBy('monthly_price')
            ->get();

        return view('admin.dashboard', [
            'totalStores' => $totalStores,
            'activeStores' => $activeStores,
            'suspendedStores' => $suspendedStores,
            'expiringSoonCount' => $expiringSoonStores->count(),
            'expiringSoonStores' => $expiringSoonStores,
            'pendingBranchRequestsCount' => $pendingBranchRequestsCount,
            'pendingDevicesCount' => $pendingDevicesCount,
            'approvedDevicesCount' => $approvedDevicesCount,
            'planBreakdown' => $planBreakdown,
            'recentStores' => $recentStores,
            'minAppVersion' => AppConfig::getValue('min_app_version', '1.0.0'),
            'latestAppVersion' => AppConfig::getValue('latest_app_version', '1.0.0'),
        ]);
    }

    /**
     * صفحة إدارة المتاجر والاشتراكات وزر الإيقاف الفوري (Kill Switch)
     *
     * @param Request $request
     * @return View
     */
    public function stores(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $stores = Store::query()
            ->with([
                'plan',
                'branches' => fn ($q) => $q->withoutStoreScope()->orderByDesc('is_main')->orderBy('id'),
            ])
            ->withCount(['branches', 'users', 'products'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name_ar', 'like', "%{$search}%")
                        ->orWhere('name_en', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->latest('id')
            ->paginate(20);

        $plans = Plan::query()->orderBy('monthly_price')->get();
        $pendingBranchRequests = BranchRequest::withoutStoreScope()
            ->with(['store.plan', 'requester'])
            ->where('status', BranchRequest::STATUS_PENDING)
            ->latest('id')
            ->limit(50)
            ->get();

        return view('admin.stores', [
            'stores' => $stores,
            'plans' => $plans,
            'pendingBranchRequests' => $pendingBranchRequests,
            'availableFeatures' => Plan::AVAILABLE_FEATURES,
            'search' => $search,
            'statusFilter' => $statusFilter,
        ]);
    }

    /**
     * إنشاء متجر جديد بالكامل (مع حساب المالك والفرع الرئيسي والإعدادات وطرق الدفع والعميل الافتراضي تلقائياً)
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function createStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_name_ar' => ['required', 'string', 'max:150'],
            'store_name_en' => ['nullable', 'string', 'max:150'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'unique:users,email'],
            'owner_phone' => ['nullable', 'string', 'max:30'],
            'owner_password' => ['required', 'string', 'min:6'],
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'subscription_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'grace_period_days' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        DB::transaction(function () use ($validated): void {
            $nameAr = trim($validated['store_name_ar']);
            $nameEn = trim((string) ($validated['store_name_en'] ?? '')) ?: $nameAr;
            $slug = Str::slug($nameEn ?: 'store') . '-' . strtolower(Str::random(5));

            $store = Store::query()->create([
                'plan_id' => (int) $validated['plan_id'],
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'slug' => $slug,
                'phone' => $validated['owner_phone'] ?? null,
                'email' => strtolower(trim($validated['owner_email'])),
                'currency_code' => 'SDG',
                'currency_symbol_ar' => 'ج.س',
                'currency_symbol_en' => 'SDG',
                'default_locale' => 'ar',
                'timezone' => 'Africa/Khartoum',
                'is_active' => true,
                'status' => Store::STATUS_ACTIVE,
                'subscription_ends_at' => now()->addDays((int) $validated['subscription_days'])->toDateString(),
                'grace_period_days' => (int) ($validated['grace_period_days'] ?? 3),
            ]);

            StoreSetting::withoutStoreScope()->create([
                'store_id' => $store->id,
                'country' => 'SD',
                'timezone' => 'Africa/Khartoum',
                'locale' => 'ar',
                'currency_code' => 'SDG',
                'currency_symbol_ar' => 'ج.س',
                'currency_symbol_en' => 'SDG',
                'secondary_currency' => 'USD',
                'exchange_rate' => 2500.0000,
                'inflation_rate' => 0.00,
                'max_discount_percent' => 10.00,
            ]);

            $mainBranch = Branch::withoutStoreScope()->create([
                'store_id' => $store->id,
                'code' => 'BR01',
                'name_ar' => 'الفرع الرئيسي',
                'name_en' => 'Main Branch',
                'phone' => $validated['owner_phone'] ?? null,
                'is_main' => true,
                'is_active' => true,
            ]);

            $owner = User::withoutStoreScope()->create([
                'store_id' => $store->id,
                'branch_id' => $mainBranch->id,
                'name' => trim($validated['owner_name']),
                'email' => strtolower(trim($validated['owner_email'])),
                'phone' => $validated['owner_phone'] ?? null,
                'password' => Hash::make($validated['owner_password']),
                'locale' => 'ar',
                'is_active' => true,
                'is_super_admin' => false,
            ]);
            $owner->assignRole('owner');

            // تهيئة طرق الدفع والعميل النقدي الافتراضي للمتجر الجديد
            $defaultMethods = [
                ['code' => 'cash', 'name_ar' => 'نقداً', 'name_en' => 'Cash', 'type' => PaymentMethod::TYPE_CASH, 'is_default' => true, 'sort_order' => 1],
                ['code' => 'bank_transfer', 'name_ar' => 'تحويل بنكي (بنكك)', 'name_en' => 'Bank Transfer', 'type' => PaymentMethod::TYPE_BANK_TRANSFER, 'is_default' => false, 'sort_order' => 2],
                ['code' => 'card', 'name_ar' => 'بطاقة', 'name_en' => 'Card', 'type' => PaymentMethod::TYPE_CARD, 'is_default' => false, 'sort_order' => 3],
                ['code' => 'credit', 'name_ar' => 'آجل', 'name_en' => 'Credit', 'type' => PaymentMethod::TYPE_CREDIT, 'is_default' => false, 'sort_order' => 4],
            ];
            foreach ($defaultMethods as $pm) {
                PaymentMethod::withoutStoreScope()->create(array_merge($pm, [
                    'store_id' => $store->id,
                    'is_active' => true,
                ]));
            }

            Customer::withoutStoreScope()->create([
                'store_id' => $store->id,
                'branch_id' => $mainBranch->id,
                'name_ar' => 'عميل نقدي افتراضي',
                'name_en' => 'Walk-in Customer',
                'is_default' => true,
                'is_active' => true,
            ]);
        });

        return redirect()->route('admin.stores')->with('success', 'تم إنشاء المتجر وحساب المالك والفرع الرئيسي بنجاح.');
    }

    /**
     * تغيير باقة المتجر وفترة السماح
     *
     * @param Request $request
     * @param Store $store
     * @return RedirectResponse
     */
    public function updateStorePlan(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'grace_period_days' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);

        $store->update([
            'plan_id' => (int) $validated['plan_id'],
            'grace_period_days' => (int) ($validated['grace_period_days'] ?? $store->grace_period_days ?? 3),
        ]);

        return back()->with('success', "تم تحديث باقة المتجر ({$store->name_ar}) بنجاح.");
    }

    /**
     * تمديد اشتراك المتجر وإعادة تفعيله تلقائياً
     *
     * @param Request $request
     * @param Store $store
     * @return RedirectResponse
     */
    public function extendSubscription(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        $baseDate = ($store->subscription_ends_at !== null && $store->subscription_ends_at->isFuture())
            ? $store->subscription_ends_at->copy()
            : now();

        $store->update([
            'subscription_ends_at' => $baseDate->addDays((int) $validated['days'])->toDateString(),
            'status' => Store::STATUS_ACTIVE,
            'is_active' => true,
            'suspension_reason' => null,
        ]);

        return back()->with('success', "تم تمديد اشتراك ({$store->name_ar}) بـ {$validated['days']} يوماً بنجاح.");
    }

    /**
     * زر الإيقاف / التفعيل الفوري للمتجر (Instant Kill Switch)
     *
     * @param Request $request
     * @param Store $store
     * @return RedirectResponse
     */
    public function toggleStoreStatus(Request $request, Store $store): RedirectResponse
    {
        $isCurrentlySuspended = !$store->is_active || $store->status === Store::STATUS_SUSPENDED;

        if ($isCurrentlySuspended) {
            $store->update([
                'status' => Store::STATUS_ACTIVE,
                'is_active' => true,
                'suspension_reason' => null,
            ]);
            return back()->with('success', "تم إعادة تفعيل المتجر ({$store->name_ar}) فوراً.");
        }

        $reason = trim((string) $request->input('suspension_reason', 'إيقاف إداري مؤقت من لوحة المطور'));
        $store->update([
            'status' => Store::STATUS_SUSPENDED,
            'is_active' => false,
            'suspension_reason' => $reason !== '' ? $reason : 'إيقاف إداري مؤقت',
        ]);

        return back()->with('success', "تم إيقاف المتجر ({$store->name_ar}) فوراً (سيستلم التطبيق رمز 402).");
    }

    /**
     * تحديث التخصيص الفردي لميزات متجر محدد (تشغيل إجباري / إيقاف إجباري / حسب الباقة)
     * يمنح المطور تحكماً كاملاً بفتح أو إغلاق أي ميزة لمتجر بعينه دون التأثير على باقي المتاجر.
     *
     * @param Request $request
     * @param Store $store
     * @return RedirectResponse
     */
    public function updateStoreFeatures(Request $request, Store $store): RedirectResponse
    {
        $overrides = [];
        foreach (array_keys(Plan::AVAILABLE_FEATURES) as $featureKey) {
            $mode = (string) $request->input("override_{$featureKey}", 'inherit');
            if ($mode === 'on') {
                $overrides[$featureKey] = true;
            } elseif ($mode === 'off') {
                $overrides[$featureKey] = false;
            }
            // عند اختيار 'inherit' لا نضيف المفتاح إلى feature_overrides فيرث تلقائياً من باقة المتجر
        }

        $store->update([
            'feature_overrides' => empty($overrides) ? null : $overrides,
        ]);

        return back()->with('success', "تم حفظ إعدادات الميزات المخصصة للمتجر ({$store->name_ar}) بنجاح.");
    }

    /**
     * إعادة تعيين كلمة مرور مالك المتجر مباشرةً من لوحة المطور العام (دعم فني فوري عند نسيان كلمة المرور)
     *
     * @param Request $request
     * @param Store $store
     * @return RedirectResponse
     */
    public function resetStoreOwnerPassword(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'new_password' => ['required', 'string', 'min:6', 'max:64'],
        ]);

        $owner = User::withoutStoreScope()
            ->where('store_id', $store->id)
            ->whereHas('roles', fn ($q) => $q->where('name', 'owner'))
            ->first()
            ?? User::withoutStoreScope()->where('store_id', $store->id)->orderBy('id')->first();

        if ($owner === null) {
            return back()->withErrors(['new_password' => 'لم يتم العثور على حساب مالك لهذا المتجر.']);
        }

        $owner->update([
            'password' => Hash::make((string) $validated['new_password']),
        ]);

        return back()->with('success', "تم إعادة تعيين كلمة مرور مالك متجر ({$store->name_ar}) ({$owner->email}) بنجاح.");
    }

    /**
     * إنشاء فرع جديد لمتجر محدد حصراً بواسطة صاحب المنصة (Super Admin)
     * يهيّئ سجلات branch_products لجميع منتجات المتجر ويُفعّل ميزة تعدد الفروع تلقائياً لهذا المتجر.
     *
     * @param Request $request
     * @param Store $store
     * @return RedirectResponse
     */
    public function createStoreBranch(Request $request, Store $store): RedirectResponse
    {
        $validated = $request->validate([
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address_ar' => ['nullable', 'string', 'max:255'],
        ]);

        $branch = $this->provisionBranchForStore(
            store: $store,
            nameAr: trim($validated['name_ar']),
            nameEn: trim((string) ($validated['name_en'] ?? '')) ?: trim($validated['name_ar']),
            phone: isset($validated['phone']) ? trim((string) $validated['phone']) : null,
            addressAr: isset($validated['address_ar']) ? trim((string) $validated['address_ar']) : null
        );

        return back()->with('success', "تم إنشاء الفرع الجديد ({$branch->name_ar} - {$branch->code}) للمتجر ({$store->name_ar}) وتفعيل تعدد الفروع بنجاح.");
    }

    /**
     * تفعيل أو تعطيل فرع قائم داخل متجر بواسطة صاحب المنصة (لا يُسمح بتعطيل الفرع الرئيسي)
     *
     * @param Store $store
     * @param int $branchId
     * @return RedirectResponse
     */
    public function toggleStoreBranch(Store $store, int $branchId): RedirectResponse
    {
        $branch = Branch::withoutStoreScope()
            ->where('store_id', $store->id)
            ->findOrFail($branchId);

        if ($branch->is_main) {
            return back()->withErrors(['branch' => 'لا يمكن تعطيل الفرع الرئيسي للمتجر.']);
        }

        $branch->update(['is_active' => !$branch->is_active]);
        $stateText = $branch->is_active ? 'تفعيل' : 'تعطيل';

        return back()->with('success', "تم {$stateText} الفرع ({$branch->name_ar}) في متجر ({$store->name_ar}).");
    }

    /**
     * الموافقة على طلب فتح فرع جديد وإنشاء الفرع وتهيئة مخزونه تلقائياً بضغطة زر
     *
     * @param Request $request
     * @param int $branchRequestId
     * @return RedirectResponse
     */
    public function approveBranchRequest(Request $request, int $branchRequestId): RedirectResponse
    {
        $branchRequest = BranchRequest::withoutStoreScope()->with('store')->findOrFail($branchRequestId);

        if ($branchRequest->status !== BranchRequest::STATUS_PENDING) {
            return back()->with('success', 'تمت معالجة هذا الطلب مسبقاً.');
        }

        $store = $branchRequest->store;
        $adminNotes = trim((string) $request->input('admin_notes', ''));

        $branch = $this->provisionBranchForStore(
            store: $store,
            nameAr: $branchRequest->name_ar,
            nameEn: $branchRequest->name_en ?: $branchRequest->name_ar,
            phone: $branchRequest->phone,
            addressAr: $branchRequest->address_ar
        );

        $branchRequest->update([
            'status' => BranchRequest::STATUS_APPROVED,
            'admin_notes' => $adminNotes !== '' ? $adminNotes : 'تمت الموافقة وفتح الفرع بنجاح.',
            'reviewed_by' => $request->user()?->id,
            'reviewed_at' => now(),
            'created_branch_id' => $branch->id,
        ]);

        return back()->with('success', "تمت الموافقة وإنشاء الفرع ({$branch->name_ar}) لمتجر ({$store->name_ar}) فوراً.");
    }

    /**
     * رفض طلب فتح فرع جديد مع إرسال السبب الواضح لمالك المتجر في التطبيق
     *
     * @param Request $request
     * @param int $branchRequestId
     * @return RedirectResponse
     */
    public function rejectBranchRequest(Request $request, int $branchRequestId): RedirectResponse
    {
        $branchRequest = BranchRequest::withoutStoreScope()->with('store')->findOrFail($branchRequestId);
        $reason = trim((string) $request->input('admin_notes', ''));

        $branchRequest->update([
            'status' => BranchRequest::STATUS_REJECTED,
            'admin_notes' => $reason !== '' ? $reason : 'يرجى التواصل مع إدارة المنصة لترقية الباقة وتفعيل فرع إضافي.',
            'reviewed_by' => $request->user()?->id,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', "تم رفض طلب الفرع ({$branchRequest->name_ar}) وإرسال الملاحظة لصاحب المتجر.");
    }

    /**
     * دالة داخلية موحّدة لإنشاء فرع داخل متجر وتهيئة سجلات branch_products لمنتجاته
     * وضمان تفعيل ميزة multi_branch تلقائياً للمتجر بمجرد امتلاكه أكثر من فرع.
     *
     * @param Store $store
     * @param string $nameAr
     * @param string $nameEn
     * @param string|null $phone
     * @param string|null $addressAr
     * @return Branch
     */
    private function provisionBranchForStore(
        Store $store,
        string $nameAr,
        string $nameEn,
        ?string $phone = null,
        ?string $addressAr = null
    ): Branch {
        return DB::transaction(function () use ($store, $nameAr, $nameEn, $phone, $addressAr): Branch {
            $nextNumber = Branch::withoutStoreScope()
                ->withTrashed()
                ->where('store_id', $store->id)
                ->count() + 1;

            $branch = Branch::withoutStoreScope()->create([
                'store_id' => $store->id,
                'code' => sprintf('BR%02d', $nextNumber),
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'phone' => $phone,
                'address_ar' => $addressAr,
                'address_en' => $addressAr,
                'is_main' => false,
                'is_active' => true,
            ]);

            // تهيئة سجلات branch_products بصفر مخزون لجميع منتجات المتجر بدفعات آمنة على الرام
            Product::withoutStoreScope()
                ->where('store_id', $store->id)
                ->select(['id', 'min_stock_alert'])
                ->chunkById(200, function ($products) use ($store, $branch): void {
                    $now = now();
                    $rows = [];
                    foreach ($products as $p) {
                        $rows[] = [
                            'store_id' => $store->id,
                            'branch_id' => $branch->id,
                            'product_id' => $p->id,
                            'stock_quantity' => 0,
                            'custom_sell_price' => null,
                            'min_stock_alert' => (float) ($p->min_stock_alert ?? 5),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                    if (!empty($rows)) {
                        BranchProduct::withoutStoreScope()->insertOrIgnore($rows);
                    }
                });

            // ضمان تفعيل ميزة تعدد الفروع لهذا المتجر تلقائياً ليتمكن المالك من التبديل والتحويل بين فروعه
            $overrides = is_array($store->feature_overrides) ? $store->feature_overrides : [];
            if (($overrides['multi_branch'] ?? null) !== true && !$store->hasFeature('multi_branch')) {
                $overrides['multi_branch'] = true;
                $store->update(['feature_overrides' => $overrides]);
            }

            return $branch;
        });
    }

    /**
     * صفحة إدارة الباقات وإعدادات التحديث الإجباري للتطبيق (min_app_version)
     *
     * @return View
     */
    public function plans(): View
    {
        $plans = Plan::query()->withCount('stores')->orderBy('monthly_price')->get();

        return view('admin.plans', [
            'plans' => $plans,
            'availableFeatures' => Plan::AVAILABLE_FEATURES,
            'minAppVersion' => AppConfig::getValue('min_app_version', '1.0.0'),
            'latestAppVersion' => AppConfig::getValue('latest_app_version', '1.0.0'),
            'updateUrl' => AppConfig::getValue('update_url', ''),
            'updateMessageAr' => AppConfig::getValue('update_message_ar', ''),
            'supportPhone' => AppConfig::getValue('support_phone', ''),
            'apkFileName' => AppConfig::getValue('apk_file_name', ''),
            'apkSizeMb' => AppConfig::getValue('apk_size_mb', ''),
            'apkUploadedAt' => AppConfig::getValue('apk_uploaded_at', ''),
        ]);
    }

    /**
     * إنشاء باقة اشتراك جديدة مخصصة من لوحة المطور العام
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function createPlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'max_branches' => ['required', 'integer', 'min:1'],
            'max_users' => ['required', 'integer', 'min:1'],
            'max_products' => ['required', 'integer', 'min:1'],
            'max_devices' => ['nullable', 'integer', 'min:1'],
            'monthly_price' => ['required', 'numeric', 'min:0'],
        ]);

        $features = [];
        foreach (array_keys(Plan::AVAILABLE_FEATURES) as $key) {
            $features[$key] = $request->boolean("feature_{$key}");
        }

        $slug = Str::slug($validated['name']) ?: ('plan-' . strtolower(Str::random(5)));
        if (Plan::query()->where('slug', $slug)->exists()) {
            $slug .= '-' . strtolower(Str::random(4));
        }

        Plan::query()->create([
            'name' => trim($validated['name']),
            'slug' => $slug,
            'max_branches' => (int) $validated['max_branches'],
            'max_users' => (int) $validated['max_users'],
            'max_products' => (int) $validated['max_products'],
            'max_devices' => (int) ($validated['max_devices'] ?? 2),
            'monthly_price' => (float) $validated['monthly_price'],
            'features' => $features,
            'is_active' => true,
        ]);

        return redirect()->route('admin.plans')->with('success', "تم إنشاء الباقة الجديدة ({$validated['name']}) بنجاح.");
    }

    /**
     * تعديل حدود وميزات وسعر باقة محددة
     *
     * @param Request $request
     * @param Plan $plan
     * @return RedirectResponse
     */
    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'max_branches' => ['required', 'integer', 'min:1'],
            'max_users' => ['required', 'integer', 'min:1'],
            'max_products' => ['required', 'integer', 'min:1'],
            'max_devices' => ['nullable', 'integer', 'min:1'],
            'monthly_price' => ['required', 'numeric', 'min:0'],
        ]);

        $features = [];
        foreach (array_keys(Plan::AVAILABLE_FEATURES) as $key) {
            $features[$key] = $request->boolean("feature_{$key}");
        }

        $plan->update([
            'name' => trim($validated['name']),
            'max_branches' => (int) $validated['max_branches'],
            'max_users' => (int) $validated['max_users'],
            'max_products' => (int) $validated['max_products'],
            'max_devices' => (int) ($validated['max_devices'] ?? $plan->max_devices ?? 2),
            'monthly_price' => (float) $validated['monthly_price'],
            'features' => $features,
        ]);

        return back()->with('success', "تم تحديث حدود وميزات الباقة ({$plan->name}) بنجاح.");
    }

    /**
     * تحديث أقل إصدار مسموح به للتطبيق (min_app_version) وإعدادات التحديث الإجباري
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function updateAppConfig(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'min_app_version' => ['required', 'string', 'regex:/^\d+\.\d+\.\d+$/'],
            'latest_app_version' => ['required', 'string', 'regex:/^\d+\.\d+\.\d+$/'],
            'update_url' => ['nullable', 'string', 'max:255'],
            'update_message_ar' => ['nullable', 'string', 'max:500'],
            'support_phone' => ['nullable', 'string', 'max:40'],
        ]);

        AppConfig::setValue('min_app_version', trim($validated['min_app_version']));
        AppConfig::setValue('latest_app_version', trim($validated['latest_app_version']));
        AppConfig::setValue('update_url', trim((string) ($validated['update_url'] ?? '')));
        AppConfig::setValue('update_message_ar', trim((string) ($validated['update_message_ar'] ?? '')));
        AppConfig::setValue('support_phone', trim((string) ($validated['support_phone'] ?? '')));

        return back()->with('success', "تم تحديث إعدادات إصدار التطبيق (الحد الأدنى: {$validated['min_app_version']}) بنجاح.");
    }

    /**
     * رفع ملف APK لإصدار جديد مباشرة من لوحة المطور ونشر إشعار التحديث (اختياري أو إجباري) لجميع المستخدمين
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function uploadApk(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'apk_file' => ['required', 'file', 'max:307200'], // حد أقصى 300 ميجابايت
            'release_version' => ['required', 'string', 'regex:/^\d+\.\d+\.\d+$/'],
            'update_message_ar' => ['nullable', 'string', 'max:500'],
        ]);

        $file = $request->file('apk_file');
        if ($file === null || strtolower((string) $file->getClientOriginalExtension()) !== 'apk') {
            return back()->withErrors(['apk_file' => 'يرجى رفع ملف تطبيق أندرويد بصيغة (.apk) فقط.']);
        }

        $version = trim($validated['release_version']);
        $safeFileName = "smart-store-v{$version}.apk";
        $storedPath = $file->storeAs('releases', $safeFileName, 'public');

        $sizeMb = round($file->getSize() / (1024 * 1024), 2);
        $downloadUrl = url('/api/app-download');

        AppConfig::setValue('apk_storage_path', $storedPath);
        AppConfig::setValue('apk_file_name', $safeFileName);
        AppConfig::setValue('apk_size_mb', (string) $sizeMb);
        AppConfig::setValue('apk_uploaded_at', now()->format('Y-m-d H:i'));
        AppConfig::setValue('latest_app_version', $version);
        AppConfig::setValue('update_url', $downloadUrl);

        if ($request->boolean('is_mandatory')) {
            AppConfig::setValue('min_app_version', $version);
        }

        if (!empty($validated['update_message_ar'])) {
            AppConfig::setValue('update_message_ar', trim((string) $validated['update_message_ar']));
        }

        $modeLabel = $request->boolean('is_mandatory') ? 'تحديث إجباري' : 'إشعار تحديث اختياري';

        return back()->with(
            'success',
            "تم رفع الإصدار الجديد (v{$version} - {$sizeMb} MB) ونشره كـ ({$modeLabel}) لجميع مستخدمي التطبيق بنجاح."
        );
    }

    /**
     * صفحة إدارة الأجهزة المربوطة وتفعيل التراخيص العتادية (GET /admin/devices)
     * تعرض قائمة الأجهزة الجديدة (pending) مع حصة كل متجر (max_devices)، وقائمة الأجهزة المفعّلة والموقوفة.
     *
     * @param DeviceAuthorizationService $deviceService
     * @return View
     */
    public function devices(DeviceAuthorizationService $deviceService): View
    {
        $pendingDevices = AuthorizedDevice::withoutStoreScope()
            ->with(['store.plan', 'user'])
            ->where('status', AuthorizedDevice::STATUS_PENDING)
            ->latest('created_at')
            ->get();

        $managedDevices = AuthorizedDevice::withoutStoreScope()
            ->with(['store.plan', 'user'])
            ->whereIn('status', [AuthorizedDevice::STATUS_APPROVED, AuthorizedDevice::STATUS_REVOKED])
            ->latest('last_seen_at')
            ->latest('id')
            ->paginate(30);

        // حساب حصة الأجهزة المفعّلة مقابل max_devices لكل متجر ظاهر في الصفحة
        $storeQuotas = [];
        foreach ($pendingDevices as $dev) {
            if ($dev->store && !isset($storeQuotas[$dev->store_id])) {
                $storeQuotas[$dev->store_id] = $deviceService->getStoreDeviceQuota($dev->store);
            }
        }

        $stats = [
            'pending' => $pendingDevices->count(),
            'approved' => AuthorizedDevice::withoutStoreScope()->where('status', AuthorizedDevice::STATUS_APPROVED)->count(),
            'revoked' => AuthorizedDevice::withoutStoreScope()->where('status', AuthorizedDevice::STATUS_REVOKED)->count(),
        ];

        return view('admin.devices', [
            'pendingDevices' => $pendingDevices,
            'managedDevices' => $managedDevices,
            'storeQuotas' => $storeQuotas,
            'stats' => $stats,
        ]);
    }

    /**
     * الموافقة وتفعيل جهاز جديد أو موقوف مع التحقق من الحد الأقصى للأجهزة في الباقة (max_devices)
     * وإتاحة التجاوز اليدوي الصريح من المطور (force_override = 1).
     *
     * @param Request $request
     * @param int $authorizedDeviceId
     * @param DeviceAuthorizationService $deviceService
     * @return RedirectResponse
     */
    public function approveDevice(
        Request $request,
        int $authorizedDeviceId,
        DeviceAuthorizationService $deviceService
    ): RedirectResponse {
        $device = AuthorizedDevice::withoutStoreScope()->with('store.plan')->findOrFail($authorizedDeviceId);

        if ($device->status !== AuthorizedDevice::STATUS_APPROVED && $device->store) {
            $quota = $deviceService->getStoreDeviceQuota($device->store);
            $forceOverride = $request->boolean('force_override');

            if ($quota['exceeded'] && !$forceOverride) {
                return back()->withErrors([
                    'device_quota' => "متجر ({$device->store->name_ar}) وصل للحد الأقصى للأجهزة المسموحة في باقته ({$quota['approved_count']} / {$quota['max_devices']}). يمكنك تحديد خيار «تجاوز الحد يدوياً» للموافقة الاستثنائية أو فك ارتباط جهاز قديم.",
                ]);
            }
        }

        $device->update([
            'status' => AuthorizedDevice::STATUS_APPROVED,
            'approved_at' => now(),
        ]);

        AuditLog::record(
            action: 'device_approved_by_super_admin',
            auditable: $device,
            metadata: [
                'device_uuid' => $device->device_uuid,
                'device_name' => $device->device_name,
                'force_override' => $request->boolean('force_override'),
            ],
            storeId: $device->store_id,
            userId: $request->user()?->id
        );

        return back()->with('success', "تم تفعيل الجهاز ({$device->device_name}) لمتجر ({$device->store?->name_ar}) بنجاح.");
    }

    /**
     * إيقاف مؤقت لجهاز مفعّل (Revoke) وإبطال كافة رموز Sanctum المرتبطة به فوراً
     *
     * @param Request $request
     * @param int $authorizedDeviceId
     * @return RedirectResponse
     */
    public function revokeDevice(Request $request, int $authorizedDeviceId): RedirectResponse
    {
        $device = AuthorizedDevice::withoutStoreScope()->with('store')->findOrFail($authorizedDeviceId);
        $device->update(['status' => AuthorizedDevice::STATUS_REVOKED]);

        // إبطال أي توكن Sanctum مربوط بهذا الجهاز فوراً
        DB::table('personal_access_tokens')
            ->where('name', 'like', "device:{$device->device_uuid}|%")
            ->delete();

        AuditLog::record(
            action: 'device_revoked_by_super_admin',
            auditable: $device,
            metadata: ['device_uuid' => $device->device_uuid, 'device_name' => $device->device_name],
            storeId: $device->store_id,
            userId: $request->user()?->id
        );

        return back()->with('success', "تم إيقاف الجهاز ({$device->device_name}) وإبطال جلسته فوراً.");
    }

    /**
     * فك الارتباط وحذف الجهاز نهائياً (Unbind / Delete) لتحرير مقعد في الباقة عند تلف أو تغيير هاتف العميل
     *
     * @param Request $request
     * @param int $authorizedDeviceId
     * @return RedirectResponse
     */
    public function destroyDevice(Request $request, int $authorizedDeviceId): RedirectResponse
    {
        $device = AuthorizedDevice::withoutStoreScope()->with('store')->findOrFail($authorizedDeviceId);
        $deviceName = $device->device_name;
        $deviceUuid = $device->device_uuid;
        $storeId = $device->store_id;

        DB::table('personal_access_tokens')
            ->where('name', 'like', "device:{$deviceUuid}|%")
            ->delete();

        $device->delete();

        AuditLog::record(
            action: 'device_unbound_by_super_admin',
            metadata: ['device_uuid' => $deviceUuid, 'device_name' => $deviceName],
            storeId: $storeId,
            userId: $request->user()?->id
        );

        return back()->with('success', "تم فك ارتباط وحذف الجهاز ({$deviceName}) وتحرير مقعده في الباقة بنجاح.");
    }
}
