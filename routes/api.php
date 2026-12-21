<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BranchController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DebtPaymentController;
use App\Http\Controllers\Api\DeviceAuthController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\FinancialIntelligenceController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\PriceManagementController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\StocktakeController;
use App\Http\Controllers\Api\StockTransferController;
use App\Http\Controllers\Api\SupplierController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\UserController;
use App\Models\AppConfig;
use Illuminate\Support\Facades\Route;

/**
 * ملف مسارات واجهة برمجة التطبيقات لتطبيق "المتجر الذكي" (routes/api.php)
 * يغطي كافة الشاشات الـ 18 مع تفعيل وسيط اللغة (LocaleMiddleware) وحدود الطلبات (Rate Limiting)
 * والمصادقة بـ Sanctum وعزل المتاجر (store.context) وصلاحيات Spatie.
 */

// -----------------------------------------------------------------------------
// 0. مسار فحص الجاهزية والصحة (Health & Ping) للتحقق السريع على Wasmer والهاتف
// -----------------------------------------------------------------------------
Route::get('health', function () {
    $dbStatus = 'connected';
    $httpCode = 200;

    try {
        \Illuminate\Support\Facades\DB::connection()->getPdo();
        \Illuminate\Support\Facades\DB::select('SELECT 1');
    } catch (\Throwable $e) {
        $dbStatus = 'error';
        $httpCode = 503;
    }

    return response()->json([
        'status' => $dbStatus === 'connected' ? 'ok' : 'degraded',
        'env' => app()->environment(),
        'database' => $dbStatus,
        'app' => 'Smart Store',
        'server_time' => now()->utc()->toIso8601String(),
    ], $httpCode);
});

Route::get('ping', function () {
    return response()->json([
        'success' => true,
        'app' => 'Smart Store',
        'server_time' => now()->toIso8601String(),
    ]);
});

// مسار عام لإعدادات التطبيق وإصدار التحديث (الاختياري والإجباري)
Route::get('app-config', function () {
    $updateUrl = trim((string) AppConfig::getValue('update_url', ''));
    if ($updateUrl === '') {
        $updateUrl = url('/api/app-download');
    }

    return response()->json([
        'success' => true,
        'data' => [
            'min_app_version' => AppConfig::getValue('min_app_version', '1.0.0'),
            'latest_app_version' => AppConfig::getValue('latest_app_version', '1.0.0'),
            'update_url' => $updateUrl,
            'update_message_ar' => AppConfig::getValue('update_message_ar', 'يتوفر إصدار جديد من تطبيق المتجر الذكي، يرجى التحديث للمتابعة.'),
            'update_message_en' => AppConfig::getValue('update_message_en', 'A newer version of Smart Store is required. Please update to continue.'),
            'support_phone' => AppConfig::getValue('support_phone', ''),
            'apk_file_name' => AppConfig::getValue('apk_file_name', 'smart-store.apk'),
            'apk_size_mb' => AppConfig::getValue('apk_size_mb', ''),
            'apk_uploaded_at' => AppConfig::getValue('apk_uploaded_at', ''),
        ],
    ]);
});

// مسار عام لتحميل أحدث ملف APK مرفوع من لوحة المطور العام (بدون مهلة قاطعة لملفات الـ APK الكبيرة)
Route::get('app-download', function () {
    @set_time_limit(0);
    $storedRelPath = AppConfig::getValue('apk_storage_path');
    if ($storedRelPath && \Illuminate\Support\Facades\Storage::disk('public')->exists($storedRelPath)) {
        $fileName = AppConfig::getValue('apk_file_name', 'smart-store.apk') ?: 'smart-store.apk';
        return \Illuminate\Support\Facades\Storage::disk('public')->download(
            $storedRelPath,
            $fileName,
            ['Content-Type' => 'application/vnd.android.package-archive']
        );
    }

    $fallbackPublic = public_path('smart-store.apk');
    if (file_exists($fallbackPublic)) {
        return response()->download(
            $fallbackPublic,
            'smart-store.apk',
            ['Content-Type' => 'application/vnd.android.package-archive']
        );
    }

    return response()->json([
        'success' => false,
        'message' => 'لا يوجد ملف APK متاح للتنزيل حالياً.',
    ], 404);
});

