<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Payment\BetaCreditWirePayload;
use App\Services\Payment\BetaGateway;
use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BetaGatewayCreditBodyTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_sale_otp_sends_pascal_case_wire_body_without_start_date(): void
    {
        app(SettingsService::class)->setMany('beta', [
            'enabled' => true,
            'api_key' => 'key',
            'client_id' => 'terminal',
            'client_secret' => 'secret',
            'installment_options' => json_encode([
                ['installments' => 6, 'label' => '۶ قسط', 'enabled' => true],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        Http::fake([
            'api.rb24.ir/connect/token' => Http::response([
                'access_token' => 'tok',
                'expires_in' => 3600,
            ], 200),
            'api.rb24.ir/beta/1.0/credit/*/request' => Http::response([
                'status' => 200,
                'message' => '',
                'data' => true,
            ], 200),
        ]);

        $customer = User::factory()->create(['national_code' => '0491523939']);
        $order = Order::query()->create([
            'user_id' => $customer->id,
            'tracking_code' => 'ORD'.uniqid(),
            'status' => 'pending',
            'payment_method' => 'beta',
            'total_amount' => 461_228,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'final_amount' => 461_228,
        ]);

        $payment = Payment::query()->create([
            'user_id' => $customer->id,
            'order_id' => $order->id,
            'gateway' => 'beta',
            'amount' => 461_228,
            'status' => Payment::STATUS_PENDING,
            'tracking_code' => 'PAY'.uniqid(),
            'raw_response' => [
                'beta' => [
                    'national_code' => '0491523939',
                    'gateway_amount' => 4_612_280,
                    'number_of_installments' => 6,
                    'start_date_year_month' => '1405/09',
                    'otp_sent' => false,
                    'checkout_confirmed' => true,
                ],
            ],
        ]);

        app(BetaGateway::class)->sendSaleOtp($payment, [
            'number_of_installments' => 6,
            'start_date_year_month' => '1405/09',
        ]);

        $payment->refresh();
        $this->assertTrue((bool) data_get($payment->raw_response, 'beta.otp_sent'));
        $this->assertNotEmpty(data_get($payment->raw_response, 'gateway_exchanges'));
        Http::assertSent(function ($request) {
            $data = $request->data();

            return isset($data['Amount']) && (int) $data['Amount'] === 4_612_280
                && $data['StartDateYearMonth'] === '140509'
                && array_key_exists('StartDate', $data) && $data['StartDate'] === null
                && array_key_exists('CashAmount', $data) && $data['CashAmount'] === null
                && ! array_key_exists('requestId', $data)
                && ! array_key_exists('RequestId', $data);
        });

        $this->assertNotEmpty(data_get($payment->raw_response, 'beta.request_id'));
    }

    public function test_consume_sends_request_id_null_and_otp_pascal_case(): void
    {
        app(SettingsService::class)->setMany('beta', [
            'enabled' => true,
            'api_key' => 'key',
            'client_id' => 'terminal',
            'client_secret' => 'secret',
        ]);

        $consumePayload = null;

        Http::fake([
            'api.rb24.ir/connect/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
            'api.rb24.ir/beta/1.0/credit/*/consume' => function ($request) use (&$consumePayload) {
                $consumePayload = $request->data();

                return Http::response(['status' => 200, 'data' => 1], 200);
            },
        ]);

        $payment = $this->makePaymentWithBetaState();
        app(BetaGateway::class)->verify($payment, '123456', 'confirm');

        $this->assertIsArray($consumePayload);
        $this->assertArrayHasKey('RequestId', $consumePayload);
        $this->assertNull($consumePayload['RequestId']);
        $this->assertSame('123456', $consumePayload['Otp']);
    }

    public function test_consume_failure_preserves_beta_state_in_verification_raw(): void
    {
        app(SettingsService::class)->setMany('beta', [
            'enabled' => true,
            'api_key' => 'key',
            'client_id' => 'terminal',
            'client_secret' => 'secret',
        ]);

        Http::fake([
            'api.rb24.ir/connect/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
            'api.rb24.ir/beta/1.0/credit/*/consume' => Http::response([
                'status' => 4440,
                'message' => 'رمز یکبارمصرف اشتباه است',
            ], 200),
        ]);

        $payment = $this->makePaymentWithBetaState();
        $result = app(BetaGateway::class)->verify($payment, '123456', 'confirm');

        $this->assertFalse($result->successful);
        $this->assertIsArray($result->raw);
        $this->assertArrayHasKey('beta', $result->raw);
        $this->assertArrayHasKey('beta_consume_last', $result->raw);
        $this->assertNotEmpty(data_get($payment->fresh()->raw_response, 'gateway_exchanges'));
    }

    public function test_consume_sends_same_body_fields_as_request(): void
    {
        app(SettingsService::class)->setMany('beta', [
            'enabled' => true,
            'api_key' => 'key',
            'client_id' => 'terminal',
            'client_secret' => 'secret',
        ]);

        $consumePayload = null;

        Http::fake([
            'api.rb24.ir/connect/token' => Http::response([
                'access_token' => 'tok',
                'expires_in' => 3600,
            ], 200),
            'api.rb24.ir/beta/1.0/credit/*/consume' => function ($request) use (&$consumePayload) {
                $consumePayload = $request->data();

                return Http::response([
                    'status' => 200,
                    'message' => '',
                    'data' => 999,
                ], 200);
            },
        ]);

        $payment = $this->makePaymentWithBetaState();

        $gateway = app(BetaGateway::class);
        $result = $gateway->verify($payment, '۱۲۳۴۵۶', 'confirm');

        $this->assertTrue($result->successful);
        $this->assertIsArray($consumePayload);
        $this->assertSame(1_000_000, $consumePayload['Amount'] ?? null);
        $this->assertSame(6, $consumePayload['NumberOfInstallments'] ?? null);
        $this->assertSame('140510', $consumePayload['StartDateYearMonth'] ?? null);
        $this->assertNull($consumePayload['StartDate'] ?? 'missing');
        $this->assertSame('123456', $consumePayload['Otp'] ?? null);
    }

    protected function makePaymentWithBetaState(): Payment
    {
        $customer = User::factory()->create(['national_code' => '0012345678']);
        $address = UserAddress::query()->create([
            'user_id' => $customer->id,
            'receiver_name' => 'Test',
            'receiver_phone' => '09120000000',
            'province' => 'تهران',
            'city' => 'تهران',
            'address' => 'تست',
        ]);

        $order = Order::query()->create([
            'user_id' => $customer->id,
            'address_id' => $address->id,
            'tracking_code' => 'ORD'.uniqid(),
            'status' => 'pending',
            'payment_method' => 'beta',
            'total_amount' => 100_000,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'final_amount' => 100_000,
        ]);

        $wire = app(BetaCreditWirePayload::class);
        $requestBody = $wire->buildRequest('فروش TEST', 1_000_000, 6, '1405/10');
        $fingerprint = $wire->fingerprint($requestBody);

        return Payment::query()->create([
            'user_id' => $customer->id,
            'order_id' => $order->id,
            'gateway' => 'beta',
            'amount' => 100_000,
            'status' => Payment::STATUS_PENDING,
            'tracking_code' => 'PAY'.uniqid(),
            'raw_response' => [
                'beta' => [
                    'national_code' => '0012345678',
                    'gateway_amount' => 1_000_000,
                    'otp_sent' => true,
                    'otp_sent_at' => now()->subSeconds(30)->toIso8601String(),
                    'request_id' => '664d3ffc-1bf4-4d3d-881f-c09f3eb48ee2',
                    'request_body' => $requestBody,
                    'request_body_fingerprint' => $fingerprint,
                ],
            ],
        ]);
    }
}