<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Party\StoreSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\DebtPayment;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\FinanceService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم إدارة الموردين وكشف حساب المورد (SupplierController)
 * يدير شركات وموردي البضائع، وعرض كشف الحساب التفصيلي (فواتير المشتريات والأصناف والمدفوعات)،
 * وتسجيل دفعات السداد للموردين بخصم فوري من الرصيد المتبقي.
 */
class SupplierController extends Controller
{
    use ApiResponse;

    /**
     * حقن الخدمة المالية لتسجيل دفعات السداد للموردين داخل معاملات آمنة
     */
    public function __construct(
        protected FinanceService $financeService
    ) {}

    /**
     * عرض قائمة موردي المتجر مع البحث والفلترة وتحديد الأعمدة والترقيم (50) لحماية الرام
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $paginator = Supplier::query()
            ->select([
                'id', 'uuid', 'store_id', 'name_ar', 'name_en', 'phone',
                'email', 'address_ar', 'address_en', 'tax_number',
                'current_balance', 'is_active', 'notes', 'created_at', 'updated_at',
            ])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name_ar', 'like', "%{$search}%")
                        ->orWhere('name_en', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($request->boolean('with_balance_only'), fn ($q) => $q->where('current_balance', '>', 0))
            ->latest('id')
            ->paginate(min(50, max(10, (int) $request->query('per_page', 50))));

        return $this->paginatedResponse(SupplierResource::collection($paginator), $paginator);
    }

    /**
     * إضافة مورد جديد
     *
     * @param StoreSupplierRequest $request
     * @return JsonResponse
     */
    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['name_en'] = $data['name_en'] ?? $data['name_ar'];
        $supplier = Supplier::query()->create($data);

