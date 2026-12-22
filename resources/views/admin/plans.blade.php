@extends('admin.layout')

@section('title', __('admin.plans_page_title') . ' - ' . __('admin.app_name'))
@section('page_title', __('admin.plans_page_title'))
@section('page_subtitle', __('admin.plans_page_subtitle'))

@section('content')
@php($isEn = app()->getLocale() === 'en')

<!-- شريط عنوان القسم مع زر إضافة باقة جديدة -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill fw-bold">
            <i class="bi bi-layers-fill mx-1"></i> {{ __('admin.plans_count_badge', ['count' => $plans->count()]) }}
        </span>
        <span class="text-muted small">{{ __('admin.plans_customize_hint') }}</span>
    </div>
    <button type="button" class="btn btn-brand px-3 d-inline-flex align-items-center gap-1"
            data-bs-toggle="modal" data-bs-target="#createPlanModal">
        <i class="bi bi-plus-circle-fill"></i>
        <span>{{ __('admin.add_new_plan') }}</span>
    </button>
</div>

<!-- شبكة بطاقات الباقات الاحترافية (3 أعمدة متجاوبة للوضعين الفاتح والداكن) -->
<div class="row g-4 mb-4">
    @foreach($plans as $plan)
    @php($isPro = $plan->slug === 'pro')
    @php($isEnt = $plan->slug === 'enterprise')
    @php($headerClass = $isEnt ? 'plan-header-ent' : ($isPro ? 'plan-header-pro' : 'plan-header-basic'))
    <div class="col-lg-6 col-xxl-4">
        <form method="POST" action="{{ route('admin.plans.update', $plan) }}" class="saas-card saas-card-hover overflow-hidden h-100 d-flex flex-column">
            @csrf

            <!-- ترويسة الباقة -->
            <div class="p-4 border-bottom {{ $headerClass }}">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div class="d-flex align-items-center gap-3">
                        <div class="icon-box {{ ($isPro || $isEnt) ? 'text-white' : 'bg-white text-primary border' }}"
                             style="{{ $isEnt ? 'background: linear-gradient(135deg, #d97706, #4338ca);' : ($isPro ? 'background: linear-gradient(135deg, #4f46e5, #7c3aed);' : '') }}">
                            <i class="bi {{ $isEnt ? 'bi-crown-fill' : ($isPro ? 'bi-gem' : 'bi-shop') }}"></i>
                        </div>
                        <div>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <h6 class="fw-bold mb-0">{{ $plan->name }}</h6>
                                @if($isPro)
                                    <span class="badge rounded-pill text-white px-2 py-1" style="background:#4338ca;font-size:0.68rem;">{{ __('admin.most_popular') }}</span>
                                @elseif($isEnt)
                                    <span class="badge rounded-pill bg-dark text-warning px-2 py-1" style="font-size:0.68rem;">VIP</span>
                                @endif
                            </div>
                            <div class="text-muted small mt-1">
                                <span class="fw-bold text-dark fs-6">{{ number_format((float) $plan->monthly_price, 0) }} {{ __('admin.currency_sdg') }}</span>
                                <span>{{ __('admin.per_month') }}</span>
                            </div>
                        </div>
                    </div>
                    <span class="badge rounded-pill px-2 py-1 fw-bold {{ $plan->stores_count > 0 ? 'bg-primary bg-opacity-10 text-primary' : 'bg-secondary bg-opacity-10 text-secondary' }}">
                        <i class="bi bi-shop mx-1"></i> {{ __('admin.stores_count_badge', ['count' => $plan->stores_count]) }}
                    </span>
                </div>
            </div>

            <!-- جسم إعدادات وحدود الباقة -->
            <div class="p-4 flex-grow-1 d-flex flex-column">
                <div class="row g-2 mb-3">
                    <div class="col-7">
                        <label class="form-label small fw-bold text-muted">{{ __('admin.plan_name_label') }}</label>
                        <input type="text" name="name" value="{{ $plan->name }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-5">
                        <label class="form-label small fw-bold text-muted">{{ __('admin.monthly_price_label') }}</label>
                        <input type="number" step="0.01" name="monthly_price" value="{{ $plan->monthly_price }}" class="form-control form-control-sm fw-bold" required>
                    </div>
                </div>

                <!-- بطاقات الحدود القصوى (Quotas: الفروع، المستخدمون، المنتجات، الأجهزة) -->
                <div class="row g-2 mb-3">
                    <div class="col-6 col-sm-3">
                        <div class="quota-pill-box text-center">
                            <label class="form-label fw-bold text-muted d-block mb-1" style="font-size:0.72rem;">
                                <i class="bi bi-diagram-3 text-primary"></i> {{ __('admin.branches_label') }}
                            </label>
                            <input type="number" name="max_branches" value="{{ $plan->max_branches }}" min="1"
                                   class="form-control form-control-sm fw-bold text-center" required>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="quota-pill-box text-center">
                            <label class="form-label fw-bold text-muted d-block mb-1" style="font-size:0.72rem;">
                                <i class="bi bi-people text-success"></i> {{ __('admin.users_label') }}
                            </label>
                            <input type="number" name="max_users" value="{{ $plan->max_users }}" min="1"
                                   class="form-control form-control-sm fw-bold text-center" required>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="quota-pill-box text-center">
                            <label class="form-label fw-bold text-muted d-block mb-1" style="font-size:0.72rem;">
                                <i class="bi bi-box-seam text-warning"></i> {{ __('admin.products_label') }}
                            </label>
                            <input type="number" name="max_products" value="{{ $plan->max_products }}" min="1"
                                   class="form-control form-control-sm fw-bold text-center" required>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="quota-pill-box text-center">
                            <label class="form-label fw-bold text-muted d-block mb-1" style="font-size:0.72rem;">
                                <i class="bi bi-phone-flip text-danger"></i> {{ __('admin.devices_label') }}
                            </label>
                            <input type="number" name="max_devices" value="{{ $plan->max_devices ?? 2 }}" min="1"
                                   class="form-control form-control-sm fw-bold text-center" required>
                        </div>
                    </div>
                </div>

                <!-- مفاتيح التشغيل/الإيقاف لجميع ميزات المنصة -->
                <div class="small fw-bold text-muted mb-2">
                    <i class="bi bi-toggles mx-1 text-primary"></i> {{ __('admin.plan_features_heading') }}
                </div>
                <div class="d-flex flex-column gap-2 mb-4">
                    @foreach($availableFeatures as $featureKey => $meta)
                    <label class="feature-switch-row mb-0" style="cursor:pointer;">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi {{ $meta['icon'] }} text-primary"></i>
                            <div>
                                <div class="fw-bold lh-sm" style="font-size:0.82rem;">{{ $isEn ? ($meta['label_en'] ?? $meta['label_ar']) : $meta['label_ar'] }}</div>
                                <div class="text-muted" style="font-size:0.7rem;">{{ $isEn ? ($meta['desc_en'] ?? $meta['desc_ar']) : $meta['desc_ar'] }}</div>
                            </div>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input type="checkbox" class="form-check-input" name="feature_{{ $featureKey }}" {{ $plan->hasFeature($featureKey) ? 'checked' : '' }}>
                        </div>
                    </label>
                    @endforeach
                </div>

                <button type="submit" class="btn btn-brand py-2 mt-auto d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-check2-circle"></i>
                    <span>{{ __('admin.save_plan_changes') }}</span>
                </button>
            </div>
        </form>
    </div>
    @endforeach
