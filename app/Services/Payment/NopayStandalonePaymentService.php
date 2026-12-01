<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Order\OrderActivityLogger;
use App\Services\Settings\SettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class NopayStandalonePaymentService
{
    public function __construct(
        protected PaymentGatewayCatalog $catalog,
        protected PaymentService $payments,
        protected OrderActivityLogger $orderLog,
        protected SettingsService $settings,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('payment.nopay_standalone.enabled', false);
    }

    /**
     * سفارش مینیمال بدون سبد + جمع‌آوری مراحل برای نمایش قبل از redirect.
     */
    public function startPayment(User $user, int $amountToman): NopayStandaloneFlowResult
    {
        /** @var list<array{key: string, label: string, status: string, at: string, detail?: array<string, mixed>|string|null}> $steps */
        $steps = [];

        try {
            $this->assertAvailable();
            $this->pushStep($steps, 'gateway_check', 'بررسی فعال بودن صفحه و درگاه نوپی', 'ok');

            $this->pushStep($steps, 'amount_validate', 'اعتبارسنجی مبلغ', 'ok', [
                'amount_toman' => $amountToman,
                'min' => $this->minAmount(),
                'max' => $this->maxAmount(),
            ]);

            if ($amountToman < $this->minAmount() || $amountToman > $this->maxAmount()) {
                throw new NopayStandalonePaymentException(
                    'مبلغ باید بین '.number_format($this->minAmount()).' و '.number_format($this->maxAmount()).' تومان باشد.',
                    $steps
                );
            }

            $phone = $this->normalizeMobile((string) $user->phone);
            $this->pushStep($steps, 'phone', 'موبایل پرداخت‌کننده', $phone === '' ? 'error' : 'ok', [
                'cell_number' => $phone !== '' ? $phone : null,
            ]);

            if ($phone === '') {
                throw new NopayStandalonePaymentException(
                    'شماره موبایل حساب کاربری برای پرداخت نوپی الزامی است. از بخش پروفایل موبایل را تکمیل کنید.',
                    $steps
                );
            }

            $order = DB::transaction(function () use ($user, $amountToman, $phone, &$steps) {
                $address = $this->resolveAddress($user, $phone);

                $this->pushStep($steps, 'address', 'آدرس سفارش', 'ok', [
                    'address_id' => $address->id,
                    'reused' => $address->wasRecentlyCreated === false,
                ]);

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

                $this->pushStep($steps, 'order_created', 'سفارش مینیمال ایجاد شد', 'ok', [
                    'order_id' => $order->id,
                    'tracking_code' => $order->tracking_code,
                    'final_amount' => $order->final_amount,
                    'stock_reserved' => true,
                ]);

                return $order;
            });

            $payment = $this->payments->createForOrder($order, 'nopay');

            $this->pushStep($steps, 'payment_created', 'رکورد پرداخت ایجاد شد', 'ok', [
                'payment_id' => $payment->id,
                'tracking_code' => $payment->tracking_code,
                'gateway' => $payment->gateway,
                'amount' => $payment->amount,
            ]);

            $config = $this->settings->nopay();
            $returnUrl = NopayReturnUrl::absolute($config, $payment);

            $this->pushStep($steps, 'initiate_prepare', 'آماده‌سازی درخواست RequestToken به CPG نوپی', 'ok', [
                'api_base_url' => (string) ($config['api_base_url'] ?? ''),
                'return_url' => $returnUrl,
                'merchant_number' => (string) ($config['merchant_number'] ?? ''),
                'amount_unit' => (string) ($config['amount_unit'] ?? 'toman'),
                'service' => 'CPG/Security/Token/RequestToken',
            ]);

            $redirectUrl = $this->payments->initiate($payment->fresh(), $order->fresh());

            $payment = $payment->fresh();
            $this->appendGatewaySteps($steps, $payment, $redirectUrl);

            $this->pushStep($steps, 'ready_redirect', 'اتصال سرور به نوپی موفق — آماده ورود شما به صفحه پرداخت', 'ok', [
                'redirect_url' => $redirectUrl,
            ]);

            return new NopayStandaloneFlowResult(
                $redirectUrl,
                $steps,
                (string) $order->tracking_code,
                (string) $payment->tracking_code,
                (int) $order->id,
                (int) $payment->id,
            );
        } catch (NopayStandalonePaymentException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->pushStep($steps, 'failed', 'خطا: '.$e->getMessage(), 'error');

            throw new NopayStandalonePaymentException($e->getMessage(), $steps);
        }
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
            throw new NopayStandalonePaymentException('این صفحه پرداخت فعال نیست.');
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

    /**
     * @param  list<array{key: string, label: string, status: string, at: string, detail?: array<string, mixed>|string|null}>  $steps
     */
    protected function appendGatewaySteps(array &$steps, Payment $payment, string $resolvedRedirectUrl): void
    {
        $raw = $payment->raw_response;
        if (! is_array($raw)) {
            $this->pushStep($steps, 'nopay_response', 'پاسخ CPG (بدون جزئیات ذخیره‌شده)', 'ok', [
                'redirect_url' => $resolvedRedirectUrl,
                'transaction_id' => $payment->transaction_id,
            ]);

            return;
        }

        $request = is_array($raw['request'] ?? null) ? $raw['request'] : [];
        $this->pushStep($steps, 'nopay_request_sent', 'درخواست RequestToken به سرور نوپی ارسال شد', 'ok', [
            'request' => $this->maskNopayRequest($request),
            'password_source' => $raw['password_source'] ?? null,
        ]);

        $response = $raw['response'] ?? null;
        $entity = is_array($response) ? data_get($response, 'result.entity', []) : [];
        $token = trim((string) ($entity['token'] ?? $payment->transaction_id ?? ''));

        $this->pushStep($steps, 'nopay_response_received', 'پاسخ CPG دریافت شد — توکن صادر شد', 'ok', [
            'token' => $token !== '' ? $token : null,
            'redirect_url_from_gateway' => trim((string) ($entity['redirectURL'] ?? $entity['redirectUrl'] ?? '')),
            'redirect_url_resolved' => $resolvedRedirectUrl,
            'has_errors' => is_array($response) ? (bool) data_get($response, 'notification.hasErrors') : null,
            'errors' => is_array($response) ? data_get($response, 'notification.errors') : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    protected function maskNopayRequest(array $request): array
    {
        if (isset($request['servicePassword'])) {
            $request['servicePassword'] = '***';
        }

        return $request;
    }

    /**
     * @param  list<array{key: string, label: string, status: string, at: string, detail?: array<string, mixed>|string|null}>  $steps
     * @param  array<string, mixed>|string|null  $detail
     */
    protected function pushStep(array &$steps, string $key, string $label, string $status, array|string|null $detail = null): void
    {
        $step = [
            'key' => $key,
            'label' => $label,
            'status' => $status,
            'at' => now()->format('H:i:s'),
        ];

        if ($detail !== null) {
            $step['detail'] = $detail;
        }

        $steps[] = $step;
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