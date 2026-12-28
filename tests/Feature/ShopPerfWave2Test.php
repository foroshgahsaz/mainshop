<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\Cache\ShopCacheService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ShopPerfWave2Test extends TestCase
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

    public function test_shop_cache_service_is_shared_for_the_request(): void
    {
        $this->assertSame(
            app(ShopCacheService::class),
            app(ShopCacheService::class),
        );
    }

    public function test_home_and_cart_skip_rich_content_css(): void
    {
        $home = $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringNotContainsString('rich-content.css', $home);

        $cart = $this->get(route('cart'))->assertOk()->getContent();
        $this->assertStringNotContainsString('rich-content.css', $cart);
    }

    public function test_product_page_keeps_rich_content_css(): void
    {
        $product = $this->makeProduct('محصول CSS', 'css-product');

        $html = $this->get(route('products.show', $product))->assertOk()->getContent();

        $this->assertStringContainsString('rich-content.css', $html);
    }

    public function test_editing_one_product_keeps_later_listing_pages_cached(): void
    {
        Cache::flush();

        $category = Category::create([
            'name' => 'دسته کش',
            'slug' => 'cache-cat-'.uniqid(),
            'is_active' => true,
        ]);
        $this->categoryIds[] = $category->id;

        for ($i = 1; $i <= 3; $i++) {
            $product = Product::create([
                'category_id' => $category->id,
                'name' => 'محصول کش '.$i,
                'slug' => 'cache-product-'.$i.'-'.uniqid(),
                'price' => 100000 + $i,
                'stock' => 2,
                'sku' => 'CACHE-'.$i.'-'.uniqid(),
                'is_active' => true,
            ]);
            $this->productIds[] = $product->id;
        }

        $cache = app(ShopCacheService::class);
        $edited = Product::query()->whereKey($this->productIds[0])->firstOrFail();
        $cache->productBySlug($edited->slug, false);
        $cache->relatedProducts($category->id, $edited->id);
        $cache->productListing(['sort' => 'created_at', 'direction' => 'desc', 'page' => 1], 1);
        $cache->productListing(['sort' => 'created_at', 'direction' => 'desc', 'page' => 2], 1);

        $pageOneKey = 'shop:products:list:'.md5(json_encode([
            'sort' => 'created_at',
            'direction' => 'desc',
            'page' => 1,
            '_staff_preview' => 0,
        ]));
        $pageTwoKey = 'shop:products:list:'.md5(json_encode([
            'sort' => 'created_at',
            'direction' => 'desc',
            'page' => 2,
            '_staff_preview' => 0,
        ]));

        $productKey = 'shop:product:'.$edited->slug;
        $relatedKey = 'shop:related:'.$category->id.':'.$edited->id.':8';

        $this->assertTrue($this->listingCacheHas($pageOneKey));
        $this->assertTrue($this->listingCacheHas($pageTwoKey));
        $this->assertTrue($this->taggedCacheHas($productKey, ['shop', 'products']));
        $this->assertTrue($this->taggedCacheHas($relatedKey, ['shop', 'related']));

        $edited->update(['price' => 222000]);

        $this->assertFalse($this->listingCacheHas($pageOneKey));
        $this->assertTrue($this->listingCacheHas($pageTwoKey));
        $this->assertFalse($this->taggedCacheHas($productKey, ['shop', 'products']));
        $this->assertFalse($this->taggedCacheHas($relatedKey, ['shop', 'related']));
        $this->assertSame(222000, (int) $edited->fresh()->price);
        $this->assertSame(222000, (int) $cache->productBySlug($edited->slug, false)?->price);
    }

    public function test_search_suggest_matches_name_or_sku_not_full_description(): void
    {
        $category = Category::create([
            'name' => 'دسته جستجو',
            'slug' => 'search-cat-'.uniqid(),
            'is_active' => true,
        ]);
        $this->categoryIds[] = $category->id;

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'کتری استیل',
            'slug' => 'steel-kettle-'.uniqid(),
            'description' => 'عبارت مخفی داخل توضیحات کامل',
            'price' => 150000,
            'stock' => 1,
            'sku' => 'KETTLE-9-'.uniqid(),
            'is_active' => true,
        ]);
        $this->productIds[] = $product->id;

        $cache = app(ShopCacheService::class);

        $this->assertSame(1, $cache->searchSuggestions('کتری')['total']);
        $this->assertSame(1, $cache->searchSuggestions($product->sku)['total']);
        $this->assertSame(0, $cache->searchSuggestions('عبارت مخفی')['total']);

        $listing = $cache->productListing([
            'search' => 'عبارت مخفی',
            'sort' => 'created_at',
            'direction' => 'desc',
        ]);

        $this->assertSame(1, $listing->total());
    }

    protected function listingCacheHas(string $key): bool
    {
        return $this->taggedCacheHas($key, ['shop', 'products']);
    }

    /**
     * @param  list<string>  $tags
     */
    protected function taggedCacheHas(string $key, array $tags): bool
    {
        if (method_exists(Cache::getStore(), 'tags')) {
            return Cache::tags($tags)->has($key);
        }

        return Cache::has($key);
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
