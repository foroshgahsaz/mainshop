<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Rules\IranianNationalCode;
use App\Services\Order\OrderActivityLogger;
use App\Services\Settings\SettingsService;
use App\Support\BetaOtpInput;
use Illuminate\Support\Str;
use RuntimeException;

class BetaGateway implements PaymentGatewayInterface
{
    public function __construct(
        protected BetaApiClient $api,
        protected BetaInstallmentCatalog $installments,
        protected PaymentActivityLogger $paymentLog,
        protected PaymentAuditLogger $audit,
        protected OrderActivityLogger $orderLog,
        protected SettingsService $settings,
        protected BetaOrderGatewayAudit $betaOrderAudit,
        protected PaymentGatewayExchangeRecorder $gatewayExchanges,
    ) {}

    public function initiate(Payment $payment, Order $order): string
    {
        $config = $this->settings->beta();

        if (! ($config['enabled'] ?? false)) {
            throw new RuntimeException('درگاه بتا فعال نیست.');
        }

        $this->assertCredentials($config);

        $order->loadMissing('user');
        $nationalCode = IranianNationalCode::normalize((string) ($order->user?->national_code ?? ''));

        if ($nationalCode === '' || strlen($nationalCode) !== 10) {
            throw new RuntimeException('کد ملی مشتری برای پرداخت اقساطی بتا الزامی است.');
        }

        $gatewayAmount = $this->paymentAmountRial($payment);

        $betaState = [
            'national_code' => $nationalCode,
            'gateway_amount' => $gatewayAmount,
            'otp_sent' => false,
        ];

        $payment->update([
            'raw_response' => array_merge(
                is_array($payment->raw_response) ? $payment->raw_response : [],
                ['beta' => $betaState]
            ),
        ]);

        $this->audit->step(
            $payment,
            PaymentAuditStep::GATEWAY_RESPONSE,
            'beta_checkout_started',
            'صفحه تنظیم اقساط و OTP بتا برای نماینده باز شد.',
            ['national_code' => $nationalCode]
        );

        return route('payment.beta.otp', ['tracking' => $payment->tracking_code]);
    }

  /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $payload
     */
    public function sendSaleOtp(Payment $payment, array $payload): void
    {
        if ($payment->gateway !== 'beta' || $payment->status !== Payment::STATUS_PENDING) {
            throw new RuntimeException('این پرداخت برای درخواست OTP بتا معتبر نیست.');
        }

        $config = $this->settings->beta();
        $beta = data_get($payment->raw_response, 'beta', []);

        if (! is_array($beta)) {
            throw new RuntimeException('وضعیت پرداخت بتا یافت نشد.');
        }

        $nationalCode = (string) ($beta['national_code'] ?? '');
        $installments = (int) ($payload['number_of_installments'] ?? 0);
        $startMonth = (string) ($payload['start_date_year_month'] ?? '');

        if (! $this->installments->isAllowedInstallmentCount($installments)) {
            throw new RuntimeException('تعداد اقساط انتخاب‌شده در تنظیمات بتا فعال نیست.');
        }

        if ($startMonth === '') {
            throw new RuntimeException('ماه شروع اقساط را انتخاب کنید.');
        }

        $title = $this->saleTitle($payment, $config);
        $expectedRial = $this->paymentAmountRial($payment);
        $gatewayAmount = (int) ($beta['gateway_amount'] ?? $expectedRial);

        if ($gatewayAmount !== $expectedRial) {
            throw new RuntimeException(
                'مبلغ فروش بتا با مبلغ پرداخت سفارش هم‌خوان نیست. مودال را ببندید و دوباره با مبلغ صحیح (ریال) تلاش کنید.'
            );
        }

        $requestId = trim((string) ($beta['request_id'] ?? ''));
        if ($requestId === '') {
            $requestId = (string) Str::uuid();
        }

        if (($beta['otp_sent'] ?? false) && $this->otpResendBlocked($beta)) {
            throw new RuntimeException(
                'رمز یکبارمصرف قبلی هنوز معتبر است (حدود ۲ دقیقه). همان رمز را وارد کنید یا تا پایان اعتبار صبر کنید.'
            );
        }

        unset($beta['otp_consume_failed_at']);

        $normalizedMonth = $this->api->normalizeYearMonthKey($startMonth) ?? $startMonth;
        // مستند بتا: requestId فقط در consume (اختیاری) است؛ گذاشتن آن در credit/request OTP را بی‌اعتبار می‌کند.
        $body = $this->buildCreditRequestBody($title, $gatewayAmount, $installments, $normalizedMonth);

        $this->audit->step(
            $payment,
            PaymentAuditStep::GATEWAY_REQUEST,
            'beta_credit_request',
            'درخواست OTP ثبت فروش بتا.',
            $body
        );

        [$response, $data] = $this->api->creditRequest($config, $nationalCode, $body);
        $this->gatewayExchanges->record(
            $payment,
            'beta_credit_request',
            $body,
            $data,
            $response->status()
        );

        $this->api->assertBusinessSuccess($response, $data, 'ارسال رمز یکبارمصرف بتا ناموفق بود.');

        $resolvedRequestId = $this->resolveRequestIdFromBankResponse($data) ?? $requestId;

        $payment->loadMissing('order');
        if ($payment->order) {
            $this->betaOrderAudit->record($payment->order, 'request', $body, $data, $payment);
        }

        $payment->refresh();
        $payment->update([
            'raw_response' => array_merge(
                is_array($payment->raw_response) ? $payment->raw_response : [],
                [
                    'beta' => array_merge($beta, [
                        'otp_sent' => true,
                        'otp_sent_at' => now()->toIso8601String(),
                        'number_of_installments' => $installments,
                        'start_date_year_month' => $normalizedMonth,
                        'title' => $title,
                        'request_id' => $resolvedRequestId,
                        'request_body' => $body,
                        'request_body_fingerprint' => $this->fingerprintCreditBody($body),
                    ]),
                    'beta_request' => $data,
                ]
            ),
        ]);

        $this->paymentLog->gatewayResponse($payment->fresh(), 'رمز یکبارمصرف بتا برای مشتری ارسال شد.', $data);
    }

