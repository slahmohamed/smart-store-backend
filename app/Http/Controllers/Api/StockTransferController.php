<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم التحويلات المخزنية بين الفروع (StockTransferController)
 * متاح للمالك (owner) والمدير (manager) فقط — تُرفض محاولات الكاشير برمز 403 Forbidden.
 * يوفّر:
 * - GET  /api/stock-transfers (مقسّم صفحات 20)
 * - POST /api/stock-transfers (إنشاء وإرسال تحويل مع خصم فوري من الفرع المُرسل)
 * - POST /api/stock-transfers/{stockTransfer}/receive (تأكيد الاستلام وإضافة المخزون للفرع المستلم)
 * - POST /api/stock-transfers/{stockTransfer}/cancel (إلغاء تحويل معلّق وإعادة المخزون للفرع المُرسل)
 */
class StockTransferController extends Controller
{
    use ApiResponse;

    /**
     * حقن خدمة التحويل المخزني
     */
    public function __construct(
        protected StockTransferService $transferService
    ) {}

    /**
     * التحقق من صلاحية المالك أو المدير فقط (منع الكاشير برمز 403)
     */
    private function ensureOwnerOrManager(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if ($user === null || (!$user->hasRole('owner') && !$user->hasRole('manager'))) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'Stock transfers are restricted to store owners and managers only.'
                    : 'التحويل المخزني بين الفروع متاح للمالك والمدير فقط.',
                403
            );
        }

        return null;
    }

    /**
     * عرض سجل التحويلات المخزنية بين الفروع مع تقسيم الصفحات (paginate 20)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->ensureOwnerOrManager($request)) {
            return $denied;
        }

        $perPage = min(50, max(5, (int) $request->query('per_page', 20)));
        $paginator = StockTransfer::query()
            ->with([
                'fromBranch:id,code,name_ar,name_en',
                'toBranch:id,code,name_ar,name_en',
                'creator:id,name',
                'receiver:id,name',
                'items.product:id,name_ar,name_en,sku,barcode,base_unit_ar,base_unit_en',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('branch_id'), function ($q) use ($request): void {
                $bid = (int) $request->query('branch_id');
                $q->where(fn ($sub) => $sub->where('from_branch_id', $bid)->orWhere('to_branch_id', $bid));
            })
            ->latest('id')
            ->paginate($perPage);

        $formatted = $paginator->getCollection()->map(fn (StockTransfer $t): array => $this->formatTransfer($t))->values();

        return $this->successResponse([
            'items' => $formatted,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * إنشاء أمر تحويل مخزني جديد وإرساله (يخصم الكميات فوراً من الفرع المُرسل)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->ensureOwnerOrManager($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'from_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'to_branch_id' => ['required', 'integer', 'exists:branches,id', 'different:from_branch_id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $transfer = $this->transferService->createTransfer($validated, $request->user());

        return $this->createdResponse(
            $this->formatTransfer($transfer),
            app()->getLocale() === 'en'
                ? 'Stock transfer sent and deducted from source branch.'
                : 'تم إرسال التحويل المخزني وخصم الكمية من الفرع المُرسل بنجاح.'
        );
    }

    /**
     * تأكيد استلام التحويل وإضافة الكميات إلى الفرع المستلم
     *
     * @param Request $request
     * @param StockTransfer $stockTransfer
     * @return JsonResponse
     */
    public function receive(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        if ($denied = $this->ensureOwnerOrManager($request)) {
            return $denied;
        }

        $received = $this->transferService->receiveTransfer($stockTransfer, $request->user());

        return $this->successResponse(
            $this->formatTransfer($received),
            app()->getLocale() === 'en'
                ? 'Stock transfer received and added to destination branch.'
                : 'تم استلام البضاعة وإضافتها إلى مخزون الفرع المستلم بنجاح.'
        );
    }

    /**
     * إلغاء تحويل معلّق وإرجاع الكميات إلى الفرع المُرسل
     *
     * @param Request $request
     * @param StockTransfer $stockTransfer
     * @return JsonResponse
     */
    public function cancel(Request $request, StockTransfer $stockTransfer): JsonResponse
    {
        if ($denied = $this->ensureOwnerOrManager($request)) {
            return $denied;
        }

        $cancelled = $this->transferService->cancelTransfer($stockTransfer, $request->user());

        return $this->successResponse(
            $this->formatTransfer($cancelled),
            app()->getLocale() === 'en'
                ? 'Stock transfer cancelled and stock restored.'
                : 'تم إلغاء التحويل وإرجاع الكميات للفرع المُرسل.'
        );
    }

    /**
     * تنسيق JSON موحّد لأمر التحويل المخزني وبنوده
     *
     * @param StockTransfer $t
     * @return array<string, mixed>
     */
    private function formatTransfer(StockTransfer $t): array
    {
        return [
            'id' => $t->id,
            'from_branch_id' => $t->from_branch_id,
            'from_branch_name_ar' => $t->fromBranch?->name_ar ?? '-',
            'from_branch_name_en' => $t->fromBranch?->name_en ?? ($t->fromBranch?->name_ar ?? '-'),
            'to_branch_id' => $t->to_branch_id,
            'to_branch_name_ar' => $t->toBranch?->name_ar ?? '-',
            'to_branch_name_en' => $t->toBranch?->name_en ?? ($t->toBranch?->name_ar ?? '-'),
            'created_by' => $t->created_by,
            'created_by_name' => $t->creator?->name ?? '-',
            'received_by' => $t->received_by,
            'received_by_name' => $t->receiver?->name,
            'status' => $t->status,
            'notes' => $t->notes,
            'received_at' => $t->received_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
            'items' => $t->items->map(fn ($item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name_ar' => $item->product?->name_ar ?? '-',
                'product_name_en' => $item->product?->name_en ?? ($item->product?->name_ar ?? '-'),
                'unit_ar' => $item->product?->base_unit_ar ?? 'حبة',
                'quantity' => (float) $item->quantity,
                'unit_cost' => (float) $item->unit_cost,
            ])->values()->all(),
        ];
    }
}
