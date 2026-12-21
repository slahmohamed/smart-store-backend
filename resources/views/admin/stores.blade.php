@extends('admin.layout')

@section('title', 'إدارة المتاجر والاشتراكات - المطور العام')
@section('page_title', 'إدارة المتاجر والاشتراكات')
@section('page_subtitle', 'إنشاء المتاجر، التحكم الفردي بميزات كل متجر، تمديد الاشتراك، والإيقاف الفوري')

@section('content')
<!-- شريط البحث والفلترة وزر الإنشاء -->
<div class="saas-card p-3 mb-4">
    <form method="GET" action="{{ route('admin.stores') }}" class="row g-2 align-items-center">
        <div class="col-md-5">
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                <input type="text" name="search" value="{{ $search }}" class="form-control border-start-0" placeholder="ابحث باسم المتجر أو البريد أو الهاتف...">
            </div>
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select">
                <option value="">كل حالات الاشتراك</option>
                <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>نشط</option>
                <option value="suspended" {{ $statusFilter === 'suspended' ? 'selected' : '' }}>موقوف</option>
                <option value="expired" {{ $statusFilter === 'expired' ? 'selected' : '' }}>منتهي</option>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-funnel ms-1"></i> تصفية</button>
        </div>
        <div class="col-md-2">
            <button type="button" class="btn btn-brand w-100" data-bs-toggle="modal" data-bs-target="#createStoreModal">
                <i class="bi bi-plus-lg ms-1"></i> متجر جديد
            </button>
        </div>
    </form>
</div>

