<?php

namespace App\Services\Payment;

use RuntimeException;

/**
 * بدنهٔ wire بتا مطابق نمونهٔ پشتیبانی (PascalCase، StartDate/CashAmount برابر null، ماه YYYYMM).
 */
final class BetaCreditWirePayload
{
    public function __construct(
        protected BetaApiClient $api,
    ) {}

    /**
     * @return array{
     *     Title: string,
     *     StartDate: null,
     *     Amount: int,
     *     StartDateYearMonth: string,
     *     NumberOfInstallments: int,
     *     CashAmount: null
     * }
     */
    public function buildRequest(string $title, int $amountRial, int $installments, string $startYearMonth): array
    {
        return [
            'Title' => $title,
            'StartDate' => null,
            'Amount' => $amountRial,
            'StartDateYearMonth' => $this->compactYearMonth($startYearMonth),
            'NumberOfInstallments' => $installments,
            'CashAmount' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $requestWire
     * @return array<string, mixed>
     */
    public function buildConsume(array $requestWire, string $otp, ?string $requestId = null): array
    {
        $requestId = trim((string) ($requestId ?? ''));

        return [
            'RequestId' => $requestId !== '' ? $requestId : null,
            'Otp' => $otp,
            'Title' => (string) ($requestWire['Title'] ?? ''),
            'StartDate' => $requestWire['StartDate'] ?? null,
            'Amount' => (int) ($requestWire['Amount'] ?? 0),
            'StartDateYearMonth' => (string) ($requestWire['StartDateYearMonth'] ?? ''),
            'NumberOfInstallments' => (int) ($requestWire['NumberOfInstallments'] ?? 0),
            'CashAmount' => $requestWire['CashAmount'] ?? null,
        ];
    }

    public function compactYearMonth(string $value): string
    {
        $normalized = $this->api->normalizeYearMonthKey($value);
        if ($normalized === null) {
            throw new RuntimeException('ماه شروع اقساط معتبر نیست.');
        }

        [$year, $month] = array_map('intval', explode('/', $normalized));

        return sprintf('%04d%02d', $year, $month);
    }

    /**
     * @param  array<string, mixed>  $wire
     */
    public function fingerprint(array $wire): string
    {
        $copy = $wire;
        ksort($copy);

        return hash('sha256', json_encode($copy, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}