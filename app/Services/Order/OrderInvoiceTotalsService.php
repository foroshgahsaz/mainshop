<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\OrderInvoiceLine;
use App\Services\Representative\RepresentativeDraftCouponService;
use App\Support\Order\OrderItemLinePricing;
use App\Support\ShopVat;

class OrderInvoiceTotalsService
{
    public function recalculate(Order $order): Order
    {
        if (! $order->isDraft() && ! $order->isProforma()) {
            return $order;
        }

        $order->loadMissing(['items', 'invoiceLines']);

        $itemsGross = 0;
        $itemsNet = 0;
        $itemDiscountTotal = 0;

        foreach ($order->items as $item) {
            $gross = OrderItemLinePricing::grossAmount($item);
            $discount = OrderItemLinePricing::discountAmount($item);
            $net = max(0, $gross - $discount);

            if ((int) $item->total_price !== $net) {
                $item->update(['total_price' => $net]);
            }

            $itemsGross += $gross;
            $itemsNet += $net;
            $itemDiscountTotal += $discount;
        }

        $orderDiscount = (int) $order->invoiceLines
            ->where('kind', OrderInvoiceLine::KIND_ORDER_DISCOUNT)
            ->sum('amount');

        $feesTotal = (int) $order->invoiceLines
            ->where('kind', OrderInvoiceLine::KIND_FEE)
            ->sum('amount');

        $shipping = (int) $order->shipping_amount;

        $couponDiscount = 0;
        if ($order->coupon_id !== null && $order->isRepresentativeOrder()) {
            $couponDiscount = app(RepresentativeDraftCouponService::class)->couponDiscountAmount($order);
        }

        $taxable = max(0, $itemsNet - $orderDiscount - $couponDiscount);
        $vat = ShopVat::amountOnTaxable($taxable);

        $order->update([
            'total_amount' => $itemsGross,
            'discount_amount' => $itemDiscountTotal + $orderDiscount + $couponDiscount,
            'final_amount' => max(0, $taxable + $vat + $feesTotal + $shipping),
        ]);

        return $order->fresh(['items', 'invoiceLines']);
    }

    /**
     * بازمحاسبه مبلغ نهایی سفارش سایت بعد از افزودن ردیف هزینه/تخفیف ادمین (پس از پرداخت هم مجاز).
     */
    public function recalculateDirectShop(Order $order): Order
    {
        $order->loadMissing(['items', 'invoiceLines', 'coupon']);

        $itemsGross = (int) $order->items->sum(
            fn ($item) => (int) $item->price * (int) $item->quantity
        );
        $itemsNet = (int) $order->items->sum('total_price');
        $itemDiscountTotal = max(0, $itemsGross - $itemsNet);

        $orderDiscount = (int) $order->invoiceLines
            ->where('kind', OrderInvoiceLine::KIND_ORDER_DISCOUNT)
            ->sum('amount');

        $feesTotal = (int) $order->invoiceLines
            ->where('kind', OrderInvoiceLine::KIND_FEE)
            ->sum('amount');

        $invoiceDiscountBefore = $this->orderLevelDiscountTotal($order);
        $couponDiscount = max(0, (int) $order->discount_amount - $itemDiscountTotal - $invoiceDiscountBefore);

        $taxable = max(0, $itemsNet - $orderDiscount - $couponDiscount);
        $vat = ShopVat::amountOnTaxable($taxable);
        $shipping = (int) $order->shipping_amount;

        $order->update([
            'total_amount' => $itemsGross > 0 ? $itemsGross : (int) $order->total_amount,
            'discount_amount' => $itemDiscountTotal + $orderDiscount + $couponDiscount,
            'final_amount' => max(0, $taxable + $vat + $feesTotal + $shipping),
        ]);

        return $order->fresh(['items', 'invoiceLines']);
    }

    public function feesTotal(Order $order): int
    {
        $order->loadMissing('invoiceLines');

        return (int) $order->invoiceLines
            ->where('kind', OrderInvoiceLine::KIND_FEE)
            ->sum('amount');
    }

    public function orderLevelDiscountTotal(Order $order): int
    {
        $order->loadMissing('invoiceLines');

        return (int) $order->invoiceLines
            ->where('kind', OrderInvoiceLine::KIND_ORDER_DISCOUNT)
            ->sum('amount');
    }
}