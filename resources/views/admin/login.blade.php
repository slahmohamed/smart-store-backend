@php($isEn = app()->getLocale() === 'en')
<!DOCTYPE html>
<html lang="{{ $isEn ? 'en' : 'ar' }}" dir="{{ $isEn ? 'ltr' : 'rtl' }}" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('admin.login_page_title') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="{{ $isEn ? 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' : 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css' }}" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script>
        // قراءة وتطبيق الوضع الليلي أو الفاتح المحفوظ قبل رسم الصفحة لمنع أي وميض
        (function () {
            const saved = localStorage.getItem('smart_store_admin_theme') || 'light';
            document.documentElement.setAttribute('data-theme', saved);
        })();
    </script>
    <style>
        /* التصميم العصري لصفحة دخول المطور العام بدعم كامل للوضع الليلي/الفاتح واللغتين العربية والإنجليزية */
        :root {
            --brand-primary: #4f46e5;
            --brand-primary-dark: #312e81;
            --form-bg: #ffffff;
            --form-text: #0f172a;
            --form-muted: #64748b;
            --field-bg: #f8fafc;
            --field-border: #e2e8f0;
            --ctrl-bg: #f1f5f9;
        }

        [data-theme="dark"] {
            --brand-primary: #6366f1;
            --brand-primary-dark: #4338ca;
            --form-bg: #111827;
            --form-text: #f8fafc;
            --form-muted: #94a3b8;
            --field-bg: #1e293b;
            --field-border: #334155;
            --ctrl-bg: #1e293b;
        }

        * { box-sizing: border-box; }

        body {
            min-height: 100vh;
            margin: 0;
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
            background:
                radial-gradient(circle at 85% 15%, rgba(99, 102, 241, 0.42) 0%, transparent 45%),
                radial-gradient(circle at 12% 88%, rgba(16, 185, 129, 0.22) 0%, transparent 45%),
                linear-gradient(135deg, #070b19 0%, #111633 52%, #1e1b4b 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
            color: var(--form-text);
        }

        .auth-shell {
            width: 100%;
            max-width: 980px;
            display: grid;
            grid-template-columns: 1.05fr 1fr;
            border-radius: 28px;
            overflow: hidden;
            background: var(--form-bg);
            box-shadow: 0 32px 80px rgba(2, 6, 23, 0.55), 0 0 0 1px rgba(255, 255, 255, 0.14);
            animation: cardReveal 0.4s cubic-bezier(0.16, 1, 0.3, 1);
            transition: background-color 0.2s ease, color 0.2s ease;
        }

        @keyframes cardReveal {
            from { opacity: 0; transform: translateY(16px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .auth-showcase {
            background:
                radial-gradient(circle at 20% 20%, rgba(129, 140, 248, 0.35), transparent 55%),
                radial-gradient(circle at 85% 85%, rgba(16, 185, 129, 0.22), transparent 55%),
                linear-gradient(160deg, #0f172a 0%, #1e1b4b 58%, #312e81 100%);
            color: #fff;
            padding: 2.8rem 2.4rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .showcase-logo {
            width: 56px;
            height: 56px;
            border-radius: 17px;
            background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.65rem;
            color: #fff;
            box-shadow: 0 14px 28px rgba(79, 70, 229, 0.45);
        }

        .feature-pill {
            display: flex;
            align-items: flex-start;
            gap: 0.85rem;
            padding: 0.85rem 1rem;
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.10);
            transition: transform 0.2s ease, background 0.2s ease;
        }

        .feature-pill:hover {
            background: rgba(255, 255, 255, 0.11);
            transform: translateY(-2px);
        }

        .feature-pill-icon {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }

        .auth-form-pane {
            padding: 2.2rem 2.4rem 2.8rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: var(--form-bg);
            color: var(--form-text);
        }

        .top-controls {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
            margin-bottom: 1.4rem;
        }

        .ctrl-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 11px;
            border: 1px solid var(--field-border);
            background: var(--ctrl-bg);
            color: var(--form-text);
            font-size: 0.82rem;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.18s ease;
        }

        .ctrl-pill:hover {
            border-color: var(--brand-primary);
            color: var(--brand-primary);
        }

        .mobile-emblem {
            width: 58px;
            height: 58px;
            border-radius: 17px;
            background: linear-gradient(135deg, #4f46e5 0%, #3730a3 100%);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.7rem;
            box-shadow: 0 12px 24px rgba(79, 70, 229, 0.35);
        }

        .field-wrap { position: relative; }

        .field-icon {
            position: absolute;
            top: 50%;
            inset-inline-start: 14px;
            transform: translateY(-50%);
            color: #6366f1;
            font-size: 1.05rem;
            pointer-events: none;
            z-index: 3;
        }

        .field-input {
            width: 100%;
            border-radius: 14px;
            border: 1.5px solid var(--field-border);
            background: var(--field-bg);
            padding-block: 0.78rem;
            padding-inline-start: 2.75rem;
            padding-inline-end: 2.85rem;
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--form-text);
            transition: all 0.2s ease;
        }

        .field-input:focus {
            outline: none;
            background: var(--form-bg);
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.16);
        }

        .pwd-toggle-btn {
            position: absolute;
            top: 50%;
            inset-inline-end: 10px;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: var(--form-muted);
            width: 34px;
            height: 34px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .pwd-toggle-btn:hover {
            background: rgba(99, 102, 241, 0.14);
            color: var(--brand-primary);
        }

        .btn-login-brand {
            background: linear-gradient(135deg, #4f46e5 0%, #4338ca 60%, #3730a3 100%);
            border: none;
            color: #fff;
            border-radius: 14px;
            padding: 0.85rem 1.25rem;
            font-weight: 800;
            font-size: 1rem;
            box-shadow: 0 12px 24px rgba(67, 56, 202, 0.30);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }

        .btn-login-brand:hover {
            color: #fff;
            transform: translateY(-1px);
            box-shadow: 0 16px 30px rgba(67, 56, 202, 0.38);
        }

        .live-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            background: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.32);
            color: #6ee7b7;
            font-size: 0.78rem;
            font-weight: 700;
        }

        .live-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.28);
        }

        .muted-text { color: var(--form-muted) !important; }

        @media (max-width: 860px) {
            .auth-shell { grid-template-columns: 1fr; max-width: 450px; }
            .auth-showcase { display: none; }
            .auth-form-pane { padding: 1.75rem 1.55rem 2.2rem; }
        }
    </style>
</head>
<body>
<div class="auth-shell">
    <!-- اللوحة التعريفية الفاخرة -->
    <section class="auth-showcase">
        <div>
            <div class="d-flex align-items-center justify-content-between mb-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="showcase-logo"><i class="bi bi-cart-check-fill"></i></div>
                    <div>
                        <div class="fw-bolder fs-4 lh-1">{{ __('admin.app_name') }}</div>
                        <div class="text-white-50 small mt-1">{{ __('admin.panel_badge') }}</div>
                    </div>
                </div>
                <span class="live-pill">
                    <span class="live-dot"></span>
                    <span>{{ __('admin.showcase_live') }}</span>
                </span>
            </div>

            <h3 class="fw-bolder lh-base mb-2 mt-4">{{ __('admin.showcase_title') }}</h3>
            <p class="text-white-50 small lh-lg mb-4">{{ __('admin.showcase_desc') }}</p>

            <div class="d-flex flex-column gap-3">
                <div class="feature-pill">
                    <div class="feature-pill-icon bg-primary bg-opacity-25 text-info"><i class="bi bi-phone-flip"></i></div>
                    <div>
                        <div class="fw-bold small">{{ __('admin.feat_devices_title') }}</div>
                        <div class="text-white-50" style="font-size: 0.78rem;">{{ __('admin.feat_devices_desc') }}</div>
                    </div>
                </div>
                <div class="feature-pill">
                    <div class="feature-pill-icon bg-success bg-opacity-25 text-success"><i class="bi bi-buildings-fill"></i></div>
                    <div>
                        <div class="fw-bold small">{{ __('admin.feat_stores_title') }}</div>
                        <div class="text-white-50" style="font-size: 0.78rem;">{{ __('admin.feat_stores_desc') }}</div>
                    </div>
                </div>
                <div class="feature-pill">
                    <div class="feature-pill-icon bg-warning bg-opacity-25 text-warning"><i class="bi bi-cloud-arrow-up-fill"></i></div>
                    <div>
                        <div class="fw-bold small">{{ __('admin.feat_ota_title') }}</div>
                        <div class="text-white-50" style="font-size: 0.78rem;">{{ __('admin.feat_ota_desc') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="pt-4 mt-4 border-top border-light border-opacity-10 d-flex align-items-center justify-content-between text-white-50 small">
            <span><i class="bi bi-shield-check text-success mx-1"></i> {{ __('admin.protected_ssl') }}</span>
            <span>v1.0 SaaS</span>
        </div>
    </section>

    <!-- نموذج تسجيل الدخول + أزرار تبديل اللغة والوضع الليلي -->
    <section class="auth-form-pane">
        <div class="top-controls">
            <!-- زر تبديل اللغة الفوري (عربي RTL / إنجليزي LTR) -->
            <a href="{{ route('admin.locale', $isEn ? 'ar' : 'en') }}" class="ctrl-pill">
                <i class="bi bi-translate text-primary"></i>
                <span>{{ __('admin.switch_lang') }}</span>
            </a>
            <!-- زر تبديل الوضع الليلي / الفاتح -->
            <button type="button" class="ctrl-pill" onclick="toggleLoginTheme()" title="{{ __('admin.toggle_theme') }}">
                <i class="bi bi-moon-stars-fill" id="loginThemeIcon"></i>
                <span id="loginThemeLabel">{{ $isEn ? 'Dark' : 'ليلي' }}</span>
            </button>
        </div>

        <div class="text-center text-lg-{{ $isEn ? 'start' : 'end' }} mb-4">
            <div class="d-lg-none mb-3">
                <div class="mobile-emblem"><i class="bi bi-shield-lock-fill"></i></div>
            </div>
            <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill fw-bold mb-2">
                <i class="bi bi-stars mx-1"></i> Super Admin Panel
            </span>
            <h4 class="fw-bolder mb-1">{{ __('admin.login_heading') }}</h4>
            <p class="muted-text small mb-0">{{ __('admin.login_subtitle') }}</p>
        </div>

        @if($errors->any())
            <div class="alert alert-danger border-0 rounded-4 py-2 px-3 small fw-semibold d-flex align-items-center gap-2 mb-3">
                <i class="bi bi-exclamation-octagon-fill fs-5"></i>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.login.submit') }}" id="adminLoginForm">
            @csrf
            <div class="mb-3">
                <label class="form-label small fw-bold muted-text mb-1">{{ __('admin.email') }}</label>
                <div class="field-wrap">
                    <i class="bi bi-envelope-fill field-icon"></i>
                    <input type="email"
                           name="email"
                           value="{{ old('email', 'superadmin@smartstore.sd') }}"
                           class="field-input"
                           dir="ltr"
                           placeholder="superadmin@smartstore.sd"
                           required
                           autofocus>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-bold muted-text mb-1">{{ __('admin.password') }}</label>
                <div class="field-wrap">
                    <i class="bi bi-key-fill field-icon"></i>
                    <input type="password"
                           name="password"
                           id="passwordInput"
                           class="field-input"
                           dir="ltr"
                           placeholder="••••••••••••"
                           required>
                    <button type="button" class="pwd-toggle-btn" onclick="togglePwd()">
                        <i class="bi bi-eye" id="pwdEyeIcon"></i>
                    </button>
                </div>
            </div>

            <div class="d-flex align-items-center justify-content-between mb-4">
                <div class="form-check m-0">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember" checked>
                    <label class="form-check-label small fw-semibold muted-text" for="remember">
                        {{ __('admin.remember_me') }}
                    </label>
                </div>
                <span class="small text-success fw-bold d-none d-sm-inline">
                    <i class="bi bi-lock-fill"></i> {{ __('admin.encrypted_session') }}
                </span>
            </div>

            <button type="submit" class="btn btn-login-brand w-100 d-flex align-items-center justify-content-center gap-2" id="loginSubmitBtn">
                <i class="bi bi-box-arrow-in-{{ $isEn ? 'right' : 'left' }} fs-5" id="loginBtnIcon"></i>
                <span id="loginBtnText">{{ __('admin.login_btn') }}</span>
            </button>
        </form>
    </section>
</div>

<script>
    const isEn = {{ $isEn ? 'true' : 'false' }};

    function syncLoginThemeUI() {
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const icon = document.getElementById('loginThemeIcon');
        const label = document.getElementById('loginThemeLabel');
        if (icon) icon.className = isDark ? 'bi bi-sun-fill text-warning' : 'bi bi-moon-stars-fill text-primary';
        if (label) label.textContent = isDark ? (isEn ? 'Light' : 'فاتح') : (isEn ? 'Dark' : 'ليلي');
    }

    function toggleLoginTheme() {
        const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('smart_store_admin_theme', next);
        syncLoginThemeUI();
    }

    function togglePwd() {
        const input = document.getElementById('passwordInput');
        const icon = document.getElementById('pwdEyeIcon');
        const hidden = input.type === 'password';
        input.type = hidden ? 'text' : 'password';
        icon.className = hidden ? 'bi bi-eye-slash' : 'bi bi-eye';
    }

    document.getElementById('adminLoginForm')?.addEventListener('submit', function () {
        const btn = document.getElementById('loginSubmitBtn');
        const icon = document.getElementById('loginBtnIcon');
        const text = document.getElementById('loginBtnText');
        if (btn) btn.disabled = true;
        if (icon) icon.className = 'spinner-border spinner-border-sm';
        if (text) text.textContent = @json(__('admin.logging_in'));
    });

    syncLoginThemeUI();
</script>
</body>
</html>
