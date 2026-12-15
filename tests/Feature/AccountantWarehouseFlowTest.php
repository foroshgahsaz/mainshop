<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderNote;
use App\Models\Payment;
use App\Models\User;
use App\Services\Order\OrderActivityLogger;
use App\Services\Order\OrderService;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountantWarehouseFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_accountant_can_open_warehouse_and_outputs_lists(): void
    {
        $accountant = User::factory()->create([
            'is_accountant' => true,
            'status' => true,
        ]);

        $this->actingAs($accountant);

        $this->get(OrderResource::getUrl('warehouse'))->assertOk();
        $this->get(OrderResource::getUrl('outputs'))->assertOk();
        $this->get(OrderResource::getUrl('voided'))->assertOk();
    }

    public function test_exit_warehouse_sets_shipped_and_logs_notes(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'status' => true]);
        $customer = User::factory()->create();

        $order = Order::query()->create([
            'user_id' => $customer->id,
            'total_amount' => 500_000,
            'final_amount' => 500_000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'payment_method' => 'digipay',
            'status' => Order::STATUS_WAREHOUSE_PROCESSING,
            'tracking_code' => 'WHTEST001',
        ]);

        app(OrderService::class)->exitWarehouseToShipped($order, $admin, 'POST-999');

        $order->refresh();
        $this->assertSame(Order::STATUS_SHIPPED, $order->status);
        $this->assertSame('POST-999', $order->shipping_tracking_code);
        $this->assertNotNull($order->shipped_at);

        $this->assertTrue(
            $order->notes()->where('event', 'status_changed')->exists()
        );
        $this->assertTrue(
            $order->notes()->where('event', 'warehouse_exit')->exists()
        );
    }

    public function test_void_for_accounting_cancels_paid_processing_without_customer_sms_path(): void
    {
        $accountant = User::factory()->create([
            'is_accountant' => true,
            'status' => true,
        ]);
        $customer = User::factory()->create();

        $order = Order::query()->create([
            'user_id' => $customer->id,
            'total_amount' => 200_000,
            'final_amount' => 200_000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'payment_method' => 'zarinpal',
            'status' => Order::STATUS_PROCESSING,
            'tracking_code' => 'VOIDTEST1',
        ]);

        Payment::query()->create([
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'amount' => 200_000,
            'gateway' => 'zarinpal',
            'status' => Payment::STATUS_SUCCESS,
            'tracking_code' => 'PAY-VOID-1',
            'paid_at' => now(),
        ]);

        $this->assertTrue($order->fresh()->canVoidForAccounting());

        app(OrderService::class)->voidForAccounting($order, $accountant, 'تست درگاه');

        $order->refresh();
        $this->assertSame(Order::STATUS_CANCELED, $order->status);
        $this->assertTrue(
            $order->notes()->where('event', 'financial_void')->exists()
        );
        $this->assertTrue(
            $order->notes()->where('event', 'manual_refund_required')->exists()
        );
    }

    public function test_accountant_can_add_private_note_on_order(): void
    {
        $customer = User::factory()->create();
        $order = Order::query()->create([
            'user_id' => $customer->id,
            'total_amount' => 100_000,
            'final_amount' => 100_000,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'payment_method' => 'zarinpal',
            'status' => Order::STATUS_WAREHOUSE_PROCESSING,
        ]);

        $accountant = User::factory()->create([
            'is_accountant' => true,
            'status' => true,
        ]);

        $this->actingAs($accountant);
        $this->assertTrue(AdminAccess::canAddOrderNotesInAdmin());

        app(OrderActivityLogger::class)->byUser(
            $order,
            $accountant,
            'یادداشت حسابداری',
            OrderNote::TYPE_PRIVATE,
        );

        $this->assertDatabaseHas('order_notes', [
            'order_id' => $order->id,
            'user_id' => $accountant->id,
            'type' => OrderNote::TYPE_PRIVATE,
            'message' => 'یادداشت حسابداری',
        ]);
    }
}