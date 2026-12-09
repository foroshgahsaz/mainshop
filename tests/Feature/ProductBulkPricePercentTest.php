<?php

namespace Tests\Feature;

use App\Filament\Pages\ProductPriceStockUpdate;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductBulkPricePercentTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_price_decrease_minus_nine_percent_updates_products(): void
    {
        $admin = User::factory()->create([
            'is_admin' => true,
            'status' => true,
        ]);
        AdminAccess::flushMemo();

        $category = Category::factory()->create();

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'price' => 1_000_000,
            'sale_price' => 900_000,
            'stock' => 5,
        ]);

        $this->actingAs($admin);

        Livewire::test(ProductPriceStockUpdate::class)
            ->set('bulkPricePercent', '-9')
            ->call('applyBulkPricePercent')
            ->assertNotified();

        $product->refresh();

        $this->assertSame(910_000, $product->price);
        $this->assertSame(819_000, $product->sale_price);
    }
}