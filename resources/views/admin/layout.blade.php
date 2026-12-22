@php($isEn = app()->getLocale() === 'en')
<!DOCTYPE html>
<html lang="{{ $isEn ? 'en' : 'ar' }}" dir="{{ $isEn ? 'ltr' : 'rtl' }}" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', __('admin.login_heading') . ' - ' . __('admin.app_name'))</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="{{ $isEn ? 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' : 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css' }}" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script>
        // تطبيق الوضع الليلي أو الفاتح المحفوظ قبل رسم الصفحة لمنع أي وميض بصري
        (function () {
            const saved = localStorage.getItem('smart_store_admin_theme') || 'light';
            document.documentElement.setAttribute('data-theme', saved);
        })();
    </script>
    <style>
        /* متغيرات الهوية البصرية الموحدة للوضعين الفاتح والداكن */
        :root {
            --brand-primary: #4f46e5;
            --brand-primary-dark: #3730a3;
            --brand-primary-soft: #eef2ff;
            --surface-bg: #f1f5f9;
            --surface-card: #ffffff;
            --surface-subtle: #f8fafc;
            --topbar-bg: rgba(255, 255, 255, 0.88);
            --border-subtle: #e2e8f0;
            --text-main: #0f172a;
            --text-muted: #64748b;
            --shadow-card: 0 4px 20px rgba(15, 23, 42, 0.04);
        }

        [data-theme="dark"] {
            --brand-primary: #6366f1;
            --brand-primary-dark: #4f46e5;
            --brand-primary-soft: rgba(99, 102, 241, 0.16);
            --surface-bg: #0b1120;
            --surface-card: #131c31;
            --surface-subtle: #19243d;
            --topbar-bg: rgba(19, 28, 49, 0.88);
            --border-subtle: #24324d;
            --text-main: #f1f5f9;
            --text-muted: #94a3b8;
            --shadow-card: 0 6px 24px rgba(2, 6, 23, 0.35);
        }

        body {
            background-color: var(--surface-bg);
            color: var(--text-main);
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
            font-variant-numeric: tabular-nums;
            overflow-x: hidden;
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        .admin-shell { display: flex; min-height: 100vh; }

        .sidebar {
            width: 278px;
            flex-shrink: 0;
            background: linear-gradient(180deg, #090e1f 0%, #16183b 52%, #28246b 100%);
            color: #fff;
            padding: 1.4rem 1.05rem;
            display: flex;
            flex-direction: column;
            box-shadow: 0 0 28px rgba(15, 23, 42, 0.18);
            position: sticky;
            top: 0;
            height: 100vh;
            overflow-y: auto;
        }

        .brand-badge {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
            color: #fff;
            box-shadow: 0 10px 20px rgba(99, 102, 241, 0.38);
            flex-shrink: 0;
        }

        .nav-section-label {
            color: rgba(255, 255, 255, 0.45);
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.4px;
            padding: 0.75rem 0.75rem 0.35rem;
        }

        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.76);
            border-radius: 13px;
            margin-bottom: 5px;
            padding: 10px 14px;
            font-weight: 600;
            font-size: 0.92rem;
            display: flex;
            align-items: center;
            gap: 11px;
            transition: all 0.2s ease;
        }

        .sidebar .nav-link i { font-size: 1.08rem; opacity: 0.92; }

        .sidebar .nav-link:hover {
            background: rgba(255, 255, 255, 0.10);
            color: #fff;
        }

        .sidebar .nav-link.active {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.96), rgba(67, 56, 202, 0.96));
            color: #fff;
            box-shadow: 0 8px 18px rgba(67, 56, 202, 0.42);
        }

        .admin-main { flex-grow: 1; min-width: 0; display: flex; flex-direction: column; }

        .admin-topbar {
            background: var(--topbar-bg);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border-subtle);
            padding: 0.85rem 1.75rem;
            position: sticky;
            top: 0;
            z-index: 1020;
        }

        .live-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10b981;
            display: inline-block;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.20);
        }

        .saas-card {
            background: var(--surface-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            box-shadow: var(--shadow-card);
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .saas-card-hover:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.09);
            border-color: rgba(99, 102, 241, 0.35);
        }

        .icon-box {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            flex-shrink: 0;
        }

        .form-control, .form-select {
            border-radius: 12px;
            border-color: var(--border-subtle);
            background-color: var(--surface-subtle);
            color: var(--text-main);
            padding: 0.58rem 0.9rem;
            font-size: 0.92rem;
        }

        .form-control:focus, .form-select:focus {
            background-color: var(--surface-card);
            color: var(--text-main);
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.14);
        }

        .btn { border-radius: 12px; font-weight: 700; }

        .btn-brand {
            background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%);
            border: none;
            color: #fff;
            box-shadow: 0 8px 16px rgba(67, 56, 202, 0.26);
        }

        .btn-brand:hover {
            background: linear-gradient(135deg, #4338ca 0%, #3730a3 100%);
            color: #fff;
            transform: translateY(-1px);
        }

        .topbar-ctrl-btn {
            height: 38px;
            padding: 0 11px;
            border-radius: 11px;
            border: 1px solid var(--border-subtle);
            background: var(--surface-subtle);
            color: var(--text-main);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-size: 0.82rem;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .topbar-ctrl-btn:hover {
            border-color: var(--brand-primary);
            color: var(--brand-primary);
        }

        .feature-switch-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.65rem 0.9rem;
            border-radius: 12px;
            background: var(--surface-subtle);
            border: 1px solid var(--border-subtle);
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .feature-switch-row:hover { border-color: var(--brand-primary); }
        .form-switch .form-check-input { width: 2.65em; height: 1.35em; cursor: pointer; }
        .form-switch .form-check-input:checked { background-color: var(--brand-primary); border-color: var(--brand-primary); }

        .quota-pill-box {
            background: var(--surface-subtle);
            border: 1px solid var(--border-subtle);
            border-radius: 14px;
            padding: 0.75rem;
        }

        .table {
            --bs-table-bg: transparent;
            --bs-table-color: var(--text-main);
            --bs-table-border-color: var(--border-subtle);
            --bs-table-hover-bg: var(--brand-primary-soft);
            --bs-table-hover-color: var(--text-main);
        }

        .table thead th {
            background: var(--surface-subtle);
            color: var(--text-muted);
            font-weight: 700;
            font-size: 0.82rem;
            border-bottom: 1px solid var(--border-subtle);
            padding: 0.85rem 1rem;
        }

        .table tbody td { padding: 0.95rem 1rem; vertical-align: middle; }

        [data-theme="dark"] .text-dark { color: #f1f5f9 !important; }
        [data-theme="dark"] .text-muted { color: #94a3b8 !important; }
        [data-theme="dark"] .bg-light { background-color: #1e293b !important; color: #e2e8f0 !important; }
        [data-theme="dark"] .border, [data-theme="dark"] .border-bottom, [data-theme="dark"] .border-top {
            border-color: var(--border-subtle) !important;
        }
        [data-theme="dark"] .modal-content {
            background-color: var(--surface-card);
            color: var(--text-main);
            border: 1px solid var(--border-subtle);
        }
        [data-theme="dark"] .btn-light {
            background-color: #1e293b;
            border-color: #334155;
            color: #e2e8f0;
        }
        [data-theme="dark"] .input-group-text {
            background-color: #1e293b;
            border-color: var(--border-subtle);
            color: #cbd5e1;
        }
        [data-theme="dark"] code {
            color: #a5b4fc;
            background-color: #1e293b !important;
        }
        [data-theme="dark"] .bg-white {
            background-color: var(--surface-card) !important;
            color: var(--text-main) !important;
        }
        [data-theme="dark"] .list-group-item {
            background-color: var(--surface-subtle);
            color: var(--text-main);
            border-color: var(--border-subtle);
        }
        [data-theme="dark"] .btn-outline-dark {
            color: #e2e8f0;
            border-color: #475569;
        }
        [data-theme="dark"] .btn-outline-dark:hover {
            background-color: #334155;
            border-color: #64748b;
            color: #fff;
        }
        [data-theme="dark"] .btn-dark {
            background-color: #334155;
            border-color: #475569;
            color: #f8fafc;
        }
        [data-theme="dark"] .modal-footer.bg-light {
            background-color: var(--surface-subtle) !important;
        }
        [data-theme="dark"] .page-link {
            background-color: var(--surface-card);
            border-color: var(--border-subtle);
            color: var(--text-main);
        }
        [data-theme="dark"] .page-item.disabled .page-link {
            background-color: var(--surface-subtle);
            color: var(--text-muted);
        }

        /* ترويسات بطاقات الباقات وتنبيهات الانتظار المتجاوبة مع الوضعين الفاتح والداكن */
        .plan-header-basic { background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); }
        .plan-header-pro { background: linear-gradient(135deg, #eef2ff 0%, #f5f3ff 100%); }
        .plan-header-ent { background: linear-gradient(135deg, #fef3c7 0%, #ede9fe 100%); }
        .pending-header-banner { background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%); }
        .branch-req-banner { background: #eef2ff; }

        [data-theme="dark"] .plan-header-basic { background: linear-gradient(135deg, rgba(148,163,184,0.12) 0%, rgba(100,116,139,0.08) 100%); }
        [data-theme="dark"] .plan-header-pro { background: linear-gradient(135deg, rgba(99,102,241,0.22) 0%, rgba(124,58,237,0.16) 100%); }
        [data-theme="dark"] .plan-header-ent { background: linear-gradient(135deg, rgba(217,119,6,0.22) 0%, rgba(99,102,241,0.20) 100%); }
        [data-theme="dark"] .pending-header-banner { background: linear-gradient(135deg, rgba(245,158,11,0.18) 0%, rgba(217,119,6,0.12) 100%); }
        [data-theme="dark"] .branch-req-banner { background: rgba(99,102,241,0.16); }

        @media (max-width: 991.98px) {
            .sidebar.desktop-sidebar { display: none; }
            .admin-topbar { padding: 0.75rem 1rem; }
        }
    </style>
</head>
<body>
@php($pendingDevicesNavCount = \App\Models\AuthorizedDevice::withoutStoreScope()->where('status', \App\Models\AuthorizedDevice::STATUS_PENDING)->count())
@php($pendingBranchesNavCount = \App\Models\BranchRequest::withoutStoreScope()->where('status', \App\Models\BranchRequest::STATUS_PENDING)->count())

<div class="admin-shell">
    <!-- الشريط الجانبي لسطح المكتب -->
    <aside class="sidebar desktop-sidebar">
        <div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom border-light border-opacity-10">
            <div class="brand-badge">
                <i class="bi bi-cart-check-fill"></i>
            </div>
            <div class="min-w-0">
                <div class="fw-bolder fs-5 lh-1 mb-1">{{ __('admin.app_name') }}</div>
                <span class="badge bg-white bg-opacity-10 text-white fw-semibold" style="font-size: 0.71rem;">
                    {{ __('admin.panel_badge') }}
                </span>
            </div>
        </div>

        <nav class="nav flex-column flex-grow-1">
            <div class="nav-section-label">{{ __('admin.nav_overview') }}</div>
            <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
                <i class="bi bi-grid-1x2-fill"></i>
                <span>{{ __('admin.nav_dashboard') }}</span>
            </a>

            <div class="nav-section-label">{{ __('admin.nav_tenants') }}</div>
            <a class="nav-link {{ request()->routeIs('admin.stores') ? 'active' : '' }}" href="{{ route('admin.stores') }}">
                <i class="bi bi-buildings-fill"></i>
                <span class="flex-grow-1">{{ __('admin.nav_stores') }}</span>
                @if($pendingBranchesNavCount > 0)
                    <span class="badge rounded-pill bg-warning text-dark">{{ $pendingBranchesNavCount }}</span>
                @endif
            </a>
            <a class="nav-link {{ request()->routeIs('admin.devices') ? 'active' : '' }}" href="{{ route('admin.devices') }}">
                <i class="bi bi-phone-flip"></i>
                <span class="flex-grow-1">{{ __('admin.nav_devices') }}</span>
                @if($pendingDevicesNavCount > 0)
                    <span class="badge rounded-pill bg-danger">{{ $pendingDevicesNavCount }}</span>
                @endif
            </a>

            <div class="nav-section-label">{{ __('admin.nav_pricing') }}</div>
            <a class="nav-link {{ request()->routeIs('admin.plans') ? 'active' : '' }}" href="{{ route('admin.plans') }}">
                <i class="bi bi-sliders2-vertical"></i>
                <span>{{ __('admin.nav_plans') }}</span>
            </a>
        </nav>

        <div class="mt-auto pt-3 border-top border-light border-opacity-10">
            <div class="d-flex align-items-center gap-2 mb-3 px-2">
                <div class="rounded-circle bg-white bg-opacity-10 d-flex align-items-center justify-content-center flex-shrink-0" style="width:38px;height:38px;">
                    <i class="bi bi-shield-lock-fill text-warning"></i>
                </div>
                <div class="min-w-0">
                    <div class="small fw-bold text-truncate">{{ auth()->user()?->name }}</div>
                    <div class="text-white-50 text-truncate" style="font-size: 0.72rem;">{{ auth()->user()?->email }}</div>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" class="btn btn-outline-light btn-sm w-100 d-flex align-items-center justify-content-center gap-2 py-2">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>{{ __('admin.logout') }}</span>
                </button>
            </form>
        </div>
    </aside>

    <!-- القائمة الجانبية المتجاوبة للهاتف (Offcanvas) -->
    <div class="offcanvas offcanvas-start text-white" tabindex="-1" id="mobileAdminMenu"
         style="background: linear-gradient(180deg, #090e1f 0%, #16183b 52%, #28246b 100%); max-width: 285px;">
        <div class="offcanvas-header border-bottom border-light border-opacity-10">
            <div class="d-flex align-items-center gap-2">
                <div class="brand-badge" style="width:36px;height:36px;font-size:1rem;"><i class="bi bi-cart-check-fill"></i></div>
                <h6 class="offcanvas-title fw-bold mb-0">{{ __('admin.app_name') }}</h6>
            </div>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column sidebar p-3" style="width:100%;height:auto;background:transparent;box-shadow:none;position:static;">
            <nav class="nav flex-column flex-grow-1">
                <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
                    <i class="bi bi-grid-1x2-fill"></i><span>{{ __('admin.nav_dashboard') }}</span>
                </a>
                <a class="nav-link {{ request()->routeIs('admin.stores') ? 'active' : '' }}" href="{{ route('admin.stores') }}">
                    <i class="bi bi-buildings-fill"></i>
                    <span class="flex-grow-1">{{ __('admin.nav_stores') }}</span>
                    @if($pendingBranchesNavCount > 0)
                        <span class="badge rounded-pill bg-warning text-dark">{{ $pendingBranchesNavCount }}</span>
                    @endif
                </a>
                <a class="nav-link {{ request()->routeIs('admin.devices') ? 'active' : '' }}" href="{{ route('admin.devices') }}">
                    <i class="bi bi-phone-flip"></i>
                    <span class="flex-grow-1">{{ __('admin.nav_devices') }}</span>
                    @if($pendingDevicesNavCount > 0)
                        <span class="badge rounded-pill bg-danger">{{ $pendingDevicesNavCount }}</span>
                    @endif
                </a>
                <a class="nav-link {{ request()->routeIs('admin.plans') ? 'active' : '' }}" href="{{ route('admin.plans') }}">
                    <i class="bi bi-sliders2-vertical"></i><span>{{ __('admin.nav_plans') }}</span>
                </a>
            </nav>
            <form method="POST" action="{{ route('admin.logout') }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-outline-light btn-sm w-100 py-2">{{ __('admin.logout') }}</button>
            </form>
        </div>
    </div>

    <!-- المساحة الرئيسية -->
    <div class="admin-main">
        <header class="admin-topbar d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <button class="btn btn-light border d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileAdminMenu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <div class="fw-bolder fs-6 lh-sm text-truncate">@yield('page_title', __('admin.login_heading'))</div>
                    <div class="text-muted text-truncate" style="font-size: 0.78rem;">@yield('page_subtitle', __('admin.dashboard_subtitle'))</div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <a href="{{ url('/api/health') }}" target="_blank"
                   class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-2 rounded-pill text-decoration-none d-none d-xl-inline-flex align-items-center gap-2">
                    <span class="live-dot"></span>
                    <span>{{ __('admin.server_active') }}</span>
                </a>
                <!-- زر تبديل اللغة الفوري (عربي RTL / إنجليزي LTR) -->
                <a href="{{ route('admin.locale', $isEn ? 'ar' : 'en') }}" class="topbar-ctrl-btn" title="Switch Language">
                    <i class="bi bi-translate text-primary"></i>
                    <span>{{ __('admin.switch_lang') }}</span>
                </a>
                <!-- زر تبديل الوضع الليلي / الفاتح -->
                <button type="button" class="topbar-ctrl-btn" id="themeToggleBtn" onclick="toggleAdminTheme()" title="{{ __('admin.toggle_theme') }}">
                    <i class="bi bi-moon-stars-fill" id="themeToggleIcon"></i>
                </button>
                <a href="{{ route('admin.stores') }}" class="btn btn-sm btn-brand px-3 py-2 d-none d-md-inline-flex align-items-center gap-1">
                    <i class="bi bi-plus-lg"></i>
                    <span>{{ __('admin.new_store') }}</span>
                </a>
            </div>
        </header>

        <main class="p-3 p-md-4 flex-grow-1">
            @if(session('success'))
                <div class="alert alert-success border-0 shadow-sm rounded-4 d-flex align-items-center justify-content-between mb-4" role="alert">
                    <div class="d-flex align-items-center gap-2 fw-semibold">
                        <i class="bi bi-check-circle-fill fs-5"></i>
                        <span>{{ session('success') }}</span>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger border-0 shadow-sm rounded-4 mb-4">
                    <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill mx-1"></i> {{ __('admin.check_inputs') }}</div>
                    <ul class="mb-0 small">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function syncThemeIcon() {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const icon = document.getElementById('themeToggleIcon');
        if (icon) {
            icon.className = isDark ? 'bi bi-sun-fill text-warning' : 'bi bi-moon-stars-fill';
        }
    }

    function toggleAdminTheme() {
        const current = document.documentElement.getAttribute('data-theme') || 'light';
        const next = current === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('smart_store_admin_theme', next);
        syncThemeIcon();
    }

    syncThemeIcon();
</script>
@stack('scripts')
</body>
</html>
