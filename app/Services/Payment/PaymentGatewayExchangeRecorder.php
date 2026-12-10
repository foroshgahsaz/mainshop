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
     * @param  array<string, mixed>  $requestBody  همان آرایهٔی که به Http::post(..., $body) داده می‌شود
     * @param  array<string, mixed>  $responseBody
     */
    public function recordHttp(
        Payment $payment,
        string $operation,
        string $method,
        string $url,
        array $requestBody,
        array $responseBody,
        int $httpStatus,
        string $responseRaw = '',
    ): void {
        $safeRequest = $this->sanitize($this->redactSecrets($requestBody));
        $safeResponse = $this->sanitize($responseBody);

        $requestJson = json_encode($safeRequest, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $responseJson = $responseRaw !== ''
            ? $this->truncateString($responseRaw, 24000)
            : json_encode($safeResponse, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $entry = [
            'at' => now()->toIso8601String(),
            'operation' => $operation,
            'http_status' => $httpStatus > 0 ? $httpStatus : null,
            'site_request' => [
                'method' => strtoupper($method),
                'url' => $url,
                'body' => $safeRequest,
                'json' => $requestJson,
            ],
            'bank_response' => [
                'http_status' => $httpStatus > 0 ? $httpStatus : null,
                'body' => $safeResponse,
                'json' => $responseJson,
            ],
            // سازگاری با ورودی‌های قدیمی در blade
            'request' => $safeRequest,
            'response' => $safeResponse,
        ];

        $this->appendExchange($payment, $entry);

        $this->audit->step(
            $payment,
            PaymentAuditStep::GATEWAY_REQUEST,
            $operation,
            $this->auditMessage($operation),
            [
                'http_status' => $httpStatus > 0 ? $httpStatus : null,
                'site_request' => $entry['site_request'],
                'bank_response' => $entry['bank_response'],
            ]
        );
    }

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
        $this->recordHttp(
            $payment,
            $operation,
            'POST',
            '',
            $request,
            $response,
            $httpStatus,
            ''
        );
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    protected function appendExchange(Payment $payment, array $entry): void
    {
        $payment->refresh();
        $raw = is_array($payment->raw_response) ? $payment->raw_response : [];
        $exchanges = $raw['gateway_exchanges'] ?? [];
        if (! is_array($exchanges)) {
            $exchanges = [];
        }

        $exchanges[] = $entry;

        $payment->update([
            'raw_response' => array_merge($raw, ['gateway_exchanges' => $exchanges]),
        ]);
    }

    protected function truncateString(string $value, int $maxBytes): string
    {
        if (strlen($value) <= $maxBytes) {
            return $value;
        }

        return mb_substr($value, 0, $maxBytes).'…';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function redactRequestBodyForStorage(array $payload): array
    {
        return $this->redactSecrets($payload);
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
        foreach (['otp', 'Otp'] as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $rawOtp = $payload[$key];
            unset($payload[$key]);

            if (is_string($rawOtp) && $rawOtp !== '') {
                $digits = preg_replace('/\D+/', '', $rawOtp) ?? '';
                $payload['otp'] = '***';
                $payload['otp_digit_count'] = strlen($digits);
            } else {
                $payload['otp'] = '***';
            }

            break;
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