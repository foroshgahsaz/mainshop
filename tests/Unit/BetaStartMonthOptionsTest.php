<?php

namespace Tests\Unit;

use App\Services\Payment\BetaApiClient;
use Tests\TestCase;

class BetaStartMonthOptionsTest extends TestCase
{
    public function test_parses_documented_date_validate_without_status(): void
    {
        $client = app(BetaApiClient::class);

        $options = $client->normalizeStartMonthOptions([
            'data' => [
                'data' => [
                    '1401/12' => '1401 - اسفند',
                    '1402/01' => '1402 - فروردین',
                    '1402/02' => '1402 - اردیبهشت',
                    '1402/03' => '1402 - خرداد',
                ],
            ],
        ]);

        $this->assertSame([
            '1401/12' => '1401 - اسفند',
            '1402/01' => '1402 - فروردین',
            '1402/02' => '1402 - اردیبهشت',
            '1402/03' => '1402 - خرداد',
        ], $options);
    }

    public function test_parses_compact_year_month_keys(): void
    {
        $client = app(BetaApiClient::class);

        $options = $client->normalizeStartMonthOptions([
            'status' => 200,
            'data' => [
                '140409' => 'آذر',
            ],
        ]);

        $this->assertArrayHasKey('1404/09', $options);
        $this->assertSame('آذر', $options['1404/09']);
    }

    public function test_fallback_returns_four_jalali_months(): void
    {
        $client = app(BetaApiClient::class);
        $options = $client->fallbackStartMonthOptions();

        $this->assertCount(4, $options);
        foreach (array_keys($options) as $key) {
            $this->assertMatchesRegularExpression('/^\d{4}\/\d{2}$/', $key);
        }
    }
}
