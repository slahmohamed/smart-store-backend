@extends('admin.layout')

@section('title', 'إدارة الأجهزة المربوطة - المطور العام')
@section('page_title', 'الأجهزة المربوطة والتراخيص العتادية (Devices)')
@section('page_subtitle', 'الموافقة على الأجهزة الجديدة، مراقبة حد الباقة (max_devices)، الإيقاف المؤقت وفك الارتباط')

@section('content')
<!-- بطاقات الإحصائيات السريعة لحالة الأجهزة -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="saas-card p-3 d-flex align-items-center gap-3">
            <div class="icon-box bg-warning bg-opacity-10 text-warning">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <div>
                <div class="text-muted small fw-bold">أجهزة بانتظار التفعيل (Pending)</div>
                <div class="fs-4 fw-bold text-warning">{{ $stats['pending'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="saas-card p-3 d-flex align-items-center gap-3">
            <div class="icon-box bg-success bg-opacity-10 text-success">
                <i class="bi bi-shield-check"></i>
            </div>
            <div>
                <div class="text-muted small fw-bold">أجهزة مفعّلة ونشطة (Approved)</div>
                <div class="fs-4 fw-bold text-success">{{ $stats['approved'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="saas-card p-3 d-flex align-items-center gap-3">
            <div class="icon-box bg-danger bg-opacity-10 text-danger">
                <i class="bi bi-slash-circle"></i>
            </div>
            <div>
                <div class="text-muted small fw-bold">أجهزة موقوفة (Revoked)</div>
                <div class="fs-4 fw-bold text-danger">{{ $stats['revoked'] }}</div>
            </div>
        </div>
    </div>
</div>

<!-- القسم الأول: طلبات الأجهزة الجديدة بانتظار موافقة المطور (Pending Queue) -->
<div class="saas-card overflow-hidden mb-4">
    <div class="p-3 px-4 border-bottom d-flex justify-content-between align-items-center"
         style="background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-bell-fill text-warning fs-5"></i>
            <h6 class="fw-bold mb-0">أجهزة جديدة بانتظار التفعيل ({{ $pendingDevices->count() }})</h6>
        </div>
        <span class="small text-muted">يتحقق النظام تلقائياً من حد max_devices في باقة المتجر قبل التفعيل</span>
    </div>

    @if($pendingDevices->isEmpty())
        <div class="p-4 text-center text-muted">
            <i class="bi bi-check2-circle fs-2 text-success d-block mb-1"></i>
            لا توجد أجهزة جديدة بانتظار الموافقة حالياً.
        </div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>المتجر والباقة</th>
                        <th>الجهاز والمنصة</th>
                        <th>بصمة الجهاز (UUID)</th>
                        <th>المستخدم</th>
                        <th>حصة الأجهزة</th>
                        <th>الإجراء</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($pendingDevices as $dev)
                        @php($quota = $storeQuotas[$dev->store_id] ?? ['approved_count' => 0, 'max_devices' => 2, 'exceeded' => false])
                        <tr>
                            <td>
                                <div class="fw-bold">{{ $dev->store?->name_ar ?? 'متجر محذوف' }}</div>
                                <div class="small text-muted">{{ $dev->store?->plan?->name ?? 'بدون باقة' }}</div>
                            </td>
                            <td>
                                <div class="fw-bold">
                                    <i class="bi {{ $dev->platform === 'windows' ? 'bi-windows text-primary' : ($dev->platform === 'ios' ? 'bi-apple' : 'bi-android2 text-success') }} ms-1"></i>
                                    {{ $dev->device_name }}
                                </div>
                                <span class="badge bg-light text-dark border small">{{ strtoupper($dev->platform) }}</span>
                            </td>
                            <td>
                                <code class="small bg-light px-2 py-1 rounded">{{ $dev->device_uuid }}</code>
                                <div class="text-muted" style="font-size:0.72rem;">طُلب: {{ $dev->created_at?->diffForHumans() }}</div>
                            </td>
                            <td>
                                <div class="small fw-semibold">{{ $dev->user?->name ?? '-' }}</div>
                                <div class="text-muted" style="font-size:0.75rem;">{{ $dev->user?->email ?? $dev->user?->phone ?? '' }}</div>
                            </td>
                            <td>
                                <span class="badge rounded-pill px-3 py-2 {{ $quota['exceeded'] ? 'bg-danger bg-opacity-10 text-danger' : 'bg-info bg-opacity-10 text-info' }}">
                                    {{ $quota['approved_count'] }} / {{ $quota['max_devices'] }} جهاز
                                </span>
                                @if($quota['exceeded'])
                                    <div class="text-danger mt-1" style="font-size:0.72rem;">وصل لحد الباقة!</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <form method="POST" action="{{ route('admin.devices.approve', $dev->id) }}" class="d-inline-flex align-items-center gap-2">
                                        @csrf
                                        @if($quota['exceeded'])
                                            <label class="form-check-label small text-danger d-flex align-items-center gap-1" style="cursor:pointer;">
                                                <input type="checkbox" name="force_override" value="1" class="form-check-input mt-0">
                                                <span>تجاوز الحد</span>
                                            </label>
                                        @endif
                                        <button type="submit" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-check-lg"></i>
                                            <span>موافقة وتفعيل</span>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.devices.revoke', $dev->id) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="رفض وإيقاف">
                                            <i class="bi bi-x-octagon"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<!-- القسم الثاني: الأجهزة المفعّلة والموقوفة (إدارة الإيقاف وفك الارتباط) -->
<div class="saas-card overflow-hidden">
    <div class="p-3 px-4 border-bottom d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-phone-flip text-primary fs-5"></i>
            <h6 class="fw-bold mb-0">الأجهزة المفعّلة والموقوفة ({{ $managedDevices->total() }})</h6>
        </div>
        <span class="small text-muted">استخدم «فك الارتباط» عند تلف أو تبديل هاتف العميل</span>
    </div>

    @if($managedDevices->isEmpty())
        <div class="p-4 text-center text-muted">لا توجد أجهزة مفعّلة أو موقوفة مسجّلة حتى الآن.</div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>المتجر</th>
                        <th>الجهاز والمنصة</th>
                        <th>بصمة الجهاز (UUID)</th>
                        <th>الحالة</th>
                        <th>تاريخ التفعيل / آخر نشاط</th>
                        <th>التحكم</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($managedDevices as $dev)
                        <tr>
                            <td>
                                <div class="fw-bold">{{ $dev->store?->name_ar ?? '-' }}</div>
                                <div class="small text-muted">{{ $dev->user?->name ?? '-' }}</div>
                            </td>
                            <td>
                                <div class="fw-bold">
                                    <i class="bi {{ $dev->platform === 'windows' ? 'bi-windows text-primary' : ($dev->platform === 'ios' ? 'bi-apple' : 'bi-android2 text-success') }} ms-1"></i>
                                    {{ $dev->device_name }}
                                </div>
                                <span class="badge bg-light text-dark border small">{{ strtoupper($dev->platform) }}</span>
                            </td>
                            <td><code class="small bg-light px-2 py-1 rounded">{{ $dev->device_uuid }}</code></td>
                            <td>
                                @if($dev->status === 'approved')
                                    <span class="badge bg-success bg-opacity-10 text-success px-3 py-2 rounded-pill">
                                        <i class="bi bi-check-circle-fill ms-1"></i> مفعّل
                                    </span>
                                @else
                                    <span class="badge bg-danger bg-opacity-10 text-danger px-3 py-2 rounded-pill">
                                        <i class="bi bi-slash-circle-fill ms-1"></i> موقوف (Revoked)
                                    </span>
                                @endif
                            </td>
                            <td class="small">
                                <div>التفعيل: {{ $dev->approved_at?->format('Y/m/d H:i') ?? '-' }}</div>
                                <div class="text-muted">آخر ظهور: {{ $dev->last_seen_at?->diffForHumans() ?? '-' }}</div>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    @if($dev->status === 'approved')
                                        <form method="POST" action="{{ route('admin.devices.revoke', $dev->id) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-warning d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-pause-circle"></i>
                                                <span>إيقاف مؤقت (Revoke)</span>
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.devices.approve', $dev->id) }}">
                                            @csrf
                                            <input type="hidden" name="force_override" value="1">
                                            <button type="submit" class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-play-circle"></i>
                                                <span>إعادة تفعيل</span>
                                            </button>
                                        </form>
                                    @endif

                                    <form method="POST" action="{{ route('admin.devices.destroy', $dev->id) }}"
                                          onsubmit="return confirm('هل أنت متأكد من فك الارتباط وحذف الجهاز ({{ $dev->device_name }})؟');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-trash3"></i>
                                            <span>فك الارتباط (Unbind)</span>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($managedDevices->hasPages())
            <div class="p-3 border-top">
                {{ $managedDevices->links('pagination::bootstrap-5') }}
            </div>
        @endif
    @endif
</div>
@endsection
