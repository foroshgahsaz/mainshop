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

        app(PaymentGatewayExchangeRecorder::class)->record(
            $payment,
            'beta_credit_consume',
            [
                'title' => 'فروش TEST',
                'amount' => 1_000_000,
                'otp' => '69983',
            ],
            ['status' => 4440, 'message' => 'wrong'],
            200,
        );

        $payment->refresh();
        $exchange = $payment->raw_response['gateway_exchanges'][0];

        $this->assertSame('***', $exchange['request']['otp']);
        $this->assertSame(5, $exchange['request']['otp_digit_count']);
        $this->assertSame(4440, $exchange['response']['status']);
        $this->assertSame('beta_credit_consume', $payment->notes()->latest('id')->first()?->metadata['code']);
        $this->assertArrayHasKey('request', $payment->notes()->latest('id')->first()?->metadata['context']);
        $this->assertArrayHasKey('response', $payment->notes()->latest('id')->first()?->metadata['context']);
    }
}