        return $this->createdResponse(new SupplierResource($supplier));
    }

    /**
     * عرض تفاصيل مورد محدد
     *
     * @param Supplier $supplier
     * @return JsonResponse
     */
    public function show(Supplier $supplier): JsonResponse
    {
        return $this->successResponse(new SupplierResource($supplier));
    }

    /**
     * كشف حساب المورد التفصيلي (GET /api/suppliers/{supplier}/statement)
     * يرجع بيانات المورد + ملخص حسابه (إجمالي المشتريات، إجمالي المدفوع، المتبقي له)
     * + قائمة فواتير الشراء منه مرتبة بالتاريخ مع تفاصيل الأصناف والكميات والأسعار
     * + سجل دفعات السداد المسجلة له.
     *
     * @param Request $request
     * @param Supplier $supplier
     * @return JsonResponse
     */
    public function statement(Request $request, Supplier $supplier): JsonResponse
    {
        $purchases = Purchase::query()
            ->with(['items.product:id,name_ar,name_en,sku,barcode', 'user:id,name'])
            ->where('supplier_id', $supplier->id)
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $payments = DebtPayment::query()
            ->with('user:id,name')
            ->where('payable_type', Supplier::class)
            ->where('payable_id', $supplier->id)
            ->where('direction', DebtPayment::DIRECTION_OUT_TO_SUPPLIER)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        // حساب ملخص كشف حساب المورد بدقة دون تكرار احتساب الدفعات المربوطة بفاتورة محددة
        $totalPurchases = round((float) $purchases->sum('total_amount'), 2);
        $paidOnPurchases = round((float) $purchases->sum('paid_amount'), 2);
        $unlinkedPayments = round((float) $payments->whereNull('reference_purchase_id')->sum('amount'), 2);
        $totalPaid = round($paidOnPurchases + $unlinkedPayments, 2);
        $remainingBalance = round((float) $supplier->current_balance, 2);

        $formattedPurchases = $purchases->map(function (Purchase $p): array {
            return [
                'id' => $p->id,
                'uuid' => $p->uuid,
                'invoice_number' => $p->invoice_number,
                'supplier_invoice_number' => $p->supplier_invoice_number,
                'purchase_date' => $p->purchase_date?->toDateString() ?? $p->created_at?->toDateString(),
                'status' => $p->status,
                'payment_status' => $p->payment_status,
                'payment_method' => $p->payment_method,
                'total_amount' => (float) $p->total_amount,
                'paid_amount' => (float) $p->paid_amount,
                'remaining_amount' => (float) $p->remaining_amount,
                'notes' => $p->notes,
                'created_by' => $p->user?->name ?? '-',
                'items' => $p->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name_ar' => $item->product?->name_ar ?? ('منتج #' . $item->product_id),
                    'product_name_en' => $item->product?->name_en ?? $item->product?->name_ar ?? ('Product #' . $item->product_id),
                    'quantity' => (float) $item->quantity,
                    'cost_price' => (float) $item->cost_price,
                    'sale_price' => $item->sale_price !== null ? (float) $item->sale_price : null,
                    'replacement_price' => $item->replacement_price !== null ? (float) $item->replacement_price : null,
                    'line_total' => (float) $item->line_total,
                    'batch_number' => $item->batch_number,
                    'expiry_date' => $item->expiry_date?->toDateString(),
                ])->values()->all(),
            ];
        })->values();

        $formattedPayments = $payments->map(fn (DebtPayment $dp): array => [
            'id' => $dp->id,
            'uuid' => $dp->uuid,
            'amount' => (float) $dp->amount,
            'payment_method' => $dp->payment_method,
            'reference_purchase_id' => $dp->reference_purchase_id,
            'balance_before' => (float) $dp->balance_before,
            'balance_after' => (float) $dp->balance_after,
            'notes' => $dp->notes,
            'user_name' => $dp->user?->name ?? '-',
            'created_at' => $dp->created_at?->toIso8601String(),
        ])->values();

        return $this->successResponse([
            'supplier' => new SupplierResource($supplier),
            'summary' => [
                'total_purchases' => $totalPurchases,
                'total_paid' => $totalPaid,
                'remaining_balance' => $remainingBalance,
                'purchases_count' => $purchases->count(),
                'payments_count' => $payments->count(),
            ],
            'purchases' => $formattedPurchases,
            'payments' => $formattedPayments,
        ]);
    }

    /**
     * تسجيل دفعة سداد للمورد (POST /api/suppliers/{supplier}/payments) وخصمها فوراً من المتبقي له
     *
     * @param Request $request
     * @param Supplier $supplier
     * @return JsonResponse
     */
    public function recordPayment(Request $request, Supplier $supplier): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['nullable', 'string', 'in:cash,bank_transfer,card'],
            'reference_purchase_id' => ['nullable', 'integer', 'exists:purchases,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = $this->financeService->recordDebtPayment([
            'direction' => DebtPayment::DIRECTION_OUT_TO_SUPPLIER,
            'payable_id' => $supplier->id,
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'] ?? 'cash',
            'reference_purchase_id' => $validated['reference_purchase_id'] ?? null,
            'notes' => $validated['notes'] ?? 'دفعة سداد للمورد',
        ], $request->user());

        $supplier->refresh();

        return $this->createdResponse([
            'payment' => [
                'id' => $payment->id,
                'uuid' => $payment->uuid,
                'amount' => (float) $payment->amount,
                'payment_method' => $payment->payment_method,
                'balance_before' => (float) $payment->balance_before,
                'balance_after' => (float) $payment->balance_after,
                'notes' => $payment->notes,
                'created_at' => $payment->created_at?->toIso8601String(),
            ],
            'supplier' => new SupplierResource($supplier),
        ], app()->getLocale() === 'en' ? 'Supplier payment recorded successfully.' : 'تم تسجيل دفعة السداد للمورد بنجاح.');
    }

    /**
     * تعديل بيانات مورد قائم
     *
     * @param StoreSupplierRequest $request
     * @param Supplier $supplier
     * @return JsonResponse
     */
    public function update(StoreSupplierRequest $request, Supplier $supplier): JsonResponse
    {
        $supplier->update($request->validated());

        return $this->successResponse(new SupplierResource($supplier));
    }

    /**
     * حذف مورد بشكل ناعم (SoftDelete)
     *
     * @param Supplier $supplier
     * @return JsonResponse
     */
    public function destroy(Supplier $supplier): JsonResponse
    {
        $supplier->delete();

        return $this->successResponse(null);
    }
}
