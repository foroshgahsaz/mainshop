<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Tests\TestCase;

class ShopPerfWave3Test extends TestCase
{
    /** @var list<int> */
    protected array $productIds = [];

    /** @var list<int> */
    protected array $categoryIds = [];

    protected function tearDown(): void
    {
        if ($this->productIds !== []) {
            Product::query()->whereIn('id', $this->productIds)->delete();
        }

        if ($this->categoryIds !== []) {
            Category::query()->whereIn('id', $this->categoryIds)->delete();
        }

        parent::tearDown();
    }

    public function test_homepage_mounts_one_cart_counter_and_keeps_mobile_badge(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'cart.cart-counter'));
        $this->assertStringContainsString('data-cart-badge', $html);
        $this->assertStringContainsString('data-open-cart', $html);
    }

    public function test_homepage_defers_full_mega_menu_but_keeps_category_links(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('data-mega-menu-fallback', $html);
        $this->assertStringContainsString('همه محصولات', $html);
        $this->assertStringContainsString(route('shop.mega-menu'), $html);
        $this->assertStringNotContainsString('data-mega-families', $html);
        $this->assertStringNotContainsString('data-mobile-mega-split', $html);
    }

    public function test_mega_menu_endpoint_returns_desktop_and_mobile_panels(): void
    {
        $response = $this->getJson(route('shop.mega-menu'))->assertOk();

        $response->assertJsonStructure(['desktop', 'mobile']);
        $this->assertNotSame('', trim((string) $response->json('desktop')));
        $this->assertNotSame('', trim((string) $response->json('mobile')));
    }

    public function test_product_page_mounts_one_buy_box(): void
    {
        $product = $this->makeProduct('محصول خرید', 'wave3-buy');

        $html = $this->get(route('products.show', $product))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'product.add-to-cart'));
        $this->assertSame(1, substr_count($html, 'product.toggle-wishlist'));
        $this->assertStringContainsString('product-page-shell__buy', $html);
        $this->assertStringNotContainsString('product-add-mobile-', $html);
    }

    public function test_shop_font_load_skips_thin_and_preloads_regular(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();
        $fontsCss = (string) file_get_contents(public_path('fonts/yekan/fonts.css'));

        $this->assertStringContainsString('YekanBakhFaNum-Regular.woff2', $html);
        $this->assertStringContainsString('rel="preload"', $html);
        $this->assertStringNotContainsString('font-weight: 100', $fontsCss);
        $this->assertStringContainsString('font-weight: 400', $fontsCss);
        $this->assertStringContainsString('font-weight: 700', $fontsCss);
        $this->assertStringContainsString('font-weight: 800', $fontsCss);
        $this->assertStringContainsString('font-weight: 900', $fontsCss);
        $this->assertFileExists(public_path('fonts/yekan/YekanBakhFaNum-Thin.woff2'));
        $this->assertFileExists(public_path('fonts/yekan/YekanBakhFaNum-Regular.woff2'));
    }

    protected function makeProduct(string $name, string $slug): Product
    {
        $category = Category::create([
            'name' => 'دسته '.$slug,
            'slug' => 'cat-'.$slug.'-'.uniqid(),
            'is_active' => true,
        ]);
        $this->categoryIds[] = $category->id;

        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug.'-'.uniqid(),
            'description' => '<p>توضیح</p>',
            'price' => 100000,
            'stock' => 1,
            'sku' => strtoupper($slug).'-'.uniqid(),
            'is_active' => true,
        ]);
        $this->productIds[] = $product->id;

        return $product;
    }
}
