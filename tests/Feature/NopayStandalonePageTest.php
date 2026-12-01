<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class NopayStandalonePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payment.nopay_standalone.enabled' => true]);
    }

    public function test_disabled_returns_404(): void
    {
        config(['payment.nopay_standalone.enabled' => false]);

        $this->get(route('nopay.standalone'))->assertNotFound();
    }

    public function test_page_renders_when_enabled_for_authenticated_user(): void
    {
        Setting::query()->updateOrCreate(['group' => 'nopay', 'key' => 'enabled'], ['value' => '1']);

        $user = User::factory()->create(['phone' => '09121234567']);

        $this->actingAs($user)
            ->get(route('nopay.standalone'))
            ->assertOk()
            ->assertSee('پرداخت مستقیم نوپی');
    }

    public function test_pay_creates_order_and_redirects_to_gateway(): void
    {
        Setting::query()->updateOrCreate(['group' => 'nopay', 'key' => 'enabled'], ['value' => '1']);
        Setting::query()->updateOrCreate(['group' => 'nopay', 'key' => 'api_base_url'], ['value' => 'https://nopay.test']);
        Setting::query()->updateOrCreate(['group' => 'nopay', 'key' => 'service_username'], ['value' => 'cbazar']);
        Setting::query()->updateOrCreate(['group' => 'nopay', 'key' => 'service_password_encrypted'], ['value' => 'enc-from-support']);
        Setting::query()->updateOrCreate(['group' => 'nopay', 'key' => 'merchant_number'], ['value' => '233333020']);
        Setting::query()->updateOrCreate(['group' => 'nopay', 'key' => 'amount_unit'], ['value' => 'toman']);

        Http::fake([
            'https://nopay.test/*' => Http::response([
                'result' => [
                    'entity' => [
                        'redirectURL' => 'https://pay.nopay.test/start?tv=abc',
                        'token' => 'abc',
                    ],
                ],
                'notification' => ['hasErrors' => false, 'errors' => []],
            ]),
        ]);

        $user = User::factory()->create(['phone' => '09121234567']);
        UserAddress::query()->create([
            'user_id' => $user->id,
            'receiver_name' => 'Test',
            'receiver_phone' => '09121234567',
            'province' => 'تهران',
            'city' => 'تهران',
            'address' => 'Test addr',
        ]);

        Livewire::actingAs($user)
            ->test(\App\Livewire\Payment\NopayStandalonePage::class)
            ->set('amount', '50000')
            ->call('pay')
            ->assertSet('flowComplete', true)
            ->assertSet('redirectUrl', 'https://pay.nopay.test/start?tv=abc')
            ->tap(function ($component) {
                $keys = collect($component->get('flowSteps'))->pluck('key');
                $this->assertTrue($keys->contains('nopay_request_sent'));
                $this->assertTrue($keys->contains('nopay_response_received'));
                $this->assertTrue($keys->contains('ready_redirect'));
            })
            ->call('goToGateway')
            ->assertRedirect('https://pay.nopay.test/start?tv=abc');

        $order = Order::query()->where('user_id', $user->id)->where('note', 'nopay_standalone')->first();
        $this->assertNotNull($order);
        $this->assertSame(50_000, (int) $order->final_amount);
        $this->assertTrue($order->stock_reserved);

        $this->assertSame(1, Payment::query()->where('order_id', $order->id)->where('gateway', 'nopay')->count());
    }
}