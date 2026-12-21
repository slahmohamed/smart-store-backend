<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchProduct;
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
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\StoreSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Traits\HasOfflineSync;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * خدمة المزامنة المجمّعة والتفاضلية لمعمارية Hybrid Offline-First (BatchSyncService)
 * تتولى:
 * 1. معالجة دفعات المزامنة (POST /api/sync/batch) بحد أقصى 50 عملية مع منع التكرار عبر local_uuid (already_synced).
 * 2. عزل كل عملية/فاتورة داخل DB::transaction مستقلة مع lockForUpdate()؛ الفواتير السليمة تُحفظ في synced_uuids
 *    والفواتير المتعارضة تُرجع في conflicts مع سبب عربي واضح دون إلغاء بقية الدفعة.
 * 3. المزامنة التفاضلية الخفيفة (GET /api/sync/delta) بحد أقصى 100 سجل لكل دفعة، مع توقيت السيرفر server_time (UTC)
 *    وروابط الصور فقط (image_url) دون أي Base64 لحماية الرام والإنترنت.
 */
class BatchSyncService
{
    /**
     * الحد الأقصى المقبول لاختلاف ساعة الهاتف بالثواني قبل تسجيل تنبيه رقابي (5 دقائق = 300 ثانية)
     */
    public const CLOCK_SKEW_THRESHOLD_SECONDS = 300;

    /**
     * الحد الأقصى لعدد السجلات في الدفعة الواحدة للمزامنة التفاضلية (Delta Sync)
     */
    public const DELTA_BATCH_LIMIT = 100;

    /**
     * حقن الخدمات التشغيلية لتنفيذ العمليات المزامنة بنفس قواعد الأونلاين الصارمة
     */
    public function __construct(
        protected SaleService $saleService,
        protected PurchaseService $purchaseService,
        protected InventoryService $inventoryService,
        protected FinanceService $financeService
    ) {}

