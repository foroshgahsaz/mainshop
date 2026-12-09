<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ProductCartMinPriceTest extends TestCase
{
    use RefreshDatabase;

    protected function cheapProduct(): Product
    {
        $category = Category::create([
            'name' => 'Cat',
            'slug' => 'cat',
            'is_active' => true,
        ]);

        return Product::create([
            'category_id' => $category->id,
            'name' => 'Cheap',
            'slug' => 'cheap',
            'price' => 1_500_000,
            'stock' => 5,
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_add_product_below_two_million_toman(): void
    {
        $product = $this->cheapProduct();

        $response = $this->post(route('cart.add'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(0, app(CartService::class)->count());
    }

    public function test_guest_can_add_product_at_two_million_toman(): void
    {
        $product = $this->cheapProduct();
        $product->update(['price' => 2_000_000]);

        $response = $this->post(route('cart.add'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $response->assertSessionHas('success');
        $this->assertSame(1, app(CartService::class)->count());
    }

    public function test_admin_is_exempt_from_minimum_cart_price(): void
    {
        $product = $this->cheapProduct();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('cart.add'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertSessionHas('success');

        $this->assertSame(1, app(CartService::class)->count());
    }

    public function test_cart_service_throws_for_cheap_product(): void
    {
        $product = $this->cheapProduct();

        $this->expectException(RuntimeException::class);

        app(CartService::class)->add($product->id, 1);
    }
}