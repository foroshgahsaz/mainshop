<?php

namespace App\Services\Order;

use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\OrderInvoiceLine;
use App\Models\User;
use App\Services\Checkout\CouponService;
use App\Services\Representative\RepresentativeDraftOrderService;
use Illuminate\Validation\ValidationException;

class OrderAdminCouponService
{
    public function __construct(
        protected CouponService $coupons,
        protected RepresentativeDraftOrderService $drafts,
    ) {}

    public function assertEditable(Order $order): void
    {
        if ($order->hasSuccessfulPayment()) {
            throw ValidationException::withMessages([
                'coupon_code' => 'پس از ثبت پرداخت موفق، کد تخفیف قابل تغییر نیست.',
            ]);
        }

        if (! $order->isDraft() && ! $order->isProforma()) {
            throw ValidationException::withMessages([
                'coupon_code' => 'فقط پیش‌فاکتور/پیش‌سفارش قابل ویرایش کوپن است.',
            ]);
        }
    }

    public function apply(Order $order, string $code, User $actor): Order
    {
        $this->assertEditable($order);

        $normalized = strtoupper(trim($code));

        if ($normalized === '') {
            return $this->remove($order, $actor);
        }

        $order->loadMissing(['user', 'items', 'invoiceLines']);

        $itemsGross = $this->itemsGrossSubtotal($order);
        $lines = $this->orderLines($order);

        $validation = $this->coupons->validate(
            $normalized,
            $order->user,
            $itemsGross,
            (string) $order->payment_method,
            $lines,
        );

        if (! $validation['valid']) {
            throw ValidationException::withMessages([
                'coupon_code' => $validation['message'] ?? 'کد تخفیف معتبر نیست.',
            ]);
        }

        $coupon = $validation['coupon'];

        if (! $coupon->stackable_with_other_coupons) {
            $hasManualDiscount = $order->invoiceLines
                ->contains(fn ($line) => $line->kind === OrderInvoiceLine::KIND_ORDER_DISCOUNT);

            if ($hasManualDiscount) {
                throw ValidationException::withMessages([
                    'coupon_code' => 'این کد با تخفیف دستی روی پیش‌فاکتور قابل ترکیب نیست.',
                ]);
            }
        }

        $order->update(['coupon_id' => $coupon->id]);
        $this->drafts->recalculateTotals($order);

        app(OrderActivityLogger::class)->byUser(
            $order->fresh(),
            $actor,
            'کد تخفیف ادمین به «'.$coupon->code.'» تغییر کرد.',
            \App\Models\OrderNote::TYPE_PRIVATE,
            'admin_coupon_updated',
        );

        return $order->fresh(['coupon', 'items', 'invoiceLines']);
    }

    public function remove(Order $order, User $actor): Order
    {
        $this->assertEditable($order);

        if ($order->coupon_id === null) {
            return $order;
        }

        $previous = (string) ($order->coupon?->code ?? '');

        $order->update(['coupon_id' => null]);
        $this->drafts->recalculateTotals($order);

        if ($previous !== '') {
            app(OrderActivityLogger::class)->byUser(
                $order->fresh(),
                $actor,
                'کد تخفیف «'.$previous.'» توسط ادمین حذف شد.',
                \App\Models\OrderNote::TYPE_PRIVATE,
                'admin_coupon_removed',
            );
        }

        CouponUsage::query()
            ->where('order_id', $order->id)
            ->delete();

        return $order->fresh(['coupon', 'items', 'invoiceLines']);
    }

    protected function itemsGrossSubtotal(Order $order): int
    {
        return (int) $order->items->sum(fn ($item) => (int) $item->price * (int) $item->quantity);
    }

    /**
     * @return list<array{product_id: int|null, quantity: int, line_gross: int}>
     */
    protected function orderLines(Order $order): array
    {
        return $order->items->map(fn ($item) => [
            'product_id' => $item->product_id,
            'quantity' => (int) $item->quantity,
            'line_gross' => (int) $item->price * (int) $item->quantity,
        ])->values()->all();
    }
}