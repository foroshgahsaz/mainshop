<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\BetaGateway;
use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BetaSaleTitleTest extends TestCase
{
    use RefreshDatabase;

    public function test_sale_title_uses_site_placeholder(): void
    {
        app(SettingsService::class)->setMany('site', ['name' => 'چینی بازار']);
        app(SettingsService::class)->setMany('beta', [
            'enabled' => true,
            'api_key' => 'key',
            'client_id' => 'terminal',
            'client_secret' => 'secret',
            'sale_title_template' => 'خرید از {site}',
            'installment_options' => json_encode([
                ['installments' => 6, 'label' => '۶ قسط', 'enabled' => true],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        Http::fake([
            'api.rb24.ir/connect/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600], 200),
            'api.rb24.ir/beta/1.0/credit/*/request' => Http::response(['status' => 200, 'data' => true], 200),
        ]);

        $user = User::factory()->create(['national_code' => '0491523939']);
        $order = Order::query()->create([
            'user_id' => $user->id,
            'tracking_code' => 'ORD-ABC',
            'status' => 'pending',
            'payment_method' => 'beta',
            'total_amount' => 461_228,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'final_amount' => 461_228,
        ]);

        $payment = Payment::query()->create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'gateway' => 'beta',
            'amount' => 461_228,
            'status' => Payment::STATUS_PENDING,
            'tracking_code' => 'Q6QBENQ1LLW6',
            'raw_response' => [
                'beta' => [
                    'national_code' => '0491523939',
                    'gateway_amount' => 4_612_280,
                    'otp_sent' => false,
                ],
            ],
        ]);

        app(BetaGateway::class)->sendSaleOtp($payment, [
            'number_of_installments' => 6,
            'start_date_year_month' => '1405/10',
        ]);

        $payment->refresh();
        $wire = data_get($payment->raw_response, 'beta.request_body');

        $this->assertIsArray($wire);
        $this->assertSame('خرید از چینی بازار', $wire['Title'] ?? null);
    }
}