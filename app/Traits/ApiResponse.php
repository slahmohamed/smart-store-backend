<?php

namespace App\Traits;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * سمة توحيد استجابات الـ API (ApiResponse Trait)
 * تضمن إخراج جميع نقاط النهاية بصيغة JSON موحدة ومنظمة تسهل قراءتها في تطبيق Flutter.
 */
trait ApiResponse
{
    /**
     * إرجاع استجابة نجاح قياسية (HTTP 200 افتراضياً)
     *
     * @param mixed $data البيانات المرجعة
     * @param string|null $message رسالة وصفية اختيارية
     * @param int $status كود حالة HTTP
     * @param array<string, mixed> $meta بيانات وصفية إضافية
     * @return JsonResponse
     */
    protected function successResponse(
        mixed $data = null,
        ?string $message = null,
        int $status = 200,
        array $meta = []
    ): JsonResponse {
        $payload = [
            'success' => true,
            'message' => $message ?? (app()->getLocale() === 'en' ? 'Operation successful.' : 'تمت العملية بنجاح.'),
            'data' => $data,
        ];

        if (!empty($meta)) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    /**
     * إرجاع استجابة إنشاء مورد جديد بنجاح (HTTP 201)
     *
     * @param mixed $data بيانات المورد المنشأ
     * @param string|null $message رسالة النجاح
     * @return JsonResponse
     */
    protected function createdResponse(mixed $data = null, ?string $message = null): JsonResponse
    {
        return $this->successResponse(
            $data,
            $message ?? (app()->getLocale() === 'en' ? 'Created successfully.' : 'تم الإنشاء بنجاح.'),
            201
        );
    }

    /**
     * إرجاع استجابة خطأ موحدة مع كود الحالة والتفاصيل الاختيارية
     *
     * @param string $message رسالة الخطأ
     * @param int $status كود HTTP (مثل 400, 403, 404, 422)
     * @param array<string, mixed> $errors تفاصيل الأخطاء الحقلية إن وجدت
     * @return JsonResponse
     */
    protected function errorResponse(
        string $message,
        int $status = 400,
        array $errors = []
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }

    /**
     * إرجاع استجابة مقسّمة إلى صفحات (Pagination) مع معلومات الترقيم كاملة لتطبيق Flutter
     *
     * @param AnonymousResourceCollection $collection مجموعة الموارد المحوّلة
     * @param LengthAwarePaginator $paginator كائن الترقيم
     * @param string|null $message رسالة وصفية
     * @return JsonResponse
     */
    protected function paginatedResponse(
        AnonymousResourceCollection $collection,
        LengthAwarePaginator $paginator,
        ?string $message = null
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message ?? (app()->getLocale() === 'en' ? 'Data retrieved successfully.' : 'تم جلب البيانات بنجاح.'),
            'data' => $collection,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }
}