// -----------------------------------------------------------------------------
// 1. مسارات المصادقة العامة (شاشة 1: تسجيل الدخول وإنشاء حساب متجر جديد) - محمية بحد throttle:auth
// -----------------------------------------------------------------------------
Route::prefix('auth')->middleware('throttle:auth')->group(function (): void {
    Route::post('login', [AuthController::class, 'login']);
    Route::post('register', [AuthController::class, 'register']);
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
});
// مسار مختصر متوافق مع /api/login
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth');
// مسار التحقق من حالة تفعيل الجهاز (يعمل قبل وبعد الحصول على Token لدعم شاشة انتظار التفعيل)
Route::post('device/verify', [DeviceAuthController::class, 'verify'])->middleware('throttle:auth');

// مسار تسجيل الخروج يعمل حتى لو كان اشتراك المتجر موقوفاً
Route::middleware(['auth:sanctum', 'store.context'])->post('auth/logout', [AuthController::class, 'logout']);

// -----------------------------------------------------------------------------
// 2. كافة المسارات المحمية بالمصادقة (Sanctum) وعزل المتاجر التلقائي (store.context) وفحص الاشتراك (store.subscription) والربط بالجهاز (device.verified)
// -----------------------------------------------------------------------------
Route::middleware(['auth:sanctum', 'store.context', 'store.subscription', 'device.verified'])->group(function (): void {

    // بيانات الجلسة الحالية والبصمة
    Route::prefix('auth')->group(function (): void {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('biometric', [AuthController::class, 'toggleBiometric']);
    });
    // مسار مختصر متوافق مع /api/me
    Route::get('me', [AuthController::class, 'me']);

    // لوحة التحكم الرئيسية (شاشة 2)
    Route::get('dashboard', [DashboardController::class, 'index']);

    // فئات المنتجات
    Route::get('categories', [CategoryController::class, 'index'])->middleware('permission:products.view');
    Route::post('categories', [CategoryController::class, 'store'])->middleware('permission:products.create');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->middleware('permission:products.edit');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->middleware('permission:products.delete');

    // المنتجات وتفاصيلها والبحث بالباركود + التعديل السريع والجماعي للأسعار (للمالك والمدير فقط)
    Route::get('products', [ProductController::class, 'index'])->middleware('permission:products.view');
    Route::get('products/barcode/{barcode}', [ProductController::class, 'findByBarcode'])->middleware('permission:products.view');
    Route::post('products/bulk-price-update', [PriceManagementController::class, 'bulkPriceUpdate'])->middleware('store.feature:bulk_price_update');
    Route::post('products', [ProductController::class, 'store'])->middleware('permission:products.create');
    Route::get('products/{product}', [ProductController::class, 'show'])->middleware('permission:products.view');
    Route::get('products/{product}/price-history', [ProductController::class, 'priceHistory'])->middleware('permission:products.view');
    Route::patch('products/{product}/quick-price', [PriceManagementController::class, 'quickPrice']);
    Route::post('products/{product}/image', [ProductController::class, 'uploadImage'])->middleware('permission:products.edit');
    Route::put('products/{product}', [ProductController::class, 'update'])->middleware('permission:products.edit');
    Route::delete('products/{product}', [ProductController::class, 'destroy'])->middleware('permission:products.delete');

    // إدارة الفروع والتحويل المخزني بين الفروع (Multi-Branch)
    // ملاحظة SaaS: إنشاء الفروع الجديدة محصور بصاحب المنصة (/admin)، بينما يرسل المالك طلب فتح فرع جديد
    Route::prefix('branches')->group(function (): void {
        Route::get('/', [BranchController::class, 'index']);
        Route::post('/', [BranchController::class, 'store'])->middleware('store.feature:multi_branch');
        Route::put('{branch}', [BranchController::class, 'update'])->middleware('store.feature:multi_branch');
    });

    Route::prefix('branch-requests')->group(function (): void {
        Route::get('/', [BranchController::class, 'requestsIndex']);
        Route::post('/', [BranchController::class, 'submitRequest']);
    });

    Route::prefix('stock-transfers')->middleware('store.feature:multi_branch')->group(function (): void {
        Route::get('/', [StockTransferController::class, 'index']);
        Route::post('/', [StockTransferController::class, 'store']);
        Route::post('{stockTransfer}/receive', [StockTransferController::class, 'receive']);
        Route::post('{stockTransfer}/cancel', [StockTransferController::class, 'cancel']);
    });

    // وحدة جرد المخزون والتدقيق المخزني (متاحة للمالك والمدير فقط - 403 للكاشير)
    Route::prefix('stocktakes')->middleware('store.feature:stocktake')->group(function (): void {
        Route::get('/', [StocktakeController::class, 'index']);
        Route::post('/', [StocktakeController::class, 'store']);
        Route::get('{stocktake}', [StocktakeController::class, 'show']);
        Route::post('{stocktake}/items', [StocktakeController::class, 'upsertItem']);
        Route::post('{stocktake}/approve', [StocktakeController::class, 'approve']);
    });

    // المخزون وحركاته ودفعات FEFO وتنبيهات المخزون والصلاحية (شاشة 5 و 14)
    Route::prefix('inventory')->group(function (): void {
        Route::get('summary', [InventoryController::class, 'summary'])->middleware('permission:inventory.view');
        Route::get('movements', [InventoryController::class, 'movements'])->middleware('permission:inventory.view');
        Route::get('batches', [InventoryController::class, 'batches'])->middleware('permission:inventory.view');
        Route::get('alerts', [InventoryController::class, 'alerts'])->middleware('permission:inventory.view');
        Route::get('expiring-soon', [InventoryController::class, 'expiringSoon'])->middleware('permission:inventory.view');
        Route::post('adjust', [InventoryController::class, 'adjust'])->middleware('permission:inventory.adjust');
    });

    // نقطة البيع والمبيعات وإيصال البيع والمرتجعات وفحص عدم تكرار رقم عملية بنكك (شاشات 6 و 7 و 8)
    Route::get('sales', [SaleController::class, 'index'])->middleware('permission:sales.view');
    Route::get('sales/check-reference', [SaleController::class, 'checkReference'])->middleware('permission:sales.create');
    Route::post('sales', [SaleController::class, 'store'])->middleware('permission:sales.create');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->middleware('permission:sales.view');
    Route::post('sales/{sale}/returns', [SaleController::class, 'createReturn'])->middleware('permission:sales.return');

    // المشتريات وتفاصيل فاتورة الشراء (شاشة 9 و 10)
    Route::get('purchases', [PurchaseController::class, 'index'])->middleware('permission:purchases.view');
    Route::post('purchases', [PurchaseController::class, 'store'])->middleware('permission:purchases.create');
    Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->middleware('permission:purchases.view');

    // العملاء والموردون وكشف حساب المورد وسداد الدفعات
    Route::apiResource('customers', CustomerController::class)->middleware('permission:customers.manage');
    Route::get('suppliers/{supplier}/statement', [SupplierController::class, 'statement'])->middleware('permission:suppliers.manage|purchases.view');
    Route::post('suppliers/{supplier}/payments', [SupplierController::class, 'recordPayment'])->middleware('permission:suppliers.manage|debts.manage');
    Route::apiResource('suppliers', SupplierController::class)->middleware('permission:suppliers.manage');

    // الورديات (فتح، إغلاق، جرد الصندوق، الوردية الحالية)
    Route::prefix('shifts')->middleware('permission:shifts.manage')->group(function (): void {
        Route::get('/', [ShiftController::class, 'index']);
        Route::get('current', [ShiftController::class, 'current']);
        Route::post('open', [ShiftController::class, 'open']);
        Route::post('{shift}/close', [ShiftController::class, 'close']);
    });

    // سندات سداد الديون (عملاء وموردين)
    Route::get('debt-payments', [DebtPaymentController::class, 'index'])->middleware('permission:debts.manage');
    Route::post('debt-payments', [DebtPaymentController::class, 'store'])->middleware('permission:debts.manage');

    // المصروفات التشغيلية
    Route::get('expenses', [ExpenseController::class, 'index'])->middleware('permission:expenses.manage');
    Route::post('expenses', [ExpenseController::class, 'store'])->middleware('permission:expenses.manage');
    Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->middleware('permission:expenses.manage');

    // التقارير السبعة ودفتر اليومية ومركز ذكاء رأس المال (شاشات 11 و 12 و 13)
    Route::prefix('reports')->group(function (): void {
        Route::get('sales', [ReportController::class, 'sales'])->middleware('permission:reports.view');
        Route::get('daily-ledger', [ReportController::class, 'dailyLedger'])->middleware('permission:reports.view');
        Route::get('profit-loss', [ReportController::class, 'profitAndLoss'])->middleware('permission:reports.view');
        Route::get('inventory', [ReportController::class, 'inventory'])->middleware('permission:reports.view');
        Route::get('product-movements', [ReportController::class, 'productMovements'])->middleware('permission:reports.view');
        Route::get('purchases', [ReportController::class, 'purchases'])->middleware('permission:reports.view');
        Route::get('customers-suppliers', [ReportController::class, 'customersSuppliers'])->middleware('permission:reports.view');
        Route::get('capital-intelligence', [ReportController::class, 'capitalIntelligence'])->middleware(['permission:reports.capital_intelligence', 'store.feature:capital_intelligence']);
    });

    // منظومة الذكاء المالي الاستباقي (حماية رأس المال، كشف الهوامش الحرجة، وتوزيع السيولة اليومية)
    Route::prefix('financial-intelligence')
        ->middleware(['store.feature:capital_intelligence'])
        ->group(function (): void {
            Route::get('dashboard', [FinancialIntelligenceController::class, 'dashboard']);
            Route::patch('alerts/{alert}/read', [FinancialIntelligenceController::class, 'markAlertRead']);
            Route::post('scan', [FinancialIntelligenceController::class, 'runScan']);
        });

    // مسار مباشر لجلب الأدوار الأربعة وصلاحياتها (GET /api/roles) للمالك والمدير
    Route::get('roles', [UserController::class, 'rolesAndPermissions'])->middleware('permission:users.manage|employees.manage');

    // إدارة المستخدمين وصلاحياتهم (شاشة 16 و 17)
    Route::prefix('users')->middleware('permission:users.manage')->group(function (): void {
        Route::get('/', [UserController::class, 'index']);
        Route::post('/', [UserController::class, 'store']);
        Route::get('roles-permissions', [UserController::class, 'rolesAndPermissions']);
        Route::put('{user}', [UserController::class, 'update']);
        Route::put('{user}/permissions', [UserController::class, 'updatePermissions']);
        Route::delete('{user}', [UserController::class, 'destroy']);
    });

    // وحدة ملفات الموظفين والرواتب (HR Lite)
    Route::prefix('employees')->middleware('store.feature:hr_salaries')->group(function (): void {
        Route::get('/', [EmployeeController::class, 'index']);
        Route::get('{user}/profile', [EmployeeController::class, 'showProfile']);
        Route::post('{user}/profile', [EmployeeController::class, 'upsertProfile']);
        Route::put('{user}/profile', [EmployeeController::class, 'upsertProfile']);
        Route::get('{user}/salary-summary', [EmployeeController::class, 'salarySummary']);
        Route::post('{user}/salary-adjustments', [EmployeeController::class, 'storeAdjustment']);
    });

    // كشف راتب الموظف/الكاشير الحالي فقط (للقراءة فقط)
    Route::get('my-salary', [EmployeeController::class, 'mySalary'])->middleware('store.feature:hr_salaries');

    // الإعدادات واللغة وطرق الدفع والنسخ الاحتياطي وسجل التدقيق (شاشات 15 و 17 و 18)
    Route::prefix('settings')->group(function (): void {
        Route::get('/', [SettingsController::class, 'show'])->middleware('permission:settings.manage');
        Route::put('store', [SettingsController::class, 'updateStore'])->middleware('permission:settings.manage');
        Route::post('logo', [SettingsController::class, 'uploadLogo'])->middleware('permission:settings.manage');
        Route::put('preferences', [SettingsController::class, 'updateSettings'])->middleware('permission:settings.manage');
        Route::get('payment-methods', [SettingsController::class, 'paymentMethods']);
        Route::put('payment-methods/{paymentMethod}', [SettingsController::class, 'togglePaymentMethod'])->middleware('permission:settings.manage');
        Route::get('backups', [SettingsController::class, 'listBackups'])->middleware('permission:backups.manage');
        Route::post('backups', [SettingsController::class, 'createBackup'])->middleware('permission:backups.manage');
        Route::get('backups/{fileName}/download', [SettingsController::class, 'downloadBackup'])->middleware('permission:backups.manage');
        Route::get('audit-logs', [SettingsController::class, 'auditLogs'])->middleware('permission:audit_logs.view');
    });

    // المزامنة الأوفلاين المجمّعة والتفاضلية (محمية بصلاحية sync.access وحد throttle:sync بـ 30 طلباً/دقيقة)
    Route::prefix('sync')->middleware(['throttle:sync', 'permission:sync.access'])->group(function (): void {
        Route::post('batch', [SyncController::class, 'batch']);
        Route::get('delta', [SyncController::class, 'delta']);
        Route::get('pull', [SyncController::class, 'pull']);
    });
});
