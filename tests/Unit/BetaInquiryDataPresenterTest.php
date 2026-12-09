<?php

namespace Tests\Unit;

use App\Services\Payment\BetaInquiryDataPresenter;
use PHPUnit\Framework\TestCase;

class BetaInquiryDataPresenterTest extends TestCase
{
    public function test_present_extracts_available_rial_and_rows(): void
    {
        $presenter = new BetaInquiryDataPresenter;

        $result = $presenter->present([
            'status' => 200,
            'data' => [
                'data' => [
                    'availableAmount' => 50_000_000,
                    'fullName' => 'Test User',
                    'numberOfInstallments' => 12,
                ],
            ],
        ]);

        $this->assertSame(50_000_000, $result['available_rial']);
        $this->assertNotEmpty($result['rows']);
        $this->assertSame('50,000,000', $result['rows'][0]['value']);
        $this->assertSame('credit', $result['rows'][0]['kind']);
    }

    public function test_present_official_inquiry_shows_phone_instead_of_credit_label(): void
    {
        $presenter = new BetaInquiryDataPresenter;

        $result = $presenter->present([
            'status' => 200,
            'data' => [
                'nationalCode' => 491523939,
                'credit' => 250_000_000,
                'cellphone' => '09121234567',
            ],
        ]);

        $this->assertSame(250_000_000, $result['available_rial']);
        $this->assertSame('0491523939', $result['national_code']);
        $this->assertSame('09121234567', $result['cellphone']);

        $labels = array_column($result['rows'], 'label');
        $this->assertSame(['سقف اعتبار قابل استفاده (ریال)', 'کد ملی', 'شماره موبایل'], $labels);
        $this->assertNotContains('credit', $labels);

        $valuesByLabel = array_column($result['rows'], 'value', 'label');
        $this->assertSame('250,000,000', $valuesByLabel['سقف اعتبار قابل استفاده (ریال)']);
        $this->assertSame('0491523939', $valuesByLabel['کد ملی']);
        $this->assertSame('09121234567', $valuesByLabel['شماره موبایل']);
    }

    public function test_present_uses_fallback_phone_when_bank_omits_cellphone(): void
    {
        $presenter = new BetaInquiryDataPresenter;

        $result = $presenter->present([
            'status' => 200,
            'data' => [
                'nationalCode' => '0491523939',
                'credit' => 250_000_000,
            ],
        ], '9120001111');

        $phoneRow = collect($result['rows'])->first(fn (array $row) => $row['kind'] === 'phone');
        $this->assertNotNull($phoneRow);
        $this->assertSame('09120001111', $phoneRow['value']);
    }
}
