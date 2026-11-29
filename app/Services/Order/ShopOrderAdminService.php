<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\OrderInvoiceLine;
use App\Models\User;
use App\Services\Order\OrderActivityLogger as OrderNoteLogger;
use Illuminate\Validation\ValidationException;

class ShopOrderAdminService
{
    public function __construct(
        private readonly OrderInvoiceTotalsService $totals,
        private readonly OrderNoteLogger $orderLog,
    ) {}

    public function assertShopOrderAdjustable(Order $order): void
    {
        if (! $order->isShopSiteOrder()) {
            throw ValidationException::withMessages([
                'order' => 'فقط سفارش‌های ثبت‌شده از سایت قابل تنظیم هستند.',
            ]);
        }

        if (in_array($order->status, [Order::STATUS_CANCELED, Order::STATUS_RETURNED, Order::STATUS_DELIVERED], true)) {
            throw ValidationException::withMessages([
                'order' => 'در این وضعیت سفارش، ویرایش مجاز نیست.',
            ]);
        }
    }

    /**
     * @param  array{receiver_name?: string, receiver_phone?: string, province?: string, city?: string, address?: string, postal_code?: string}  $payload
     */
    public function updateDeliveryAddress(Order $order, array $payload, User $actor): Order
    {
        $this->assertShopOrderAdjustable($order);

        $order->loadMissing('address');
        $address = $order->address;

        if ($address === null) {
            throw ValidationException::withMessages([
                'address' => 'آدرس سفارش یافت نشد.',
            ]);
        }

        $validated = validator($payload, [
            'receiver_name' => ['required', 'string', 'max:120'],
            'receiver_phone' => ['required', 'string', 'max:20'],
            'province' => ['required', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:500'],
            'postal_code' => ['required', 'string', 'max:20'],
        ])->validate();

        $before = $address->only(array_keys($validated));
        $address->update($validated);

        $changes = [];
        foreach ($validated as $key => $value) {
            if ((string) ($before[$key] ?? '') !== (string) $value) {
                $changes[] = $key;
            }
        }

        if ($changes !== []) {
            $this->orderLog->byUser(
                $order->fresh(),
                $actor,
                'ادمین آدرس تحویل سفارش سایت را ویرایش کرد ('.implode(', ', $changes).').',
                'private',
                'shop_order_address_edit',
            );
        }

        return $order->fresh(['address', 'user']);
    }

    /**
     * @param  list<array{id?: int|null, kind: string, title: string, amount: int|string}>  $lines
     */
    public function syncInvoiceLines(Order $order, array $lines, User $actor): Order
    {
        $this->assertShopOrderAdjustable($order);

        $order->loadMissing('invoiceLines');
        $existingIds = $order->invoiceLines->pluck('id')->all();
        $keptIds = [];
        $changes = [];
        $sort = 0;

        foreach ($lines as $line) {
            $title = trim((string) ($line['title'] ?? ''));
            $kind = (string) ($line['kind'] ?? '');
            $amount = (int) ($line['amount'] ?? 0);
            $id = isset($line['id']) && $line['id'] !== '' ? (int) $line['id'] : null;

            if ($title === '' && $amount === 0) {
                continue;
            }

            if ($title === '') {
                throw ValidationException::withMessages([
                    'invoice_lines' => 'عنوان هر ردیف فاکتور الزامی است.',
                ]);
            }

            if (! in_array($kind, [OrderInvoiceLine::KIND_FEE, OrderInvoiceLine::KIND_ORDER_DISCOUNT], true)) {
                throw ValidationException::withMessages([
                    'invoice_lines' => 'نوع ردیف فاکتور معتبر نیست.',
                ]);
            }

            if ($amount < 1) {
                throw ValidationException::withMessages([
                    'invoice_lines' => 'مبلغ هر ردیف باید بزرگ‌تر از صفر باشد.',
                ]);
            }

            if ($id) {
                $model = $order->invoiceLines->firstWhere('id', $id);

                if ($model === null) {
                    continue;
                }

                $before = $model->only(['kind', 'title', 'amount']);
                $model->update([
                    'kind' => $kind,
                    'title' => $title,
                    'amount' => $amount,
                    'sort_order' => $sort,
                ]);
                $keptIds[] = $model->id;

                if ($before !== $model->only(['kind', 'title', 'amount'])) {
                    $changes[] = sprintf('ردیف «%s» به‌روزرسانی شد', $title);
                }
            } else {
                $model = $order->invoiceLines()->create([
                    'kind' => $kind,
                    'title' => $title,
                    'amount' => $amount,
                    'sort_order' => $sort,
                ]);
                $keptIds[] = $model->id;
                $changes[] = sprintf('ردیف «%s» افزوده شد', $title);
            }

            $sort++;
        }

        $deleteIds = array_diff($existingIds, $keptIds);

        if ($deleteIds !== []) {
            OrderInvoiceLine::query()->where('order_id', $order->id)->whereIn('id', $deleteIds)->delete();
            $changes[] = count($deleteIds).' ردیف حذف شد';
        }

        $this->totals->recalculateDirectShop($order->fresh(['items', 'invoiceLines']));

        if ($changes !== []) {
            $this->orderLog->byUser(
                $order->fresh(['invoiceLines']),
                $actor,
                'ادمین ردیف‌های فاکتور سفارش سایت را ویرایش کرد: '.implode('؛ ', $changes),
                'private',
                'shop_order_invoice_lines',
            );
        }

        return $order->fresh(['items', 'invoiceLines', 'user', 'address']);
    }
}