</div>

<!-- قسم رفع ملف APK جديد ونشر إشعار التحديث للمستخدمين بضغطة زر -->
<form method="POST" action="{{ route('admin.app-config.upload-apk') }}" enctype="multipart/form-data" class="saas-card overflow-hidden mb-4">
    @csrf
    <div class="p-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3"
         style="background: linear-gradient(135deg, #064e3b 0%, #047857 100%); color: #fff;">
        <div class="d-flex align-items-center gap-3">
            <div class="icon-box bg-white bg-opacity-10 text-white">
                <i class="bi bi-cloud-arrow-up-fill"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-1">{{ __('admin.upload_apk_title') }}</h5>
                <p class="text-white-50 small mb-0">{{ __('admin.upload_apk_desc') }}</p>
            </div>
        </div>
        @if(!empty($apkFileName))
            <span class="badge bg-white text-dark px-3 py-2 rounded-pill fw-bold">
                <i class="bi bi-android2 text-success mx-1"></i>
                {{ $apkFileName }} @if(!empty($apkSizeMb)) ({{ $apkSizeMb }} MB) @endif
            </span>
        @endif
    </div>
    <div class="p-4">
        <div class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-bold text-muted">{{ __('admin.choose_apk_file') }}</label>
                <input type="file" name="apk_file" accept=".apk,application/vnd.android.package-archive" class="form-control" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold text-muted">{{ __('admin.new_release_version') }}</label>
                <input type="text" name="release_version" value="{{ $latestAppVersion }}" class="form-control fw-bold" placeholder="1.1.0" required>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-bold text-muted">{{ __('admin.update_notes_label') }}</label>
                <input type="text" name="update_message_ar" value="{{ $updateMessageAr }}" class="form-control" placeholder="{{ __('admin.update_notes_ph') }}">
            </div>
            <div class="col-md-8">
                <label class="feature-switch-row mb-0" style="cursor:pointer;">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-shield-exclamation text-danger fs-5"></i>
                        <div>
                            <div class="fw-bold small">{{ __('admin.make_force_update') }}</div>
                            <div class="text-muted" style="font-size:0.74rem;">{{ __('admin.make_force_update_desc') }}</div>
                        </div>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input type="checkbox" class="form-check-input" name="is_mandatory" value="1">
                    </div>
                </label>
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-success w-100 py-2 fw-bold d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-rocket-takeoff-fill"></i>
                    <span>{{ __('admin.upload_and_publish') }}</span>
                </button>
            </div>
        </div>
        @if(!empty($apkUploadedAt))
            <div class="small text-muted mt-3">
                <i class="bi bi-clock-history mx-1"></i> {{ __('admin.last_uploaded') }} <strong>{{ $apkUploadedAt }}</strong> •
                {{ __('admin.direct_download_link') }} <a href="{{ url('/api/app-download') }}" target="_blank" class="fw-bold">{{ url('/api/app-download') }}</a>
            </div>
        @endif
    </div>
