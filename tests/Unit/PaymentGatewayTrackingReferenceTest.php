<?php

namespace Tests\Unit;

use App\Models\Payment;
use Tests\TestCase;

class PaymentGatewayTrackingReferenceTest extends TestCase
{
    public function test_digipay_reads_tracking_code_from_callback_payload(): void
    {
        $payment = new Payment([
            'gateway' => 'digipay',
            'tracking_code' => 'IXQEUHFDZPKG',
            'transaction_id' => null,
            'card_number' => null,
            'raw_response' => [
                'trackingCode' => '3982616221795521667250',
                'digipay_callback' => [
                    'trackingCode' => '3982616221795521667250',
                ],
            ],
        ]);

        $this->assertSame('3982616221795521667250', $payment->gatewayTrackingReference());
    }

    public function test_digipay_falls_back_to_card_number_after_success_verify(): void
    {
        $payment = new Payment([
            'gateway' => 'digipay',
            'tracking_code' => 'SHOPCODE',
            'card_number' => '3982616221795521667250',
            'raw_response' => [],
        ]);

        $this->assertSame('3982616221795521667250', $payment->gatewayTrackingReference());
    }

    public function test_nopay_prefers_ref_number_over_transaction_token(): void
    {
        $payment = new Payment([
            'gateway' => 'nopay',
            'tracking_code' => 'SGHTBP8IQV',
            'transaction_id' => '9228bfe3-2d0f-4f26-a5de-cf56f678494c',
            'card_number' => '10000000000000778383',
            'raw_response' => [
                'verify' => [
                    'response' => [
                        'result' => [
                            'entity' => [
                                'refNumber' => '10000000000000778383',
                                'orderID' => 778383,
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame('10000000000000778383', $payment->gatewayTrackingReference());
    }

    public function test_nopay_reads_ref_number_from_verify_payload_when_card_empty(): void
    {
        $payment = new Payment([
            'gateway' => 'nopay',
            'transaction_id' => '9228bfe3-2d0f-4f26-a5de-cf56f678494c',
            'card_number' => null,
            'raw_response' => [
                'verify' => [
                    'response' => [
                        'result' => [
                            'entity' => [
                                'refNumber' => '10000000000000778383',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $this->assertSame('10000000000000778383', $payment->gatewayTrackingReference());
    }
}