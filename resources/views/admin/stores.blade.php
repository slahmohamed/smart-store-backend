@extends('admin.layout')

@section('title', __('admin.stores_page_title') . ' - ' . __('admin.app_name'))
@section('page_title', __('admin.stores_page_title'))
@section('page_subtitle', __('admin.stores_page_subtitle'))

@section('content')
@php($isEn = app()->getLocale() === 'en')

<!-- شريط البحث والفلترة وزر الإنشاء -->
<div class="saas-card p-3 mb-4">
    <form method="GET" action="{{ route('admin.stores') }}" class="row g-2 align-items-center">
        <div class="col-md-5">
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" name="search" value="{{ $search }}" class="form-control border-start-0" placeholder="{{ __('admin.search_stores_placeholder') }}">
            </div>
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select">
                <option value="">{{ __('admin.all_statuses') }}</option>
                <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>{{ __('admin.status_active') }}</option>
                <option value="suspended" {{ $statusFilter === 'suspended' ? 'selected' : '' }}>{{ __('admin.status_suspended') }}</option>
                <option value="expired" {{ $statusFilter === 'expired' ? 'selected' : '' }}>{{ __('admin.status_expired') }}</option>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-funnel mx-1"></i> {{ __('admin.filter_btn') }}</button>
        </div>
        <div class="col-md-2">
            <button type="button" class="btn btn-brand w-100" data-bs-toggle="modal" data-bs-target="#createStoreModal">
                <i class="bi bi-plus-lg mx-1"></i> {{ __('admin.new_store') }}
            </button>
        </div>
    </form>
</div>

