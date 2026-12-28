<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\Cache\ShopCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopPerfWave4Test extends TestCase
{
    use RefreshDatabase;

    public function test_product_listing_search_skips_description_only_matches(): void
    {
        $category = Category::query()->create([
            'name' => 'دسته',
            'slug' => 'wave4-cat',
            'is_active' => true,
        ]);

        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'محصول آلفا',
            'slug' => 'alpha-product',
            'description' => 'کلمه‌ی مخفی‌موج۴ باید در جستجو نیاید',
            'price' => 50000,
            'stock' => 2,
            'is_active' => true,
        ]);

        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'محصول بتا کلمه‌ی مخفی‌موج۴',
            'slug' => 'beta-product',
            'price' => 60000,
            'stock' => 2,
            'is_active' => true,
        ]);

        $cache = app(ShopCacheService::class);
        $paginator = $cache->productListing(['search' => 'مخفی‌موج۴'], 12);

        $names = collect($paginator->items())->map(fn (Product $p) => $p->name)->all();

        $this->assertSame(['محصول بتا کلمه‌ی مخفی‌موج۴'], $names);
    }
}