<!-- قسم طلبات فتح الفروع الجديدة المرسلة من أصحاب المتاجر -->
@if($pendingBranchRequests->isNotEmpty())
<div id="branch-requests" class="saas-card mb-4 overflow-hidden border-primary">
    <div class="p-3 d-flex align-items-center justify-content-between" style="background: #eef2ff;">
        <div class="fw-bold text-primary d-flex align-items-center gap-2">
            <i class="bi bi-diagram-3-fill fs-5"></i>
            <span>طلبات فتح فروع جديدة بانتظار موافقتك ({{ $pendingBranchRequests->count() }})</span>
        </div>
        <span class="badge bg-primary rounded-pill">حصر إنشاء الفروع بيد صاحب المنصة</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>المتجر والباقة</th>
                    <th>الفرع المطلوب</th>
                    <th>ملاحظات المالك</th>
                    <th>تاريخ الطلب</th>
                    <th class="text-end">قرار الإدارة</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pendingBranchRequests as $req)
                <tr>
                    <td>
                        <div class="fw-bold">{{ $req->store?->name_ar ?? '-' }}</div>
                        <small class="text-muted">{{ $req->store?->plan?->name ?? 'بدون باقة' }} • {{ $req->requester?->name ?? '-' }}</small>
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
                                <button class="btn btn-sm btn-success" onclick="return confirm('الموافقة وإنشاء الفرع ({{ $req->name_ar }}) لمتجر ({{ $req->store?->name_ar }}) فوراً؟');">
                                    <i class="bi bi-check-lg ms-1"></i> موافقة وإنشاء
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.branch-requests.reject', $req->id) }}">
                                @csrf
                                <input type="hidden" name="admin_notes" value="يرجى التواصل مع إدارة المنصة لترقية الباقة وتفعيل فرع إضافي.">
                                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('رفض طلب فتح الفرع ({{ $req->name_ar }})؟');">
                                    <i class="bi bi-x-lg"></i> رفض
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
                    <th>المتجر</th>
                    <th>الباقة واستهلاك الحدود</th>
                    <th>الاشتراك والسماح</th>
                    <th>الحالة</th>
                    <th>الإجراءات والتحكم بالميزات</th>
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
                        <div class="fw-bold fs-6">{{ $store->name_ar }}</div>
                        <div class="small text-muted">
                            <i class="bi bi-envelope ms-1"></i>{{ $store->email ?? '-' }}
                            @if($store->phone)
                                <span class="mx-1">•</span><i class="bi bi-telephone ms-1"></i>{{ $store->phone }}
                            @endif
                        </div>
                        @if($store->suspension_reason)
                            <div class="badge bg-danger bg-opacity-10 text-danger mt-1 fw-normal">
                                <i class="bi bi-info-circle ms-1"></i> {{ $store->suspension_reason }}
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
                            <button class="btn btn-sm btn-outline-primary">تحديث</button>
                        </form>
                        <div class="d-flex flex-wrap gap-1" style="font-size: 0.74rem;">
                            <span class="badge bg-light text-dark border">فروع: {{ $store->branches_count }}/{{ $maxB }}</span>
                            <span class="badge bg-light text-dark border">مستخدمون: {{ $store->users_count }}/{{ $maxU }}</span>
                            <span class="badge bg-light text-dark border">منتجات: {{ $store->products_count }}/{{ $maxP }}</span>
                        </div>
                    </td>
                    <td>
                        <div class="fw-bold">{{ $store->subscription_ends_at?->toDateString() ?? 'مفتوح' }}</div>
                        <small class="text-muted">فترة سماح: {{ $store->grace_period_days ?? 3 }} أيام</small>
                    </td>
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
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <!-- زر إدارة فروع المتجر وإنشاء فرع جديد بواسطة صاحب المنصة فقط -->
                            <button type="button" class="btn btn-sm btn-outline-primary"
                                    data-bs-toggle="modal" data-bs-target="#storeBranchesModal{{ $store->id }}">
                                <i class="bi bi-diagram-3 ms-1"></i>
                                الفروع
                                <span class="badge bg-primary rounded-pill">{{ $store->branches_count }}</span>
                            </button>
                            <!-- زر التحكم الفردي بميزات هذا المتجر فقط -->
                            <button type="button" class="btn btn-sm btn-outline-dark"
                                    data-bs-toggle="modal" data-bs-target="#storeFeaturesModal{{ $store->id }}">
                                <i class="bi bi-toggles2 ms-1"></i>
                                الميزات
                                @if($overridesCount > 0)
                                    <span class="badge bg-primary rounded-pill">{{ $overridesCount }}</span>
                                @endif
                            </button>
                            <!-- زر إعادة تعيين كلمة مرور مالك المتجر للدعم الفوري -->
                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                    data-bs-toggle="modal" data-bs-target="#resetPassModal{{ $store->id }}"
                                    title="إعادة تعيين كلمة مرور المالك">
                                <i class="bi bi-key-fill"></i>
                            </button>
                            <form method="POST" action="{{ route('admin.stores.extend', $store) }}">
                                @csrf
                                <input type="hidden" name="days" value="30">
                                <button class="btn btn-sm btn-outline-success">+30 يوم</button>
                            </form>
                            <form method="POST" action="{{ route('admin.stores.extend', $store) }}">
                                @csrf
                                <input type="hidden" name="days" value="365">
                                <button class="btn btn-sm btn-outline-primary">+سنة</button>
                            </form>
                            <form method="POST" action="{{ route('admin.stores.toggle', $store) }}">
                                @csrf
                                @if($effStatus === 'suspended')
                                    <button class="btn btn-sm btn-success">
                                        <i class="bi bi-play-fill"></i> تفعيل
                                    </button>
                                @else
                                    <input type="hidden" name="suspension_reason" value="تم الإيقاف المؤقت من الإدارة لحين التجديد">
                                    <button class="btn btn-sm btn-danger" onclick="return confirm('هل أنت متأكد من إيقاف المتجر ({{ $store->name_ar }}) فوراً؟ سيستلم التطبيق رمز 402.');">
                                        <i class="bi bi-power"></i> إيقاف
                                    </button>
                                @endif
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-5 text-muted">لا توجد متاجر مطابقة للبحث</td></tr>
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
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-toggles2 ms-2"></i> تحكم الميزات الفردي — {{ $store->name_ar }}</h5>
                    <small class="text-white-50">الباقة الحالية: {{ $store->plan?->name ?? 'بدون باقة' }} — يمكنك فتح أو قفل أي ميزة لهذا المتجر وحده</small>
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
                                    {{ $meta['label_ar'] }}
                                    <span class="badge {{ $isEffOn ? 'bg-success bg-opacity-10 text-success' : 'bg-danger bg-opacity-10 text-danger' }} me-1" style="font-size:0.68rem;">
                                        {{ $isEffOn ? 'مفعّلة حالياً' : 'مطفأة حالياً' }}
                                    </span>
                                </div>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ $meta['desc_ar'] }}</div>
                            </div>
                        </div>
                        <select name="override_{{ $featureKey }}" class="form-select form-select-sm" style="width: 175px;">
                            <option value="inherit" {{ $currentMode === 'inherit' ? 'selected' : '' }}>حسب الباقة (افتراضي)</option>
                            <option value="on" {{ $currentMode === 'on' ? 'selected' : '' }}>تشغيل إجباري (ON)</option>
                            <option value="off" {{ $currentMode === 'off' ? 'selected' : '' }}>إيقاف إجباري (OFF)</option>
                        </select>
                    </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">إغلاق</button>
                <button type="submit" class="btn btn-brand px-4">
                    <i class="bi bi-check2-circle ms-1"></i> حفظ ميزات المتجر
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
                    <h5 class="modal-title fw-bold mb-0"><i class="bi bi-diagram-3-fill ms-2"></i> فروع المتجر — {{ $store->name_ar }}</h5>
                    <small class="text-white-50">إنشاء الفروع الجديدة وتفعيلها يتم حصراً عبر صاحب المنصة</small>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <h6 class="fw-bold mb-2">الفروع الحالية ({{ $store->branches->count() }})</h6>
                <div class="list-group mb-4">
                    @foreach($store->branches as $br)
                    <div class="list-group-item d-flex align-items-center justify-content-between gap-2">
                        <div>
                            <span class="fw-bold">{{ $br->name_ar }}</span>
                            <span class="badge bg-light text-dark border me-1">{{ $br->code }}</span>
                            @if($br->is_main)
                                <span class="badge bg-success bg-opacity-10 text-success">رئيسي</span>
                            @endif
                            @if(!$br->is_active)
                                <span class="badge bg-danger bg-opacity-10 text-danger">معطّل</span>
                            @endif
                            @if($br->phone || $br->address_ar)
                                <div class="small text-muted">{{ $br->phone }} {{ $br->address_ar ? '• ' . $br->address_ar : '' }}</div>
                            @endif
                        </div>
                        @if(!$br->is_main)
                        <form method="POST" action="{{ route('admin.stores.branches.toggle', [$store, $br->id]) }}">
                            @csrf
                            <button class="btn btn-sm {{ $br->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                {{ $br->is_active ? 'تعطيل' : 'تفعيل' }}
                            </button>
                        </form>
                        @endif
                    </div>
                    @endforeach
                </div>

                <div class="p-3 rounded-3 bg-light border">
                    <h6 class="fw-bold text-primary mb-3"><i class="bi bi-plus-circle ms-1"></i> إنشاء فرع جديد لهذا المتجر</h6>
                    <form method="POST" action="{{ route('admin.stores.branches.create', $store) }}" class="row g-2">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">اسم الفرع (عربي) *</label>
                            <input type="text" name="name_ar" class="form-control form-control-sm" placeholder="مثال: فرع أمدرمان" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">اسم الفرع (إنجليزي)</label>
                            <input type="text" name="name_en" class="form-control form-control-sm" placeholder="Omdurman Branch">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold">هاتف الفرع</label>
                            <input type="text" name="phone" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label small fw-bold">العنوان</label>
                            <input type="text" name="address_ar" class="form-control form-control-sm">
                        </div>
                        <div class="col-12 text-end mt-2">
                            <button type="submit" class="btn btn-sm btn-brand px-4">
                                <i class="bi bi-plus-lg ms-1"></i> إنشاء وتفعيل الفرع فوراً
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
                    <i class="bi bi-key-fill ms-1"></i> إعادة تعيين كلمة مرور مالك: {{ $store->name_ar }}
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <label class="form-label small fw-bold">كلمة المرور الجديدة للمالك (6 أحرف على الأقل) *</label>
                <input type="text" name="new_password" class="form-control" minlength="6" placeholder="مثال: Store@2026" required>
                <div class="form-text mt-2">سيتم تحديث كلمة مرور حساب مالك المتجر فوراً ليتمكن من تسجيل الدخول.</div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">إلغاء</button>
                <button type="submit" class="btn btn-brand px-4">حفظ كلمة المرور الجديدة</button>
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
                    <i class="bi bi-shop-window ms-2"></i> إنشاء متجر جديد (مع المالك والفرع الرئيسي)
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">اسم المتجر (عربي) *</label>
                        <input type="text" name="store_name_ar" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">اسم المتجر (إنجليزي)</label>
                        <input type="text" name="store_name_en" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">اسم مالك المتجر *</label>
                        <input type="text" name="owner_name" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">بريد المالك (لتسجيل الدخول) *</label>
                        <input type="email" name="owner_email" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">رقم الهاتف</label>
                        <input type="text" name="owner_phone" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">كلمة مرور المالك *</label>
                        <input type="password" name="owner_password" class="form-control" minlength="6" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">الباقة *</label>
                        <select name="plan_id" class="form-select" required>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ number_format((float)$plan->monthly_price, 0) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">مدة الاشتراك (أيام) *</label>
                        <input type="number" name="subscription_days" id="newStoreDays" value="30" min="1" class="form-control" required>
                        <div class="d-flex gap-1 mt-1">
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('newStoreDays').value=14">14 تجريبي</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('newStoreDays').value=30">شهر</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="document.getElementById('newStoreDays').value=365">سنة</button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">فترة السماح (أيام)</label>
                        <input type="number" name="grace_period_days" value="3" min="0" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light border-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">إلغاء</button>
                <button type="submit" class="btn btn-brand px-4">
                    <i class="bi bi-check2-circle ms-1"></i> إنشاء المتجر الآن
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