<!-- قسم طلبات فتح الفروع الجديدة المرسلة من أصحاب المتاجر -->
@if($pendingBranchRequests->isNotEmpty())
<div id="branch-requests" class="saas-card mb-4 overflow-hidden border-primary">
    <div class="p-3 d-flex flex-wrap align-items-center justify-content-between gap-2 branch-req-banner">
        <div class="fw-bold text-primary d-flex align-items-center gap-2">
            <i class="bi bi-diagram-3-fill fs-5"></i>
            <span>{{ __('admin.branch_requests_heading', ['count' => $pendingBranchRequests->count()]) }}</span>
        </div>
        <span class="badge bg-primary rounded-pill">{{ __('admin.branch_requests_badge') }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>{{ __('admin.col_store_plan') }}</th>
                    <th>{{ __('admin.col_requested_branch') }}</th>
                    <th>{{ __('admin.col_owner_notes') }}</th>
                    <th>{{ __('admin.col_request_date') }}</th>
                    <th class="text-end">{{ __('admin.col_admin_decision') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pendingBranchRequests as $req)
                <tr>
                    <td>
                        <div class="fw-bold">{{ $req->store?->name_ar ?? '-' }}</div>
                        <small class="text-muted">{{ $req->store?->plan?->name ?? __('admin.no_plan') }} • {{ $req->requester?->name ?? '-' }}</small>
                    </td>
                    <td>
                        <div class="fw-bold text-dark">{{ $req->name_ar }}</div>
                        <small class="text-muted">
                            {{ $req->phone ? '📞 ' . $req->phone : '' }}
                            {{ $req->address_ar ? ' • 📍 ' . $req->address_ar : '' }}
                        </small>
                    </td>
                    <td class="small text-muted">{{ $req->notes ?: '-' }}</td>
                    <td class="small text-muted">{{ $req->created_at?->format('Y-m-d H:i') }}</td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-1">
                            <form method="POST" action="{{ route('admin.branch-requests.approve', $req->id) }}">
                                @csrf
                                <button class="btn btn-sm btn-success" onclick="return confirm('{{ __('admin.confirm_approve_branch', ['branch' => $req->name_ar, 'store' => $req->store?->name_ar ?? '-']) }}');">
                                    <i class="bi bi-check-lg mx-1"></i> {{ __('admin.approve_and_create') }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.branch-requests.reject', $req->id) }}">
                                @csrf
                                <input type="hidden" name="admin_notes" value="{{ __('admin.reject_branch_default_note') }}">
                                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('{{ __('admin.confirm_reject_branch', ['branch' => $req->name_ar]) }}');">
                                    <i class="bi bi-x-lg"></i> {{ __('admin.reject_btn') }}
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<!-- جدول المتاجر الاحترافي -->
<div class="saas-card overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>{{ __('admin.col_store') }}</th>
                    <th>{{ __('admin.col_plan_limits') }}</th>
                    <th>{{ __('admin.col_sub_grace') }}</th>
                    <th>{{ __('admin.col_status') }}</th>
                    <th>{{ __('admin.col_actions_features') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($stores as $store)
                @php($effStatus = $store->effectiveSubscriptionStatus())
                @php($maxB = max(1, (int) ($store->plan?->max_branches ?? 1)))
                @php($maxU = max(1, (int) ($store->plan?->max_users ?? 1)))
                @php($maxP = max(1, (int) ($store->plan?->max_products ?? 1)))
                @php($overridesCount = is_array($store->feature_overrides) ? count($store->feature_overrides) : 0)
                <tr>
                    <td>
                        <div class="fw-bold fs-6">{{ $isEn && $store->name_en ? $store->name_en : $store->name_ar }}</div>
                        <div class="small text-muted">
                            <i class="bi bi-envelope mx-1"></i>{{ $store->email ?? '-' }}
                            @if($store->phone)
                                <span class="mx-1">•</span><i class="bi bi-telephone mx-1"></i>{{ $store->phone }}
                            @endif
                        </div>
                        @if($store->suspension_reason)
                            <div class="badge bg-danger bg-opacity-10 text-danger mt-1 fw-normal">
                                <i class="bi bi-info-circle mx-1"></i> {{ $store->suspension_reason }}
                            </div>
                        @endif
                    </td>
                    <td style="min-width: 240px;">
                        <form method="POST" action="{{ route('admin.stores.plan', $store) }}" class="d-flex gap-1 align-items-center mb-2">
                            @csrf
                            <select name="plan_id" class="form-select form-select-sm">
                                @foreach($plans as $plan)
                                    <option value="{{ $plan->id }}" {{ $store->plan_id === $plan->id ? 'selected' : '' }}>{{ $plan->name }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-sm btn-outline-primary">{{ __('admin.update_btn') }}</button>
                        </form>
                        <div class="d-flex flex-wrap gap-1" style="font-size: 0.74rem;">
                            <span class="badge bg-light text-dark border">{{ __('admin.branches_label') }}: {{ $store->branches_count }}/{{ $maxB }}</span>
                            <span class="badge bg-light text-dark border">{{ __('admin.users_label') }}: {{ $store->users_count }}/{{ $maxU }}</span>
                            <span class="badge bg-light text-dark border">{{ __('admin.products_label') }}: {{ $store->products_count }}/{{ $maxP }}</span>
                        </div>
                    </td>
                    <td>
                        <div class="fw-bold">{{ $store->subscription_ends_at?->toDateString() ?? __('admin.open_ended') }}</div>
                        <small class="text-muted">{{ __('admin.grace_days_label', ['days' => $store->grace_period_days ?? 3]) }}</small>
                    </td>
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
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <!-- زر إدارة فروع المتجر وإنشاء فرع جديد بواسطة صاحب المنصة فقط -->
                            <button type="button" class="btn btn-sm btn-outline-primary"
                                    data-bs-toggle="modal" data-bs-target="#storeBranchesModal{{ $store->id }}">
                                <i class="bi bi-diagram-3 mx-1"></i>
                                {{ __('admin.branches_btn') }}
                                <span class="badge bg-primary rounded-pill">{{ $store->branches_count }}</span>
                            </button>
                            <!-- زر التحكم الفردي بميزات هذا المتجر فقط -->
                            <button type="button" class="btn btn-sm btn-outline-dark"
                                    data-bs-toggle="modal" data-bs-target="#storeFeaturesModal{{ $store->id }}">
                                <i class="bi bi-toggles2 mx-1"></i>
                                {{ __('admin.features_btn') }}
                                @if($overridesCount > 0)
                                    <span class="badge bg-primary rounded-pill">{{ $overridesCount }}</span>
                                @endif
                            </button>
                            <!-- زر إعادة تعيين كلمة مرور مالك المتجر للدعم الفوري -->
                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                    data-bs-toggle="modal" data-bs-target="#resetPassModal{{ $store->id }}"
                                    title="{{ __('admin.reset_owner_pass_title') }}">
                                <i class="bi bi-key-fill"></i>
                            </button>
                            <form method="POST" action="{{ route('admin.stores.extend', $store) }}">
                                @csrf
                                <input type="hidden" name="days" value="30">
                                <button class="btn btn-sm btn-outline-success">{{ __('admin.plus_30_days') }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.stores.extend', $store) }}">
                                @csrf
                                <input type="hidden" name="days" value="365">
                                <button class="btn btn-sm btn-outline-primary">{{ __('admin.plus_1_year') }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.stores.toggle', $store) }}">
                                @csrf
                                @if($effStatus === 'suspended')
                                    <button class="btn btn-sm btn-success">
                                        <i class="bi bi-play-fill"></i> {{ __('admin.activate_btn') }}
                                    </button>
                                @else
                                    <input type="hidden" name="suspension_reason" value="{{ __('admin.default_suspend_reason') }}">
                                    <button class="btn btn-sm btn-danger" onclick="return confirm('{{ __('admin.confirm_suspend_store', ['name' => $store->name_ar]) }}');">
                                        <i class="bi bi-power"></i> {{ __('admin.suspend_btn') }}
                                    </button>
                                @endif
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-5 text-muted">{{ __('admin.no_matching_stores') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($stores->hasPages())
        <div class="p-3 border-top">{{ $stores->withQueryString()->links() }}</div>
    @endif
</div>

<!-- نوافذ التحكم الفردي بميزات كل متجر على حدة (Feature Flags Overrides) -->
@foreach($stores as $store)
@php($storeOverrides = is_array($store->feature_overrides) ? $store->feature_overrides : [])
@php($resolvedMap = $store->resolvedFeatures())
<div class="modal fade" id="storeFeaturesModal{{ $store->id }}" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="{{ route('admin.stores.features', $store) }}" class="modal-content border-0 rounded-4 overflow-hidden shadow-lg">
            @csrf
            <div class="modal-header border-0 text-white" style="background: linear-gradient(135deg, #0f172a, #4338ca);">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-toggles2 mx-2"></i> {{ __('admin.store_features_modal_title', ['name' => $store->name_ar]) }}</h5>
                    <small class="text-white-50">{{ __('admin.store_features_modal_sub', ['plan' => $store->plan?->name ?? __('admin.no_plan')]) }}</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex flex-column gap-2">
                    @foreach($availableFeatures as $featureKey => $meta)
                    @php($currentMode = !array_key_exists($featureKey, $storeOverrides) ? 'inherit' : ($storeOverrides[$featureKey] ? 'on' : 'off'))
                    @php($isEffOn = (bool) ($resolvedMap[$featureKey] ?? true))
                    <div class="feature-switch-row flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi {{ $meta['icon'] }} {{ $isEffOn ? 'text-success' : 'text-danger' }} fs-5"></i>
                            <div>
                                <div class="fw-bold small">
                                    {{ $isEn ? ($meta['label_en'] ?? $meta['label_ar']) : $meta['label_ar'] }}
                                    <span class="badge {{ $isEffOn ? 'bg-success bg-opacity-10 text-success' : 'bg-danger bg-opacity-10 text-danger' }} mx-1" style="font-size:0.68rem;">
                                        {{ $isEffOn ? __('admin.feature_on_now') : __('admin.feature_off_now') }}
                                    </span>
                                </div>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ $isEn ? ($meta['desc_en'] ?? $meta['desc_ar']) : $meta['desc_ar'] }}</div>
                            </div>
                        </div>
                        <select name="override_{{ $featureKey }}" class="form-select form-select-sm" style="width: 195px;">
                            <option value="inherit" {{ $currentMode === 'inherit' ? 'selected' : '' }}>{{ __('admin.feature_inherit') }}</option>
                            <option value="on" {{ $currentMode === 'on' ? 'selected' : '' }}>{{ __('admin.feature_force_on') }}</option>
                            <option value="off" {{ $currentMode === 'off' ? 'selected' : '' }}>{{ __('admin.feature_force_off') }}</option>
                        </select>
                    </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">{{ __('admin.close_btn') }}</button>
                <button type="submit" class="btn btn-brand px-4">
                    <i class="bi bi-check2-circle mx-1"></i> {{ __('admin.save_store_features') }}
                </button>
            </div>
        </form>
    </div>
</div>

<!-- نافذة إدارة فروع المتجر وإضافة فرع جديد (حصراً عبر صاحب المنصة) -->
<div class="modal fade" id="storeBranchesModal{{ $store->id }}" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow-lg">
            <div class="modal-header border-0 text-white" style="background: linear-gradient(135deg, #1e1b4b, #0ea5e9);">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-diagram-3-fill mx-2"></i> {{ __('admin.store_branches_modal_title', ['name' => $store->name_ar]) }}</h5>
                    <small class="text-white-50">{{ __('admin.store_branches_modal_sub') }}</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <h6 class="fw-bold mb-2">{{ __('admin.current_branches_count', ['count' => $store->branches->count()]) }}</h6>
                <div class="list-group mb-4">
                    @foreach($store->branches as $br)
                    <div class="list-group-item d-flex align-items-center justify-content-between gap-2">
                        <div>
                            <span class="fw-bold">{{ $isEn && $br->name_en ? $br->name_en : $br->name_ar }}</span>
                            <span class="badge bg-light text-dark border mx-1">{{ $br->code }}</span>
                            @if($br->is_main)
                                <span class="badge bg-success bg-opacity-10 text-success">{{ __('admin.main_branch_badge') }}</span>
                            @endif
                            @if(!$br->is_active)
                                <span class="badge bg-danger bg-opacity-10 text-danger">{{ __('admin.disabled_badge') }}</span>
                            @endif
                            @if($br->phone || $br->address_ar)
                                <div class="small text-muted">{{ $br->phone }} {{ $br->address_ar ? '• ' . $br->address_ar : '' }}</div>
                            @endif
                        </div>
                        @if(!$br->is_main)
                        <form method="POST" action="{{ route('admin.stores.branches.toggle', [$store, $br->id]) }}">
                            @csrf
                            <button class="btn btn-sm {{ $br->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                {{ $br->is_active ? __('admin.disable_btn') : __('admin.enable_btn') }}
                            </button>
                        </form>
                        @endif
                    </div>
                    @endforeach
                </div>

                <div class="p-3 rounded-3 bg-light border">
                    <h6 class="fw-bold text-primary mb-3"><i class="bi bi-plus-circle mx-1"></i> {{ __('admin.create_branch_heading') }}</h6>
                    <form method="POST" action="{{ route('admin.stores.branches.create', $store) }}" class="row g-2">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">{{ __('admin.branch_name_ar') }}</label>
                            <input type="text" name="name_ar" class="form-control form-control-sm" placeholder="{{ __('admin.branch_name_ar_ph') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">{{ __('admin.branch_name_en') }}</label>
                            <input type="text" name="name_en" class="form-control form-control-sm" placeholder="Omdurman Branch">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold">{{ __('admin.branch_phone') }}</label>
                            <input type="text" name="phone" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-bold">{{ __('admin.branch_address') }}</label>
                            <input type="text" name="address_ar" class="form-control form-control-sm">
                        </div>
                        <div class="col-12 text-end mt-2">
                            <button type="submit" class="btn btn-sm btn-brand px-4">
                                <i class="bi bi-plus-lg mx-1"></i> {{ __('admin.create_activate_branch') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- نافذة إعادة تعيين كلمة مرور مالك المتجر (دعم فني فوري) -->
<div class="modal fade" id="resetPassModal{{ $store->id }}" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.stores.reset-password', $store) }}" class="modal-content border-0 rounded-4 overflow-hidden shadow-lg">
            @csrf
            <div class="modal-header border-0 text-white" style="background: linear-gradient(135deg, #334155, #0f172a);">
                <h6 class="modal-title fw-bold mb-0">
                    <i class="bi bi-key-fill mx-1"></i> {{ __('admin.reset_pass_modal_title', ['name' => $store->name_ar]) }}
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <label class="form-label small fw-bold">{{ __('admin.new_owner_password') }}</label>
                <input type="text" name="new_password" class="form-control" minlength="6" placeholder="Store@2026" required>
                <div class="form-text mt-2">{{ __('admin.reset_pass_hint') }}</div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">{{ __('admin.cancel_btn') }}</button>
                <button type="submit" class="btn btn-brand px-4">{{ __('admin.save_new_password') }}</button>
            </div>
        </form>
    </div>
</div>
@endforeach

<!-- نافذة إنشاء متجر جديد مع المالك والفرع الرئيسي وخيار 14 يوم تجريبي -->
<div class="modal fade" id="createStoreModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="{{ route('admin.stores.create') }}" class="modal-content border-0 rounded-4 overflow-hidden shadow-lg">
            @csrf
            <div class="modal-header border-0 text-white" style="background: linear-gradient(135deg, #1e1b4b, #4338ca);">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-shop-window mx-2"></i> {{ __('admin.create_store_modal_title') }}
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('admin.store_name_ar') }}</label>
                        <input type="text" name="store_name_ar" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('admin.store_name_en') }}</label>
                        <input type="text" name="store_name_en" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('admin.owner_name') }}</label>
                        <input type="text" name="owner_name" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('admin.owner_email') }}</label>
                        <input type="email" name="owner_email" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('admin.phone_label') }}</label>
                        <input type="text" name="owner_phone" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('admin.owner_password') }}</label>
                        <input type="password" name="owner_password" class="form-control" minlength="6" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">{{ __('admin.plan_required') }}</label>
                        <select name="plan_id" class="form-select" required>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ number_format((float)$plan->monthly_price, 0) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">{{ __('admin.sub_days_required') }}</label>
                        <input type="number" name="subscription_days" id="newStoreDays" value="30" min="1" class="form-control" required>
                        <div class="d-flex gap-1 mt-1">
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('newStoreDays').value=14">{{ __('admin.trial_14') }}</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('newStoreDays').value=30">{{ __('admin.one_month') }}</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('newStoreDays').value=365">{{ __('admin.one_year') }}</button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">{{ __('admin.grace_period_days') }}</label>
                        <input type="number" name="grace_period_days" value="3" min="0" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">{{ __('admin.cancel_btn') }}</button>
                <button type="submit" class="btn btn-brand px-4">
                    <i class="bi bi-check2-circle mx-1"></i> {{ __('admin.create_store_now') }}
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