    /**
     * معالجة دفعة مزامنة كاملة قادمة من جهاز يعمل بنظام Hybrid Offline-First
     * كل عملية تُنفّذ داخل معاملة DB::transaction مستقلة لحماية سلامة البيانات وعزل التعارضات.
     *
     * @param array<string, mixed> $payload حزمة المزامنة (بيانات الجهاز + قوائم العمليات بحد أقصى 50)
     * @param User $user المستخدم المصادق عليه
     * @return array<string, mixed> تقرير تفصيلي يشمل synced_uuids و already_synced و conflicts و server_time
     */
    public function processBatch(array $payload, User $user): array
    {
        $serverNow = now()->utc();
        // الكاشير يزامن ويبيع دائماً من فرعه المربوط به فقط
        $branchId = $user->isCashierOnly()
            ? (int) $user->branch_id
            : (int) ($payload['branch_id'] ?? $user->branch_id);

        // 1. رصد ومعالجة اختلاف ساعة الجهاز (Clock Skew Detection)
        $clockSkewSeconds = 0;
        $clockSkewDetected = false;

        if (!empty($payload['client_timestamp'])) {
            $clockSkewSeconds = HasOfflineSync::calculateClockDriftSeconds($payload['client_timestamp'], $serverNow);
            $clockSkewDetected = abs($clockSkewSeconds) > self::CLOCK_SKEW_THRESHOLD_SECONDS;
        }

        // تحديث أو تسجيل بيانات الجهاز وحفظ آخر انحراف مرصود لساعته
        $device = null;
        if (!empty($payload['device_code'])) {
            $device = Device::query()->firstOrCreate(
                [
                    'store_id' => $user->store_id,
                    'branch_id' => $branchId,
                    'device_code' => $payload['device_code'],
                ],
                [
                    'name' => $payload['device_name'] ?? ('جهاز ' . $payload['device_code']),
                    'platform' => $payload['platform'] ?? 'android',
                    'is_active' => true,
                ]
            );

            $device->update([
                'last_synced_at' => $serverNow,
                'last_clock_drift_seconds' => $clockSkewSeconds,
            ]);
        }

        // توثيق تنبيه رقابي في سجل التدقيق إذا تجاوز اختلاف ساعة الهاتف الحد المسموح
        if ($clockSkewDetected) {
            AuditLog::record(
                action: 'sync_clock_drift',
                auditable: $device,
                newValues: [
                    'device_code' => $payload['device_code'] ?? null,
                    'client_timestamp' => $payload['client_timestamp'],
                    'server_timestamp' => $serverNow->toIso8601String(),
                    'clock_drift_seconds' => $clockSkewSeconds,
                ],
                metadata: ['threshold_seconds' => self::CLOCK_SKEW_THRESHOLD_SECONDS],
                storeId: $user->store_id,
                branchId: $branchId,
                userId: $user->id
            );
        }

        $results = [
            'products' => [],
            'shifts' => [],
            'customers' => [],
            'sales' => [],
            'sale_returns' => [],
            'purchases' => [],
            'stock_adjustments' => [],
            'debt_payments' => [],
            'expenses' => [],
        ];

        $syncedUuids = [];
        $alreadySynced = [];
        $alreadySyncedUuids = [];
        $conflicts = [];

        $summary = ['synced' => 0, 'duplicate_skipped' => 0, 'already_synced' => 0, 'failed' => 0, 'conflicts' => 0];

        // دالة مساعدة لتسجيل تكرار العملية (Idempotency) كـ already_synced دون تكرارها
        $recordAlreadySynced = function (string $bucket, string $uuid, int $serverId, array $extra = []) use (
            &$results,
            &$alreadySynced,
            &$alreadySyncedUuids,
            &$summary
        ): void {
            $results[$bucket][] = array_merge([
                'uuid' => $uuid,
                'local_uuid' => $uuid,
                'status' => 'duplicate_skipped',
                'sync_status' => 'already_synced',
                'already_synced' => true,
                'server_id' => $serverId,
            ], $extra);
            $alreadySynced[] = array_merge([
                'local_uuid' => $uuid,
                'uuid' => $uuid,
                'entity_type' => $bucket,
                'status' => 'already_synced',
                'server_id' => $serverId,
            ], $extra);
            $alreadySyncedUuids[] = $uuid;
            $summary['duplicate_skipped']++;
            $summary['already_synced']++;
        };

        // دالة مساعدة لتسجيل تعارض/فشل عملية فردية دون إلغاء باقي الدفعة
        $recordConflict = function (string $bucket, string $uuid, string $reason, int $httpStatus = 422) use (
            &$results,
            &$conflicts,
            &$summary
        ): void {
            $results[$bucket][] = [
                'uuid' => $uuid,
                'local_uuid' => $uuid,
                'status' => 'failed',
                'sync_status' => 'conflict',
                'http_status' => $httpStatus,
                'error' => $reason,
            ];
            $conflicts[] = [
                'local_uuid' => $uuid,
                'uuid' => $uuid,
                'entity_type' => $bucket,
                'status' => 'conflict',
                'http_status' => $httpStatus,
                'reason' => $reason,
            ];
            $summary['failed']++;
            $summary['conflicts']++;
        };

        // 1.ب مزامنة المنتجات المضافة أوفلاين من المناطق النائية (بمنع التكرار عبر uuid وتهيئة الوحدة والرصيد الافتتاحي)
        foreach ($payload['products'] ?? [] as $prodData) {
            $uuid = (string) ($prodData['local_uuid'] ?? $prodData['uuid']);
            try {
                if (!$user->can('products.create')) {
                    $recordConflict('products', $uuid, 'ليس لديك صلاحية إضافة منتجات جديدة.', 403);
                    continue;
                }

                $existing = Product::query()->where('uuid', $uuid)->first();
                if ($existing !== null) {
                    $recordAlreadySynced('products', $uuid, $existing->id);
                    continue;
                }

                $product = DB::transaction(function () use ($prodData, $uuid, $user, $branchId): Product {
                    $costPrice = round((float) ($prodData['cost_price'] ?? 0), 2);
                    $salePrice = round((float) ($prodData['sale_price'] ?? 0), 2);
                    $baseUnitAr = trim((string) ($prodData['base_unit_ar'] ?? $prodData['sell_unit'] ?? 'حبة')) ?: 'حبة';
                    $baseUnitEn = trim((string) ($prodData['base_unit_en'] ?? 'Piece')) ?: 'Piece';
                    $replCost = isset($prodData['replacement_cost'])
                        ? round((float) $prodData['replacement_cost'], 2)
                        : (isset($prodData['replacement_price']) ? round((float) $prodData['replacement_price'], 2) : $costPrice);

                    $p = Product::query()->create([
                        'uuid' => $uuid,
                        'store_id' => $user->store_id,
                        'category_id' => !empty($prodData['category_id']) ? (int) $prodData['category_id'] : null,
                        'sku' => !empty($prodData['sku']) ? trim((string) $prodData['sku']) : ('PRD-' . strtoupper(substr(uniqid(), -6))),
                        'barcode' => !empty($prodData['barcode']) ? trim((string) $prodData['barcode']) : null,
                        'name_ar' => trim((string) $prodData['name_ar']),
                        'name_en' => trim((string) ($prodData['name_en'] ?? $prodData['name_ar'])),
                        'base_unit_ar' => $baseUnitAr,
                        'base_unit_en' => $baseUnitEn,
                        'purchase_unit' => trim((string) ($prodData['purchase_unit'] ?? 'وحدة')) ?: 'وحدة',
                        'sell_unit' => trim((string) ($prodData['sell_unit'] ?? $baseUnitAr)) ?: $baseUnitAr,
                        'conversion_factor' => max(1.0, (float) ($prodData['conversion_factor'] ?? 1.0)),
                        'cost_price' => $costPrice,
                        'sale_price' => $salePrice,
                        'replacement_price' => $replCost,
                        'replacement_cost' => $replCost,
                        'min_stock_level' => (float) ($prodData['min_stock_level'] ?? 5),
                        'track_expiry' => ($prodData['track_expiry'] ?? true) !== false,
                        'track_inventory' => ($prodData['track_inventory'] ?? true) !== false,
                        'is_active' => true,
                    ]);

                    ProductUnit::query()->create([
                        'store_id' => $user->store_id,
                        'product_id' => $p->id,
                        'name_ar' => $baseUnitAr,
                        'name_en' => $baseUnitEn,
                        'barcode' => $p->barcode,
                        'conversion_factor' => 1.0,
                        'cost_price' => $costPrice,
                        'sale_price' => $salePrice,
                        'replacement_price' => $replCost,
                        'is_base_unit' => true,
                        'is_default_sale' => true,
                        'is_active' => true,
                    ]);

                    $initialStock = (float) ($prodData['initial_stock'] ?? 0);
                    if ($initialStock > 0) {
                        $this->inventoryService->addStock(
                            branchId: (int) ($prodData['branch_id'] ?? $branchId),
                            product: $p,
                            baseQuantity: $initialStock,
                            costPrice: $costPrice,
                            replacementPrice: $replCost,
                            batchNumber: null,
                            expiryDate: null,
                            movementType: \App\Models\StockMovement::TYPE_OPENING,
                            referenceType: Product::class,
                            referenceId: $p->id,
                            userId: $user->id,
                            notes: 'رصيد افتتاحي مزامَن أوفلاين'
                        );
                    }

                    return $p;
                });

                $results['products'][] = [
                    'uuid' => $uuid,
                    'local_uuid' => $uuid,
                    'status' => 'synced',
                    'sync_status' => 'synced',
                    'server_id' => $product->id,
                ];
                $syncedUuids[] = $uuid;
                $summary['synced']++;
            } catch (Throwable $e) {
                $recordConflict('products', $uuid, $e->getMessage(), 422);
            }
        }

        // 2. مزامنة العملاء المضافين أوفلاين أولاً لربطهم بالفواتير الآجلة عبر customer_uuid
        $customerUuidMap = [];
        foreach ($payload['customers'] ?? [] as $custData) {
            $uuid = (string) ($custData['local_uuid'] ?? $custData['uuid']);
            try {
                $existing = Customer::query()
                    ->where(fn ($q) => $q->where('local_uuid', $uuid)->orWhere('uuid', $uuid))
                    ->first();

                if ($existing !== null) {
                    $customerUuidMap[$uuid] = $existing->id;
                    $recordAlreadySynced('customers', $uuid, $existing->id);
                    continue;
                }

                $customer = DB::transaction(function () use ($custData, $uuid, $user, $branchId): Customer {
                    return Customer::query()->create([
                        'uuid' => $uuid,
                        'local_uuid' => $uuid,
                        'store_id' => $user->store_id,
                        'branch_id' => $custData['branch_id'] ?? $branchId,
                        'name_ar' => trim((string) $custData['name_ar']),
                        'name_en' => trim((string) ($custData['name_en'] ?? $custData['name_ar'])),
                        'phone' => isset($custData['phone']) ? trim((string) $custData['phone']) : null,
                        'email' => $custData['email'] ?? null,
                        'address_ar' => $custData['address_ar'] ?? null,
                        'credit_limit' => (float) ($custData['credit_limit'] ?? 0),
                        'is_default' => false,
                        'is_active' => true,
                    ]);
                });

                $customerUuidMap[$uuid] = $customer->id;
                $results['customers'][] = [
                    'uuid' => $uuid,
                    'local_uuid' => $uuid,
                    'status' => 'synced',
                    'sync_status' => 'synced',
                    'server_id' => $customer->id,
                ];
                $syncedUuids[] = $uuid;
                $summary['synced']++;
            } catch (Throwable $e) {
                $recordConflict('customers', $uuid, $e->getMessage(), 422);
            }
        }

        // 3. مزامنة الورديات (لربط الفواتير والدفعات بمعرّف الوردية)
        $shiftUuidMap = [];
        foreach ($payload['shifts'] ?? [] as $shiftData) {
            $uuid = (string) ($shiftData['local_uuid'] ?? $shiftData['uuid']);
            try {
                $existing = Shift::query()->where('uuid', $uuid)->first();
                if ($existing !== null) {
                    if (($shiftData['status'] ?? null) === Shift::STATUS_CLOSED && $existing->status === Shift::STATUS_OPEN) {
                        $existing = DB::transaction(fn () => $this->financeService->closeShift($existing, $shiftData, $user));
                        $results['shifts'][] = [
                            'uuid' => $uuid,
                            'local_uuid' => $uuid,
                            'status' => 'synced',
                            'sync_status' => 'synced',
                            'server_id' => $existing->id,
                        ];
                        $syncedUuids[] = $uuid;
                        $summary['synced']++;
                    } else {
                        $recordAlreadySynced('shifts', $uuid, $existing->id);
                    }
                    $shiftUuidMap[$uuid] = $existing->id;
                    continue;
                }

                $shiftData['branch_id'] = $shiftData['branch_id'] ?? $branchId;
                $shiftData['device_id'] = $device?->id;
                $shift = DB::transaction(function () use ($shiftData, $user): Shift {
                    $created = $this->financeService->openShift($shiftData, $user);
                    if (($shiftData['status'] ?? null) === Shift::STATUS_CLOSED && isset($shiftData['actual_cash'])) {
                        $created = $this->financeService->closeShift($created, $shiftData, $user);
                    }
                    return $created;
                });

                $shiftUuidMap[$uuid] = $shift->id;
                $results['shifts'][] = [
                    'uuid' => $uuid,
                    'local_uuid' => $uuid,
                    'status' => 'synced',
                    'sync_status' => 'synced',
                    'server_id' => $shift->id,
                ];
                $syncedUuids[] = $uuid;
                $summary['synced']++;
            } catch (Throwable $e) {
                $recordConflict('shifts', $uuid, $e->getMessage(), 422);
            }
        }

        // 4. مزامنة فواتير المبيعات (كل فاتورة داخل DB::transaction مستقلة مع lockForUpdate() على صفوف المخزون)
        foreach ($payload['sales'] ?? [] as $saleData) {
            $uuid = (string) ($saleData['local_uuid'] ?? $saleData['uuid']);
            if (!$user->can('sales.create')) {
                $recordConflict(
                    'sales',
                    $uuid,
                    app()->getLocale() === 'en'
                        ? 'You do not have permission to create sales.'
                        : 'ليس لديك الصلاحية الكافية لإنشاء فواتير مبيعات.',
                    403
                );
                continue;
            }
            try {
                // التحقق من عدم تكرار الفاتورة عبر local_uuid أو uuid (Idempotency)
                $existing = Sale::query()
                    ->where(fn ($q) => $q->where('local_uuid', $uuid)->orWhere('uuid', $uuid))
                    ->first();

                if ($existing !== null) {
                    $recordAlreadySynced('sales', $uuid, $existing->id, [
                        'invoice_number' => $existing->invoice_number,
                    ]);
                    continue;
                }

                // ربط الوردية أو العميل المضاف أوفلاين عبر UUID إن وُجد
                if (!empty($saleData['shift_uuid']) && isset($shiftUuidMap[$saleData['shift_uuid']])) {
                    $saleData['shift_id'] = $shiftUuidMap[$saleData['shift_uuid']];
                }
                if (!empty($saleData['customer_uuid'])) {
                    if (isset($customerUuidMap[$saleData['customer_uuid']])) {
                        $saleData['customer_id'] = $customerUuidMap[$saleData['customer_uuid']];
                    } else {
                        $matchedCust = Customer::query()
                            ->where('local_uuid', $saleData['customer_uuid'])
                            ->orWhere('uuid', $saleData['customer_uuid'])
                            ->first();
                        if ($matchedCust !== null) {
                            $saleData['customer_id'] = $matchedCust->id;
                        }
                    }
                }

                $saleData['uuid'] = $uuid;
                $saleData['local_uuid'] = $uuid;
                $saleData['branch_id'] = $user->isCashierOnly()
                    ? (int) $user->branch_id
                    : ($saleData['branch_id'] ?? $branchId);
                $saleData['device_id'] = $device?->id;
                $saleData['is_offline'] = true;

                // كل فاتورة تُعالج في Transaction مستقلة مع lockForUpdate() داخل SaleService
                $sale = DB::transaction(fn (): Sale => $this->saleService->createSale($saleData, $user));

                $results['sales'][] = [
                    'uuid' => $uuid,
                    'local_uuid' => $uuid,
                    'status' => 'synced',
                    'sync_status' => 'synced',
                    'server_id' => $sale->id,
                    'invoice_number' => $sale->invoice_number,
                    'clock_drift_seconds' => $sale->clock_drift_seconds,
                ];
                $syncedUuids[] = $uuid;
                $summary['synced']++;
            } catch (DomainException $e) {
                // تعارض منطقي (مثل نفاد المخزون أوفلاين) يُضاف إلى conflicts دون إلغاء باقي الدفعة
                $recordConflict('sales', $uuid, $e->getMessage(), 422);
            } catch (Throwable $e) {
                $recordConflict('sales', $uuid, $e->getMessage(), 500);
            }
        }

        // 5. مزامنة مرتجعات المبيعات
        foreach ($payload['sale_returns'] ?? [] as $retData) {
            $uuid = (string) ($retData['local_uuid'] ?? $retData['uuid']);
            try {
                $existing = SaleReturn::query()->where('uuid', $uuid)->first();
                if ($existing !== null) {
                    $recordAlreadySynced('sale_returns', $uuid, $existing->id);
                    continue;
                }

                $return = DB::transaction(function () use ($retData, $user): SaleReturn {
                    $sale = !empty($retData['sale_uuid'])
                        ? Sale::query()
                            ->where('local_uuid', $retData['sale_uuid'])
                            ->orWhere('uuid', $retData['sale_uuid'])
                            ->firstOrFail()
                        : Sale::query()->findOrFail($retData['sale_id']);

                    return $this->saleService->createReturn($sale, $retData, $user);
                });

                $results['sale_returns'][] = [
                    'uuid' => $uuid,
                    'local_uuid' => $uuid,
                    'status' => 'synced',
                    'sync_status' => 'synced',
                    'server_id' => $return->id,
                ];
                $syncedUuids[] = $uuid;
                $summary['synced']++;
            } catch (Throwable $e) {
                $recordConflict('sale_returns', $uuid, $e->getMessage(), 422);
            }
        }

        // 6. مزامنة فواتير المشتريات (محمية بصلاحية purchases.create)
        foreach ($payload['purchases'] ?? [] as $purData) {
            $uuid = (string) ($purData['local_uuid'] ?? $purData['uuid']);
            if (!$user->can('purchases.create')) {
                $recordConflict(
                    'purchases',
                    $uuid,
                    app()->getLocale() === 'en' ? 'Forbidden: missing purchases.create permission.' : 'ليس لديك الصلاحية الكافية لتسجيل مشتريات.',
                    403
                );
                continue;
            }
            try {
                $existing = Purchase::query()->where('uuid', $uuid)->first();
                if ($existing !== null) {
                    $recordAlreadySynced('purchases', $uuid, $existing->id);
                    continue;
                }

                $purData['branch_id'] = $purData['branch_id'] ?? $branchId;
                $purchase = DB::transaction(fn (): Purchase => $this->purchaseService->createPurchase($purData, $user));
                $results['purchases'][] = [
                    'uuid' => $uuid,
                    'local_uuid' => $uuid,
                    'status' => 'synced',
                    'sync_status' => 'synced',
                    'server_id' => $purchase->id,
                ];
                $syncedUuids[] = $uuid;
                $summary['synced']++;
            } catch (Throwable $e) {
                $recordConflict('purchases', $uuid, $e->getMessage(), 422);
            }
        }

        // 7. مزامنة تسويات المخزون اليدوية مع منع التكرار بـ UUID (محمية بصلاحية inventory.adjust)
        foreach ($payload['stock_adjustments'] ?? [] as $adjData) {
            $uuid = (string) ($adjData['local_uuid'] ?? $adjData['uuid']);
            if (!$user->can('inventory.adjust')) {
                $recordConflict(
                    'stock_adjustments',
                    $uuid,
                    app()->getLocale() === 'en' ? 'Forbidden: missing inventory.adjust permission.' : 'ليس لديك الصلاحية الكافية لتعديل المخزون.',
                    403
                );
                continue;
            }
            try {
                $existingMov = StockMovement::query()->where('uuid', $uuid)->first();
                if ($existingMov !== null) {
                    $recordAlreadySynced('stock_adjustments', $uuid, $existingMov->id);
                    continue;
                }

                $adjData['branch_id'] = $adjData['branch_id'] ?? $branchId;
                $movement = DB::transaction(fn (): StockMovement => $this->inventoryService->adjustStock($adjData, $user));
                $results['stock_adjustments'][] = [
                    'uuid' => $uuid,
                    'local_uuid' => $uuid,
                    'status' => 'synced',
                    'sync_status' => 'synced',
                    'server_id' => $movement->id,
                ];
                $syncedUuids[] = $uuid;
                $summary['synced']++;
            } catch (Throwable $e) {
                $recordConflict('stock_adjustments', $uuid, $e->getMessage(), 422);
            }
        }

        // 8. مزامنة سندات سداد وتحصيل الديون
        foreach ($payload['debt_payments'] ?? [] as $debtData) {
            $uuid = (string) ($debtData['local_uuid'] ?? $debtData['uuid']);
            try {
                $existing = DebtPayment::query()->where('uuid', $uuid)->first();
                if ($existing !== null) {
                    $recordAlreadySynced('debt_payments', $uuid, $existing->id);
                    continue;
                }

                $debtData['branch_id'] = $debtData['branch_id'] ?? $branchId;
                $payment = DB::transaction(fn (): DebtPayment => $this->financeService->recordDebtPayment($debtData, $user));
                $results['debt_payments'][] = [
                    'uuid' => $uuid,
                    'local_uuid' => $uuid,
                    'status' => 'synced',
                    'sync_status' => 'synced',
                    'server_id' => $payment->id,
                ];
                $syncedUuids[] = $uuid;
                $summary['synced']++;
            } catch (Throwable $e) {
                $recordConflict('debt_payments', $uuid, $e->getMessage(), 422);
            }
        }

        // 9. مزامنة المصروفات التشغيلية (مع منع التكرار عبر local_uuid أو uuid)
        foreach ($payload['expenses'] ?? [] as $expData) {
            $uuid = (string) ($expData['local_uuid'] ?? $expData['uuid']);
            try {
                $existing = Expense::query()
                    ->where(fn ($q) => $q->where('local_uuid', $uuid)->orWhere('uuid', $uuid))
                    ->first();

                if ($existing !== null) {
                    $recordAlreadySynced('expenses', $uuid, $existing->id);
                    continue;
                }

                $expData['uuid'] = $uuid;
                $expData['local_uuid'] = $uuid;
                $expData['branch_id'] = $expData['branch_id'] ?? $branchId;
                $expense = DB::transaction(fn (): Expense => $this->financeService->recordExpense($expData, $user));
                $results['expenses'][] = [
                    'uuid' => $uuid,
                    'local_uuid' => $uuid,
                    'status' => 'synced',
                    'sync_status' => 'synced',
                    'server_id' => $expense->id,
                ];
                $syncedUuids[] = $uuid;
                $summary['synced']++;
            } catch (Throwable $e) {
                $recordConflict('expenses', $uuid, $e->getMessage(), 422);
            }
        }

        $serverTimeIso = $serverNow->toIso8601String();

        return [
            'server_time' => $serverTimeIso,
            'server_timestamp' => $serverTimeIso,
            'clock_drift_seconds' => $clockSkewSeconds,
            'clock_skew_detected' => $clockSkewDetected,
            'clock_skew_warning' => $clockSkewDetected
                ? (app()->getLocale() === 'en'
                    ? 'Device clock differs significantly from server time. Please enable automatic time sync.'
                    : 'ساعة الجهاز تختلف بشكل ملحوظ عن توقيت الخادم، يرجى تفعيل الضبط التلقائي للوقت.')
                : null,
            'synced_uuids' => array_values(array_unique($syncedUuids)),
            'already_synced_uuids' => array_values(array_unique($alreadySyncedUuids)),
            'already_synced' => $alreadySynced,
            'conflicts' => $conflicts,
            'summary' => $summary,
            'results' => $results,
        ];
    }

