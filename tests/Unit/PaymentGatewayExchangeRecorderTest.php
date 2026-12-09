<?php

namespace Tests\Unit;

use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\PaymentGatewayExchangeRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentGatewayExchangeRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_consume_request_masks_otp_and_records_digit_count(): void
    {
        $payment = Payment::query()->create([
            'user_id' => User::factory()->create()->id,
            'gateway' => 'beta',
            'amount' => 100_000,
            'status' => Payment::STATUS_PENDING,
            'tracking_code' => 'PAY'.uniqid(),
            'raw_response' => [],
        ]);

        app(PaymentGatewayExchangeRecorder::class)->recordHttp(
            $payment,
            'beta_credit_consume',
            'POST',
            'https://api.rb24.ir/beta/1.0/credit/0491523939/consume',
            [
                'title' => 'فروش TEST',
                'amount' => 1_000_000,
                'otp' => '69983',
            ],
            ['status' => 4440, 'message' => 'wrong'],
            200,
            '{"status":4440,"message":"wrong"}',
        );

        $payment->refresh();
        $exchange = $payment->raw_response['gateway_exchanges'][0];

        $this->assertSame('POST', $exchange['site_request']['method']);
        $this->assertStringContainsString('/consume', $exchange['site_request']['url']);
        $this->assertSame('***', $exchange['site_request']['body']['otp']);
        $this->assertSame(5, $exchange['site_request']['body']['otp_digit_count']);
        $this->assertStringContainsString('"amount":1000000', $exchange['site_request']['json']);
        $this->assertSame(4440, $exchange['bank_response']['body']['status']);
        $this->assertSame('{"status":4440,"message":"wrong"}', $exchange['bank_response']['json']);

        $note = $payment->notes()->latest('id')->first();
        $this->assertSame('beta_credit_consume', $note?->metadata['code']);
        $this->assertArrayHasKey('site_request', $note?->metadata['context']);
        $this->assertArrayHasKey('bank_response', $note?->metadata['context']);
    }
}