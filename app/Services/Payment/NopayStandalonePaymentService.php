<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Order\OrderActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class NopayStandalonePaymentService
{
    public function __construct(
        protected PaymentGatewayCatalog $catalog,
        protected PaymentService $payments,
        protected OrderActivityLogger $orderLog,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('payment.nopay_standalone.enabled', false);
    }

    /**
     * سفارش مینیمال بدون سبد + هدایت به درگاه نوپی.
     */
    public function startPayment(User $user, int $amountToman): string
    {
        $this->assertAvailable();

        if ($amountToman < $this->minAmount() || $amountToman > $this->maxAmount()) {
            throw new RuntimeException(
                'مبلغ باید بین '.number_format($this->minAmount()).' و '.number_format($this->maxAmount()).' تومان باشد.'
            );
        }

        $phone = $this->normalizeMobile((string) $user->phone);
        if ($phone === '') {
            throw new RuntimeException('شماره موبایل حساب کاربری برای پرداخت نوپی الزامی است. از بخش پروفایل موبایل را تکمیل کنید.');
        }

        $order = DB::transaction(function () use ($user, $amountToman, $phone) {
            $address = $this->resolveAddress($user, $phone);

            $order = Order::create([
                'user_id' => $user->id,
                'representative_id' => Order::directShopRepresentativeId(),
                'address_id' => $address->id,
                'total_amount' => $amountToman,
                'discount_amount' => 0,
                'shipping_amount' => 0,
                'final_amount' => $amountToman,
                'payment_method' => 'nopay',
                'status' => Order::STATUS_PENDING,
                'stock_reserved' => true,
                'tracking_code' => strtoupper(Str::random(10)),
                'note' => 'nopay_standalone',
            ]);

            $this->orderLog->orderCreated($order, $user);

            return $order;
        });

        $payment = $this->payments->createForOrder($order, 'nopay');

        return $this->payments->initiate($payment->fresh(), $order->fresh());
    }

    public function minAmount(): int
    {
        return max(1, (int) config('payment.nopay_standalone.min_amount', 1_000));
    }

    public function maxAmount(): int
    {
        return max($this->minAmount(), (int) config('payment.nopay_standalone.max_amount', 500_000_000));
    }

    protected function assertAvailable(): void
    {
        if (! $this->isEnabled()) {
            throw new RuntimeException('این صفحه پرداخت فعال نیست.');
        }

        $this->catalog->assertEnabled('nopay');
    }

    protected function resolveAddress(User $user, string $phone): UserAddress
    {
        $existing = UserAddress::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        return UserAddress::create([
            'user_id' => $user->id,
            'receiver_name' => $user->name ?: 'مشتری',
            'receiver_phone' => $phone,
            'province' => '—',
            'city' => '—',
            'address' => 'پرداخت مستقیم نوپی (بدون ارسال کالا)',
            'is_default' => true,
        ]);
    }

    protected function normalizeMobile(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 2);
        }

        if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            $digits = '0'.$digits;
        }

        return strlen($digits) === 11 && str_starts_with($digits, '09') ? $digits : '';
    }
}