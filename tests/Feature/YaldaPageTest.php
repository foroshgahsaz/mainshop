<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class YaldaPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_yalda_page_lists_discounted_products_and_filters_by_band(): void
    {
        $category = Category::query()->create([
            'name' => 'آشپزخانه',
            'slug' => 'kitchen-'.uniqid(),
            'is_active' => true,
        ]);

        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'محصول ۵٪',
            'slug' => 'p5-'.uniqid(),
            'price' => 1_000_000,
            'sale_price' => 950_000,
            'stock' => 5,
            'is_active' => true,
        ]);

        Product::query()->create([
            'category_id' => $category->id,
            'name' => 'محصول ۱۵٪',
            'slug' => 'p15-'.uniqid(),
            'price' => 1_000_000,
            'sale_price' => 850_000,
            'stock' => 5,
            'is_active' => true,
        ]);

        $this->get('/yalda')
            ->assertOk()
            ->assertSee('محصول ۵٪', false)
            ->assertSee('محصول ۱۵٪', false)
            ->assertSee('yalda-hero', false)
            ->assertSee('id="offers"', false)
            ->assertDontSee('میز یلدا را به یک خاطره تبدیل کن', false);

        $this->get('/yalda?discount_band=10-19')
            ->assertOk()
            ->assertSee('محصول ۱۵٪', false)
            ->assertDontSee('محصول ۵٪', false);
    }

    public function test_yalda_page_404_when_disabled(): void
    {
        app(\App\Services\Settings\SettingsService::class)->set(
            \App\Services\Settings\YaldaSettingsService::SETTINGS_GROUP,
            'data',
            json_encode(['enabled' => false], JSON_UNESCAPED_UNICODE),
        );
        \Illuminate\Support\Facades\Cache::forget('shop:yalda:settings:all');

        $this->get('/yalda')->assertNotFound();
    }
}