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
    }

    public function test_present_pads_national_code_without_commas(): void
    {
        $presenter = new BetaInquiryDataPresenter;

        $result = $presenter->present([
            'status' => 200,
            'data' => [
                'data' => [
                    'nationalCode' => 491523939,
                    'availableAmount' => 250_000_000,
                ],
            ],
        ]);

        $nationalRow = collect($result['rows'])->first(fn (array $row) => $row['label'] === 'کد ملی');
        $this->assertNotNull($nationalRow);
        $this->assertSame('0491523939', $nationalRow['value']);
    }
}