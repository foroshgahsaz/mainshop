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
}