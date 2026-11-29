<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderInvoiceLine;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Order\ShopOrderAdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopOrderAdminAdjustmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_add_fee_line_after_payment_and_increase_final_amount(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'status' => true]);
        $customer = User::factory()->create();

        $address = UserAddress::query()->create([
            'user_id' => $customer->id,
            'receiver_name' => 'مشتری',
            'receiver_phone' => '09120001122',
            'province' => 'تهران',
            'city' => 'تهران',
            'address' => 'خیابان تست',
            'postal_code' => '1234567890',
        ]);

        $order = Order::query()->create([
            'user_id' => $customer->id,
            'representative_id' => Order::directShopRepresentativeId(),
            'address_id' => $address->id,
            'total_amount' => 1_000_000,
            'final_amount' => 1_100_000,
            'shipping_amount' => 100_000,
            'discount_amount' => 0,
            'payment_method' => 'digipay',
            'status' => Order::STATUS_PROCESSING,
            'stock_reserved' => true,
            'tracking_code' => 'TESTSHOP01',
        ]);

        $before = (int) $order->final_amount;

        app(ShopOrderAdminService::class)->syncInvoiceLines($order, [
            [
                'kind' => OrderInvoiceLine::KIND_FEE,
                'title' => 'هزینه بسته‌بندی',
                'amount' => 50_000,
            ],
        ], $admin);

        $order->refresh();
        $this->assertSame($before + 50_000, (int) $order->final_amount);
        $this->assertCount(1, $order->invoiceLines);
    }

    public function test_admin_can_update_delivery_address_after_payment(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'status' => true]);
        $customer = User::factory()->create();

        $address = UserAddress::query()->create([
            'user_id' => $customer->id,
            'receiver_name' => 'قدیم',
            'receiver_phone' => '09121112233',
            'province' => 'تهران',
            'city' => 'تهران',
            'address' => 'آدرس قدیم',
            'postal_code' => '1111111111',
        ]);

        $order = Order::query()->create([
            'user_id' => $customer->id,
            'representative_id' => Order::directShopRepresentativeId(),
            'address_id' => $address->id,
            'total_amount' => 1000,
            'final_amount' => 1000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'payment_method' => 'digipay',
            'status' => Order::STATUS_PROCESSING,
            'stock_reserved' => true,
            'tracking_code' => 'TESTSHOP02',
        ]);

        app(ShopOrderAdminService::class)->updateDeliveryAddress($order, [
            'receiver_name' => 'جدید',
            'receiver_phone' => '09129998877',
            'province' => 'البرز',
            'city' => 'کرج',
            'address' => 'آدرس جدید',
            'postal_code' => '2222222222',
        ], $admin);

        $address->refresh();
        $this->assertSame('جدید', $address->receiver_name);
        $this->assertSame('09129998877', $address->receiver_phone);
    }
}