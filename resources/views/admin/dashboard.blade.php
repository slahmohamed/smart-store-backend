@extends('admin.layout')

@section('title', 'لوحة الإحصائيات - المطور العام')
@section('page_title', 'مركز القيادة والإحصائيات')
@section('page_subtitle', 'متابعة حية للمتاجر المشتركة، التراخيص العتادية، والباقات السحابية')

@section('content')
@php($activeRatio = $totalStores > 0 ? round(($activeStores / $totalStores) * 100) : 0)

<!-- بطاقة الترحيب والعمليات السريعة العليا (Executive Hero Banner) -->
<div class="saas-card overflow-hidden mb-4 border-0 text-white"
     style="background: linear-gradient(135deg, #111827 0%, #312e81 55%, #4f46e5 100%);">
    <div class="p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill mb-2"
                 style="background: rgba(255,255,255,0.12); font-size: 0.78rem; font-weight: 700;">
                <span class="live-dot"></span>
                <span>منصة المتجر الذكي السحابية • الإصدار الأحدث v{{ $latestAppVersion ?? $minAppVersion }}</span>
            </div>
            <h4 class="fw-bolder mb-1">مرحباً بك، {{ auth()->user()?->name }} 👋</h4>
            <p class="text-white-50 small mb-0">
                لديك {{ $activeStores }} متجر نشط و {{ $approvedDevicesCount ?? 0 }} جهاز مفعّل يعملون الآن عبر السحابة.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.stores') }}" class="btn btn-light text-primary fw-bold px-3 py-2 d-inline-flex align-items-center gap-1">
                <i class="bi bi-plus-circle-fill"></i>
                <span>إدارة المتاجر</span>
            </a>
            <a href="{{ route('admin.devices') }}" class="btn btn-outline-light fw-bold px-3 py-2 d-inline-flex align-items-center gap-2">
                <i class="bi bi-phone-flip"></i>
                <span>الأجهزة</span>
                @if(($pendingDevicesCount ?? 0) > 0)
                    <span class="badge bg-danger rounded-pill">{{ $pendingDevicesCount }}</span>
                @endif
            </a>
            <a href="{{ route('admin.plans') }}" class="btn btn-outline-light fw-bold px-3 py-2 d-inline-flex align-items-center gap-1">
                <i class="bi bi-cloud-arrow-up"></i>
                <span>رفع APK والباقات</span>
            </a>
        </div>
    </div>
</div>

<!-- تنبيهات عاجلة تحتاج قرار المطور (الأجهزة المعلّقة + طلبات الفروع) -->
@if(($pendingDevicesCount ?? 0) > 0)
<div class="saas-card mb-3 p-3 border-danger d-flex flex-wrap align-items-center justify-content-between gap-2"
     style="background: rgba(239, 68, 68, 0.08);">
    <div class="d-flex align-items-center gap-2 fw-bold text-danger">
        <i class="bi bi-phone-vibrate-fill fs-5"></i>
        <span>يوجد {{ $pendingDevicesCount }} جهاز جديد بانتظار موافقتك لتفعيل الترخيص العتادي!</span>
    </div>
    <a href="{{ route('admin.devices') }}" class="btn btn-sm btn-danger px-3">
        <i class="bi bi-check2-circle ms-1"></i> تفعيل الأجهزة الآن
    </a>
</div>
@endif

@if(($pendingBranchRequestsCount ?? 0) > 0)
<div class="saas-card mb-4 p-3 border-primary d-flex flex-wrap align-items-center justify-content-between gap-2"
     style="background: rgba(79, 70, 229, 0.08);">
    <div class="d-flex align-items-center gap-2 fw-bold text-primary">
        <i class="bi bi-diagram-3-fill fs-5"></i>
        <span>لديك {{ $pendingBranchRequestsCount }} طلب فتح فرع جديد بانتظار موافقتك!</span>
    </div>
    <a href="{{ route('admin.stores') }}#branch-requests" class="btn btn-sm btn-brand px-3">
        <i class="bi bi-check2-square ms-1"></i> مراجعة الطلبات والموافقة
    </a>
</div>
@endif

