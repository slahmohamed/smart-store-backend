@extends('admin.layout')

@section('title', __('admin.devices_page_title') . ' - ' . __('admin.app_name'))
@section('page_title', __('admin.devices_page_title'))
@section('page_subtitle', __('admin.devices_page_subtitle'))

@section('content')
@php($isEn = app()->getLocale() === 'en')

<!-- بطاقات الإحصائيات السريعة لحالة الأجهزة -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="saas-card p-3 d-flex align-items-center gap-3">
            <div class="icon-box bg-warning bg-opacity-10 text-warning">
                <i class="bi bi-hourglass-split"></i>
            </div>
            <div>
                <div class="text-muted small fw-bold">{{ __('admin.pending_devices_card') }}</div>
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
                <div class="text-muted small fw-bold">{{ __('admin.approved_devices_card') }}</div>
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
                <div class="text-muted small fw-bold">{{ __('admin.revoked_devices_card') }}</div>
                <div class="fs-4 fw-bold text-danger">{{ $stats['revoked'] }}</div>
            </div>
        </div>
    </div>
</div>

<!-- القسم الأول: طلبات الأجهزة الجديدة بانتظار موافقة المطور (Pending Queue) -->
<div class="saas-card overflow-hidden mb-4">
    <div class="p-3 px-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2 pending-header-banner">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-bell-fill text-warning fs-5"></i>
            <h6 class="fw-bold mb-0">{{ __('admin.pending_devices_heading', ['count' => $pendingDevices->count()]) }}</h6>
        </div>
        <span class="small text-muted">{{ __('admin.pending_devices_quota_note') }}</span>
    </div>

    @if($pendingDevices->isEmpty())
        <div class="p-4 text-center text-muted">
            <i class="bi bi-check2-circle fs-2 text-success d-block mb-1"></i>
            {{ __('admin.no_pending_devices') }}
        </div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>{{ __('admin.col_store_plan') }}</th>
                        <th>{{ __('admin.col_device_platform') }}</th>
                        <th>{{ __('admin.col_device_uuid') }}</th>
                        <th>{{ __('admin.col_user') }}</th>
                        <th>{{ __('admin.col_device_quota') }}</th>
                        <th>{{ __('admin.col_action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($pendingDevices as $dev)
                        @php($quota = $storeQuotas[$dev->store_id] ?? ['approved_count' => 0, 'max_devices' => 2, 'exceeded' => false])
                        <tr>
                            <td>
                                <div class="fw-bold">{{ $dev->store?->name_ar ?? __('admin.deleted_store') }}</div>
                                <div class="small text-muted">{{ $dev->store?->plan?->name ?? __('admin.no_plan') }}</div>
                            </td>
                            <td>
                                <div class="fw-bold">
                                    <i class="bi {{ $dev->platform === 'windows' ? 'bi-windows text-primary' : ($dev->platform === 'ios' ? 'bi-apple' : 'bi-android2 text-success') }} mx-1"></i>
                                    {{ $dev->device_name }}
                                </div>
                                <span class="badge bg-light text-dark border small">{{ strtoupper($dev->platform) }}</span>
                            </td>
                            <td>
                                <code class="small bg-light px-2 py-1 rounded">{{ $dev->device_uuid }}</code>
                                <div class="text-muted" style="font-size:0.72rem;">{{ __('admin.requested_at') }} {{ $dev->created_at?->diffForHumans() }}</div>
                            </td>
                            <td>
                                <div class="small fw-semibold">{{ $dev->user?->name ?? '-' }}</div>
                                <div class="text-muted" style="font-size:0.75rem;">{{ $dev->user?->email ?? $dev->user?->phone ?? '' }}</div>
                            </td>
                            <td>
                                <span class="badge rounded-pill px-3 py-2 {{ $quota['exceeded'] ? 'bg-danger bg-opacity-10 text-danger' : 'bg-info bg-opacity-10 text-info' }}">
                                    {{ $quota['approved_count'] }} / {{ $quota['max_devices'] }} {{ __('admin.device_unit') }}
                                </span>
                                @if($quota['exceeded'])
                                    <div class="text-danger mt-1" style="font-size:0.72rem;">{{ __('admin.quota_exceeded_warn') }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <form method="POST" action="{{ route('admin.devices.approve', $dev->id) }}" class="d-inline-flex align-items-center gap-2">
                                        @csrf
                                        @if($quota['exceeded'])
                                            <label class="form-check-label small text-danger d-flex align-items-center gap-1" style="cursor:pointer;">
                                                <input type="checkbox" name="force_override" value="1" class="form-check-input mt-0">
                                                <span>{{ __('admin.override_quota') }}</span>
                                            </label>
                                        @endif
                                        <button type="submit" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-check-lg"></i>
                                            <span>{{ __('admin.approve_activate_btn') }}</span>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.devices.revoke', $dev->id) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('admin.reject_revoke_title') }}">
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
    <div class="p-3 px-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-phone-flip text-primary fs-5"></i>
            <h6 class="fw-bold mb-0">{{ __('admin.managed_devices_heading', ['count' => $managedDevices->total()]) }}</h6>
        </div>
        <span class="small text-muted">{{ __('admin.unbind_hint') }}</span>
    </div>

    @if($managedDevices->isEmpty())
        <div class="p-4 text-center text-muted">{{ __('admin.no_managed_devices') }}</div>
    @else
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>{{ __('admin.col_store') }}</th>
                        <th>{{ __('admin.col_device_platform') }}</th>
                        <th>{{ __('admin.col_device_uuid') }}</th>
                        <th>{{ __('admin.col_status') }}</th>
                        <th>{{ __('admin.col_approved_last_seen') }}</th>
                        <th>{{ __('admin.col_control') }}</th>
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
                                    <i class="bi {{ $dev->platform === 'windows' ? 'bi-windows text-primary' : ($dev->platform === 'ios' ? 'bi-apple' : 'bi-android2 text-success') }} mx-1"></i>
                                    {{ $dev->device_name }}
                                </div>
                                <span class="badge bg-light text-dark border small">{{ strtoupper($dev->platform) }}</span>
                            </td>
                            <td><code class="small bg-light px-2 py-1 rounded">{{ $dev->device_uuid }}</code></td>
                            <td>
                                @if($dev->status === 'approved')
                                    <span class="badge bg-success bg-opacity-10 text-success px-3 py-2 rounded-pill">
                                        <i class="bi bi-check-circle-fill mx-1"></i> {{ __('admin.status_approved') }}
                                    </span>
                                @else
                                    <span class="badge bg-danger bg-opacity-10 text-danger px-3 py-2 rounded-pill">
                                        <i class="bi bi-slash-circle-fill mx-1"></i> {{ __('admin.status_revoked') }}
                                    </span>
                                @endif
                            </td>
                            <td class="small">
                                <div>{{ __('admin.activated_label') }} {{ $dev->approved_at?->format('Y/m/d H:i') ?? '-' }}</div>
                                <div class="text-muted">{{ __('admin.last_seen_label') }} {{ $dev->last_seen_at?->diffForHumans() ?? '-' }}</div>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    @if($dev->status === 'approved')
                                        <form method="POST" action="{{ route('admin.devices.revoke', $dev->id) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-warning d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-pause-circle"></i>
                                                <span>{{ __('admin.revoke_btn') }}</span>
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.devices.approve', $dev->id) }}">
                                            @csrf
                                            <input type="hidden" name="force_override" value="1">
                                            <button type="submit" class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-play-circle"></i>
                                                <span>{{ __('admin.reactivate_btn') }}</span>
                                            </button>
                                        </form>
                                    @endif

                                    <form method="POST" action="{{ route('admin.devices.destroy', $dev->id) }}"
                                          onsubmit="return confirm('{{ __('admin.confirm_unbind_device', ['name' => $dev->device_name]) }}');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1">
                                            <i class="bi bi-trash3"></i>
                                            <span>{{ __('admin.unbind_btn') }}</span>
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
