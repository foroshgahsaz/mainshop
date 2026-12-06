<?php

namespace App\Services\Payment;

/**
 * نرمال‌سازی پاسخ inquiry بتا برای نمایش در UI نماینده.
 */
class BetaInquiryDataPresenter
{
    /** @var list<string> */
    private const CREDIT_AMOUNT_KEYS = [
        'availableAmount',
        'availableCredit',
        'creditAmount',
        'remainAmount',
        'maxAmount',
        'totalCredit',
        'amount',
    ];

    /**
     * @param  array<string, mixed>  $apiData  بدنه JSON کامل پاسخ API
     * @return array{
     *     rows: list<array{label: string, value: string}>,
     *     available_rial: ?int,
     *     raw: array<string, mixed>
     * }
     */
    public function present(array $apiData): array
    {
        $payload = data_get($apiData, 'data.data', data_get($apiData, 'data', $apiData));
        $payload = is_array($payload) ? $payload : [];

        $availableRial = $this->extractAvailableRial($payload);
        $rows = $this->buildRows($payload, $availableRial);

        return [
            'rows' => $rows,
            'available_rial' => $availableRial,
            'raw' => $payload,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{label: string, value: string}>
     */
    private function buildRows(array $payload, ?int $availableRial): array
    {
        $rows = [];

        if ($availableRial !== null && $availableRial > 0) {
            $rows[] = [
                'label' => 'سقف اعتبار قابل استفاده (ریال)',
                'value' => number_format($availableRial),
            ];
        }

        foreach ($this->flattenScalarFields($payload) as $label => $value) {
            if ($rows !== [] && count($rows) >= 12) {
                break;
            }
            $rows[] = ['label' => $label, 'value' => $value];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function flattenScalarFields(array $payload, string $prefix = ''): array
    {
        $out = [];

        foreach ($payload as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            $label = $prefix !== '' ? $prefix.'.'.$key : $key;

            if (is_scalar($value) && $value !== '') {
                $text = $this->formatScalarValue($label, $value);
                $out[$this->humanizeKey($label)] = $text;

                continue;
            }

            if (is_array($value) && $this->isAssoc($value) && count($value) <= 8) {
                foreach ($this->flattenScalarFields($value, $label) as $k => $v) {
                    $out[$k] = $v;
                }
            }
        }

        return $out;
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

    private function formatScalarValue(string $fieldKey, mixed $value): string
    {
        $keyLower = strtolower($fieldKey);
        $digits = preg_replace('/\D/u', '', (string) $value) ?? '';

        if ($this->fieldLooksLikeNationalCode($keyLower, $digits)) {
            return str_pad($digits, 10, '0', STR_PAD_LEFT);
        }

        if (is_numeric($value) && preg_match('/amount|credit|limit|remain|balance|available|rial|toman/', $keyLower)) {
            $int = (int) $value;
            if ($int >= 100_000) {
                return number_format($int);
            }
        }

        return (string) $value;
    }

    private function fieldLooksLikeNationalCode(string $keyLower, string $digits): bool
    {
        if ($digits === '' || strlen($digits) < 9 || strlen($digits) > 10) {
            return false;
        }

        if (preg_match('/national|nationalcode|codemeli|melicode|meli|ssn|nin/', $keyLower)) {
            return true;
        }

        if (preg_match('/amount|installment|limit|remain|balance|available|rial|toman|status|credit/', $keyLower)) {
            return false;
        }

        return (int) $digits < 100_000_000;
    }

    private function humanizeKey(string $key): string
    {
        $kl = strtolower($key);

        return match (true) {
            str_contains($kl, 'installment') => 'اقساط',
            preg_match('/national|codemeli|melicode|meli/', $kl) === 1 => 'کد ملی',
            str_contains($kl, 'fullname') || preg_match('/(^|\.|_)name($|\.|_)/', $kl) === 1 => 'نام',
            str_contains($kl, 'status') => 'وضعیت',
            default => $key,
        };
    }

    /**
     * @param  array<mixed, mixed>  $array
     */
    private function isAssoc(array $array): bool
    {
        return array_keys($array) !== range(0, count($array) - 1);
    }
}