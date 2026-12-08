<?php

namespace App\Services\Payment;

use App\Models\Payment;

/**
 * تاریخچهٔ درخواست/پاسخ بانک روی payments.raw_response.gateway_exchanges (به ترتیب زمان).
 */
class PaymentGatewayExchangeRecorder
{
    public function __construct(
        protected PaymentAuditLogger $audit,
    ) {}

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

        $safeRequest = $this->sanitize($this->redactSecrets($request));
        $safeResponse = $this->sanitize($response);

        $exchanges[] = [
            'at' => now()->toIso8601String(),
            'operation' => $operation,
            'http_status' => $httpStatus > 0 ? $httpStatus : null,
            'request' => $safeRequest,
            'response' => $safeResponse,
        ];

        $payment->update([
            'raw_response' => array_merge($raw, ['gateway_exchanges' => $exchanges]),
        ]);

        $this->audit->step(
            $payment,
            PaymentAuditStep::GATEWAY_REQUEST,
            $operation,
            $this->auditMessage($operation),
            [
                'http_status' => $httpStatus > 0 ? $httpStatus : null,
                'request' => $safeRequest,
                'response' => $safeResponse,
            ]
        );
    }

    private function auditMessage(string $operation): string
    {
        return match ($operation) {
            'beta_credit_request' => 'بتا credit/request — درخواست و پاسخ بانک (یکجا).',
            'beta_credit_consume' => 'بتا credit/consume — درخواست و پاسخ بانک (یکجا).',
            default => 'تبادل با درگاه: '.$operation,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function redactSecrets(array $payload): array
    {
        if (! array_key_exists('otp', $payload)) {
            return $payload;
        }

        $rawOtp = $payload['otp'];
        unset($payload['otp']);

        if (is_string($rawOtp) && $rawOtp !== '') {
            $digits = preg_replace('/\D+/', '', $rawOtp) ?? '';
            $payload['otp'] = '***';
            $payload['otp_digit_count'] = strlen($digits);
        } else {
            $payload['otp'] = '***';
        }

        return $payload;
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