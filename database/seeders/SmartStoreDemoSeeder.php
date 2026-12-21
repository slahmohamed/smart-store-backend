<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DebtPayment;
use App\Models\Device;
use App\Models\Expense;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Support\StoreContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * باذر البيانات التجريبية الواقعية لتطبيق "المتجر الذكي" (SmartStoreDemoSeeder)
 * يبني بيئة متكاملة مطابقة تماماً لشاشات التصميم المرفقة:
 * - متجر "سوبر ماركت النور" بالعملة السودانية (ج.س / SDG)
 * - الفرع الرئيسي (BR01) وجهاز نقطة بيع (POS01)
 * - مستخدم مالك + مستخدم كاشير مع ربط صلاحيات Spatie
 * - طرق الدفع الأربعة (نقداً، تحويل بنكي، آجل، بطاقة)
 * - 5 منتجات واقعية بالأسعار الثلاثية (التكلفة، البيع، الاستبدال) وتعدد الوحدات ودفعات الصلاحية FEFO
 * - عميل نقدي افتراضي + عميل آجل + مورد "شركة النور للتجارة"
 * - فاتورة شراء، وردية مفتوحة، فاتورة مبيعات بدفع مختلط، سند تحصيل دين، مصروف تشغيلي، وسجل تدقيق
 */