    /**
     * المزامنة التفاضلية الخفيفة بتوقيت السيرفر (GET /api/sync/delta?since=...&limit=100)
     * - تجلب فقط السجلات المعدّلة بعد since في (products, categories, customers, store_settings) بحد أقصى 100 سجل/دفعة.
     * - تُرجع JSON خفيفاً بأعمدة محددة وروابط الصور فقط (image_url) دون أي Base64 لحماية الرام والشبكة.
     * - تُرجع دائماً server_time بتوقيت الخادم الحالي (ISO-8601 UTC) لاستخدامه مؤشراً للمزامنة التالية.
     *
     * @param string|null $since توقيت آخر مزامنة محفوظ على الهاتف
     * @param int|null $branchId معرّف الفرع
     * @param User|null $user المستخدم المصادق عليه لتطبيق قواعد إخفاء التكاليف عن الكاشير
     * @param int $limit حجم الدفعة (الحد الأقصى 100 سجل)
     * @return array<string, mixed>
     */
    public function pullDelta(?string $since = null, ?int $branchId = null, ?User $user = null, int $limit = self::DELTA_BATCH_LIMIT): array
    {
        $serverTimeIso = now()->utc()->toIso8601String();
        $cappedLimit = min(self::DELTA_BATCH_LIMIT, max(1, $limit));
        $isCashierOnly = $user !== null && $user->isCashierOnly();
        $effectiveBranchId = $isCashierOnly ? (int) $user->branch_id : $branchId;

        $sinceTime = !empty($since) ? Carbon::parse($since)->utc() : null;
        $applySince = fn ($query) => $sinceTime
            ? $query->withTrashed()->where('updated_at', '>', $sinceTime)
            : $query;

        // 1. المنتجات بأعمدة محددة فقط + رابط الصورة image_url فقط (بدون Base64 وبحد أقصى 100 سجل)
        $productCols = [
            'id', 'uuid', 'store_id', 'category_id', 'sku', 'barcode',
            'name_ar', 'name_en', 'base_unit_ar', 'base_unit_en', 'weight', 'weight_unit',
            'sale_price', 'discount_percent', 'discount_start_date', 'discount_end_date',
            'min_stock_level', 'tax_rate', 'track_expiry', 'track_inventory', 'image_path', 'is_active',
            'updated_at', 'deleted_at',
        ];
        if (!$isCashierOnly) {
            $productCols[] = 'cost_price';
            $productCols[] = 'replacement_price';
            $productCols[] = 'replacement_cost';
        }
        $productCols[] = 'purchase_unit';
        $productCols[] = 'sell_unit';
        $productCols[] = 'conversion_factor';

        $productsRaw = $applySince(Product::query())
            ->select($productCols)
            ->orderBy('updated_at')
            ->limit($cappedLimit + 1)
            ->get();

        $productsHasMore = $productsRaw->count() > $cappedLimit;
        $products = $productsRaw->take($cappedLimit)->map(function (Product $p) use ($isCashierOnly): array {
            $arr = $p->toArray();
            $arr['image_url'] = $this->resolveLightweightImageUrl($p->image_path);
            if ($isCashierOnly) {
                unset($arr['cost_price'], $arr['replacement_price'], $arr['replacement_cost']);
            }
            return $arr;
        })->values();

        $productIds = $productsRaw->take($cappedLimit)->pluck('id')->all();

        // 2. وحدات ودفعات المنتجات المرتبطة (بأسماء الأعمدة الفعلية مع uuid لتفادي تعارض SQLite في Drift)
        $unitCols = [
            'id', 'uuid', 'store_id', 'product_id', 'name_ar', 'name_en',
            'conversion_factor', 'barcode', 'sale_price', 'is_base_unit', 'is_default_sale', 'is_active', 'updated_at',
        ];
        if (!$isCashierOnly) {
            $unitCols[] = 'cost_price';
            $unitCols[] = 'replacement_price';
        }
        $units = $applySince(ProductUnit::query())
            ->select($unitCols)
            ->when(!empty($productIds) && $sinceTime === null, fn ($q) => $q->whereIn('product_id', $productIds))
            ->orderBy('updated_at')
            ->limit($cappedLimit * 2)
            ->get();

        $batchCols = [
            'id', 'uuid', 'store_id', 'branch_id', 'product_id', 'batch_number',
            'manufacture_date', 'expiry_date', 'alert_before_days',
            'initial_quantity', 'remaining_quantity', 'is_active', 'updated_at',
        ];
        if (!$isCashierOnly) {
            $batchCols[] = 'cost_price';
            $batchCols[] = 'replacement_price';
        }
        $batches = $applySince(ProductBatch::query())
            ->select($batchCols)
            ->when($effectiveBranchId !== null, fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->orderBy('updated_at')
            ->limit($cappedLimit * 2)
            ->get();

        // 3. الفئات (حد أقصى 100 سجل مع uuid والأيقونة واللون)
        $categoriesRaw = $applySince(Category::query())
            ->select(['id', 'uuid', 'store_id', 'parent_id', 'name_ar', 'name_en', 'icon', 'color', 'sort_order', 'is_active', 'updated_at', 'deleted_at'])
            ->orderBy('sort_order')
            ->limit($cappedLimit + 1)
            ->get();
        $categoriesHasMore = $categoriesRaw->count() > $cappedLimit;
        $categories = $categoriesRaw->take($cappedLimit)->values();

        // 4. العملاء (حد أقصى 100 سجل)
        $customersRaw = $applySince(Customer::query())
            ->select([
                'id', 'uuid', 'local_uuid', 'store_id', 'branch_id',
                'name_ar', 'name_en', 'phone', 'credit_limit', 'current_balance',
                'is_default', 'is_active', 'updated_at', 'deleted_at',
            ])
            ->orderBy('updated_at')
            ->limit($cappedLimit + 1)
            ->get();
        $customersHasMore = $customersRaw->count() > $cappedLimit;
        $customers = $customersRaw->take($cappedLimit)->values();

        // 5. إعدادات المتجر وطرق الدفع والموردون (تُخفى بيانات الموردين عن الكاشير)
        $storeSettingQuery = StoreSetting::query()->select([
            'id', 'store_id', 'country', 'timezone', 'locale',
            'currency_code', 'currency_symbol_ar', 'currency_symbol_en',
            'secondary_currency', 'exchange_rate', 'inflation_rate',
            'max_discount_percent', 'number_format', 'date_format',
            'tax_enabled', 'default_tax_rate', 'expiry_alert_days',
            'allow_negative_stock', 'dark_mode', 'updated_at',
        ]);
        if ($sinceTime !== null) {
            $storeSetting = (clone $storeSettingQuery)->where('updated_at', '>', $sinceTime)->first();
        } else {
            $storeSetting = $storeSettingQuery->first();
        }

        $paymentMethods = $applySince(PaymentMethod::query())
            ->select(['id', 'uuid', 'store_id', 'code', 'name_ar', 'name_en', 'type', 'is_default', 'is_active', 'sort_order', 'updated_at'])
            ->orderBy('sort_order')
            ->limit($cappedLimit)
            ->get();

        $suppliers = $isCashierOnly
            ? collect()
            : $applySince(Supplier::query())
                ->select(['id', 'uuid', 'store_id', 'name_ar', 'name_en', 'phone', 'current_balance', 'is_active', 'updated_at'])
                ->orderBy('updated_at')
                ->limit($cappedLimit)
                ->get();

        // 6. قائمة خفيفة جداً بآخر أرقام عمليات بنكك (آخر 90 يوماً بحد أقصى 200 سجل) لحماية وضع الأوفلاين على كل الأجهزة
        $recentBankReferences = SalePayment::query()
            ->select(['sale_payments.id', 'sale_payments.sale_id', 'sale_payments.reference_number', 'sale_payments.normalized_reference_number', 'sale_payments.amount', 'sale_payments.created_at'])
            ->with('sale:id,invoice_number')
            ->where('sale_payments.method_type', PaymentMethod::TYPE_BANK_TRANSFER)
            ->whereNotNull('sale_payments.normalized_reference_number')
            ->where('sale_payments.created_at', '>=', now()->subDays(90))
            ->when($sinceTime !== null, fn ($q) => $q->where('sale_payments.updated_at', '>', $sinceTime))
            ->latest('sale_payments.id')
            ->limit(200)
            ->get()
            ->map(fn (SalePayment $sp): array => [
                'normalized_reference' => $sp->normalized_reference_number,
                'raw_reference' => $sp->reference_number ?? $sp->normalized_reference_number,
                'invoice_number' => $sp->sale?->invoice_number ?? ('#' . $sp->sale_id),
                'amount' => (float) $sp->amount,
                'created_at' => $sp->created_at?->toIso8601String(),
            ])
            ->values();

        // 7. فروع المتجر وأرصدة الفرع النشط (الكاشير يرى فرعه فقط، والمالك يرى جميع الفروع)
        $branches = Branch::query()
            ->select(['id', 'uuid', 'store_id', 'code', 'name_ar', 'name_en', 'phone', 'address_ar', 'address_en', 'is_main', 'is_active', 'updated_at'])
            ->when($isCashierOnly, fn ($q) => $q->where('id', (int) $user->branch_id))
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->get();

        $branchProducts = BranchProduct::query()
            ->select(['id', 'store_id', 'branch_id', 'product_id', 'stock_quantity', 'custom_sell_price', 'min_stock_alert', 'updated_at'])
            ->when($effectiveBranchId !== null, fn ($q) => $q->where('branch_id', $effectiveBranchId))
            ->limit($cappedLimit * 3)
            ->get();

        $hasMore = $productsHasMore || $categoriesHasMore || $customersHasMore;

        return [
            'server_time' => $serverTimeIso,
            'server_timestamp' => $serverTimeIso,
            'limit' => $cappedLimit,
            'has_more' => $hasMore,
            'active_branch_id' => $effectiveBranchId,
            'branches' => $branches,
            'branch_products' => $branchProducts,
            'store_settings' => $storeSetting,
            'store_setting' => $storeSetting,
            'payment_methods' => $paymentMethods,
            'categories' => $categories,
            'products' => $products,
            'product_units' => $units,
            'product_batches' => $batches,
            'customers' => $customers,
            'suppliers' => $suppliers,
            'recent_bank_references' => $recentBankReferences,
        ];
    }

    /**
     * واجهة متوافقة مع GET /api/sync/pull تستدعي نفس محرك المزامنة التفاضلية الخفيفة
     *
     * @param string|null $since تاريخ آخر مزامنة
     * @param int|null $branchId معرّف الفرع
     * @param User|null $user المستخدم المصادق عليه
     * @return array<string, mixed>
     */
    public function pullChanges(?string $since = null, ?int $branchId = null, ?User $user = null): array
    {
        return $this->pullDelta($since, $branchId, $user, self::DELTA_BATCH_LIMIT);
    }

    /**
     * تحويل مسار الصورة إلى رابط خفيف فقط (image_url) مع رفض أي سلاسل Base64 لحماية الرام والشبكة
     *
     * @param string|null $imagePath
     * @return string|null
     */
    private function resolveLightweightImageUrl(?string $imagePath): ?string
    {
        if (empty($imagePath)) {
            return null;
        }
        // حظر إرسال أي صور Base64 داخل JSON المزامنة
        if (str_starts_with($imagePath, 'data:image')) {
            return null;
        }
        if (str_starts_with($imagePath, 'http://') || str_starts_with($imagePath, 'https://')) {
            return $imagePath;
        }

        return '/' . ltrim($imagePath, '/');
    }
}
