<?php

namespace App\Services\Payment;

use App\Models\Payment;

/**
 * تاریخچهٔ درخواست/پاسخ بانک روی payments.raw_response.gateway_exchanges (به ترتیب زمان).
 */
class PaymentGatewayExchangeRecorder
{
    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $response
     */
    public function record(
        Payment $payment,
        string $operation,
        array $request,
        array $response,
        int $httpStatus = 0,
    ): void {
        $payment->refresh();
        $raw = is_array($payment->raw_response) ? $payment->raw_response : [];
        $exchanges = $raw['gateway_exchanges'] ?? [];
        if (! is_array($exchanges)) {
            $exchanges = [];
        }

        $exchanges[] = [
            'at' => now()->toIso8601String(),
            'operation' => $operation,
            'http_status' => $httpStatus > 0 ? $httpStatus : null,
            'request' => $this->sanitize($request),
            'response' => $this->sanitize($response),
        ];

        $payment->update([
            'raw_response' => array_merge($raw, ['gateway_exchanges' => $exchanges]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function sanitize(array $payload): array
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return ['_note' => 'payload could not be encoded'];
        }

        if (strlen($json) > 24000) {
            return [
                '_truncated' => true,
                'preview' => mb_substr($json, 0, 12000),
            ];
        }

        return $payload;
    }
}