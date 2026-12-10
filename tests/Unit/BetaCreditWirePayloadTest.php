<?php

namespace Tests\Unit;

use App\Services\Payment\BetaCreditWirePayload;
use Tests\TestCase;

class BetaCreditWirePayloadTest extends TestCase
{
    public function test_request_matches_bank_support_sample_shape(): void
    {
        $wire = app(BetaCreditWirePayload::class)->buildRequest(
            'فروش 502',
            2_217_045_120,
            36,
            '1405/07',
        );

        $this->assertSame([
            'Title' => 'فروش 502',
            'StartDate' => null,
            'Amount' => 2_217_045_120,
            'StartDateYearMonth' => '140507',
            'NumberOfInstallments' => 36,
            'CashAmount' => null,
        ], $wire);
    }

    public function test_consume_matches_bank_support_sample_shape(): void
    {
        $request = app(BetaCreditWirePayload::class)->buildRequest('فروش 502', 2_217_045_120, 36, '140507');

        $consume = app(BetaCreditWirePayload::class)->buildConsume($request, '50844', null);

        $this->assertNull($consume['RequestId']);
        $this->assertSame('50844', $consume['Otp']);
        $this->assertSame('140507', $consume['StartDateYearMonth']);
        $this->assertNull($consume['StartDate']);
        $this->assertNull($consume['CashAmount']);
        $this->assertSame(2_217_045_120, $consume['Amount']);
    }
}