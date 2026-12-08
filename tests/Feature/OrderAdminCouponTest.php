<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\FreightCarrier;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Order\OrderAdminCouponService;
use App\Services\Representative\RepresentativeDraftCouponService;
use App\Services\Representative\RepresentativeDraftOrderService;
use App\Services\Settings\SettingsService;
use Database\Seeders\IranLocationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderAdminCouponTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(IranLocationsSeeder::class);
        app(SettingsService::class)->set('zarinpal', 'enabled', true);
    }

    public function test_admin_can_replace_representative_coupon_before_payment(): void
    {
        [$rep, $order] = $this->draftOrderWithProduct(2_000_000);

        Coupon::query()->create([
            'code' => 'REP10',
            'type' => Coupon::TYPE_PERCENT,
            'value' => 10,
            'is_active' => true,
        ]);

        Coupon::query()->create([
            'code' => 'ADMIN20',
            'type' => Coupon::TYPE_PERCENT,
            'value' => 20,
            'is_active' => true,
        ]);

        $carrier = FreightCarrier::query()->create([
            'name' => 'Test Carrier',
            'is_active' => true,
        ]);

        app(RepresentativeDraftOrderService::class)->syncFulfillment(
            $order,
            $carrier->id,
            'zarinpal',
        );

        $this->actingAs($rep);
        app(RepresentativeDraftCouponService::class)->apply($order->fresh(), 'rep10', 'zarinpal');

        $admin = User::factory()->create(['is_admin' => true, 'status' => true]);
        $this->actingAs($admin);

        $updated = app(OrderAdminCouponService::class)->apply($order->fresh(['items', 'user', 'invoiceLines']), 'admin20', $admin);

        $this->assertSame('ADMIN20', strtoupper($updated->coupon?->code ?? ''));
        $this->assertSame(400_000, (int) $updated->discount_amount);
        $this->assertSame(1_600_000, (int) $updated->final_amount);
    }

    public function test_admin_cannot_change_coupon_after_successful_payment(): void
    {
        [$rep, $order] = $this->draftOrderWithProduct(1_000_000);

        Coupon::query()->create([
            'code' => 'REP5',
            'type' => Coupon::TYPE_PERCENT,
            'value' => 5,
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['is_admin' => true, 'status' => true]);
        $this->actingAs($admin);

        $order->payments()->create([
            'user_id' => $order->user_id,
            'amount' => 500_000,
            'status' => \App\Models\Payment::STATUS_SUCCESS,
            'gateway' => 'zarinpal',
        ]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        app(OrderAdminCouponService::class)->apply($order->fresh(['items', 'user']), 'rep5', $admin);
    }

    /**
     * @return array{0: User, 1: Order}
     */
    private function draftOrderWithProduct(int $price): array
    {
        $rep = User::factory()->create([
            'is_representative' => true,
            'status' => true,
        ]);

        $customer = User::factory()->create([
            'created_by_representative_id' => $rep->id,
        ]);

        $province = \App\Models\Province::query()->firstOrFail();
        $city = $province->cities()->firstOrFail();

        $customer->addresses()->create([
            'province_id' => $province->id,
            'city_id' => $city->id,
            'address' => 'Test address',
            'is_default' => true,
        ]);

        $order = app(RepresentativeDraftOrderService::class)->createDraft($rep, $customer);

        $category = Category::query()->create([
            'name' => 'Cat',
            'slug' => 'cat-'.uniqid(),
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Item',
            'slug' => 'item-'.uniqid(),
            'price' => $price,
            'stock' => 10,
            'is_active' => true,
        ]);

        app(RepresentativeDraftOrderService::class)->addProduct($order, $product, 1);

        return [$rep, $order->fresh()];
    }
}