<?php

namespace Tests\Feature;

use App\Filament\Pages\ProductPriceStockUpdate;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Product\ProductPriceStockUpdateService;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductReferencePriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_sale_price_from_reference_adds_ten_percent(): void
    {
        $admin = User::factory()->create([
            'is_admin' => true,
            'status' => true,
        ]);
        AdminAccess::flushMemo();

        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'reference_price' => 1_000_000,
            'price' => 1_000_000,
        ]);

        $service = app(ProductPriceStockUpdateService::class);
        $result = $service->bulkApplySalePriceFromReferenceOnQuery(
            Product::query()->whereKey($product->id),
            10.0,
            $admin->id,
        );

        $this->assertSame(1, $result['updated']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(1_100_000, $product->fresh()->price);
        $this->assertSame(1_000_000, $product->fresh()->reference_price);
    }

    public function test_livewire_apply_bulk_sale_from_reference(): void
    {
        $admin = User::factory()->create([
            'is_admin' => true,
            'status' => true,
        ]);
        AdminAccess::flushMemo();

        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'reference_price' => 2_000_000,
            'price' => 2_000_000,
        ]);

        $this->actingAs($admin);

        Livewire::test(ProductPriceStockUpdate::class)
            ->set('bulkReferencePercent', '10')
            ->call('applyBulkSalePriceFromReference')
            ->assertNotified();

        $this->assertSame(2_200_000, $product->fresh()->price);
    }
}