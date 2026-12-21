<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Party\StoreCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * متحكم إدارة العملاء (CustomerController)
 * يدير قائمة العملاء والعميل النقدي الافتراضي وكشوف أرصدة البيع الآجل.
 */
class CustomerController extends Controller
{
    use ApiResponse;

    /**
     * عرض قائمة عملاء المتجر مع البحث بالاسم أو الهاتف
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $paginator = Customer::query()
            ->select([
                'id', 'uuid', 'local_uuid', 'store_id', 'branch_id',
                'name_ar', 'name_en', 'phone', 'email', 'address_ar', 'address_en',
                'credit_limit', 'current_balance', 'is_default', 'is_active',
                'notes', 'created_at', 'updated_at',
            ])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('name_ar', 'like', "%{$search}%")
                        ->orWhere('name_en', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($request->boolean('with_debt_only'), fn ($q) => $q->where('current_balance', '>', 0))
            ->orderByDesc('is_default')
            ->latest('id')
            ->paginate(min(50, max(10, (int) $request->query('per_page', 50))));

        return $this->paginatedResponse(CustomerResource::collection($paginator), $paginator);
    }

    /**
     * إضافة عميل جديد
     *
     * @param StoreCustomerRequest $request
     * @return JsonResponse
     */
    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['name_en'] = $data['name_en'] ?? $data['name_ar'];
        $customer = Customer::query()->create($data);

        return $this->createdResponse(new CustomerResource($customer));
    }

    /**
     * عرض بيانات عميل واحد
     *
     * @param Customer $customer
     * @return JsonResponse
     */
    public function show(Customer $customer): JsonResponse
    {
        return $this->successResponse(new CustomerResource($customer));
    }

    /**
     * تعديل بيانات عميل قائم
     *
     * @param StoreCustomerRequest $request
     * @param Customer $customer
     * @return JsonResponse
     */
    public function update(StoreCustomerRequest $request, Customer $customer): JsonResponse
    {
        $customer->update($request->validated());

        return $this->successResponse(new CustomerResource($customer));
    }

    /**
     * حذف عميل بشكل ناعم مع حماية العميل النقدي الافتراضي من الحذف
     *
     * @param Customer $customer
     * @return JsonResponse
     */
    public function destroy(Customer $customer): JsonResponse
    {
        if ($customer->is_default) {
            return $this->errorResponse(
                app()->getLocale() === 'en'
                    ? 'Cannot delete the default walk-in customer.'
                    : 'لا يمكن حذف العميل النقدي الافتراضي.',
                422
            );
        }

        $customer->delete();

        return $this->successResponse(null);
    }
}
