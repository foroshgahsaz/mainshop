<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Order\OrderActivityLogger;
use App\Services\Settings\SettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PaymentService
{
    public function __construct(
        protected PaymentGatewayManager $gateways,
        protected PaymentGatewayCatalog $catalog,
        protected PaymentActivityLogger $paymentLog,
        protected PaymentAuditLogger $audit,
        protected OrderActivityLogger $orderLog,
    ) {}

    public function gateway(?string $name = null): PaymentGatewayInterface
    {
        return $this->gateways->driver($name);
    }

    public function createForOrder(
        Order $order,
        ?string $gateway = null,
        ?int $paidByRepresentativeId = null,
        ?int $amount = null,
    ): Payment {
        $remaining = $order->remainingAmount();

        if ($remaining <= 0) {
            throw new RuntimeException('این سفارش تسویه شده است.');
        }

        $gatewayName = $gateway ?: config('payment.default');
        $this->catalog->assertEnabled($gatewayName);

        $payAmount = $amount ?? $remaining;

        if ($payAmount <= 0) {
            throw new RuntimeException('مبلغ پرداخت باید بیشتر از صفر باشد.');
        }

        if ($payAmount > $remaining) {
            throw new RuntimeException('مبلغ پرداخت از مانده سفارش بیشتر است.');
        }

        $this->assertSplitPaymentAmount($order, $gatewayName, $payAmount);

        $payment = Payment::create([
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'paid_by_representative_id' => $paidByRepresentativeId,
            'amount' => $payAmount,
            'gateway' => $gatewayName,
            'status' => Payment::STATUS_PENDING,
            'tracking_code' => strtoupper(Str::random(12)),
        ]);

        $this->audit->step(
            $payment,
            PaymentAuditStep::RECORD_CREATED,
            'payment_created',
            'رکورد پرداخت در سیستم ایجاد شد.',
            ['amount' => $payAmount, 'gateway' => $gatewayName]
        );

        $this->paymentLog->created($payment);

        $note = $paidByRepresentativeId
            ? 'نماینده به درگاه پرداخت هدایت شد.'
            : 'در انتظار پرداخت در درگاه';

        $this->audit->step(
            $payment,
            PaymentAuditStep::ORDER_LINKED,
            'order_linked',
            'پرداخت به سفارش متصل شد.',
            ['order_id' => $order->id, 'order_tracking' => $order->tracking_code]
        );

        $this->orderLog->paymentLinked($payment->order, $payment->tracking_code, $payment->status, $note);

        return $payment;
    }

    public function initiate(Payment $payment, Order $order): string
    {
        $this->audit->step(
            $payment,
            PaymentAuditStep::INITIATE_START,
            'initiate_start',
            'شروع اتصال به درگاه پرداخت.',
            ['order_id' => $order->id]
        );

        if (! $order->stock_reserved) {
            $this->audit->failure(
                $payment,
                PaymentAuditStep::GATEWAY_CHECK,
                'stock_not_reserved',
                'موجودی سفارش رزرو نشده است.'
            );

            throw new RuntimeException('موجودی این سفارش رزرو نشده است.');
        }

        if ($order->remainingAmount() <= 0) {
            $this->audit->failure(
                $payment,
                PaymentAuditStep::GATEWAY_CHECK,
                'order_already_paid',
                'سفارش قبلاً تسویه شده است.'
            );

            throw new RuntimeException('این سفارش تسویه شده است.');
        }

        $this->catalog->assertEnabled($payment->gateway);

        $this->audit->step(
            $payment,
            PaymentAuditStep::GATEWAY_CHECK,
            'gateway_enabled',
            'درگاه پرداخت فعال است.',
            ['gateway' => $payment->gateway]
        );

        try {
            $redirectUrl = $this->gateway($payment->gateway)->initiate($payment, $order);
        } catch (Throwable $e) {
            $fresh = $payment->fresh();
            if ($fresh !== null) {
                $raw = is_array($fresh->raw_response) ? $fresh->raw_response : [];
                if ($raw === [] || ! array_key_exists('request', $raw)) {
                    $fresh->update([
                        'raw_response' => array_merge($raw, [
                            'initiate_exception' => $e->getMessage(),
                            'initiate_exception_class' => $e::class,
                        ]),
                    ]);
                }
            }

            $this->audit->failure(
                $payment->fresh(),
                PaymentAuditStep::GATEWAY_RESPONSE,
                'initiate_failed',
                'خطا در شروع پرداخت در درگاه.',
                $e
            );

            throw $this->userFacingInitiateException($payment, $e);
        }

        $this->audit->step(
            $payment->fresh(),
            PaymentAuditStep::REDIRECT_USER,
            'redirect_user',
            'آدرس هدایت کاربر به درگاه آماده شد.',
            ['redirect_host' => parse_url($redirectUrl, PHP_URL_HOST)]
        );

        return $redirectUrl;
    }

    public function verify(Payment $payment, string $authority, string $status): Payment
    {
        $this->audit->step(
            $payment,
            PaymentAuditStep::VERIFY_START,
            'verify_start',
            'شروع تأیید پرداخت از درگاه.',
            ['authority' => $authority, 'callback_status' => $status]
        );

        $fresh = $payment->fresh();

        if ($fresh && $fresh->status === Payment::STATUS_SUCCESS) {
            $this->audit->step(
                $fresh,
                PaymentAuditStep::FINALIZED,
                'already_success',
                'پرداخت قبلاً موفق ثبت شده بود (بدون تغییر).'
            );

            return $fresh;
        }

        try {
            $result = $this->gateway($payment->gateway)->verify($payment, $authority, $status);
        } catch (Throwable $e) {
            $this->audit->failure(
                $payment,
                PaymentAuditStep::VERIFY_RESULT,
                'verify_exception',
                'خطای غیرمنتظره هنگام تأیید درگاه.',
                $e
            );

            throw $e;
        }

        $this->audit->step(
            $payment,
            PaymentAuditStep::VERIFY_RESULT,
            'verify_gateway_result',
            'پاسخ تأیید درگاه دریافت شد.',
            [
                'successful' => $result->successful,
                'canceled' => $result->canceled,
                'message' => $result->message,
            ],
            $result->raw
        );

        return DB::transaction(function () use ($payment, $result) {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Payment::STATUS_SUCCESS) {
                return $locked;
            }

            $order = Order::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();
            $alreadyPaid = (int) $order->payments()
                ->where('status', Payment::STATUS_SUCCESS)
                ->where('id', '!=', $locked->id)
                ->sum('amount');
            $remaining = max(0, (int) $order->final_amount - $alreadyPaid);

            if ($remaining <= 0) {
                $previous = $locked->status;
                $locked->update([
                    'status' => Payment::STATUS_CANCELED,
                    'raw_response' => is_array($result->raw) ? $result->raw : $locked->raw_response,
                ]);

                $this->paymentLog->statusChanged(
                    $locked->fresh(),
                    $previous,
                    Payment::STATUS_CANCELED,
                    'پرداخت تکراری؛ سفارش قبلاً تسویه شده است'
                );

                $this->audit->step(
                    $locked->fresh(),
                    PaymentAuditStep::FINALIZED,
                    'duplicate_payment_canceled',
                    'پرداخت تکراری لغو شد؛ سفارش قبلاً تسویه شده بود.'
                );

                return $locked->fresh();
            }

            if ($result->canceled) {
                $previous = $locked->status;
                $locked->update([
                    'status' => Payment::STATUS_CANCELED,
                    'raw_response' => $this->mergePaymentRawResponse(
                        is_array($locked->raw_response) ? $locked->raw_response : [],
                        $result->raw
                    ),
                ]);

                $this->paymentLog->statusChanged($locked->fresh(), $previous, Payment::STATUS_CANCELED, $result->message);
                $this->orderLog->paymentLinked($order, $locked->tracking_code, Payment::STATUS_CANCELED);

                $this->audit->step(
                    $locked->fresh(),
                    PaymentAuditStep::FINALIZED,
                    'payment_canceled',
                    'پرداخت توسط کاربر لغو شد یا ناموفق بود.',
                    ['detail' => $result->message]
                );

                return $locked->fresh();
            }

            if (! $result->successful) {
                $previous = $locked->status;
                $locked->update([
                    'status' => Payment::STATUS_FAILED,
                    'raw_response' => $this->mergePaymentRawResponse(
                        is_array($locked->raw_response) ? $locked->raw_response : [],
                        $result->raw
                    ),
                ]);

                $this->paymentLog->statusChanged($locked->fresh(), $previous, Payment::STATUS_FAILED, $result->message);
                $this->orderLog->paymentLinked($order, $locked->tracking_code, Payment::STATUS_FAILED);

                $this->audit->failure(
                    $locked->fresh(),
                    PaymentAuditStep::FINALIZED,
                    'payment_failed',
                    'تأیید درگاه ناموفق بود.',
                    null,
                    ['detail' => $result->message]
                );

                return $locked->fresh();
            }

            $captured = min($result->paidAmount ?? $locked->amount, $remaining);

            if ($captured <= 0) {
                $previous = $locked->status;
                $locked->update([
                    'status' => Payment::STATUS_CANCELED,
                    'raw_response' => is_array($result->raw) ? $result->raw : $locked->raw_response,
                ]);

                $this->paymentLog->statusChanged(
                    $locked->fresh(),
                    $previous,
                    Payment::STATUS_CANCELED,
                    'مبلغ قابل اعمال روی سفارش صفر است'
                );

                return $locked->fresh();
            }

            $previous = $locked->status;
            $locked->update([
                'status' => Payment::STATUS_SUCCESS,
                'amount' => $captured,
                'paid_at' => now(),
                'card_number' => $result->cardPan,
                'raw_response' => $this->mergePaymentRawResponse(
                    is_array($locked->raw_response) ? $locked->raw_response : [],
                    $result->raw
                ),
            ]);

            $locked = $locked->fresh();
            $orderPrevious = $order->status;
            $split = app(\App\Services\Representative\RepresentativeProformaSplitPayment::class);
            $settlementComplete = $split->isSettlementComplete($order->fresh(['payments']));
            $partialNote = $settlementComplete
                ? 'پرداخت آنلاین موفق؛ سفارش تسویه شد'
                : 'پرداخت جزئی ثبت شد. مانده: '.number_format((int) $order->final_amount - $alreadyPaid - $captured).' تومان';

            if ($settlementComplete && in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_PROFORMA], true)) {
                $order->update([
                    'status' => Order::STATUS_PROCESSING,
                    'stock_reserved_until' => null,
                ]);
            }

            $card = $locked->card_number ? ' مرجع: '.$locked->card_number : '';
            $this->paymentLog->statusChanged($locked, $previous, Payment::STATUS_SUCCESS, 'پرداخت تأیید شد.'.$card);
            $this->orderLog->paymentLinked($order->fresh(), $locked->tracking_code, Payment::STATUS_SUCCESS, $partialNote);

            if ($settlementComplete && $orderPrevious !== Order::STATUS_PROCESSING) {
                $this->orderLog->statusChanged($order->fresh(), $orderPrevious, Order::STATUS_PROCESSING);
            }

            if ($locked->wasPaidByRepresentative()) {
                $locked->loadMissing('paidByRepresentative');
                $order->loadMissing('user');
                $repName = $locked->paidByRepresentative?->name ?? 'نماینده';
                $customerName = $order->user?->name ?? 'مشتری';
                $this->orderLog->system(
                    $order->fresh(),
                    "پرداخت توسط نماینده {$repName} برای مشتری {$customerName} تأیید شد.",
                    'rep_payment_success'
                );
            }

            $final = $locked->fresh();
            $this->audit->step(
                $final,
                PaymentAuditStep::FINALIZED,
                'payment_finalized',
                'فرایند پرداخت در سیستم نهایی شد.',
                ['status' => $final->status]
            );

            return $final;
        });
    }

    protected function assertSplitPaymentAmount(Order $order, string $gatewayName, int $payAmount): void
    {
        $split = app(\App\Services\Representative\RepresentativeProformaSplitPayment::class);

        if (! $split->usesSplitPlan($order)) {
            return;
        }

        $type = $this->catalog->definition($gatewayName)['type'] ?? PaymentGatewayCatalog::TYPE_CASH;

        if ($type === PaymentGatewayCatalog::TYPE_CREDIT) {
            $max = $split->remainingCreditAmount($order);

            if ($payAmount > $max) {
                throw new RuntimeException('مبلغ پرداخت اعتباری از سهم اعتبار باقی‌مانده ('.number_format($max).' تومان) بیشتر است.');
            }

            return;
        }

        $max = $split->remainingCashAmount($order);

        if ($payAmount > $max) {
            throw new RuntimeException('مبلغ پرداخت نقدی از سهم نقد باقی‌مانده ('.number_format($max).' تومان) بیشتر است.');
        }
    }

    protected function userFacingInitiateException(Payment $payment, Throwable $e): RuntimeException
    {
        if ($e instanceof RuntimeException && ! $e instanceof ConnectionException) {
            return $e;
        }

        $gateway = (string) $payment->gateway;
        $detail = $e->getMessage();

        if ($e instanceof ConnectionException || str_contains($detail, 'Could not resolve host')) {
            if ($gateway === 'digipay') {
                $sandbox = app(SettingsService::class)->digipay()['sandbox'] ?? false;
                $hint = $sandbox
                    ? ' سرور به آدرس UAT دیجی‌پی (uat.mydigipay.info) دسترسی ندارد. در ادمین → دیجی‌پی، «حالت Sandbox» را خاموش کنید و Base URL عملیاتی + اطلاعات production را بگذارید.'
                    : ' اتصال به API دیجی‌پی برقرار نشد. DNS/فایروال egress پاد را بررسی کنید.';

                return new RuntimeException('اتصال به درگاه دیجی‌پی ممکن نشد.'.$hint, 0, $e);
            }

            return new RuntimeException(
                'اتصال به درگاه پرداخت برقرار نشد. چند لحظه بعد دوباره تلاش کنید یا درگاه دیگری انتخاب کنید.',
                0,
                $e
            );
        }

        return new RuntimeException(
            $detail !== '' ? $detail : 'خطا در شروع پرداخت در درگاه.',
            0,
            $e
        );
    }

    /**
     * @param  array<string, mixed>  $existing
     */
    protected function mergePaymentRawResponse(array $existing, mixed $incoming): array
    {
        if (! is_array($incoming) || $incoming === []) {
            return $existing;
        }

        return array_merge($existing, $incoming);
    }
}
