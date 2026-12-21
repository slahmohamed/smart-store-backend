<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'لوحة تحكم المطور - المتجر الذكي')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --brand-primary: #4338ca;
            --brand-primary-dark: #312e81;
            --brand-primary-soft: #eef2ff;
            --surface-bg: #f4f6fb;
            --surface-card: #ffffff;
            --border-subtle: #e5e7eb;
            --text-main: #0f172a;
            --text-muted: #64748b;
        }

        body {
            background-color: var(--surface-bg);
            color: var(--text-main);
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
            overflow-x: hidden;
        }

        /* الشريط الجانبي الاحترافي للمطور العام */
        .admin-shell {
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            width: 270px;
            flex-shrink: 0;
            background: linear-gradient(180deg, #111827 0%, #1e1b4b 55%, #312e81 100%);
            color: #fff;
            padding: 1.5rem 1.1rem;
            display: flex;
            flex-direction: column;
            box-shadow: -4px 0 24px rgba(15, 23, 42, 0.12);
        }

        .brand-badge {
            width: 44px;
            height: 44px;
            border-radius: 13px;
            background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            color: #fff;
            box-shadow: 0 8px 18px rgba(99, 102, 241, 0.35);
        }

        .sidebar .nav-link {
            color: rgba(255, 255, 255, 0.78);
            border-radius: 12px;
            margin-bottom: 6px;
            padding: 11px 14px;
            font-weight: 600;
            font-size: 0.94rem;
            display: flex;
            align-items: center;
            gap: 11px;
            transition: all 0.2s ease;
        }

        .sidebar .nav-link i {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .sidebar .nav-link:hover {
            background: rgba(255, 255, 255, 0.10);
            color: #fff;
            transform: translateX(-2px);
        }

        .sidebar .nav-link.active {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.95), rgba(67, 56, 202, 0.95));
            color: #fff;
            box-shadow: 0 6px 16px rgba(67, 56, 202, 0.38);
        }

        /* المحتوى والشريط العلوي */
        .admin-main {
            flex-grow: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }

        .admin-topbar {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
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
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.18);
        }

        /* البطاقات والعناصر التفاعلية */
        .saas-card {
            background: var(--surface-card);
            border: 1px solid var(--border-subtle);
            border-radius: 18px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.04);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .saas-card-hover:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 28px rgba(15, 23, 42, 0.07);
        }

        .icon-box {
            width: 46px;
            height: 46px;
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            flex-shrink: 0;
        }

        .form-control, .form-select {
            border-radius: 11px;
            border-color: #d8dee9;
            padding: 0.55rem 0.85rem;
            font-size: 0.92rem;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 4px rgba(67, 56, 202, 0.12);
        }

        .btn {
            border-radius: 11px;
            font-weight: 700;
        }

        .btn-brand {
            background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%);
            border: none;
            color: #fff;
            box-shadow: 0 6px 14px rgba(67, 56, 202, 0.24);
        }

        .btn-brand:hover {
            background: linear-gradient(135deg, #4338ca 0%, #3730a3 100%);
            color: #fff;
            transform: translateY(-1px);
        }

        .feature-switch-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.65rem 0.9rem;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #eef2f6;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .feature-switch-row:hover {
            background: #f1f5ff;
            border-color: #dbe4ff;
        }

        .form-switch .form-check-input {
            width: 2.65em;
            height: 1.35em;
            cursor: pointer;
        }

        .form-switch .form-check-input:checked {
            background-color: var(--brand-primary);
            border-color: var(--brand-primary);
        }

        .quota-pill-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 0.75rem;
        }

        .table thead th {
            background: #f8fafc;
            color: var(--text-muted);
            font-weight: 700;
            font-size: 0.83rem;
            border-bottom: 1px solid var(--border-subtle);
            padding: 0.85rem 1rem;
        }

        .table tbody td {
            padding: 0.95rem 1rem;
            vertical-align: middle;
        }

        @media (max-width: 991.98px) {
            .sidebar.desktop-sidebar { display: none; }
            .admin-topbar { padding: 0.75rem 1rem; }
        }
    </style>