</form>

<!-- قسم التحكم بإصدار التطبيق والتحديث الإجباري (Force Update) -->
<form method="POST" action="{{ route('admin.app-config.update') }}" class="saas-card overflow-hidden">
    @csrf
    <div class="p-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3"
         style="background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%); color: #fff;">
        <div class="d-flex align-items-center gap-3">
            <div class="icon-box bg-white bg-opacity-10 text-white">
                <i class="bi bi-phone-vibrate-fill"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-1">{{ __('admin.force_update_title') }}</h5>
                <p class="text-white-50 small mb-0">{{ __('admin.force_update_desc') }}</p>
            </div>
        </div>
        <span class="badge bg-warning text-dark px-3 py-2 rounded-pill fw-bold">
            <i class="bi bi-shield-check mx-1"></i> {{ __('admin.current_min_version', ['ver' => $minAppVersion]) }}
        </span>
    </div>

    <div class="p-4">
        <div class="row g-4 align-items-start">
            <div class="col-lg-8">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">{{ __('admin.min_app_version_label') }}</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-lock-fill text-danger"></i></span>
                            <input type="text" name="min_app_version" id="minVersionInput" value="{{ $minAppVersion }}" class="form-control fw-bold" required>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-muted">{{ __('admin.latest_app_version_label') }}</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-stars text-success"></i></span>
                            <input type="text" name="latest_app_version" value="{{ $latestAppVersion }}" class="form-control fw-bold" required>
                        </div>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-bold text-muted">{{ __('admin.update_url_label') }}</label>
                        <input type="text" name="update_url" value="{{ $updateUrl }}" class="form-control" placeholder="https://smart-store-backend-m68n.onrender.com/api/app-download">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-bold text-muted">{{ __('admin.support_phone_label') }}</label>
                        <input type="text" name="support_phone" value="{{ $supportPhone }}" class="form-control" placeholder="+249912345678">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold text-muted">{{ __('admin.update_message_label') }}</label>
                        <textarea name="update_message_ar" id="updateMsgInput" rows="2" class="form-control">{{ $updateMessageAr }}</textarea>
                    </div>
                </div>
                <div class="mt-4">
                    <button type="submit" class="btn btn-dark px-4 py-2 d-inline-flex align-items-center gap-2">
                        <i class="bi bi-cloud-check-fill"></i>
                        <span>{{ __('admin.save_version_settings') }}</span>
                    </button>
                </div>
            </div>

            <!-- معاينة فورية لنافذة التحديث على الهاتف -->
            <div class="col-lg-4">
                <div class="p-3 rounded-4 border bg-light text-center">
                    <div class="small fw-bold text-muted mb-2"><i class="bi bi-phone mx-1"></i> {{ __('admin.phone_preview_title') }}</div>
                    <div class="bg-white rounded-4 p-3 shadow-sm border">
                        <div class="mx-auto mb-2 d-flex align-items-center justify-content-center rounded-circle"
                             style="width:48px;height:48px;background:rgba(79,70,229,0.12);color:#6366f1;">
                            <i class="bi bi-arrow-down-circle-fill fs-4"></i>
                        </div>
                        <div class="fw-bold small mb-1">{{ __('admin.phone_preview_heading') }}</div>
                        <p class="text-muted mb-2" id="previewUpdateMsg" style="font-size: 0.76rem; line-height: 1.5;">
                            {{ $updateMessageAr ?: __('admin.phone_preview_default_msg') }}
                        </p>
                        <div class="badge bg-primary bg-opacity-10 text-primary mb-2 px-2 py-1" id="previewMinVer" style="font-size:0.72rem;">
                            {{ __('admin.phone_preview_required') }}{{ $minAppVersion }}
                        </div>
                        <div class="btn btn-brand btn-sm w-100 disabled" style="opacity:.95;">{{ __('admin.update_now_btn') }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- نافذة إضافة باقة اشتراك جديدة مخصصة -->
<div class="modal fade" id="createPlanModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="{{ route('admin.plans.create') }}" class="modal-content border-0 rounded-4 overflow-hidden shadow-lg">
            @csrf
            <div class="modal-header border-0 text-white" style="background: linear-gradient(135deg, #1e1b4b, #4338ca);">
                <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle-fill mx-2"></i> {{ __('admin.create_plan_modal_title') }}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3 mb-3">
                    <div class="col-md-7">
                        <label class="form-label small fw-bold">{{ __('admin.new_plan_name') }}</label>
                        <input type="text" name="name" class="form-control" placeholder="{{ __('admin.new_plan_name_ph') }}" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-bold">{{ __('admin.monthly_price_sdg') }}</label>
                        <input type="number" step="0.01" name="monthly_price" value="80000" min="0" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('admin.max_branches_label') }}</label>
                        <input type="number" name="max_branches" value="2" min="1" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('admin.max_users_label') }}</label>
                        <input type="number" name="max_users" value="8" min="1" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('admin.max_products_label') }}</label>
                        <input type="number" name="max_products" value="2000" min="1" class="form-control" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('admin.max_devices_label') }}</label>
                        <input type="number" name="max_devices" value="3" min="1" class="form-control" required>
                    </div>
                </div>
                <div class="small fw-bold text-muted mb-2">{{ __('admin.select_plan_features') }}</div>
                <div class="d-flex flex-column gap-2">
                    @foreach($availableFeatures as $featureKey => $meta)
                    <label class="feature-switch-row mb-0" style="cursor:pointer;">
                        <div class="d-flex align-items-center gap-2">
                            <i class="bi {{ $meta['icon'] }} text-primary"></i>
                            <span class="fw-bold small">{{ $isEn ? ($meta['label_en'] ?? $meta['label_ar']) : $meta['label_ar'] }}</span>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input type="checkbox" class="form-check-input" name="feature_{{ $featureKey }}" checked>
                        </div>
                    </label>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">{{ __('admin.cancel_btn') }}</button>
                <button type="submit" class="btn btn-brand px-4">{{ __('admin.create_plan_btn') }}</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const minVerEl = document.getElementById('minVersionInput');
    const msgEl = document.getElementById('updateMsgInput');
    const requiredPrefix = @json(__('admin.phone_preview_required'));
    const defaultPreviewMsg = @json(__('admin.phone_preview_default_msg'));
    if (minVerEl) {
        minVerEl.addEventListener('input', () => {
            document.getElementById('previewMinVer').textContent = requiredPrefix + (minVerEl.value || '1.0.0');
        });
    }
    if (msgEl) {
        msgEl.addEventListener('input', () => {
            document.getElementById('previewUpdateMsg').textContent = msgEl.value || defaultPreviewMsg;
        });
    }
</script>
@endpush