    public function verify(Payment $payment, string $authority, string $status): GatewayVerificationResult
    {
        if ($status === 'cancel') {
            return GatewayVerificationResult::canceled(null, 'انصراف از پرداخت بتا');
        }

        $otp = BetaOtpInput::normalize($authority);
        if ($otp === '') {
            return GatewayVerificationResult::failed(null, 'رمز یکبارمصرف بتا را وارد کنید.');
        }

        $payment = $payment->fresh() ?? $payment;
        $config = $this->settings->beta();
        $beta = data_get($payment->raw_response, 'beta', []);

        if (! is_array($beta) || ! ($beta['otp_sent'] ?? false)) {
            return GatewayVerificationResult::failed(null, 'ابتدا اقساط را تنظیم کنید و رمز را درخواست دهید.');
        }

        $nationalCode = (string) ($beta['national_code'] ?? '');
        $body = (array) ($beta['request_body'] ?? []);

        if ($nationalCode === '' || $body === []) {
            return GatewayVerificationResult::failed(null, 'اطلاعات ثبت فروش بتا ناقص است.');
        }

        $fingerprint = (string) ($beta['request_body_fingerprint'] ?? '');
        if ($fingerprint !== '' && $fingerprint !== $this->fingerprintCreditBody($body)) {
            return GatewayVerificationResult::failed(null, 'اطلاعات ثبت فروش بتا با زمان ارسال رمز یکسان نیست. دوباره «ارسال رمز» بزنید.');
        }

        $consumeBody = array_merge($body, ['otp' => $otp]);

        $this->audit->step(
            $payment,
            PaymentAuditStep::GATEWAY_REQUEST,
            'beta_credit_consume',
            'ثبت نهایی فروش بتا (consume).',
            ['request_id' => $consumeBody['requestId'] ?? $beta['request_id'] ?? null]
        );

        [$response, $data] = $this->api->creditConsume($config, $nationalCode, $consumeBody);

        $this->gatewayExchanges->record(
            $payment,
            'beta_credit_consume',
            $this->logSafeConsumeBody($consumeBody),
            is_array($data) ? $data : ['_raw' => $data],
            $response->status()
        );

        try {
            $this->api->assertBusinessSuccess($response, $data, 'ثبت فروش بتا ناموفق بود.');
        } catch (RuntimeException $e) {
            $payment->loadMissing('order');
            if ($payment->order) {
                $this->betaOrderAudit->record($payment->order, 'consume_failed', $consumeBody, $data, $payment);
            }

            $payment->refresh();
            $existingRaw = is_array($payment->raw_response) ? $payment->raw_response : [];
            $betaState = is_array($existingRaw['beta'] ?? null) ? $existingRaw['beta'] : [];
            $betaState['otp_consume_failed_at'] = now()->toIso8601String();

            return GatewayVerificationResult::failed(
                array_merge($existingRaw, [
                    'beta' => $betaState,
                    'beta_consume_last' => is_array($data) ? $data : ['_raw' => $data],
                    'beta_consume_last_error' => $e->getMessage(),
                ]),
                $e->getMessage()
            );
        }

        $payment->loadMissing('order');
        if ($payment->order) {
            $this->betaOrderAudit->record($payment->order, 'consume', $consumeBody, $data, $payment);
        }

        $orderId = data_get($data, 'data');
        $txn = is_scalar($orderId) ? (string) $orderId : '';

        $paidAmount = AmountConverter::fromGateway((int) ($body['amount'] ?? 0), AmountConverter::UNIT_TOMAN);

        return GatewayVerificationResult::success(
            $txn !== '' ? $txn : (string) ($beta['request_id'] ?? ''),
            array_merge(
                is_array($payment->raw_response) ? $payment->raw_response : [],
                ['beta_consume' => $data]
            ),
            $paidAmount > 0 ? $paidAmount : null
        );
    }

