<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل دخول المطور العام - المتجر الذكي</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: radial-gradient(circle at top right, #4f46e5 0%, #1e1b4b 55%, #0f172a 100%);
            font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
        }
        .login-card {
            max-width: 440px;
            width: 100%;
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 22px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
            background: #fff;
        }
        .brand-emblem {
            width: 60px;
            height: 60px;
            border-radius: 18px;
            background: linear-gradient(135deg, #4f46e5 0%, #3730a3 100%);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            margin: 0 auto 14px;
            box-shadow: 0 12px 24px rgba(67, 56, 202, 0.35);
        }
        .form-control { border-radius: 12px; padding: 0.65rem 0.9rem; }
        .form-control:focus { border-color: #4338ca; box-shadow: 0 0 0 4px rgba(67, 56, 202, 0.12); }
        .btn-brand {
            background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%);
            border: none;
            color: #fff;
            border-radius: 12px;
            padding: 0.75rem;
            font-weight: 700;
            box-shadow: 0 8px 18px rgba(67, 56, 202, 0.28);
        }
        .btn-brand:hover { background: linear-gradient(135deg, #4338ca 0%, #312e81 100%); color: #fff; }
    </style>
</head>
<body class="p-3">
<div class="card login-card p-4 p-md-5">
    <div class="text-center mb-4">
        <div class="brand-emblem"><i class="bi bi-shield-lock-fill"></i></div>
        <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-1 rounded-pill mb-2 fw-bold">Super Admin Panel</span>
        <h4 class="fw-bold mb-1">لوحة تحكم المطور العام</h4>
        <p class="text-muted small mb-0">إدارة المتاجر، الباقات، الاشتراكات، والتحديث الإجباري</p>
    </div>

    @if($errors->any())
        <div class="alert alert-danger py-2 small rounded-3">
            <i class="bi bi-exclamation-circle-fill ms-1"></i> {{ $errors->first() }}
        </div>
    @endif

    <form method="POST" action="{{ route('admin.login.submit') }}">
        @csrf
        <div class="mb-3">
            <label class="form-label small fw-bold">البريد الإلكتروني</label>
            <div class="input-group">
                <span class="input-group-text bg-light"><i class="bi bi-envelope text-primary"></i></span>
                <input type="email" name="email" value="{{ old('email', 'superadmin@smartstore.sd') }}" class="form-control" required autofocus>
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label small fw-bold">كلمة المرور</label>
            <div class="input-group">
                <span class="input-group-text bg-light"><i class="bi bi-key text-primary"></i></span>
                <input type="password" name="password" id="passwordInput" class="form-control" required>
                <button type="button" class="btn btn-light border" onclick="togglePwd()">
                    <i class="bi bi-eye" id="pwdEyeIcon"></i>
                </button>
            </div>
        </div>
        <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" name="remember" id="remember">
            <label class="form-check-label small" for="remember">تذكر الجلسة على هذا الجهاز</label>
        </div>
        <button type="submit" class="btn btn-brand w-100">
            <i class="bi bi-box-arrow-in-left ms-1"></i> دخول إلى لوحة المطور
        </button>
    </form>
</div>
<script>
    function togglePwd() {
        const input = document.getElementById('passwordInput');
        const icon = document.getElementById('pwdEyeIcon');
        const hidden = input.type === 'password';
        input.type = hidden ? 'text' : 'password';
        icon.className = hidden ? 'bi bi-eye-slash' : 'bi bi-eye';
    }
</script>
</body>
</html>
