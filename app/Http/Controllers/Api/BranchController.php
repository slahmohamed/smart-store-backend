<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\BranchRequest;
use App\Models\Product;
use App\Services\PlanQuotaService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * متحكم إدارة الفروع (BranchController - نظام تعدد الفروع Multi-Branch)
 * - GET /api/branches: يعرض كافة فروع المتجر للمالك/المدير/المحاسب، وفرع الكاشير فقط للكاشير.
 * - POST /api/branches و PUT /api/branches/{branch}: متاحة للمالك فقط (owner) وتُرجع 403 لغيره.
 */
class BranchController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة التحقق من حصص وحدود باقة المتجر
     */
    public function __construct(
        protected PlanQuotaService $planQuotaService
    ) {}

    /**
     * استعراض قائمة فروع المتجر مع ملخص عدد المستخدمين وقيمة/كمية المخزون
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $isCashierOnly = $user !== null && $user->isCashierOnly();

        $branches = Branch::query()
            ->select(['id', 'uuid', 'store_id', 'code', 'name_ar', 'name_en', 'phone', 'address_ar', 'address_en', 'is_main', 'is_active', 'created_at', 'updated_at'])
            ->when($isCashierOnly, fn ($q) => $q->where('id', (int) $user->branch_id))
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->get()
            ->map(fn (Branch $b): array => $this->formatBranch($b))
            ->values();

        return $this->successResponse($branches);
    }

    /**
     * إنشاء فرع جديد داخل المتجر
     * في معمارية Multi-Tenant SaaS: يُحصر إنشاء الفروع الجديدة بصاحب المنصة (Super Admin) عبر لوحة /admin،
     * ويُمنع مالك المتجر من الإنشاء المباشر (403) ويوجه لإرسال طلب فتح فرع عبر POST /api/branch-requests.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user?->is_super_admin) {
            return response()->json([
                'success' => false,
                'platform_managed_branches' => true,
                'message' => app()->getLocale() === 'en'
                    ? 'New branches can only be created by the platform administrator. Please submit a branch request.'
                    : 'إضافة الفروع الجديدة تتم حصراً عبر صاحب المنصة (إدارة التطبيق) — يرجى إرسال طلب فتح فرع جديد ليتم تفعيله لك.',
            ], 403);
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'address_ar' => ['nullable', 'string', 'max:255'],
            'address_en' => ['nullable', 'string', 'max:255'],
            'is_main' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $nameAr = trim((string) ($validated['name_ar'] ?? $validated['name'] ?? ''));
        if ($nameAr === '') {
            return $this->errorResponse(
                app()->getLocale() === 'en' ? 'Branch name is required.' : 'اسم الفرع مطلوب.',
                422
            );
        }

        $nameEn = trim((string) ($validated['name_en'] ?? $nameAr));
        $addressAr = isset($validated['address_ar']) ? trim((string) $validated['address_ar']) : (isset($validated['address']) ? trim((string) $validated['address']) : null);
        $addressEn = isset($validated['address_en']) ? trim((string) $validated['address_en']) : $addressAr;
        $storeId = (int) $request->user()->store_id;

        // التحقق التلقائي من حد الفروع المسموح به في باقة المتجر
        $this->planQuotaService->assertCanCreateBranch($storeId);

        $branch = DB::transaction(function () use ($validated, $nameAr, $nameEn, $addressAr, $addressEn, $storeId, $request): Branch {
            $nextNumber = Branch::query()->withTrashed()->count() + 1;
            $code = !empty($validated['code'])
                ? strtoupper(trim((string) $validated['code']))
                : sprintf('BR%02d', $nextNumber);

            $isMain = (bool) ($validated['is_main'] ?? false);
            if ($isMain) {
                Branch::query()->update(['is_main' => false]);
            }

            $branch = Branch::query()->create([
                'store_id' => $storeId,
                'code' => $code,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'phone' => isset($validated['phone']) ? trim((string) $validated['phone']) : null,
                'address_ar' => $addressAr,
                'address_en' => $addressEn,
                'is_main' => $isMain,
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            // تهيئة أرصدة صفرية لمنتجات المتجر المشتركة داخل branch_products للفرع الجديد باستخدام chunkById لحماية الرام
            Product::query()
                ->select(['id', 'min_stock_level'])
                ->chunkById(100, function ($products) use ($storeId, $branch): void {
                    $now = now();
                    $rows = [];
                    foreach ($products as $p) {
                        $rows[] = [
                            'store_id' => $storeId,
                            'branch_id' => $branch->id,
                            'product_id' => $p->id,
                            'stock_quantity' => 0,
                            'min_stock_alert' => (float) ($p->min_stock_level ?? 0),
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                    if (!empty($rows)) {
                        BranchProduct::withoutStoreScope()->upsert(
                            $rows,
                            ['branch_id', 'product_id'],
                            ['updated_at']
                        );
                    }
                });

            AuditLog::record(
                action: 'branch_created',
                auditable: $branch,
                newValues: ['name_ar' => $branch->name_ar, 'code' => $branch->code],
                storeId: $storeId,
                branchId: $branch->id,
                userId: $request->user()->id
            );

            return $branch;
        });

        return $this->createdResponse(
            $this->formatBranch($branch),
            app()->getLocale() === 'en' ? 'Branch created successfully.' : 'تم إنشاء الفرع بنجاح.'
        );
    }

    /**
     * تعديل بيانات فرع قائم (متاح للمالك owner فقط)
     *
     * @param Request $request
     * @param Branch $branch
     * @return JsonResponse
     */
    public function update(Request $request, Branch $branch): JsonResponse
    {
        if (!$request->user()?->hasRole('owner')) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'Only the store owner can update branches.'
                    : 'تعديل الفروع متاح لمالك المتجر فقط.',
                403
            );
        }

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'address_ar' => ['nullable', 'string', 'max:255'],
            'address_en' => ['nullable', 'string', 'max:255'],
            'is_main' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        // منع تعطيل الفرع الرئيسي لضمان استمرارية عمل المتجر
        if ($branch->is_main && array_key_exists('is_active', $validated) && !$validated['is_active']) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'The main branch cannot be deactivated.'
                    : 'لا يمكن تعطيل الفرع الرئيسي للمتجر.',
                422
            );
        }

        DB::transaction(function () use ($branch, $validated, $request): void {
            $updateData = [];
            if (array_key_exists('name_ar', $validated) || array_key_exists('name', $validated)) {
                $newAr = trim((string) ($validated['name_ar'] ?? $validated['name'] ?? ''));
                if ($newAr !== '') {
                    $updateData['name_ar'] = $newAr;
                }
            }
            if (array_key_exists('name_en', $validated)) {
                $updateData['name_en'] = trim((string) $validated['name_en']);
            } elseif (isset($updateData['name_ar']) && empty($branch->name_en)) {
                $updateData['name_en'] = $updateData['name_ar'];
            }
            if (array_key_exists('phone', $validated)) {
                $updateData['phone'] = $validated['phone'] !== null ? trim((string) $validated['phone']) : null;
            }
            if (array_key_exists('address_ar', $validated) || array_key_exists('address', $validated)) {
                $addr = $validated['address_ar'] ?? $validated['address'] ?? null;
                $updateData['address_ar'] = $addr !== null ? trim((string) $addr) : null;
            }
            if (array_key_exists('address_en', $validated)) {
                $updateData['address_en'] = $validated['address_en'] !== null ? trim((string) $validated['address_en']) : null;
            }
            if (array_key_exists('is_active', $validated)) {
                $updateData['is_active'] = (bool) $validated['is_active'];
            }
            if (!empty($validated['is_main'])) {
                Branch::query()->where('id', '!=', $branch->id)->update(['is_main' => false]);
                $updateData['is_main'] = true;
                $updateData['is_active'] = true;
            }

            if (!empty($updateData)) {
                $branch->update($updateData);
            }

            AuditLog::record(
                action: 'branch_updated',
                auditable: $branch,
                newValues: $updateData,
                storeId: (int) $branch->store_id,
                branchId: $branch->id,
                userId: $request->user()->id
            );
        });

        return $this->successResponse(
            $this->formatBranch($branch->fresh()),
            app()->getLocale() === 'en' ? 'Branch updated successfully.' : 'تم تحديث بيانات الفرع بنجاح.'
        );
    }

    /**
     * استعراض طلبات فتح الفروع الجديدة المرسلة لإدارة المنصة من هذا المتجر (للمالك فقط)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function requestsIndex(Request $request): JsonResponse
    {
        if (!$request->user()?->hasRole('owner')) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'Only the store owner can view branch requests.'
                    : 'استعراض طلبات الفروع متاح لمالك المتجر فقط.',
                403
            );
        }

        $items = BranchRequest::query()
            ->select([
                'id', 'store_id', 'requested_by', 'name_ar', 'name_en',
                'phone', 'address_ar', 'notes', 'status', 'admin_notes',
                'created_branch_id', 'reviewed_at', 'created_at',
            ])
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(fn (BranchRequest $r): array => [
                'id' => $r->id,
                'name_ar' => $r->name_ar,
                'name_en' => $r->name_en ?: $r->name_ar,
                'phone' => $r->phone,
                'address_ar' => $r->address_ar,
                'notes' => $r->notes,
                'status' => $r->status,
                'admin_notes' => $r->admin_notes,
                'created_branch_id' => $r->created_branch_id,
                'reviewed_at' => $r->reviewed_at?->toIso8601String(),
                'created_at' => $r->created_at?->toIso8601String(),
            ])
            ->values();

        return $this->successResponse($items);
    }

    /**
     * تقديم طلب فتح فرع جديد ليصل مباشرةً لصاحب المنصة (Super Admin) للموافقة والإنشاء من لوحة /admin
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function submitRequest(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user?->hasRole('owner')) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'Only the store owner can request a new branch.'
                    : 'تقديم طلب فتح فرع جديد متاح لمالك المتجر فقط.',
                403
            );
        }

        $validated = $request->validate([
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address_ar' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $nameAr = trim((string) $validated['name_ar']);

        // منع إرسال طلبين مكررين بنفس الاسم قيد المراجعة
        $duplicatePending = BranchRequest::query()
            ->where('status', BranchRequest::STATUS_PENDING)
            ->where('name_ar', $nameAr)
            ->exists();

        if ($duplicatePending) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'A pending request for this branch name already exists.'
                    : 'يوجد طلب قيد المراجعة مسبقاً بنفس اسم هذا الفرع.',
                422
            );
        }

        $branchRequest = BranchRequest::query()->create([
            'store_id' => (int) $user->store_id,
            'requested_by' => $user->id,
            'name_ar' => $nameAr,
            'name_en' => trim((string) ($validated['name_en'] ?? '')) ?: $nameAr,
            'phone' => isset($validated['phone']) ? trim((string) $validated['phone']) : null,
            'address_ar' => isset($validated['address_ar']) ? trim((string) $validated['address_ar']) : null,
            'notes' => isset($validated['notes']) ? trim((string) $validated['notes']) : null,
            'status' => BranchRequest::STATUS_PENDING,
        ]);

        AuditLog::record(
            action: 'branch_request_submitted',
            auditable: $branchRequest,
            newValues: ['name_ar' => $nameAr],
            storeId: (int) $user->store_id,
            branchId: $user->branch_id,
            userId: $user->id
        );

        return $this->createdResponse([
            'id' => $branchRequest->id,
            'name_ar' => $branchRequest->name_ar,
            'name_en' => $branchRequest->name_en,
            'phone' => $branchRequest->phone,
            'address_ar' => $branchRequest->address_ar,
            'notes' => $branchRequest->notes,
            'status' => $branchRequest->status,
            'created_at' => $branchRequest->created_at?->toIso8601String(),
        ], app()->getLocale() === 'en'
            ? 'Branch request submitted successfully. Platform admin will review and activate it.'
            : 'تم إرسال طلب فتح الفرع بنجاح — ستقوم إدارة المنصة بمراجعته وتفعيله لك.');
    }

    /**
     * تنسيق بيانات الفرع الموحّدة لتوافق واجهة Flutter و JSON
     *
     * @param Branch $branch
     * @return array<string, mixed>
     */
    private function formatBranch(Branch $branch): array
    {
        return [
            'id' => $branch->id,
            'uuid' => $branch->uuid,
            'store_id' => $branch->store_id,
            'code' => $branch->code,
            'name' => $branch->name_ar,
            'name_ar' => $branch->name_ar,
            'name_en' => $branch->name_en ?: $branch->name_ar,
            'phone' => $branch->phone,
            'address' => $branch->address_ar,
            'address_ar' => $branch->address_ar,
            'address_en' => $branch->address_en,
            'is_main' => (bool) $branch->is_main,
            'is_active' => (bool) $branch->is_active,
            'created_at' => $branch->created_at?->toIso8601String(),
        ];
    }
}
