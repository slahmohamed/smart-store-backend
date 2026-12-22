<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل دخول المطور العام - المتجر الذكي</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        /* التصميم العصري لصفحة دخول المطور العام (Split-Screen SaaS Command Center) */
        :root {
            --brand-primary: #4f46e5;
            --brand-primary-dark: #312e81;
            --brand-accent: #10b981;
            --bg-deep: #070b19;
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
            color: #0f172a;
        }

        .auth-shell {
            width: 100%;
            max-width: 980px;
            display: grid;
            grid-template-columns: 1.05fr 1fr;
            border-radius: 28px;
            overflow: hidden;
            background: rgba(255, 255, 255, 0.98);
            box-shadow: 0 32px 80px rgba(2, 6, 23, 0.55), 0 0 0 1px rgba(255, 255, 255, 0.14);
            animation: cardReveal 0.45s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes cardReveal {
            from { opacity: 0; transform: translateY(18px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* اللوحة التعريفية الفاخرة (تظهر بجانب نموذج الدخول على الشاشات الكبيرة) */
        .auth-showcase {
            background:
                radial-gradient(circle at 20% 20%, rgba(129, 140, 248, 0.35), transparent 55%),
                radial-gradient(circle at 85% 85%, rgba(16, 185, 129, 0.22), transparent 55%),
                linear-gradient(160deg, #0f172a 0%, #1e1b4b 58%, #312e81 100%);
            color: #fff;
            padding: 3rem 2.5rem;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
        }

        .showcase-logo {
            width: 58px;
            height: 58px;
            border-radius: 18px;
            background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.7rem;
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
            backdrop-filter: blur(8px);
            transition: transform 0.2s ease, background 0.2s ease;
        }

        .feature-pill:hover {
            transform: translateX(-4px);
            background: rgba(255, 255, 255, 0.10);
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

        /* لوحة نموذج الدخول */
        .auth-form-pane {
            padding: 3rem 2.6rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #ffffff;
        }

        .mobile-emblem {
            width: 60px;
            height: 60px;
            border-radius: 18px;
            background: linear-gradient(135deg, #4f46e5 0%, #3730a3 100%);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            box-shadow: 0 12px 26px rgba(79, 70, 229, 0.35);
        }

        /* حقول إدخال نظيفة بدون أي تداخل في حدود RTL */
        .field-wrap {
            position: relative;
        }

        .field-icon {
            position: absolute;
            top: 50%;
            right: 14px;
            transform: translateY(-50%);
            color: #6366f1;
            font-size: 1.05rem;
            pointer-events: none;
            z-index: 3;
        }

        .field-input {
            width: 100%;
            border-radius: 14px;
            border: 1.5px solid #e2e8f0;
            background: #f8fafc;
            padding: 0.78rem 2.7rem 0.78rem 2.8rem;
            font-size: 0.95rem;
            font-weight: 600;
            color: #0f172a;
            transition: all 0.2s ease;
        }

        .field-input:focus {
            outline: none;
            background: #ffffff;
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.13);
        }

        .pwd-toggle-btn {
            position: absolute;
            top: 50%;
            left: 10px;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #64748b;
            width: 34px;
            height: 34px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease;
        }

        .pwd-toggle-btn:hover {
            background: #eef2ff;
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

        .btn-login-brand:disabled {
            opacity: 0.8;
            transform: none;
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

        @media (max-width: 860px) {
            .auth-shell {
                grid-template-columns: 1fr;
                max-width: 450px;
            }
            .auth-showcase {
                display: none;
            }
            .auth-form-pane {
                padding: 2.25rem 1.65rem;
            }
        }
    </style>
</head>
<body>
<div class="auth-shell">
    <!-- النصف التعريفي الفاخر (يظهر على سطح المكتب والأجهزة اللوحية) -->
    <section class="auth-showcase">
        <div>
            <div class="d-flex align-items-center justify-content-between mb-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="showcase-logo"><i class="bi bi-cart-check-fill"></i></div>
                    <div>
                        <div class="fw-bolder fs-4 lh-1">المتجر الذكي</div>
                        <div class="text-white-50 small mt-1">Smart Store SaaS Cloud</div>
                    </div>
                </div>
                <span class="live-pill">
                    <span class="live-dot"></span>
                    <span>متصل وآمن</span>
                </span>
            </div>

            <h3 class="fw-bolder lh-base mb-2 mt-4">مركز القيادة والتحكم المركزي</h3>
            <p class="text-white-50 small lh-lg mb-4">
                إدارة شاملة لجميع المتاجر المشتركة، التراخيص العتادية للأجهزة، الفروع، الباقات، وإصدارات التطبيق في مكان واحد.
            </p>

            <div class="d-flex flex-column gap-3">
                <div class="feature-pill">
                    <div class="feature-pill-icon bg-primary bg-opacity-25 text-info">
                        <i class="bi bi-phone-flip"></i>
                    </div>
                    <div>
                        <div class="fw-bold small">الربط العتادي وتفعيل الأجهزة</div>
                        <div class="text-white-50" style="font-size: 0.78rem;">موافقة فورية، حد الباقة، وإيقاف/فك ارتباط عن بُعد</div>
                    </div>
                </div>
                <div class="feature-pill">
                    <div class="feature-pill-icon bg-success bg-opacity-25 text-success">
                        <i class="bi bi-buildings-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold small">عزل كامل للمتاجر والفروع</div>
                        <div class="text-white-50" style="font-size: 0.78rem;">إدارة الاشتراكات، الميزات الفردية، وزر Kill Switch</div>
                    </div>
                </div>
                <div class="feature-pill">
                    <div class="feature-pill-icon bg-warning bg-opacity-25 text-warning">
                        <i class="bi bi-cloud-arrow-up-fill"></i>
                    </div>
                    <div>
                        <div class="fw-bold small">تحديثات التطبيق المباشرة (OTA)</div>
                        <div class="text-white-50" style="font-size: 0.78rem;">رفع APK مباشر وإشعار التحديث الاختياري والإجباري</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="pt-4 mt-4 border-top border-light border-opacity-10 d-flex align-items-center justify-content-between text-white-50 small">
            <span><i class="bi bi-shield-check text-success ms-1"></i> محمي بتشفير HTTPS &amp; Sanctum</span>
            <span>v1.0 SaaS</span>
        </div>
    </section>

    <!-- نصف نموذج تسجيل الدخول -->
    <section class="auth-form-pane">
        <div class="text-center text-lg-end mb-4">
            <div class="d-lg-none mb-3">
                <div class="mobile-emblem"><i class="bi bi-shield-lock-fill"></i></div>
            </div>
            <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill fw-bold mb-2">
                <i class="bi bi-stars ms-1"></i> Super Admin Panel
            </span>
            <h4 class="fw-bolder mb-1">لوحة تحكم المطور العام</h4>
            <p class="text-muted small mb-0">أدخل بيانات حساب المطور للوصول إلى إدارة المنصة</p>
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
                <label class="form-label small fw-bold text-secondary mb-1">البريد الإلكتروني</label>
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
                <label class="form-label small fw-bold text-secondary mb-1">كلمة المرور</label>
                <div class="field-wrap">
                    <i class="bi bi-key-fill field-icon"></i>
                    <input type="password"
                           name="password"
                           id="passwordInput"
                           class="field-input"
                           dir="ltr"
                           placeholder="••••••••••••"
                           required>
                    <button type="button" class="pwd-toggle-btn" onclick="togglePwd()" title="إظهار / إخفاء كلمة المرور">
                        <i class="bi bi-eye" id="pwdEyeIcon"></i>
                    </button>
                </div>
            </div>

            <div class="d-flex align-items-center justify-content-between mb-4">
                <div class="form-check m-0">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember" checked>
                    <label class="form-check-label small fw-semibold text-secondary" for="remember">
                        تذكر الجلسة على هذا الجهاز
                    </label>
                </div>
                <span class="small text-success fw-bold d-none d-sm-inline">
                    <i class="bi bi-lock-fill"></i> جلسة مشفّرة
                </span>
            </div>

            <button type="submit" class="btn btn-login-brand w-100 d-flex align-items-center justify-content-center gap-2" id="loginSubmitBtn">
                <i class="bi bi-box-arrow-in-left fs-5" id="loginBtnIcon"></i>
                <span id="loginBtnText">دخول إلى لوحة المطور</span>
            </button>
        </form>
    </section>
</div>

<script>
    // إظهار وإخفاء كلمة المرور بسلاسة
    function togglePwd() {
        const input = document.getElementById('passwordInput');
        const icon = document.getElementById('pwdEyeIcon');
        const hidden = input.type === 'password';
        input.type = hidden ? 'text' : 'password';
        icon.className = hidden ? 'bi bi-eye-slash' : 'bi bi-eye';
    }

    // عرض مؤشر تحميل فوري عند الضغط على دخول لمنع النقر المزدوج
    document.getElementById('adminLoginForm')?.addEventListener('submit', function () {
        const btn = document.getElementById('loginSubmitBtn');
        const icon = document.getElementById('loginBtnIcon');
        const text = document.getElementById('loginBtnText');
        if (btn) btn.disabled = true;
        if (icon) icon.className = 'spinner-border spinner-border-sm';
        if (text) text.textContent = 'جارٍ التحقق والدخول...';
    });
</script>
</body>
</html>
