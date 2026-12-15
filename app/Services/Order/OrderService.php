<?php

namespace App\Services\Order;

use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\OrderNote;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\OrderCanceledNotification;
use App\Notifications\OrderDeliveredNotification;
use App\Notifications\OrderShippedNotification;
use App\Services\Cart\StockService;
use App\Services\Sms\OrderSmsNotifier;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        protected StockService $stockService,
        protected OrderActivityLogger $orderLog,
        protected OrderSmsNotifier $sms,
    ) {}

    public function cancel(Order $order, ?User $actor = null): Order
    {
        return $this->finalizeCancel($order, $actor);
    }

    public function expireUnpaid(Order $order): Order
    {
        $order = $this->finalizeCancel($order, null, systemExpire: true);

        $this->orderLog->system(
            $order,
            'سفارش به‌دلیل عدم پرداخت در مهلت مقرر لغو شد و موجودی آزاد گردید.',
            'auto_canceled'
        );

        $this->sms->orderExpiredUnpaid($order->fresh(['user']));

        return $order;
    }

    public function expireProformaReservation(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isProforma() || ! $locked->stock_reserved) {
                throw new \RuntimeException('این پیش‌فاکتور برای انقضای رزرو واجد شرایط نیست.');
            }

            if ($locked->hasSuccessfulPayment()) {
                throw new \RuntimeException('پیش‌فاکتور پرداخت‌شده قابل انقضای رزرو نیست.');
            }

            $previousStatus = $locked->status;

            if ($locked->stock_reserved) {
                $this->stockService->restoreOrderItems($locked);
            }

            $locked->update([
                'stock_reserved' => false,
                'stock_reserved_until' => null,
            ]);

            $locked = $locked->fresh(['user']);

            $this->orderLog->system(
                $locked,
                'مهلت رزرو پیش‌فاکتور به پایان رسید؛ موجودی آزاد شد. پیش‌فاکتور برای ویرایش ادمین باز است.',
                'proforma_reservation_expired'
            );

            $this->sms->proformaReservationExpired($locked);

            return $locked;
        });
    }

    public function markShipped(Order $order, ?string $trackingCode = null, ?User $actor = null): Order
    {
        $previousStatus = $order->status;
        $previousTracking = $order->shipping_tracking_code;

        $order->update([
            'status' => Order::STATUS_SHIPPED,
            'shipping_tracking_code' => $trackingCode ?? $order->shipping_tracking_code,
            'shipped_at' => now(),
        ]);

        $order = $order->fresh(['user']);

        if ($previousStatus !== Order::STATUS_SHIPPED) {
            $this->orderLog->statusChanged($order, $previousStatus, Order::STATUS_SHIPPED, $actor);
            $order->user?->notify(new OrderShippedNotification($order));
            $this->sms->orderShipped($order);
        }

        if ($trackingCode && $trackingCode !== $previousTracking) {
            $this->orderLog->trackingUpdated($order, $previousTracking, $trackingCode, $actor);
        }

        return $order;
    }

    public function markDelivered(Order $order, ?User $actor = null): Order
    {
        $previousStatus = $order->status;

        $order->update([
            'status' => Order::STATUS_DELIVERED,
            'delivered_at' => now(),
        ]);

        $order = $order->fresh(['user']);

        if ($previousStatus !== Order::STATUS_DELIVERED) {
            $this->orderLog->statusChanged($order, $previousStatus, Order::STATUS_DELIVERED, $actor);
            $order->user?->notify(new OrderDeliveredNotification($order));
            $this->sms->orderDelivered($order);
        }

        return $order;
    }

    public function updateStatus(Order $order, string $status, ?User $actor = null, ?string $privateNote = null): Order
    {
        $previousStatus = $order->status;

        if ($previousStatus === $status) {
            return $order;
        }

        if ($status === Order::STATUS_CANCELED) {
            return $this->cancel($order, $actor);
        }

        $updates = ['status' => $status];

        if ($status === Order::STATUS_SHIPPED && ! $order->shipped_at) {
            $updates['shipped_at'] = now();
        }

        if ($status === Order::STATUS_DELIVERED && ! $order->delivered_at) {
            $updates['delivered_at'] = now();
        }

        $order->update($updates);
        $order = $order->fresh(['user']);

        $this->orderLog->statusChanged($order, $previousStatus, $status, $actor);

        if ($privateNote && $actor) {
            $this->orderLog->byUser($order, $actor, $privateNote);
        }

        match ($status) {
            Order::STATUS_SHIPPED => $order->user?->notify(new OrderShippedNotification($order)),
            Order::STATUS_DELIVERED => $order->user?->notify(new OrderDeliveredNotification($order)),
            default => null,
        };

        match ($status) {
            Order::STATUS_WAREHOUSE_PROCESSING => $this->sms->orderWarehouseProcessing($order),
            Order::STATUS_SHIPPED => $this->sms->orderShipped($order),
            Order::STATUS_DELIVERED => $this->sms->orderDelivered($order),
            default => null,
        };

        return $order;
    }

    /** پس از تأیید پرداخت توسط ادمین — انتقال به پردازش انبار + پیامک. */
    public function advanceToWarehouseProcessing(Order $order, ?User $actor = null): Order
    {
        $order = $order->fresh(['user', 'payments']);

        if (! $order->canAdvanceToWarehouseProcessing()) {
            throw new \RuntimeException('انتقال به پردازش انبار برای این سفارش مجاز نیست.');
        }

        return $this->updateStatus($order, Order::STATUS_WAREHOUSE_PROCESSING, $actor);
    }

    /** خروج از انبار (پردازش انبار → ارسال شده) — حسابداری / ادمین. */
    public function exitWarehouseToShipped(Order $order, ?User $actor = null, ?string $trackingCode = null): Order
    {
        $order = $order->fresh(['user']);

        if (! $order->canExitWarehouse()) {
            throw new \RuntimeException('خروج از انبار فقط برای سفارش‌های «پردازش انبار» مجاز است.');
        }

        $shipped = $this->markShipped($order, $trackingCode, $actor);

        if ($actor) {
            $this->orderLog->byUser(
                $shipped,
                $actor,
                'خروج از انبار انجام شد؛ سفارش به لیست خروجی‌ها منتقل شد.',
                OrderNote::TYPE_PRIVATE,
                'warehouse_exit',
            );
        }

        return $shipped->fresh(['user', 'notes.author']);
    }

    /**
     * باطل‌سازی مالی (حسابداری/ادمین): بدون خروج انبار؛ بدون پیامک/اعلان مشتری.
     */
    public function voidForAccounting(Order $order, ?User $actor = null, ?string $reason = null): Order
    {
        $order = $order->fresh(['user', 'payments']);

        if (! $order->canVoidForAccounting()) {
            throw new \RuntimeException('باطل‌سازی مالی فقط برای سفارش‌های پرداخت‌شده‌ای که هنوز ارسال نشده‌اند مجاز است.');
        }

        return DB::transaction(function () use ($order, $actor, $reason) {
            /** @var Order $order */
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->canVoidForAccounting()) {
                throw new \RuntimeException('باطل‌سازی مالی برای این سفارش مجاز نیست.');
            }

            $previousStatus = $order->status;
            $hasCapture = $order->payments()->where('status', Payment::STATUS_SUCCESS)->exists();

            if ($order->stock_reserved) {
                $this->stockService->restoreOrderItems($order);
                $order->stock_reserved = false;
            }

            $order->status = Order::STATUS_CANCELED;
            $order->save();

            $this->orderLog->statusChanged($order->fresh(), $previousStatus, Order::STATUS_CANCELED, $actor);

            $message = 'سفارش به‌صورت باطل (مالی) ثبت شد؛ از لیست پردازش خارج می‌شود و در «باطل‌شده‌ها» نمایش داده می‌شود.';
            if ($reason !== null && trim($reason) !== '') {
                $message .= ' دلیل: '.trim($reason);
            }

            if ($actor) {
                $this->orderLog->byUser(
                    $order->fresh(),
                    $actor,
                    $message,
                    OrderNote::TYPE_PRIVATE,
                    'financial_void',
                );
            } else {
                $this->orderLog->system($order->fresh(), $message, 'financial_void');
            }

            if ($hasCapture) {
                $this->orderLog->system(
                    $order->fresh(),
                    'سفارش دارای پرداخت موفق باطل شد. استرداد وجه در درگاه باید به‌صورت دستی انجام شود.',
                    'manual_refund_required',
                );
            }

            return $order->fresh(['user', 'notes.author']);
        });
    }

    public function updateTracking(Order $order, ?string $trackingCode, ?User $actor = null): Order
    {
        $previous = $order->shipping_tracking_code;

        if ($previous === $trackingCode) {
            return $order;
        }

        $order->update(['shipping_tracking_code' => $trackingCode]);
        $this->orderLog->trackingUpdated($order->fresh(), $previous, $trackingCode, $actor);

        return $order->fresh();
    }

    protected function finalizeCancel(Order $order, ?User $actor, bool $systemExpire = false): Order
    {
        return DB::transaction(function () use ($order, $actor, $systemExpire) {
            /** @var Order $order */
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $allowed = $systemExpire
                ? ($order->canBeCanceledByCustomer() || ($order->isProforma() && ! $order->hasSuccessfulPayment()))
                : (! $actor?->isAdmin()
                    ? $order->canBeCanceledByCustomer()
                    : $order->canBeCanceledByAdmin());

            if (! $allowed) {
                throw new \RuntimeException('این سفارش قابل لغو نیست.');
            }

            $previousStatus = $order->status;
            $hasCapture = $order->payments()->where('status', Payment::STATUS_SUCCESS)->exists();

            if ($order->stock_reserved) {
                $this->stockService->restoreOrderItems($order);
                $order->stock_reserved = false;
            }

            $order->status = Order::STATUS_CANCELED;
            $order->save();

            if (! $hasCapture) {
                CouponUsage::query()->where('order_id', $order->id)->delete();
                $order->payments()
                    ->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_FAILED])
                    ->update(['status' => Payment::STATUS_CANCELED]);
            } elseif ($actor?->isAdmin()) {
                $this->orderLog->system(
                    $order,
                    'سفارش دارای پرداخت موفق لغو شد. استرداد وجه در درگاه باید به‌صورت دستی انجام شود.',
                    'manual_refund_required'
                );
            }

            if ($actor && $actor->id === $order->user_id) {
                $this->orderLog->customerCanceled($order->fresh(), $actor);
            } else {
                $this->orderLog->statusChanged($order->fresh(), $previousStatus, Order::STATUS_CANCELED, $actor);
            }

            $order = $order->fresh(['user']);
            $order->user?->notify(new OrderCanceledNotification($order));

            if (! $systemExpire) {
                $this->sms->orderCanceled($order);
            }

            return $order;
        });
    }
}
