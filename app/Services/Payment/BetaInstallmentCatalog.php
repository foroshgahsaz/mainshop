<?php

namespace App\Services\Payment;

use App\Services\Settings\SettingsService;

class BetaInstallmentCatalog
{
    public function __construct(
        protected SettingsService $settings,
    ) {}

    /**
     * @return list<array{installments: int, label: string}>
     */
    public function enabledOptions(): array
    {
        $raw = $this->settings->beta()['installment_options'] ?? [];

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($raw)) {
            $raw = [];
        }

        $items = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (! ($row['enabled'] ?? true)) {
                continue;
            }
            $count = (int) ($row['installments'] ?? 0);
            if ($count < 1 || $count > 36) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                $label = $count.' قسط';
            }
            $items[] = [
                'installments' => $count,
                'label' => $label,
            ];
        }

        return $items;
    }

    public function isAllowedInstallmentCount(int $count): bool
    {
        foreach ($this->enabledOptions() as $option) {
            if ($option['installments'] === $count) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{installments: int, label: string, enabled: bool}> */
    public function defaultFormRows(): array
    {
        return [
            ['installments' => 6, 'label' => '۶ قسط (۶ ماه)', 'enabled' => true],
            ['installments' => 12, 'label' => '۱۲ قسط (۱۲ ماه)', 'enabled' => true],
        ];
    }
}