<!-- شبكة مؤشرات الأداء الخمسة الرئيسية -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="text-muted small fw-bold">إجمالي المتاجر</div>
                <div class="icon-box" style="background:rgba(79,70,229,0.12);color:#4f46e5;">
                    <i class="bi bi-buildings-fill"></i>
                </div>
            </div>
            <div class="fs-2 fw-bolder lh-1 mb-2">{{ $totalStores }}</div>
            <div class="progress" style="height:6px;border-radius:99px;">
                <div class="progress-bar bg-primary" style="width: {{ $activeRatio }}%;"></div>
            </div>
            <div class="small text-muted mt-2">نسبة النشاط: <strong class="text-primary">{{ $activeRatio }}%</strong> • أقل إصدار v{{ $minAppVersion }}</div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="text-muted small fw-bold">المتاجر النشطة</div>
                <div class="icon-box" style="background:rgba(16,185,129,0.12);color:#10b981;">
                    <i class="bi bi-check2-all"></i>
                </div>
            </div>
            <div class="fs-2 fw-bolder text-success lh-1 mb-2">{{ $activeStores }}</div>
            <div class="small text-success fw-semibold">
                <i class="bi bi-shield-check ms-1"></i> اشتراكات سارية وتعمل بكفاءة
            </div>
            <div class="small text-muted mt-1">موقوفة: <strong class="text-danger">{{ $suspendedStores }}</strong></div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="text-muted small fw-bold">الأجهزة المربوطة</div>
                <div class="icon-box" style="background:rgba(14,165,233,0.12);color:#0ea5e9;">
                    <i class="bi bi-phone-flip"></i>
                </div>
            </div>
            <div class="fs-2 fw-bolder text-info lh-1 mb-2">{{ $approvedDevicesCount ?? 0 }}</div>
            <div class="small text-muted">
                أجهزة مفعّلة • بانتظار التفعيل:
                <strong class="{{ ($pendingDevicesCount ?? 0) > 0 ? 'text-danger' : 'text-success' }}">
                    {{ $pendingDevicesCount ?? 0 }}
                </strong>
            </div>
            <a href="{{ route('admin.devices') }}" class="small fw-bold text-decoration-none d-inline-block mt-1">
                إدارة الأجهزة <i class="bi bi-arrow-left-short"></i>
            </a>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="text-muted small fw-bold">تنتهي خلال 7 أيام</div>
                <div class="icon-box" style="background:rgba(245,158,11,0.14);color:#f59e0b;">
                    <i class="bi bi-clock-history"></i>
                </div>
            </div>
            <div class="fs-2 fw-bolder text-warning lh-1 mb-2">{{ $expiringSoonCount }}</div>
            <div class="small text-muted">تحتاج تواصل وتمديد اشتراك</div>
            <div class="small text-muted mt-1">طلبات فروع معلّقة: <strong>{{ $pendingBranchRequestsCount ?? 0 }}</strong></div>
        </div>
    </div>
</div>

<!-- الرسوم البيانية التفاعلية الحقيقية (توزيع الباقات + حالة الاشتراكات) -->
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="saas-card p-3 p-md-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <div class="fw-bold"><i class="bi bi-bar-chart-fill text-primary ms-1"></i> توزيع المتاجر حسب الباقات</div>
                    <div class="small text-muted">بيانات حية مباشرة من قاعدة البيانات</div>
                </div>
                <a href="{{ route('admin.plans') }}" class="btn btn-sm btn-outline-primary">تعديل الباقات</a>
            </div>
            <div style="height: 220px;">
                <canvas id="plansBarChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="saas-card p-3 p-md-4 h-100">
            <div class="fw-bold mb-1"><i class="bi bi-pie-chart-fill text-success ms-1"></i> حالة اشتراكات المنصة</div>
            <div class="small text-muted mb-3">نسبة المتاجر النشطة مقابل الموقوفة والمنتهية</div>
            <div style="height: 220px;" class="d-flex align-items-center justify-content-center">
                <canvas id="statusDoughnutChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- تنبيه المتاجر القريبة من انتهاء الاشتراك -->
@if($expiringSoonStores->isNotEmpty())
<div class="saas-card mb-4 overflow-hidden border-warning">
    <div class="p-3 bg-warning bg-opacity-10 d-flex align-items-center justify-content-between">
        <div class="fw-bold d-flex align-items-center gap-2">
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
    <div class="p-3 p-md-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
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

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
    // رسم مخطط توزيع المتاجر حسب الباقات ومخطط حالة الاشتراكات بالبيانات الفعلية
    (function () {
        const planLabels = @json(($planBreakdown ?? collect())->pluck('name')->values());
        const planCounts = @json(($planBreakdown ?? collect())->pluck('stores_count')->values());

        const barCtx = document.getElementById('plansBarChart');
        if (barCtx && window.Chart) {
            new Chart(barCtx, {
                type: 'bar',
                data: {
                    labels: planLabels,
                    datasets: [{
                        label: 'عدد المتاجر',
                        data: planCounts,
                        backgroundColor: ['#6366f1', '#10b981', '#f59e0b', '#0ea5e9'],
                        borderRadius: 10,
                        maxBarThickness: 46,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, ticks: { precision: 0 } },
                        x: { grid: { display: false } }
                    }
                }
            });
        }

        const donutCtx = document.getElementById('statusDoughnutChart');
        if (donutCtx && window.Chart) {
            const activeCount = {{ (int) $activeStores }};
            const suspendedCount = {{ (int) $suspendedStores }};
            const otherCount = Math.max(0, {{ (int) $totalStores }} - activeCount - suspendedCount);

            new Chart(donutCtx, {
                type: 'doughnut',
                data: {
                    labels: ['نشط', 'موقوف', 'منتهي / أخرى'],
                    datasets: [{
                        data: [activeCount, suspendedCount, otherCount],
                        backgroundColor: ['#10b981', '#ef4444', '#f59e0b'],
                        borderWidth: 0,
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '66%',
                    plugins: {
                        legend: { position: 'bottom', rtl: true, labels: { font: { family: 'Cairo', weight: '700' } } }
                    }
                }
            });
        }
    })();
</script>
@endpush
