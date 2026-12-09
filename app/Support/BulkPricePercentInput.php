<?php

namespace App\Support;

final class BulkPricePercentInput
{
    /**
     * ورودی درصد گروهی (مثلاً -9، ۱۰٪، −9) را به float تبدیل می‌کند؛ نامعتبر = null.
     */
    public static function parse(string $raw): ?float
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        $raw = str_replace(['٪', '%'], '', $raw);
        $raw = UserDisplayName::normalizeDigits($raw);
        $raw = str_replace(['−', '–', '—'], '-', $raw);
        $raw = str_replace(["\u{00A0}", ' '], '', $raw);
        $raw = trim($raw);

        if ($raw === '' || $raw === '-' || $raw === '+') {
            return null;
        }

        if (! is_numeric($raw)) {
            return null;
        }

        return (float) $raw;
    }
}