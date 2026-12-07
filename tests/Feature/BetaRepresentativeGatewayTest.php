<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Payment\PaymentGatewayCatalog;
use App\Services\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BetaRepresentativeGatewayTest extends TestCase
{
    use RefreshDatabase;

    public function test_beta_is_excluded_from_shop_checkout_names_when_enabled(): void
    {
        app(SettingsService::class)->setMany('beta', [
            'enabled' => true,
            'api_key' => 'test-key',
            'client_id' => 'terminal',
            'client_secret' => 'secret',
        ]);

        $catalog = app(PaymentGatewayCatalog::class);

        $this->assertTrue($catalog->isEnabled('beta'));
        $this->assertContains('beta', $catalog->enabledNames());
        $this->assertNotContains('beta', $catalog->enabledNamesForShop());
        $this->assertSame([], $catalog->creditForShop());
        $creditNames = array_column($catalog->creditForShop(), 'name');
        $this->assertNotContains('beta', $creditNames);
    }

    public function test_beta_otp_page_renders_installment_form(): void
    {
        Http::fake([
            'api.rb24.ir/connect/token' => Http::response([
                'access_token' => 'tok',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            'api.rb24.ir/beta/1.0/date/validate' => Http::response([
                'status' => 200,
                'message' => '',
                'data' => [
                    'data' => [
                        '1404/01' => '1404 - فروردین',
                    ],
                ],
            ], 200),
        ]);

        app(SettingsService::class)->setMany('beta', [
            'enabled' => true,
            'installment_options' => json_encode([
                ['installments' => 6, 'label' => '۶ قسط', 'enabled' => true],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        [$rep, $payment] = $this->makePendingBetaPayment();

        $this->actingAs($rep)
            ->get(route('payment.beta.otp', $payment->tracking_code))
            ->assertOk()
            ->assertSee('پرداخت اقساطی بتا', false)
            ->assertSee('۶ قسط', false)
            ->assertSee('1404 - فروردین', false);
    }

    public function test_beta_otp_page_parses_date_validate_without_status_wrapper(): void
    {
        Http::fake([
            'api.rb24.ir/connect/token' => Http::response([
                'access_token' => 'tok',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ], 200),
            'api.rb24.ir/beta/1.0/date/validate' => Http::response([
                'data' => [
                    'data' => [
                        '1404/09' => '1404 - آذر',
                    ],
                ],
            ], 200),
        ]);

        app(SettingsService::class)->setMany('beta', [
            'enabled' => true,
            'installment_options' => json_encode([
                ['installments' => 6, 'label' => '۶ قسط', 'enabled' => true],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        [$rep, $payment] = $this->makePendingBetaPayment();

        $this->actingAs($rep)
            ->get(route('payment.beta.otp', $payment->tracking_code))
            ->assertOk()
            ->assertSee('1404 - آذر', false);
    }

    /**
     * @return array{0: User, 1: Payment}
     */
    protected function makePendingBetaPayment(): array
    {
        $customer = User::factory()->create([
            'national_code' => '0012345678',
        ]);
        $rep = User::factory()->create();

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
            'representative_id' => $rep->id,
            'address_id' => $address->id,
            'tracking_code' => 'ORD'.uniqid(),
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'beta',
            'total_amount' => 1_000_000,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'final_amount' => 1_000_000,
        ]);

        $payment = Payment::query()->create([
            'user_id' => $customer->id,
            'order_id' => $order->id,
            'paid_by_representative_id' => $rep->id,
            'gateway' => 'beta',
            'amount' => 1_000_000,
            'status' => Payment::STATUS_PENDING,
            'tracking_code' => 'PAY'.uniqid(),
            'raw_response' => [
                'beta' => [
                    'national_code' => '0012345678',
                    'gateway_amount' => 10_000_000,
                    'otp_sent' => false,
                ],
            ],
        ]);

        return [$rep, $payment];
    }
}