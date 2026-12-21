<?php

/**
 * إعدادات CORS لمشروع «المتجر الذكي» (config/cors.php)
 * تسمح لتطبيق Flutter ولوحة المطور بالتواصل الآمن مع جميع مسارات الـ API
 * وتدعم الترويسات المخصصة للربط بالجهاز (X-Device-UUID, X-Device-Name) وتعدد الفروع (X-Branch-Id) واللغة.
 */
return [
    // المسارات المشمولة بسياسة CORS
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    // السماح بجميع طرق HTTP القياسية (GET, POST, PUT, PATCH, DELETE, OPTIONS)
    'allowed_methods' => ['*'],

    // السماح بالوصول من تطبيقات الموبايل والويب (يمكن تضييقه لاحقاً لدومين محدد في الإنتاج التجاري)
    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    // الترويسات المسموح بها صراحةً لتطبيق Flutter ونظام الربط بالجهاز والمصادقة
    'allowed_headers' => [
        'Authorization',
        'X-Device-UUID',
        'X-Device-Name',
        'X-Device-Platform',
        'X-Branch-Id',
        'Accept',
        'Accept-Language',
        'Content-Type',
        'Origin',
        'X-Requested-With',
        'X-CSRF-TOKEN',
    ],

    // الترويسات المكشوفة في الاستجابة (مهمة لدعم استئناف تحميل ملف APK)
    'exposed_headers' => [
        'Content-Disposition',
        'Content-Length',
        'Accept-Ranges',
    ],

    // مدة تخزين استجابة Preflight (OPTIONS) لتقليل الطلبات الإضافية
    'max_age' => 3600,

    'supports_credentials' => false,
];
