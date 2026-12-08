<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * نگهداری کامل پاسخ/درخواست API بتا per سفارش (append-only).
 */
class BetaOrderGatewayAudit
{
    public function __construct(
        protected PaymentGatewayExchangeRecorder $exchangeRecorder,
    ) {}

    public function record(
        Order $order,
        string $type,
        array $request,
        array $response,
        ?Payment $payment = null,
    ): void {
        if (! Schema::hasColumn('orders', 'beta_gateway_audit')) {
            Log::warning('beta_gateway_audit_column_missing', [
                'order_id' => $order->id,
                'type' => $type,
            ]);

            return;
        }

        $order->refresh();
        $entries = $order->beta_gateway_audit;
        $entries = is_array($entries) ? $entries : [];

        $safeRequest = in_array($type, ['consume', 'consume_failed'], true)
            ? $this->exchangeRecorder->redactRequestBodyForStorage($request)
            : $request;

        $entries[] = [
            'at' => now()->toIso8601String(),
            'type' => $type,
            'payment_id' => $payment?->id,
            'payment_tracking' => $payment?->tracking_code,
            'site_request' => ['body' => $safeRequest],
            'bank_response' => ['body' => $response],
            'request' => $safeRequest,
            'response' => $response,
        ];

        $order->forceFill(['beta_gateway_audit' => $entries])->save();
    }

    public function recordFromPayment(Payment $payment, string $type, array $request, array $response): void
    {
        $payment->loadMissing('order');
        $order = $payment->order;

        if (! $order instanceof Order) {
            return;
        }

        $this->record($order, $type, $request, $response, $payment);
    }
}