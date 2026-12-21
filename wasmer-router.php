<?php

/**
 * موجّه طلبات PHP لتشغيل Laravel بكفاءة على Wasmer Edge (wasmer-router.php)
 * - يضمن إنشاء مجلدات storage و bootstrap/cache القابلة للكتابة تلقائياً عند الإقلاع.
 * - يخدم الملفات الثابتة داخل مجلد public/ مباشرة، ويمرّر كافة مسارات API ولوحة /admin إلى public/index.php.
 */

// 1. ضمان وجود المجلدات التشغيلية المطلوبة لـ Laravel مع صلاحيات الكتابة
$requiredDirs = [
    __DIR__ . '/bootstrap/cache',
    __DIR__ . '/storage/framework/cache/data',
    __DIR__ . '/storage/framework/sessions',
    __DIR__ . '/storage/framework/views',
    __DIR__ . '/storage/logs',
    __DIR__ . '/storage/app/public',
];

foreach ($requiredDirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

// 2. تقديم الملفات الثابتة الحقيقية داخل مجلد public (مثل الصور، CSS، وملفات APK) مباشرة
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$publicFile = __DIR__ . '/public' . $uri;

if ($uri !== '/' && is_file($publicFile)) {
    return false;
}

// 3. تمرير جميع المسارات الديناميكية (/api/* و /admin/*) إلى نقطة دخول Laravel الرئيسية
require_once __DIR__ . '/public/index.php';
