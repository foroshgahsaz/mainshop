<?php

namespace App\Services\Payment;

/**
 * نمایش پاسخ استعلام بتا طبق مستند بانک:
 * data = { nationalCode, credit, cellphone }
 */
class BetaInquiryDataPresenter
{
    /** @var list<string> */
    private const CREDIT_AMOUNT_KEYS = [
        'credit',
        'availableAmount',
        'availableCredit',
        'creditAmount',
        'remainAmount',
        'maxAmount',
        'totalCredit',
        'amount',
    ];

    /** @var list<string> */
    private const CELLPHONE_KEYS = [
        'cellphone',
        'cellPhone',
        'cell_phone',
        'mobile',
        'mobileNumber',
        'phoneNumber',
        'phone',
    ];

    /**
     * @param  array<string, mixed>  $apiData  بدنه JSON کامل پاسخ API
     * @return array{
     *     rows: list<array{label: string, value: string, kind: string}>,
     *     available_rial: ?int,
     *     cellphone: string,
     *     national_code: string,
     *     raw: array<string, mixed>
     * }
     */
    public function present(array $apiData, ?string $fallbackCellphone = null): array
    {
        $payload = $this->unwrap($apiData);
        $availableRial = $this->extractAvailableRial($payload);
        $nationalCode = $this->extractNationalCode($payload);
        $cellphone = $this->extractCellphone($payload) ?? $this->formatCellphone($fallbackCellphone);

        $rows = [];

        if ($availableRial !== null && $availableRial > 0) {
            $rows[] = [
                'label' => 'سقف اعتبار قابل استفاده (ریال)',
                'value' => number_format($availableRial),
                'kind' => 'credit',
            ];
        }

        if ($nationalCode !== '') {
            $rows[] = [
                'label' => 'کد ملی',
                'value' => $nationalCode,
                'kind' => 'national',
            ];
        }

        if ($cellphone !== '') {
            $rows[] = [
                'label' => 'شماره موبایل',
                'value' => $cellphone,
                'kind' => 'phone',
            ];
        }

        return [
            'rows' => $rows,
            'available_rial' => $availableRial,
            'cellphone' => $cellphone,
            'national_code' => $nationalCode,
            'raw' => $payload,
        ];
    }

    /**
     * @param  array<string, mixed>  $apiData
     * @return array<string, mixed>
     */
    private function unwrap(array $apiData): array
    {
        $payload = data_get($apiData, 'data.data', data_get($apiData, 'data', $apiData));

        return is_array($payload) ? $payload : [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractAvailableRial(array $payload): ?int
    {
        foreach (self::CREDIT_AMOUNT_KEYS as $key) {
            $value = data_get($payload, $key);
            if (is_numeric($value) && (int) $value > 0) {
                return (int) $value;
            }
        }

        $max = null;
        $this->walkForLargestAmount($payload, $max);

        return $max;
    }

    /**
     * @param  array<mixed, mixed>  $node
     */
    private function walkForLargestAmount(array $node, ?int &$max): void
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $this->walkForLargestAmount($value, $max);

                continue;
            }

            if (! is_numeric($value)) {
                continue;
            }

            $int = (int) $value;
            if ($int < 100_000) {
                continue;
            }

            if (is_string($key) && preg_match('/(amount|credit|limit|remain|balance)/i', $key)) {
                $max = $max === null ? $int : max($max, $int);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractNationalCode(array $payload): string
    {
        foreach (['nationalCode', 'national_code', 'NationalCode'] as $key) {
            $raw = $payload[$key] ?? null;
            if ($raw === null || $raw === '') {
                continue;
            }
            $digits = preg_replace('/\D/u', '', (string) $raw) ?? '';
            if (strlen($digits) >= 9 && strlen($digits) <= 10) {
                return str_pad($digits, 10, '0', STR_PAD_LEFT);
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractCellphone(array $payload): ?string
    {
        foreach (self::CELLPHONE_KEYS as $key) {
            $formatted = $this->formatCellphone($payload[$key] ?? null);
            if ($formatted !== '') {
                return $formatted;
            }
        }

        return null;
    }

    private function formatCellphone(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $digits = preg_replace('/\D/u', '', (string) $value) ?? '';

        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '98')) {
            $digits = '0'.substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }
}