</head>
<body>
<div class="admin-shell">
    <!-- الشريط الجانبي لسطح المكتب -->
    <aside class="sidebar desktop-sidebar">
        <div class="d-flex align-items-center gap-3 mb-4 pb-3 border-bottom border-light border-opacity-10">
            <div class="brand-badge">
                <i class="bi bi-cart-check-fill"></i>
            </div>
            <div>
                <div class="fw-bold fs-5 lh-1 mb-1">المتجر الذكي</div>
                <span class="badge bg-white bg-opacity-10 text-white fw-semibold" style="font-size: 0.72rem;">
                    Super Admin Panel
                </span>
            </div>
        </div>

        <div class="text-white-50 small fw-bold px-2 mb-2" style="font-size: 0.75rem;">إدارة المنصة</div>
        <nav class="nav flex-column flex-grow-1">
            <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
                <i class="bi bi-grid-1x2-fill"></i>
                <span>لوحة الإحصائيات</span>
            </a>
            <a class="nav-link {{ request()->routeIs('admin.stores') ? 'active' : '' }}" href="{{ route('admin.stores') }}">
                <i class="bi bi-buildings-fill"></i>
                <span>المتاجر والاشتراكات</span>
            </a>
            @php($pendingDevicesNavCount = \App\Models\AuthorizedDevice::withoutStoreScope()->where('status', \App\Models\AuthorizedDevice::STATUS_PENDING)->count())
            <a class="nav-link {{ request()->routeIs('admin.devices') ? 'active' : '' }}" href="{{ route('admin.devices') }}">
                <i class="bi bi-phone-flip"></i>
                <span class="flex-grow-1">الأجهزة المربوطة (Devices)</span>
                @if($pendingDevicesNavCount > 0)
                    <span class="badge rounded-pill bg-danger">{{ $pendingDevicesNavCount }}</span>
                @endif
            </a>
            <a class="nav-link {{ request()->routeIs('admin.plans') ? 'active' : '' }}" href="{{ route('admin.plans') }}">
                <i class="bi bi-sliders2-vertical"></i>
                <span>الباقات وإصدار التطبيق</span>
            </a>
        </nav>

        <div class="mt-auto pt-3 border-top border-light border-opacity-10">
            <div class="d-flex align-items-center gap-2 mb-3 px-2">
                <div class="rounded-circle bg-white bg-opacity-10 d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                    <i class="bi bi-shield-lock-fill text-warning"></i>
                </div>
                <div class="min-w-0">
                    <div class="small fw-bold text-truncate">{{ auth()->user()?->name }}</div>
                    <div class="text-white-50 text-truncate" style="font-size: 0.73rem;">{{ auth()->user()?->email }}</div>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" class="btn btn-outline-light btn-sm w-100 d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>تسجيل الخروج</span>
                </button>
            </form>
        </div>
    </aside>

    <!-- القائمة الجانبية المتجاوبة للهاتف (Offcanvas) -->
    <div class="offcanvas offcanvas-start text-white" tabindex="-1" id="mobileAdminMenu"
         style="background: linear-gradient(180deg, #111827 0%, #1e1b4b 55%, #312e81 100%); max-width: 280px;">
        <div class="offcanvas-header border-bottom border-light border-opacity-10">
            <div class="d-flex align-items-center gap-2">
                <div class="brand-badge" style="width:36px;height:36px;font-size:1rem;"><i class="bi bi-cart-check-fill"></i></div>
                <h6 class="offcanvas-title fw-bold mb-0">المتجر الذكي — المطور</h6>
            </div>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column sidebar p-3" style="width:100%;background:transparent;box-shadow:none;">
            <nav class="nav flex-column flex-grow-1">
                <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
                    <i class="bi bi-grid-1x2-fill"></i><span>لوحة الإحصائيات</span>
                </a>
                <a class="nav-link {{ request()->routeIs('admin.stores') ? 'active' : '' }}" href="{{ route('admin.stores') }}">
                    <i class="bi bi-buildings-fill"></i><span>المتاجر والاشتراكات</span>
                </a>
                <a class="nav-link {{ request()->routeIs('admin.devices') ? 'active' : '' }}" href="{{ route('admin.devices') }}">
                    <i class="bi bi-phone-flip"></i><span>الأجهزة المربوطة (Devices)</span>
                </a>
                <a class="nav-link {{ request()->routeIs('admin.plans') ? 'active' : '' }}" href="{{ route('admin.plans') }}">
                    <i class="bi bi-sliders2-vertical"></i><span>الباقات وإصدار التطبيق</span>
                </a>
            </nav>
            <form method="POST" action="{{ route('admin.logout') }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-outline-light btn-sm w-100">تسجيل الخروج</button>
            </form>
        </div>
    </div>

    <!-- المساحة الرئيسية -->
    <div class="admin-main">
        <header class="admin-topbar d-flex align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-light border d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileAdminMenu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <div class="fw-bold fs-6 lh-sm">@yield('page_title', 'لوحة المطور العام')</div>
                    <div class="text-muted" style="font-size: 0.78rem;">@yield('page_subtitle', 'مركز إدارة نظام المتاجر المتعددة SaaS')</div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-2 rounded-pill d-none d-sm-inline-flex align-items-center gap-2">
                    <span class="live-dot"></span>
                    <span>النظام نشط</span>
                </span>
                <a href="{{ route('admin.stores') }}" class="btn btn-sm btn-brand px-3 d-none d-md-inline-flex align-items-center gap-1">
                    <i class="bi bi-plus-lg"></i>
                    <span>متجر جديد</span>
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
                    <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill ms-1"></i> يرجى مراجعة المدخلات:</div>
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
@stack('scripts')
</body>
</html>
