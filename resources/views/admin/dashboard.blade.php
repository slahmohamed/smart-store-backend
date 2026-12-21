@extends('admin.layout')

@section('title', 'لوحة الإحصائيات - المطور العام')
@section('page_title', 'لوحة إحصائيات المنصة')
@section('page_subtitle', 'نظرة فورية على جميع المتاجر المشتركة وحالة الاشتراكات')

@section('content')
<!-- بطاقات الإحصائيات الأربعة بتصميم حديث -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 d-flex align-items-center justify-content-between">
            <div>
                <div class="text-muted small fw-semibold mb-1">إجمالي المتاجر</div>
                <div class="fs-2 fw-bold text-dark lh-1">{{ $totalStores }}</div>
                <div class="small text-muted mt-1">أقل إصدار: <span class="fw-bold text-primary">v{{ $minAppVersion }}</span></div>
            </div>
            <div class="icon-box" style="background:#eef2ff;color:#4338ca;">
                <i class="bi bi-buildings-fill"></i>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 d-flex align-items-center justify-content-between">
            <div>
                <div class="text-muted small fw-semibold mb-1">المتاجر النشطة</div>
                <div class="fs-2 fw-bold text-success lh-1">{{ $activeStores }}</div>
                <div class="small text-success mt-1"><i class="bi bi-check-circle-fill ms-1"></i> تعمل بكفاءة</div>
            </div>
            <div class="icon-box" style="background:#ecfdf5;color:#10b981;">
                <i class="bi bi-check2-all"></i>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 d-flex align-items-center justify-content-between">
            <div>
                <div class="text-muted small fw-semibold mb-1">المتاجر الموقوفة</div>
                <div class="fs-2 fw-bold text-danger lh-1">{{ $suspendedStores }}</div>
                <div class="small text-muted mt-1">موقوفة بـ Kill Switch</div>
            </div>
            <div class="icon-box" style="background:#fef2f2;color:#ef4444;">
                <i class="bi bi-slash-circle-fill"></i>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 d-flex align-items-center justify-content-between">
            <div>
                <div class="text-muted small fw-semibold mb-1">تنتهي خلال 7 أيام</div>
                <div class="fs-2 fw-bold text-warning lh-1">{{ $expiringSoonCount }}</div>
                <div class="small text-muted mt-1">تحتاج متابعة تجديد</div>
            </div>
            <div class="icon-box" style="background:#fffbeb;color:#f59e0b;">
                <i class="bi bi-clock-history"></i>
            </div>
        </div>
    </div>
</div>

<!-- تنبيه طلبات فتح الفروع المعلّقة -->
@if(($pendingBranchRequestsCount ?? 0) > 0)
<div class="saas-card mb-4 p-3 border-primary d-flex flex-wrap align-items-center justify-content-between gap-2" style="background: #eef2ff;">
    <div class="d-flex align-items-center gap-2 fw-bold text-primary">
        <i class="bi bi-diagram-3-fill fs-5"></i>
        <span>لديك {{ $pendingBranchRequestsCount }} طلب فتح فرع جديد بانتظار موافقتك!</span>
    </div>
    <a href="{{ route('admin.stores') }}#branch-requests" class="btn btn-sm btn-brand">
        <i class="bi bi-check2-square ms-1"></i> مراجعة الطلبات والموافقة
    </a>
</div>
@endif

<!-- تنبيه المتاجر القريبة من انتهاء الاشتراك -->
@if($expiringSoonStores->isNotEmpty())
<div class="saas-card mb-4 overflow-hidden border-warning">
    <div class="p-3 bg-warning bg-opacity-10 d-flex align-items-center justify-content-between">
        <div class="fw-bold text-dark d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill text-warning fs-5"></i>
            <span>متاجر ينتهي اشتراكها خلال 7 أيام ({{ $expiringSoonStores->count() }})</span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>المتجر</th>
                    <th>الباقة</th>
                    <th>تاريخ الانتهاء</th>
                    <th class="text-end">إجراء سريع</th>
                </tr>
            </thead>
            <tbody>
                @foreach($expiringSoonStores as $st)
                <tr>
                    <td class="fw-bold">{{ $st->name_ar }}</td>
                    <td><span class="badge bg-light text-dark border">{{ $st->plan?->name ?? '-' }}</span></td>
                    <td><span class="badge bg-warning text-dark rounded-pill px-3">{{ $st->subscription_ends_at?->toDateString() }}</span></td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('admin.stores.extend', $st) }}" class="d-inline">
                            @csrf
                            <input type="hidden" name="days" value="30">
                            <button class="btn btn-sm btn-success"><i class="bi bi-calendar-plus ms-1"></i> تمديد +30 يوم</button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<!-- أحدث المتاجر المسجّلة -->
<div class="saas-card overflow-hidden">
    <div class="p-3 p-md-4 border-bottom d-flex justify-content-between align-items-center">
        <div class="fw-bold fs-6 d-flex align-items-center gap-2">
            <i class="bi bi-shop-window text-primary"></i>
            <span>أحدث المتاجر المسجّلة في المنصة</span>
        </div>
        <a href="{{ route('admin.stores') }}" class="btn btn-sm btn-outline-primary">عرض كل المتاجر</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>#</th>
                    <th>المتجر</th>
                    <th>الباقة</th>
                    <th>الاستهلاك الحالي</th>
                    <th>انتهاء الاشتراك</th>
                    <th>الحالة</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentStores as $store)
                @php($effStatus = $store->effectiveSubscriptionStatus())
                <tr>
                    <td class="text-muted fw-bold">#{{ $store->id }}</td>
                    <td>
                        <div class="fw-bold">{{ $store->name_ar }}</div>
                        <div class="small text-muted">{{ $store->email ?? $store->phone }}</div>
                    </td>
                    <td>
                        <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-3 py-1 fw-bold">
                            {{ $store->plan?->name ?? 'بدون باقة' }}
                        </span>
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <span class="badge bg-light text-dark border"><i class="bi bi-diagram-3 ms-1 text-primary"></i>{{ $store->branches_count }} فرع</span>
                            <span class="badge bg-light text-dark border"><i class="bi bi-people ms-1 text-success"></i>{{ $store->users_count }} مستخدم</span>
                            <span class="badge bg-light text-dark border"><i class="bi bi-box-seam ms-1 text-warning"></i>{{ $store->products_count }} منتج</span>
                        </div>
                    </td>
                    <td class="fw-semibold">{{ $store->subscription_ends_at?->toDateString() ?? 'غير محدد' }}</td>
                    <td>
                        @if($effStatus === 'active')
                            <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-3 py-2 fw-bold">
                                <span class="live-dot ms-1"></span> نشط
                            </span>
                        @elseif($effStatus === 'suspended')
                            <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill px-3 py-2 fw-bold">
                                <i class="bi bi-lock-fill ms-1"></i> موقوف
                            </span>
                        @else
                            <span class="badge bg-warning bg-opacity-25 text-dark rounded-pill px-3 py-2 fw-bold">
                                <i class="bi bi-hourglass-bottom ms-1"></i> منتهي
                            </span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-5 text-muted">لا توجد متاجر مسجّلة بعد</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