class SmartStoreDemoSeeder extends Seeder
{
    /**
     * تنفيذ زرع البيانات الواقعية داخل معاملة قاعدة بيانات موحدة (DB::transaction)
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            // 1. إنشاء المتجر الرئيسي "سوبر ماركت النور" (مطابق لشاشة الإعدادات 15)
            $store = Store::query()->firstOrCreate(
                ['slug' => 'al-noor-supermarket'],
                [
                    'name_ar' => 'سوبر ماركت النور',
                    'name_en' => 'Al-Noor Supermarket',
                    'phone' => '+249912345678',
                    'email' => 'info@alnoor-store.sd',
                    'address_ar' => 'الخرطوم - شارع الستين، السودان',
                    'address_en' => 'Al-Siteen Street, Khartoum, Sudan',
                    'tax_number' => 'SD-TAX-2026-001',
                    'commercial_register' => 'CR-KRT-88421',
                    'currency_code' => 'SDG',
                    'currency_symbol_ar' => 'ج.س',
                    'currency_symbol_en' => 'SDG',
                    'default_locale' => 'ar',
                    'timezone' => 'Africa/Khartoum',
                    'default_tax_rate' => 0.00,
                    'settings' => [
                        'date_format' => 'd/m/Y',
                        'number_format' => '1,234.56',
                        'expiry_alert_days' => 30,
                        'allow_negative_stock' => false,
                        'dark_mode_default' => false,
                        'receipt_footer_ar' => 'شكراً لتسوقكم من سوبر ماركت النور - نرحب بكم دائماً',
                        'receipt_footer_en' => 'Thank you for shopping at Al-Noor Supermarket',
                    ],
                    'is_active' => true,
                ]
            );

            // تنفيذ جميع العمليات التالية داخل سياق عزل هذا المتجر عبر StoreContext
            StoreContext::runForStore($store->id, function () use ($store): void {
                // 1.5 إنشاء سجل إعدادات المتجر في جدول store_settings مع المنطقة الزمنية والبلد
                StoreSetting::query()->firstOrCreate(
                    ['store_id' => $store->id],
                    [
                        'country' => 'السودان',
                        'timezone' => 'Africa/Khartoum',
                        'locale' => 'ar',
                        'currency_code' => 'SDG',
                        'currency_symbol_ar' => 'ج.س',
                        'currency_symbol_en' => 'SDG',
                        'number_format' => '1,234.56',
                        'date_format' => 'd/m/Y',
                        'tax_enabled' => false,
                        'default_tax_rate' => 0.00,
                        'expiry_alert_days' => 30,
                        'low_stock_alert_enabled' => true,
                        'allow_negative_stock' => false,
                        'dark_mode' => false,
                        'auto_backup_enabled' => true,
                        'last_backup_at' => now()->subDay(),
                        'receipt_header_ar' => 'سوبر ماركت النور - الفرع الرئيسي',
                        'receipt_header_en' => 'Al-Noor Supermarket - Main Branch',
                        'receipt_footer_ar' => 'شكراً لتسوقكم من سوبر ماركت النور - نرحب بكم دائماً',
                        'receipt_footer_en' => 'Thank you for shopping at Al-Noor Supermarket',
                    ]
                );

                // 2. إنشاء الفرع الرئيسي (BR01)
                $mainBranch = Branch::query()->firstOrCreate(
                    ['store_id' => $store->id, 'code' => 'BR01'],
                    [
                        'name_ar' => 'الفرع الرئيسي',
                        'name_en' => 'Main Branch',
                        'phone' => '+249912345678',
                        'address_ar' => 'الخرطوم - شارع الستين',
                        'address_en' => 'Al-Siteen Street, Khartoum',
                        'is_main' => true,
                        'is_active' => true,
                    ]
                );

                // تعيين الفرع النشط في السياق
                StoreContext::setBranchId($mainBranch->id);

                // 3. تسجيل جهاز نقطة البيع الرئيسي للفرع (POS01)
                $posDevice = Device::query()->firstOrCreate(
                    [
                        'store_id' => $store->id,
                        'branch_id' => $mainBranch->id,
                        'device_code' => 'POS01',
                    ],
                    [
                        'name' => 'جهاز الكاشير الرئيسي - أندرويد',
                        'platform' => 'android',
                        'last_invoice_sequence' => 0,
                        'last_synced_at' => now(),
                        'last_clock_drift_seconds' => 0,
                        'is_active' => true,
                    ]
                );

                // 4. إنشاء المستخدم المالك (أحمد محمد) والمستخدم الكاشير (محمد عبدالله)
                $owner = User::query()->firstOrCreate(
                    ['email' => 'owner@smartstore.sd'],
                    [
                        'store_id' => $store->id,
                        'branch_id' => $mainBranch->id,
                        'name' => 'أحمد محمد',
                        'phone' => '+249912300001',
                        'password' => Hash::make('Password@123'),
                        'locale' => 'ar',
                        'biometric_enabled' => true,
                        'is_active' => true,
                    ]
                );
                $owner->syncRoles(['owner']);

                $cashier = User::query()->firstOrCreate(
                    ['email' => 'cashier@smartstore.sd'],
                    [
                        'store_id' => $store->id,
                        'branch_id' => $mainBranch->id,
                        'name' => 'محمد عبدالله',
                        'phone' => '+249912300002',
                        'password' => Hash::make('Password@123'),
                        'locale' => 'ar',
                        'biometric_enabled' => false,
                        'is_active' => true,
                    ]
                );
                $cashier->syncRoles(['cashier']);

                // 5. إنشاء طرق الدفع الأربعة المطابقة لشاشة الدفع (7)
                $paymentMethodsData = [
                    [
                        'code' => 'cash',
                        'name_ar' => 'نقداً',
                        'name_en' => 'Cash',
                        'type' => PaymentMethod::TYPE_CASH,
                        'is_default' => true,
                        'sort_order' => 1,
                    ],
                    [
                        'code' => 'bank_transfer',
                        'name_ar' => 'تحويل بنكي (بنكك)',
                        'name_en' => 'Bank Transfer (Bankak)',
                        'type' => PaymentMethod::TYPE_BANK_TRANSFER,
                        'is_default' => false,
                        'sort_order' => 2,
                    ],
                    [
                        'code' => 'credit',
                        'name_ar' => 'آجل',
                        'name_en' => 'Credit',
                        'type' => PaymentMethod::TYPE_CREDIT,
                        'is_default' => false,
                        'sort_order' => 3,
                    ],
                    [
                        'code' => 'card',
                        'name_ar' => 'بطاقة',
                        'name_en' => 'Card',
                        'type' => PaymentMethod::TYPE_CARD,
                        'is_default' => false,
                        'sort_order' => 4,
                    ],
                ];

                $paymentMethods = [];
                foreach ($paymentMethodsData as $methodData) {
                    $paymentMethods[$methodData['code']] = PaymentMethod::query()->firstOrCreate(
                        ['store_id' => $store->id, 'code' => $methodData['code']],
                        $methodData + ['is_active' => true]
                    );
                }

                // 6. إنشاء فئات المنتجات
                $groceriesCategory = Category::query()->firstOrCreate(
                    ['store_id' => $store->id, 'name_en' => 'Groceries'],
                    [
                        'name_ar' => 'مواد غذائية',
                        'description_ar' => 'السلع التموينية والأساسية اليومية',
                        'description_en' => 'Daily essential grocery items',
                        'icon' => 'shopping_basket',
                        'color' => '#4F46E5',
                        'sort_order' => 1,
                        'is_active' => true,
                    ]
                );

                $oilsDairyCategory = Category::query()->firstOrCreate(
                    ['store_id' => $store->id, 'name_en' => 'Oils & Dairy'],
                    [
                        'name_ar' => 'زيوت وألبان',
                        'description_ar' => 'زيوت الطعام ومنتجات الحليب والألبان',
                        'description_en' => 'Cooking oils and dairy products',
                        'icon' => 'local_drink',
                        'color' => '#10B981',
                        'sort_order' => 2,
                        'is_active' => true,
                    ]
                );

                $beveragesCategory = Category::query()->firstOrCreate(
                    ['store_id' => $store->id, 'name_en' => 'Beverages & Tea'],
                    [
                        'name_ar' => 'مشروبات وشاي',
                        'description_ar' => 'الشاي والقهوة والمشروبات الساخنة والباردة',
                        'description_en' => 'Tea, coffee, and hot/cold beverages',
                        'icon' => 'coffee',
                        'color' => '#F59E0B',
                        'sort_order' => 3,
                        'is_active' => true,
                    ]
                );

                // 7. إنشاء المنتجات الخمسة المطابقة لشاشات المنتجات (3 و 4) ونقطة البيع (6) وتنبيهات المخزون (14)
                $productsSpecs = [
                    [
                        'sku' => 'PRD-0001',
                        'barcode' => '6221011234567',
                        'category_id' => $groceriesCategory->id,
                        'name_ar' => 'سكر أبيض ناعم 2 كجم',
                        'name_en' => 'Fine White Sugar 2kg',
                        'base_unit_ar' => 'قطعة',
                        'base_unit_en' => 'Piece',
                        'weight' => 2.000,
                        'weight_unit' => 'kg',
                        'cost_price' => 2100.00,
                        'sale_price' => 2850.00,
                        'replacement_price' => 2500.00,
                        'min_stock_level' => 20.000,
                        'pack_unit' => ['name_ar' => 'جوال (25 كيس)', 'name_en' => 'Sack (25 Bags)', 'factor' => 25, 'barcode' => '6221011234567025'],
                        'batches' => [
                            ['number' => 'SUG-2026-A', 'expiry' => now()->addMonths(8)->toDateString(), 'qty' => 50.000, 'cost' => 2050.00, 'replacement' => 2500.00],
                            ['number' => 'SUG-2026-B', 'expiry' => now()->addMonths(14)->toDateString(), 'qty' => 71.000, 'cost' => 2100.00, 'replacement' => 2500.00],
                        ],
                    ],
                    [
                        'sku' => 'PRD-0002',
                        'barcode' => '6221011234568',
                        'category_id' => $groceriesCategory->id,
                        'name_ar' => 'أرز مصري 1 كجم',
                        'name_en' => 'Egyptian Rice 1kg',
                        'base_unit_ar' => 'قطعة',
                        'base_unit_en' => 'Piece',
                        'weight' => 1.000,
                        'weight_unit' => 'kg',
                        'cost_price' => 1200.00,
                        'sale_price' => 1650.00,
                        'replacement_price' => 1350.00,
                        'min_stock_level' => 15.000,
                        'pack_unit' => ['name_ar' => 'كرتونة (20 كيس)', 'name_en' => 'Carton (20 Bags)', 'factor' => 20, 'barcode' => '6221011234568020'],
                        'batches' => [
                            ['number' => 'RIC-2026-A', 'expiry' => now()->addMonths(6)->toDateString(), 'qty' => 35.000, 'cost' => 1180.00, 'replacement' => 1350.00],
                            ['number' => 'RIC-2026-B', 'expiry' => now()->addMonths(12)->toDateString(), 'qty' => 50.000, 'cost' => 1200.00, 'replacement' => 1350.00],
                        ],
                    ],
                    [
                        'sku' => 'PRD-0003',
                        'barcode' => '6221011234569',
                        'category_id' => $oilsDairyCategory->id,
                        'name_ar' => 'زيت عباد الشمس 1.5 لتر',
                        'name_en' => 'Sunflower Oil 1.5L',
                        'base_unit_ar' => 'عبوة',
                        'base_unit_en' => 'Bottle',
                        'weight' => 1.500,
                        'weight_unit' => 'l',
                        'cost_price' => 2500.00,
                        'sale_price' => 3250.00,
                        'replacement_price' => 2800.00,
                        'min_stock_level' => 10.000,
                        'pack_unit' => ['name_ar' => 'كرتونة (12 عبوة)', 'name_en' => 'Carton (12 Bottles)', 'factor' => 12, 'barcode' => '6221011234569012'],
                        'batches' => [
                            ['number' => 'OIL-2026-A', 'expiry' => now()->addMonths(10)->toDateString(), 'qty' => 52.000, 'cost' => 2500.00, 'replacement' => 2800.00],
                        ],
                    ],
                    [
                        'sku' => 'PRD-0004',
                        'barcode' => '6221011234570',
                        'category_id' => $oilsDairyCategory->id,
                        'name_ar' => 'حليب طويل الأجل 1 لتر',
                        'name_en' => 'UHT Long-Life Milk 1L',
                        'base_unit_ar' => 'علبة',
                        'base_unit_en' => 'Pack',
                        'weight' => 1.000,
                        'weight_unit' => 'l',
                        'cost_price' => 900.00,
                        'sale_price' => 1200.00,
                        'replacement_price' => 1000.00,
                        'min_stock_level' => 25.000,
                        'pack_unit' => ['name_ar' => 'كرتونة (12 علبة)', 'name_en' => 'Carton (12 Packs)', 'factor' => 12, 'barcode' => '6221011234570012'],
                        'batches' => [
                            // دفعة قريبة من انتهاء الصلاحية (بعد 20 يوماً) لتوضيح نظام FEFO وتنبيهات الصلاحية
                            ['number' => 'MLK-2026-A', 'expiry' => now()->addDays(20)->toDateString(), 'qty' => 41.000, 'cost' => 880.00, 'replacement' => 1000.00],
                            ['number' => 'MLK-2026-B', 'expiry' => now()->addMonths(5)->toDateString(), 'qty' => 160.000, 'cost' => 900.00, 'replacement' => 1000.00],
                        ],
                    ],
                    [
                        'sku' => 'PRD-0005',
                        'barcode' => '6221011234571',
                        'category_id' => $beveragesCategory->id,
                        'name_ar' => 'شاي ليبتون 100 جم',
                        'name_en' => 'Lipton Tea 100g',
                        'base_unit_ar' => 'عبوة',
                        'base_unit_en' => 'Box',
                        'weight' => 100.000,
                        'weight_unit' => 'g',
                        'cost_price' => 620.00,
                        'sale_price' => 850.00,
                        'replacement_price' => 700.00,
                        'min_stock_level' => 20.000,
                        'pack_unit' => ['name_ar' => 'كرتونة (24 عبوة)', 'name_en' => 'Carton (24 Boxes)', 'factor' => 24, 'barcode' => '6221011234571024'],
                        'batches' => [
                            // كمية أقل من الحد الأدنى (8 < 20) لإظهار تنبيه انخفاض المخزون مباشرةً في شاشة 14
                            ['number' => 'TEA-2026-A', 'expiry' => now()->addMonths(16)->toDateString(), 'qty' => 8.000, 'cost' => 620.00, 'replacement' => 700.00],
                        ],
                    ],
                ];

                $createdProducts = [];
                $createdBaseUnits = [];
                $firstBatches = [];

                foreach ($productsSpecs as $spec) {
                    $product = Product::query()->firstOrCreate(
                        ['store_id' => $store->id, 'sku' => $spec['sku']],
                        [
                            'category_id' => $spec['category_id'],
                            'barcode' => $spec['barcode'],
                            'name_ar' => $spec['name_ar'],
                            'name_en' => $spec['name_en'],
                            'base_unit_ar' => $spec['base_unit_ar'],
                            'base_unit_en' => $spec['base_unit_en'],
                            'weight' => $spec['weight'],
                            'weight_unit' => $spec['weight_unit'],
                            'cost_price' => $spec['cost_price'],
                            'sale_price' => $spec['sale_price'],
                            'replacement_price' => $spec['replacement_price'],
                            'min_stock_level' => $spec['min_stock_level'],
                            'tax_rate' => 0.00,
                            'track_expiry' => true,
                            'track_inventory' => true,
                            'is_active' => true,
                        ]
                    );
                    $createdProducts[$spec['sku']] = $product;

                    // إنشاء الوحدة الأساسية (معامل التحويل = 1)
                    $baseUnit = ProductUnit::query()->firstOrCreate(
                        [
                            'store_id' => $store->id,
                            'product_id' => $product->id,
                            'is_base_unit' => true,
                        ],
                        [
                            'name_ar' => $spec['base_unit_ar'],
                            'name_en' => $spec['base_unit_en'],
                            'barcode' => $spec['barcode'],
                            'conversion_factor' => 1.0000,
                            'cost_price' => $spec['cost_price'],
                            'sale_price' => $spec['sale_price'],
                            'replacement_price' => $spec['replacement_price'],
                            'is_default_sale' => true,
                            'is_default_purchase' => false,
                            'is_active' => true,
                        ]
                    );
                    $createdBaseUnits[$spec['sku']] = $baseUnit;

                    // إنشاء الوحدة الكبرى (كرتونة / جوال) بسعر جملة مخفض قليلاً
                    $pack = $spec['pack_unit'];
                    ProductUnit::query()->firstOrCreate(
                        [
                            'store_id' => $store->id,
                            'product_id' => $product->id,
                            'barcode' => $pack['barcode'],
                        ],
                        [
                            'name_ar' => $pack['name_ar'],
                            'name_en' => $pack['name_en'],
                            'conversion_factor' => $pack['factor'],
                            'cost_price' => round($spec['cost_price'] * $pack['factor'], 2),
                            'sale_price' => round($spec['sale_price'] * $pack['factor'] * 0.97, 2),
                            'replacement_price' => round($spec['replacement_price'] * $pack['factor'], 2),
                            'is_base_unit' => false,
                            'is_default_sale' => false,
                            'is_default_purchase' => true,
                            'is_active' => true,
                        ]
                    );

                    // إنشاء دفعات الصلاحية (FEFO) وتسجيل حركة الرصيد الافتتاحي
                    foreach ($spec['batches'] as $index => $batchData) {
                        $batch = ProductBatch::query()->firstOrCreate(
                            [
                                'store_id' => $store->id,
                                'branch_id' => $mainBranch->id,
                                'product_id' => $product->id,
                                'batch_number' => $batchData['number'],
                            ],
                            [
                                'manufacture_date' => now()->subMonths(2)->toDateString(),
                                'expiry_date' => $batchData['expiry'],
                                'initial_quantity' => $batchData['qty'],
                                'remaining_quantity' => $batchData['qty'],
                                'cost_price' => $batchData['cost'],
                                'replacement_price' => $batchData['replacement'],
                                'received_at' => now()->subDays(5 - $index),
                                'is_active' => true,
                            ]
                        );

                        if ($index === 0) {
                            $firstBatches[$spec['sku']] = $batch;
                        }

                        if ($batch->wasRecentlyCreated) {
                            StockMovement::query()->create([
                                'store_id' => $store->id,
                                'branch_id' => $mainBranch->id,
                                'product_id' => $product->id,
                                'product_batch_id' => $batch->id,
                                'user_id' => $owner->id,
                                'type' => StockMovement::TYPE_OPENING_STOCK,
                                'quantity_change' => $batchData['qty'],
                                'stock_before' => 0.00,
                                'stock_after' => round((float) $batchData['qty'], 2),
                                'unit_cost' => $batchData['cost'],
                                'notes' => 'رصيد افتتاحي للدفعة ' . $batchData['number'],
                                'client_created_at' => now()->subDays(5),
                                'synced_at' => now()->subDays(5),
                            ]);
                        }
                    }
                }

                // 8. إنشاء العميل النقدي الافتراضي + عميل آجل + المورد "شركة النور للتجارة"
                $walkInCustomer = Customer::query()->firstOrCreate(
                    ['store_id' => $store->id, 'is_default' => true],
                    [
                        'branch_id' => $mainBranch->id,
                        'name_ar' => 'عميل نقدي افتراضي',
                        'name_en' => 'Walk-in Cash Customer',
                        'credit_limit' => 0.00,
                        'current_balance' => 0.00,
                        'is_active' => true,
                        'notes' => 'العميل الافتراضي للمبيعات النقدية السريعة في نقطة البيع',
                    ]
                );

                $creditCustomer = Customer::query()->firstOrCreate(
                    ['store_id' => $store->id, 'phone' => '+249912399900'],
                    [
                        'branch_id' => $mainBranch->id,
                        'name_ar' => 'بقالة البركة',
                        'name_en' => 'Al-Baraka Grocery',
                        'address_ar' => 'بحري - حي الصافية',
                        'address_en' => 'Al-Safiya, Khartoum North',
                        'credit_limit' => 500000.00,
                        'current_balance' => 15000.00,
                        'is_default' => false,
                        'is_active' => true,
                    ]
                );

                $supplier = Supplier::query()->firstOrCreate(
                    ['store_id' => $store->id, 'phone' => '+249912388800'],
                    [
                        'branch_id' => $mainBranch->id,
                        'name_ar' => 'شركة النور للتجارة',
                        'name_en' => 'Al-Noor Trading Co.',
                        'contact_person' => 'عثمان حسن',
                        'email' => 'sales@alnoor-trading.sd',
                        'address_ar' => 'السوق المركزي - الخرطوم',
                        'address_en' => 'Central Market, Khartoum',
                        'current_balance' => 0.00,
                        'is_active' => true,
                    ]
                );

                // 9. إنشاء فاتورة شراء تجريبية مطابقة لشاشة 10 (#10025)
                if (!Purchase::query()->where('invoice_number', 'PUR-BR01-10025')->exists()) {
                    $purchase = Purchase::query()->create([
                        'store_id' => $store->id,
                        'branch_id' => $mainBranch->id,
                        'supplier_id' => $supplier->id,
                        'user_id' => $owner->id,
                        'invoice_number' => 'PUR-BR01-10025',
                        'supplier_invoice_number' => 'SUP-8841',
                        'purchase_date' => now()->subDays(2)->toDateString(),
                        'status' => Purchase::STATUS_RECEIVED,
                        'payment_status' => Purchase::PAYMENT_PAID,
                        'subtotal' => 235000.00,
                        'discount_amount' => 0.00,
                        'tax_amount' => 0.00,
                        'total_amount' => 235000.00,
                        'paid_amount' => 235000.00,
                        'remaining_amount' => 0.00,
                        'payment_method' => PaymentMethod::TYPE_BANK_TRANSFER,
                        'notes' => 'توريد بضائع أساسية للفرع الرئيسي',
                        'client_created_at' => now()->subDays(2),
                        'synced_at' => now()->subDays(2),
                    ]);

                    PurchaseItem::query()->create([
                        'store_id' => $store->id,
                        'purchase_id' => $purchase->id,
                        'product_id' => $createdProducts['PRD-0001']->id,
                        'product_unit_id' => $createdBaseUnits['PRD-0001']->id,
                        'product_batch_id' => $firstBatches['PRD-0001']->id,
                        'batch_number' => 'SUG-2026-A',
                        'expiry_date' => $firstBatches['PRD-0001']->expiry_date,
                        'quantity' => 50.000,
                        'conversion_factor' => 1.0000,
                        'base_quantity' => 50.000,
                        'cost_price' => 2100.00,
                        'sale_price' => 2850.00,
                        'replacement_price' => 2500.00,
                        'line_total' => 105000.00,
                    ]);

                    PurchaseItem::query()->create([
                        'store_id' => $store->id,
                        'purchase_id' => $purchase->id,
                        'product_id' => $createdProducts['PRD-0003']->id,
                        'product_unit_id' => $createdBaseUnits['PRD-0003']->id,
                        'product_batch_id' => $firstBatches['PRD-0003']->id,
                        'batch_number' => 'OIL-2026-A',
                        'expiry_date' => $firstBatches['PRD-0003']->expiry_date,
                        'quantity' => 52.000,
                        'conversion_factor' => 1.0000,
                        'base_quantity' => 52.000,
                        'cost_price' => 2500.00,
                        'sale_price' => 3250.00,
                        'replacement_price' => 2800.00,
                        'line_total' => 130000.00,
                    ]);
                }

                // 10. فتح وردية تجريبية للكاشير محمد عبدالله
                $shift = Shift::query()->firstOrCreate(
                    ['store_id' => $store->id, 'shift_number' => 'SH-BR01-00001'],
                    [
                        'branch_id' => $mainBranch->id,
                        'device_id' => $posDevice->id,
                        'user_id' => $cashier->id,
                        'status' => Shift::STATUS_OPEN,
                        'opening_cash' => 50000.00,
                        'expected_cash' => 50000.00,
                        'opened_at' => now()->startOfDay()->addHours(8),
                        'client_created_at' => now()->startOfDay()->addHours(8),
                        'synced_at' => now()->startOfDay()->addHours(8),
                    ]
                );

                // 11. إنشاء فاتورة مبيعات واقعية مطابقة لشاشات (6، 7، 8) بدفع مختلط + تثبيت التكلفة + خصم FEFO
                if (!Sale::query()->where('store_id', $store->id)->exists()) {
                    // توليد رقم الفاتورة ذرياً مع lockForUpdate() عبر الجهاز والفرع
                    $allocated = $posDevice->allocateNextInvoiceNumber();

                    // الأصناف المطابقة لصورة الإيصال: 1 سكر (2850) + 2 زيت (6500) + 1 حليب (1200) = 10,550 ج.س
                    $sale = Sale::query()->create([
                        'store_id' => $store->id,
                        'branch_id' => $mainBranch->id,
                        'device_id' => $posDevice->id,
                        'shift_id' => $shift->id,
                        'user_id' => $cashier->id,
                        'customer_id' => $walkInCustomer->id,
                        'invoice_number' => $allocated['invoice_number'],
                        'sequence_number' => $allocated['sequence'],
                        'status' => Sale::STATUS_COMPLETED,
                        'payment_status' => Sale::PAYMENT_PAID,
                        'subtotal' => 10550.00,
                        'discount_type' => 'fixed',
                        'discount_value' => 0.00,
                        'discount_amount' => 0.00,
                        'tax_amount' => 0.00,
                        'total_amount' => 10550.00,
                        'paid_amount' => 10550.00,
                        'change_amount' => 0.00,
                        'remaining_amount' => 0.00,
                        'total_cost' => 7930.00, // 2050 + (2 * 2500) + 880
                        'total_replacement_cost' => 9100.00, // 2500 + (2 * 2800) + 1000
                        'profit_amount' => 2620.00, // 10550 - 7930
                        'notes' => 'فاتورة تجريبية مطابقة لشاشة نقطة البيع بدفع مختلط (نقداً + بنكك)',
                        'is_offline' => false,
                        'client_created_at' => now()->subMinutes(15),
                        'synced_at' => now()->subMinutes(15),
                        'clock_drift_seconds' => 0,
                    ]);

                    $saleLines = [
                        ['sku' => 'PRD-0001', 'qty' => 1.000, 'price' => 2850.00],
                        ['sku' => 'PRD-0003', 'qty' => 2.000, 'price' => 3250.00],
                        ['sku' => 'PRD-0004', 'qty' => 1.000, 'price' => 1200.00],
                    ];

                    foreach ($saleLines as $line) {
                        $prod = $createdProducts[$line['sku']];
                        $unit = $createdBaseUnits[$line['sku']];
                        // صرف من أقدم دفعة صلاحية وفق FEFO
                        $batch = $firstBatches[$line['sku']];
                        $qtyBefore = (float) $batch->remaining_quantity;
                        $qtyAfter = round($qtyBefore - $line['qty'], 3);
                        $batch->update(['remaining_quantity' => $qtyAfter]);

                        $lineTotal = round($line['qty'] * $line['price'], 2);
                        $lineCost = round($line['qty'] * (float) $batch->cost_price, 2);

                        SaleItem::query()->create([
                            'store_id' => $store->id,
                            'sale_id' => $sale->id,
                            'product_id' => $prod->id,
                            'product_unit_id' => $unit->id,
                            'product_batch_id' => $batch->id,
                            'product_name_ar' => $prod->name_ar,
                            'product_name_en' => $prod->name_en,
                            'unit_name_ar' => $unit->name_ar,
                            'unit_name_en' => $unit->name_en,
                            'conversion_factor' => 1.0000,
                            'quantity' => $line['qty'],
                            'base_quantity' => $line['qty'],
                            'returned_quantity' => 0.000,
                            'unit_price' => $line['price'],
                            'cost_price' => $batch->cost_price,
                            'replacement_price' => $batch->replacement_price,
                            'line_total' => $lineTotal,
                            'line_cost' => $lineCost,
                            'line_profit' => round($lineTotal - $lineCost, 2),
                        ]);

                        StockMovement::query()->create([
                            'store_id' => $store->id,
                            'branch_id' => $mainBranch->id,
                            'product_id' => $prod->id,
                            'product_batch_id' => $batch->id,
                            'user_id' => $cashier->id,
                            'type' => StockMovement::TYPE_SALE,
                            'quantity_change' => -$line['qty'],
                            'stock_before' => round($qtyBefore, 2),
                            'stock_after' => round($qtyAfter, 2),
                            'unit_cost' => $batch->cost_price,
                            'reference_type' => Sale::class,
                            'reference_id' => $sale->id,
                            'notes' => 'صرف مبيعات للفاتورة ' . $sale->invoice_number,
                            'client_created_at' => now()->subMinutes(15),
                            'synced_at' => now()->subMinutes(15),
                        ]);
                    }

                    // تسجيل الدفع المختلط (6,000 نقداً + 4,550 تحويل بنكك)
                    SalePayment::query()->create([
                        'store_id' => $store->id,
                        'branch_id' => $mainBranch->id,
                        'sale_id' => $sale->id,
                        'shift_id' => $shift->id,
                        'payment_method_id' => $paymentMethods['cash']->id,
                        'method_type' => PaymentMethod::TYPE_CASH,
                        'amount' => 6000.00,
                        'client_created_at' => now()->subMinutes(15),
                        'synced_at' => now()->subMinutes(15),
                    ]);

                    SalePayment::query()->create([
                        'store_id' => $store->id,
                        'branch_id' => $mainBranch->id,
                        'sale_id' => $sale->id,
                        'shift_id' => $shift->id,
                        'payment_method_id' => $paymentMethods['bank_transfer']->id,
                        'method_type' => PaymentMethod::TYPE_BANK_TRANSFER,
                        'amount' => 4550.00,
                        'reference_number' => 'BNK-20261202-9941',
                        'notes' => 'تحويل عبر تطبيق بنكك',
                        'client_created_at' => now()->subMinutes(15),
                        'synced_at' => now()->subMinutes(15),
                    ]);

                    // تسجيل سند تحصيل جزئي من عميل آجل (5,000 ج.س نقداً)
                    DebtPayment::query()->create([
                        'store_id' => $store->id,
                        'branch_id' => $mainBranch->id,
                        'shift_id' => $shift->id,
                        'user_id' => $cashier->id,
                        'payable_type' => Customer::class,
                        'payable_id' => $creditCustomer->id,
                        'direction' => DebtPayment::DIRECTION_IN_FROM_CUSTOMER,
                        'amount' => 5000.00,
                        'balance_before' => 20000.00,
                        'balance_after' => 15000.00,
                        'payment_method' => PaymentMethod::TYPE_CASH,
                        'notes' => 'دفعة سداد جزئي من حساب بقالة البركة',
                        'paid_at' => now()->subMinutes(10),
                        'client_created_at' => now()->subMinutes(10),
                        'synced_at' => now()->subMinutes(10),
                        'clock_drift_seconds' => 0,
                    ]);

                    // تسجيل مصروف تشغيلي (كهرباء ومولد) بقيمة 3,500 ج.س
                    Expense::query()->create([
                        'store_id' => $store->id,
                        'branch_id' => $mainBranch->id,
                        'shift_id' => $shift->id,
                        'user_id' => $owner->id,
                        'category_ar' => 'مرافق وطاقة',
                        'category_en' => 'Utilities & Power',
                        'title_ar' => 'شحن كهرباء المتجر',
                        'title_en' => 'Store Electricity Top-up',
                        'amount' => 3500.00,
                        'payment_method' => PaymentMethod::TYPE_CASH,
                        'expense_date' => now()->toDateString(),
                        'notes' => 'شحن عداد الكهرباء للفرع الرئيسي',
                        'client_created_at' => now()->subMinutes(5),
                        'synced_at' => now()->subMinutes(5),
                        'clock_drift_seconds' => 0,
                    ]);

                    // تحديث مجاميع الوردية لتطابق العمليات الفعلية بدقة
                    $shift->update([
                        'total_sales_cash' => 6000.00,
                        'total_sales_bank' => 4550.00,
                        'total_debt_collections' => 5000.00,
                        'total_expenses' => 3500.00,
                        'expected_cash' => 57500.00, // 50000 + 6000 + 5000 - 3500
                    ]);

                    // تسجيل حدث في سجل التدقيق (AuditLog)
                    AuditLog::record(
                        action: 'demo_store_seeded',
                        auditable: $store,
                        oldValues: null,
                        newValues: [
                            'store_name' => $store->name_ar,
                            'branch_code' => $mainBranch->code,
                            'device_code' => $posDevice->device_code,
                            'sample_invoice' => $sale->invoice_number,
                        ],
                        metadata: ['currency' => 'SDG', 'source' => 'SmartStoreDemoSeeder'],
                        storeId: $store->id,
                        branchId: $mainBranch->id,
                        userId: $owner->id
                    );
                }
            });
        });
    }
}
