<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use App\Support\StoreContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * وسيط ربط سياق المتجر والفرع النشط (StoreContextMiddleware)
 * يضبط StoreContext تلقائياً بعد مصادقة Sanctum لعزل كافة الاستعلامات بـ store_id،
 * ويتحقق من ملكية الفرع المُرسل عبر ترويسة X-Branch-Id، كما ينظّف السياق بعد انتهاء الطلب.
 */
class StoreContextMiddleware
{
    /**
     * تفعيل سياق المتجر والفرع للطلب الحالي
     *
     * @param Request $request الطلب الوارد
     * @param Closure $next الطبقة التالية
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user !== null) {
            // التحقق من أن حساب المستخدم ما زال نشطاً ولم يتم إيقافه من الإدارة
            if (!$user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => app()->getLocale() === 'en'
                        ? 'Your account has been deactivated. Please contact store administration.'
                        : 'تم إيقاف حسابك مؤقتاً، يرجى التواصل مع إدارة المتجر.',
                ], 403);
            }

            // تعيين معرّف المتجر في السياق لتفعيل Global Scope في BelongsToStore
            if ($user->store_id !== null) {
                StoreContext::setStoreId((int) $user->store_id);
            }

            // تحديد الفرع النشط وفق الصلاحيات:
            // - الكاشير مقيد دائماً بفرعه المربوط به فقط (user->branch_id) ولا يمكنه تبديل الفرع.
            // - المالك/المدير/المحاسب يمكنه تمرير X-Branch-Id=all أو 0 لرؤية الإجمالي المجمّع لكل الفروع، أو رقم فرع محدد.
            if ($user->isCashierOnly()) {
                if ($user->branch_id !== null) {
                    StoreContext::setBranchId((int) $user->branch_id);
                }
            } else {
                $requestedBranchId = $request->header('X-Branch-Id');
                if ($requestedBranchId !== null && (strtolower(trim($requestedBranchId)) === 'all' || trim($requestedBranchId) === '0')) {
                    // وضع "كل الفروع" (null = تجميع على مستوى كامل المتجر)
                    StoreContext::setBranchId(null);
                } elseif ($requestedBranchId !== null && is_numeric($requestedBranchId)) {
                    $branchExists = Branch::query()
                        ->where('id', (int) $requestedBranchId)
                        ->where('is_active', true)
                        ->exists();

                    if (!$branchExists) {
                        return response()->json([
                            'success' => false,
                            'message' => app()->getLocale() === 'en'
                                ? 'Invalid or unauthorized branch selected.'
                                : 'الفرع المحدد غير صالح أو لا يتبع لمتجرك.',
                        ], 403);
                    }

                    StoreContext::setBranchId((int) $requestedBranchId);
                } elseif ($user->branch_id !== null) {
                    StoreContext::setBranchId((int) $user->branch_id);
                }
            }
        }

        return $next($request);
    }

    /**
     * تنظيف سياق المتجر والفرع فور انتهاء الطلب لمنع أي تسرب بيانات بين الطلبات (مهم لـ Octane والاختبارات)
     *
     * @param Request $request
     * @param Response $response
     */
    public function terminate(Request $request, Response $response): void
    {
        StoreContext::clear();
    }
}