    /**
     * مبلغ پرداخت در سیستم همیشه تومان است؛ بتا مبلغ فروش را به ریال می‌گیرد.
     */
    protected function paymentAmountRial(Payment $payment): int
    {
        return AmountConverter::toGateway((int) $payment->amount, AmountConverter::UNIT_TOMAN);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function resolveRequestIdFromBankResponse(array $data): ?string
    {
        $candidates = [
            data_get($data, 'data.requestId'),
            data_get($data, 'data.request_id'),
            data_get($data, 'requestId'),
            is_string(data_get($data, 'data')) ? data_get($data, 'data') : null,
        ];

        foreach ($candidates as $candidate) {
            $id = trim((string) $candidate);
            if ($id !== '' && strlen($id) >= 8) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $consumeBody
     * @return array<string, mixed>
     */
    protected function logSafeConsumeBody(array $consumeBody): array
    {
        $safe = $consumeBody;
        if (array_key_exists('otp', $safe)) {
            $safe['otp'] = '***';
        }

        return $safe;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function saleTitle(Payment $payment, array $config): string
    {
        $template = (string) ($config['sale_title_template'] ?? 'فروش {tracking}');

        return str_replace(
            ['{tracking}', '{payment}', '{order}'],
            [
                $payment->tracking_code,
                $payment->tracking_code,
                (string) ($payment->order?->tracking_code ?? $payment->order_id),
            ],
            $template
        );
    }

    /**
     * @param  array<string, mixed>  $config
     */
    protected function assertCredentials(array $config): void
    {
        foreach (['api_key', 'client_id', 'client_secret'] as $key) {
            if (trim((string) ($config[$key] ?? '')) === '') {
                throw new RuntimeException('تنظیمات درگاه بتا (API Key / OAuth) ناقص است.');
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildCreditRequestBody(string $title, int $gatewayAmount, int $installments, string $startMonth): array
    {
        $body = [
            'title' => $title,
            'amount' => $gatewayAmount,
            'numberOfInstallments' => $installments,
            'startDateYearMonth' => $startMonth,
        ];

        $startDate = $this->api->startDateIsoForYearMonth($startMonth);
        if ($startDate !== null) {
            $body['startDate'] = $startDate;
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function fingerprintCreditBody(array $body): string
    {
        ksort($body);

        return hash('sha256', json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $beta
     */
    protected function otpResendBlocked(array $beta): bool
    {
        if (($beta['otp_consume_failed_at'] ?? '') !== '') {
            return false;
        }

        $sentAt = (string) ($beta['otp_sent_at'] ?? '');
        if ($sentAt === '') {
            return false;
        }

        try {
            $elapsed = now()->diffInSeconds(\Illuminate\Support\Carbon::parse($sentAt));
        } catch (\Throwable) {
            return false;
        }

        return $elapsed < 120;
    }
}