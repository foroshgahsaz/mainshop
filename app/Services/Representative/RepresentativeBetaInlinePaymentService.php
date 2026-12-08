<?php

namespace App\Services\Representative;

use App\Models\Order;
use App\Models\OrderNote;
use App\Models\Payment;
use App\Models\User;
use App\Services\Order\OrderActivityLogger;
use App\Services\Payment\BetaGateway;
use App\Services\Payment\BetaRepresentativeCheckoutService;
use App\Services\Payment\PaymentAuditLogger;
use App\Services\Payment\PaymentAuditStep;
use App\Services\Payment\PaymentGatewayCatalog;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * پرداخت بتا داخل پنل نماینده (بدون ریدایرکت به /payment/beta).
 */
class RepresentativeBetaInlinePaymentService
{
    public function __construct(
        protected PaymentService $paymentService,
        protected BetaGateway $betaGateway,
        protected PaymentAuditLogger $paymentAudit,
        protected OrderActivityLogger $orderLog,
        protected PaymentGatewayCatalog $catalog,
    ) {}

    /**
     * @param  array<string, mixed>  $betaState
     */
    public function createPendingBetaPayment(
        Order $order,
        User $representative,
        int $amountTomans,
        array $betaState,
        ?array $inquiryApi = null,
    ): Payment {
        app(RepresentativeProformaPaymentService::class)->assertCanPay($order, $representative);

        if ((string) $order->payment_method !== 'beta') {
            throw new RuntimeException('درگاه سفارش بتا نیست.');
        }

        $this->catalog->assertEnabled('beta');

        $payment = $this->paymentService->createForOrder($order, 'beta', $representative->id, $amountTomans);

        app(BetaRepresentativeCheckoutService::class)->attachStateToPayment(
            $payment->fresh(),
            $betaState,
            $inquiryApi,
        );

        $this->orderLog->system(
            $order,
            'نماینده '.$representative->name.' پرداخت اقساطی بتا '.number_format($amountTomans).' تومان را در پنل نماینده آغاز کرد.',
            'rep_payment_beta_initiated'
        );

        return $payment->fresh();
    }

    public function sendSaleOtp(Payment $payment): void
    {
        if ($payment->gateway !== 'beta' || $payment->status !== Payment::STATUS_PENDING) {
            throw new RuntimeException('این پرداخت برای ارسال OTP بتا معتبر نیست.');
        }

        $beta = data_get($payment->raw_response, 'beta', []);
        if (! is_array($beta)) {
            throw new RuntimeException('وضعیت پرداخت بتا یافت نشد.');
        }

        $this->betaGateway->sendSaleOtp($payment, [
            'number_of_installments' => (int) ($beta['number_of_installments'] ?? 0),
            'start_date_year_month' => (string) ($beta['start_date_year_month'] ?? ''),
        ]);
    }

    public function verifyOtp(Payment $payment, User $representative, string $otp): Payment
    {
        $payment->loadMissing('order');
        $order = $payment->order;

        if ($order === null || $order->representative_id !== $representative->id) {
            throw new RuntimeException('دسترسی به این پرداخت مجاز نیست.');
        }

        $this->paymentAudit->step(
            $payment,
            PaymentAuditStep::CALLBACK_RECEIVED,
            'beta_otp_submit',
            'تأیید پرداخت بتا از پنل نماینده.',
            ['status' => 'confirm']
        );

        try {
            $payment = $this->paymentService->verify($payment, $otp, 'confirm');
        } catch (Throwable $e) {
            $this->paymentAudit->failure(
                $payment,
                PaymentAuditStep::VERIFY_RESULT,
                'beta_verify_exception',
                'خطا هنگام تأیید پرداخت بتا در پنل نماینده.',
                $e
            );

            Log::error('Beta rep-panel verify failed', [
                'payment_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException($e->getMessage(), 0, $e);
        }

        if ($payment->status === Payment::STATUS_FAILED) {
            $message = (string) data_get(
                $payment->raw_response,
                'beta_consume_last.message',
                data_get($payment->raw_response, 'beta_consume_last_error', 'رمز یکبارمصرف نامعتبر است.')
            );
            $payment->update(['status' => Payment::STATUS_PENDING]);

            throw new RuntimeException($message !== '' ? $message : 'رمز یکبارمصرف نامعتبر است.');
        }

        return $payment->fresh();
    }

    public function cancelPending(Payment $payment, User $representative): void
    {
        $payment->loadMissing('order');
        $order = $payment->order;

        if ($order === null || $order->representative_id !== $representative->id) {
            return;
        }

        if ($payment->gateway !== 'beta' || $payment->status !== Payment::STATUS_PENDING) {
            return;
        }

        $this->paymentAudit->step(
            $payment,
            PaymentAuditStep::CALLBACK_RECEIVED,
            'beta_otp_submit',
            'انصراف از پرداخت بتا در پنل نماینده.',
            ['status' => 'cancel']
        );

        $this->paymentService->verify($payment, '', 'cancel');
    }

    public function cancelPendingByStaff(Payment $payment, User $staff): void
    {
        $payment->loadMissing('order');

        if ($payment->gateway !== 'beta' || $payment->status !== Payment::STATUS_PENDING) {
            throw new RuntimeException('فقط پرداخت در انتظار بتا قابل لغو است.');
        }

        $this->paymentAudit->step(
            $payment,
            PaymentAuditStep::CALLBACK_RECEIVED,
            'beta_otp_submit',
            'انصراف از پرداخت بتا توسط ادمین ('.$staff->name.').',
            ['status' => 'cancel']
        );

        $this->paymentService->verify($payment, '', 'cancel');

        if ($payment->order) {
            $this->orderLog->byUser(
                $payment->order,
                $staff,
                'درخواست اعتباری بتا (پرداخت در انتظار) لغو شد.',
                OrderNote::TYPE_PRIVATE,
                'beta_payment_canceled_admin'
            );
        }
    }

    public static function findCancelablePendingPayment(Order $order): ?Payment
    {
        if ((string) $order->payment_method !== 'beta') {
            return null;
        }

        return $order->payments
            ->where('gateway', 'beta')
            ->where('status', Payment::STATUS_PENDING)
            ->sortByDesc('id')
            ->first();
    }
}