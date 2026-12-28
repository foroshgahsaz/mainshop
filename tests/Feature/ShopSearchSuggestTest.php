<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopSearchSuggestTest extends TestCase
{
    use RefreshDatabase;

    public function test_suggest_requires_at_least_three_characters(): void
    {
        $this->getJson(route('shop.search.suggest', ['q' => 'ab']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('items', []);
    }

    public function test_suggest_returns_matching_products(): void
    {
        $category = Category::query()->create([
            'name' => 'پوشاک',
            'slug' => 'clothing',
            'is_active' => true,
        ]);

        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'کفش ورزشی مخصوص دویدن',
            'slug' => 'running-shoes',
            'price' => 100000,
            'stock' => 5,
            'is_active' => true,
        ]);

        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'پیراهن رسمی',
            'slug' => 'formal-shirt',
            'price' => 200000,
            'stock' => 5,
            'is_active' => true,
        ]);

        $this->getJson(route('shop.search.suggest', ['q' => 'کفش']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.name', 'کفش ورزشی مخصوص دویدن');
    }

    public function test_suggest_limits_items_to_five_but_reports_total(): void
    {
        $category = Category::query()->create([
            'name' => 'ظروف',
            'slug' => 'dishes',
            'is_active' => true,
        ]);

        for ($i = 1; $i <= 7; $i++) {
            Product::query()->create([
                'category_id' => $category->id,
                'name' => "کاسه سرامیک شماره {$i}",
                'slug' => "bowl-{$i}",
                'price' => 50000 + $i,
                'stock' => 3,
                'is_active' => true,
            ]);
        }

        $response = $this->getJson(route('shop.search.suggest', ['q' => 'کاسه']));

        $response->assertOk()
            ->assertJsonPath('total', 7)
            ->assertJsonCount(5, 'items')
            ->assertJsonStructure(['all_results_url']);
    }

    public function test_suggest_returns_product_thumb_url_not_full_image(): void
    {
        Storage::fake('public');

        $category = Category::query()->create([
            'name' => 'ظروف',
            'slug' => 'dishes-thumb',
            'is_active' => true,
        ]);

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'سرویس لورین آزمایشی',
            'slug' => 'lorin-test-thumb',
            'price' => 100000,
            'stock' => 3,
            'is_active' => true,
        ]);

        $path = 'products/test-lorin.webp';
        Storage::disk('public')->put($path, 'fake-image-bytes');

        ProductImage::query()->create([
            'product_id' => $product->id,
            'image' => $path,
            'is_primary' => true,
            'position' => 0,
        ]);

        $response = $this->getJson(route('shop.search.suggest', ['q' => 'لورین']));

        $response->assertOk()
            ->assertJsonPath('items.0.name', 'سرویس لورین آزمایشی');

        $imageUrl = (string) $response->json('items.0.image');
        $this->assertStringContainsString('/thumb/product_thumb/', $imageUrl);
        $this->assertStringNotContainsString('/data/products/', $imageUrl);
    }
}
