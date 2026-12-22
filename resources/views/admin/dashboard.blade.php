@extends('admin.layout')

@section('title', __('admin.dashboard_title') . ' - ' . __('admin.app_name'))
@section('page_title', __('admin.dashboard_title'))
@section('page_subtitle', __('admin.dashboard_subtitle'))

@section('content')
@php($isEn = app()->getLocale() === 'en')
@php($activeRatio = $totalStores > 0 ? round(($activeStores / $totalStores) * 100) : 0)

<!-- بطاقة الترحيب والعمليات السريعة العليا (Executive Hero Banner) -->
<div class="saas-card overflow-hidden mb-4 border-0 text-white"
     style="background: linear-gradient(135deg, #111827 0%, #312e81 55%, #4f46e5 100%);">
    <div class="p-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill mb-2"
                 style="background: rgba(255,255,255,0.12); font-size: 0.78rem; font-weight: 700;">
                <span class="live-dot"></span>
                <span>{{ __('admin.cloud_version_badge') }} v{{ $latestAppVersion ?? $minAppVersion }}</span>
            </div>
            <h4 class="fw-bolder mb-1">{{ __('admin.welcome_user', ['name' => auth()->user()?->name]) }}</h4>
            <p class="text-white-50 small mb-0">
                {{ __('admin.welcome_summary', ['stores' => $activeStores, 'devices' => $approvedDevicesCount ?? 0]) }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.stores') }}" class="btn btn-light text-primary fw-bold px-3 py-2 d-inline-flex align-items-center gap-1">
                <i class="bi bi-plus-circle-fill"></i>
                <span>{{ __('admin.manage_stores') }}</span>
            </a>
            <a href="{{ route('admin.devices') }}" class="btn btn-outline-light fw-bold px-3 py-2 d-inline-flex align-items-center gap-2">
                <i class="bi bi-phone-flip"></i>
                <span>{{ __('admin.devices_short') }}</span>
                @if(($pendingDevicesCount ?? 0) > 0)
                    <span class="badge bg-danger rounded-pill">{{ $pendingDevicesCount }}</span>
                @endif
            </a>
            <a href="{{ route('admin.plans') }}" class="btn btn-outline-light fw-bold px-3 py-2 d-inline-flex align-items-center gap-1">
                <i class="bi bi-cloud-arrow-up"></i>
                <span>{{ __('admin.upload_apk_plans') }}</span>
            </a>
        </div>
    </div>
</div>

<!-- تنبيهات عاجلة تحتاج قرار المطور -->
@if(($pendingDevicesCount ?? 0) > 0)
<div class="saas-card mb-3 p-3 border-danger d-flex flex-wrap align-items-center justify-content-between gap-2"
     style="background: rgba(239, 68, 68, 0.08);">
    <div class="d-flex align-items-center gap-2 fw-bold text-danger">
        <i class="bi bi-phone-vibrate-fill fs-5"></i>
        <span>{{ __('admin.pending_devices_alert', ['count' => $pendingDevicesCount]) }}</span>
    </div>
    <a href="{{ route('admin.devices') }}" class="btn btn-sm btn-danger px-3">
        <i class="bi bi-check2-circle mx-1"></i> {{ __('admin.approve_devices_now') }}
    </a>
</div>
@endif

@if(($pendingBranchRequestsCount ?? 0) > 0)
<div class="saas-card mb-4 p-3 border-primary d-flex flex-wrap align-items-center justify-content-between gap-2"
     style="background: rgba(79, 70, 229, 0.08);">
    <div class="d-flex align-items-center gap-2 fw-bold text-primary">
        <i class="bi bi-diagram-3-fill fs-5"></i>
        <span>{{ __('admin.pending_branches_alert', ['count' => $pendingBranchRequestsCount]) }}</span>
    </div>
    <a href="{{ route('admin.stores') }}#branch-requests" class="btn btn-sm btn-brand px-3">
        <i class="bi bi-check2-square mx-1"></i> {{ __('admin.review_requests') }}
    </a>
</div>
@endif

<!-- شبكة مؤشرات الأداء الرئيسية -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="text-muted small fw-bold">{{ __('admin.total_stores') }}</div>
                <div class="icon-box" style="background:rgba(79,70,229,0.12);color:#4f46e5;">
                    <i class="bi bi-buildings-fill"></i>
                </div>
            </div>
            <div class="fs-2 fw-bolder lh-1 mb-2">{{ $totalStores }}</div>
            <div class="progress" style="height:6px;border-radius:99px;">
                <div class="progress-bar bg-primary" style="width: {{ $activeRatio }}%;"></div>
            </div>
            <div class="small text-muted mt-2">{{ __('admin.activity_ratio') }}: <strong class="text-primary">{{ $activeRatio }}%</strong> • {{ __('admin.min_version') }} v{{ $minAppVersion }}</div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="text-muted small fw-bold">{{ __('admin.active_stores') }}</div>
                <div class="icon-box" style="background:rgba(16,185,129,0.12);color:#10b981;">
                    <i class="bi bi-check2-all"></i>
                </div>
            </div>
            <div class="fs-2 fw-bolder text-success lh-1 mb-2">{{ $activeStores }}</div>
            <div class="small text-success fw-semibold">
                <i class="bi bi-shield-check mx-1"></i> {{ __('admin.active_stores_sub') }}
            </div>
            <div class="small text-muted mt-1">{{ __('admin.suspended_count') }}: <strong class="text-danger">{{ $suspendedStores }}</strong></div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="text-muted small fw-bold">{{ __('admin.bound_devices') }}</div>
                <div class="icon-box" style="background:rgba(14,165,233,0.12);color:#0ea5e9;">
                    <i class="bi bi-phone-flip"></i>
                </div>
            </div>
            <div class="fs-2 fw-bolder text-info lh-1 mb-2">{{ $approvedDevicesCount ?? 0 }}</div>
            <div class="small text-muted">
                {{ __('admin.approved_devices_label') }}:
                <strong class="{{ ($pendingDevicesCount ?? 0) > 0 ? 'text-danger' : 'text-success' }}">
                    {{ $pendingDevicesCount ?? 0 }}
                </strong>
            </div>
            <a href="{{ route('admin.devices') }}" class="small fw-bold text-decoration-none d-inline-block mt-1">
                {{ __('admin.manage_devices') }} <i class="bi bi-arrow-{{ $isEn ? 'right' : 'left' }}-short"></i>
            </a>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="saas-card saas-card-hover p-3 h-100">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="text-muted small fw-bold">{{ __('admin.expiring_7_days') }}</div>
                <div class="icon-box" style="background:rgba(245,158,11,0.14);color:#f59e0b;">
                    <i class="bi bi-clock-history"></i>
                </div>
            </div>
            <div class="fs-2 fw-bolder text-warning lh-1 mb-2">{{ $expiringSoonCount }}</div>
            <div class="small text-muted">{{ __('admin.needs_renewal') }}</div>
            <div class="small text-muted mt-1">{{ __('admin.pending_branch_reqs') }}: <strong>{{ $pendingBranchRequestsCount ?? 0 }}</strong></div>
        </div>
    </div>
</div>

<!-- الرسوم البيانية التفاعلية الحقيقية -->
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="saas-card p-3 p-md-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <div class="fw-bold"><i class="bi bi-bar-chart-fill text-primary mx-1"></i> {{ __('admin.chart_plans_title') }}</div>
                    <div class="small text-muted">{{ __('admin.chart_plans_sub') }}</div>
                </div>
                <a href="{{ route('admin.plans') }}" class="btn btn-sm btn-outline-primary">{{ __('admin.edit_plans') }}</a>
            </div>
            <div style="height: 220px;">
                <canvas id="plansBarChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="saas-card p-3 p-md-4 h-100">
            <div class="fw-bold mb-1"><i class="bi bi-pie-chart-fill text-success mx-1"></i> {{ __('admin.chart_status_title') }}</div>
            <div class="small text-muted mb-3">{{ __('admin.chart_status_sub') }}</div>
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
            <span>{{ __('admin.expiring_table_title') }} ({{ $expiringSoonStores->count() }})</span>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>{{ __('admin.col_store') }}</th>
                    <th>{{ __('admin.col_plan') }}</th>
                    <th>{{ __('admin.col_expires') }}</th>
                    <th class="text-end">{{ __('admin.col_action') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($expiringSoonStores as $st)
                <tr>
                    <td class="fw-bold">{{ $isEn ? ($st->name_en ?: $st->name_ar) : $st->name_ar }}</td>
                    <td><span class="badge bg-light text-dark border">{{ $st->plan?->name ?? '-' }}</span></td>
                    <td><span class="badge bg-warning text-dark rounded-pill px-3">{{ $st->subscription_ends_at?->toDateString() }}</span></td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('admin.stores.extend', $st) }}" class="d-inline">
                            @csrf
                            <input type="hidden" name="days" value="30">
                            <button class="btn btn-sm btn-success"><i class="bi bi-calendar-plus mx-1"></i> {{ __('admin.extend_30_days') }}</button>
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
            <span>{{ __('admin.recent_stores_title') }}</span>
        </div>
        <a href="{{ route('admin.stores') }}" class="btn btn-sm btn-outline-primary">{{ __('admin.view_all_stores') }}</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('admin.col_store') }}</th>
                    <th>{{ __('admin.col_plan') }}</th>
                    <th>{{ __('admin.col_usage') }}</th>
                    <th>{{ __('admin.col_expires') }}</th>
                    <th>{{ __('admin.col_status') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recentStores as $store)
                @php($effStatus = $store->effectiveSubscriptionStatus())
                <tr>
                    <td class="text-muted fw-bold">#{{ $store->id }}</td>
                    <td>
                        <div class="fw-bold">{{ $isEn ? ($store->name_en ?: $store->name_ar) : $store->name_ar }}</div>
                        <div class="small text-muted">{{ $store->email ?? $store->phone }}</div>
                    </td>
                    <td>
                        <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill px-3 py-1 fw-bold">
                            {{ $store->plan?->name ?? __('admin.no_plan') }}
                        </span>
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <span class="badge bg-light text-dark border"><i class="bi bi-diagram-3 mx-1 text-primary"></i>{{ $store->branches_count }} {{ __('admin.branch_unit') }}</span>
                            <span class="badge bg-light text-dark border"><i class="bi bi-people mx-1 text-success"></i>{{ $store->users_count }} {{ __('admin.user_unit') }}</span>
                            <span class="badge bg-light text-dark border"><i class="bi bi-box-seam mx-1 text-warning"></i>{{ $store->products_count }} {{ __('admin.product_unit') }}</span>
                        </div>
                    </td>
                    <td class="fw-semibold">{{ $store->subscription_ends_at?->toDateString() ?? __('admin.unspecified') }}</td>
                    <td>
                        @if($effStatus === 'active')
                            <span class="badge bg-success bg-opacity-10 text-success rounded-pill px-3 py-2 fw-bold">
                                <span class="live-dot mx-1"></span> {{ __('admin.status_active') }}
                            </span>
                        @elseif($effStatus === 'suspended')
                            <span class="badge bg-danger bg-opacity-10 text-danger rounded-pill px-3 py-2 fw-bold">
                                <i class="bi bi-lock-fill mx-1"></i> {{ __('admin.status_suspended') }}
                            </span>
                        @else
                            <span class="badge bg-warning bg-opacity-25 text-dark rounded-pill px-3 py-2 fw-bold">
                                <i class="bi bi-hourglass-bottom mx-1"></i> {{ __('admin.status_expired') }}
                            </span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-5 text-muted">{{ __('admin.no_stores_yet') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
    (function () {
        const planLabels = @json(($planBreakdown ?? collect())->pluck('name')->values());
        const planCounts = @json(($planBreakdown ?? collect())->pluck('stores_count')->values());
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const tickColor = isDark ? '#94a3b8' : '#64748b';
        const gridColor = isDark ? 'rgba(148,163,184,0.12)' : 'rgba(15,23,42,0.06)';

        const barCtx = document.getElementById('plansBarChart');
        if (barCtx && window.Chart) {
            new Chart(barCtx, {
                type: 'bar',
                data: {
                    labels: planLabels,
                    datasets: [{
                        label: @json(__('admin.stores_count_label')),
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
                        y: { beginAtZero: true, ticks: { precision: 0, color: tickColor }, grid: { color: gridColor } },
                        x: { ticks: { color: tickColor }, grid: { display: false } }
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
                    labels: [
                        @json(__('admin.status_active')),
                        @json(__('admin.status_suspended')),
                        @json(__('admin.status_other'))
                    ],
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
                        legend: {
                            position: 'bottom',
                            rtl: {{ $isEn ? 'false' : 'true' }},
                            labels: { color: tickColor, font: { family: 'Cairo', weight: '700' } }
                        }
                    }
                }
            });
        }
    })();
</script>
@endpush
