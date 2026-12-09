<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogEnrichStaticProductGalleriesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_enrich_command_writes_images_array_from_product_gallery(): void
    {
        $slug = 'catalog-enrich-fixture-'.uniqid();
        $productUrl = 'https://chinibazar.ir/products/'.rawurlencode($slug);

        $jsonPath = public_path('catalog/data/products/catalog-enrich-fixture.json');
        $payload = [
            'slug' => 'catalog-enrich-fixture',
            'products' => [
                [
                    'title' => 'Fixture',
                    'image' => 'https://example.test/old.webp',
                    'url' => $productUrl,
                ],
            ],
        ];
        file_put_contents(
            $jsonPath,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL
        );

        try {
            $category = Category::query()->create([
                'name' => 'Cat',
                'slug' => 'cat-'.uniqid(),
                'is_active' => true,
            ]);
            $family = ProductFamily::query()->create([
                'name' => 'Fam',
                'slug' => 'fam-'.uniqid(),
                'is_active' => true,
                'position' => 1,
            ]);
            $brand = Brand::query()->create([
                'name' => 'Brand',
                'slug' => 'brand-'.uniqid(),
            ]);
            $product = Product::query()->create([
                'category_id' => $category->id,
                'product_family_id' => $family->id,
                'brand_id' => $brand->id,
                'name' => 'Fixture',
                'slug' => $slug,
                'price' => 1000,
                'stock' => 1,
                'is_active' => true,
            ]);

            ProductImage::query()->create([
                'product_id' => $product->id,
                'image' => 'uploads/one.jpg',
                'is_primary' => true,
                'position' => 0,
            ]);
            ProductImage::query()->create([
                'product_id' => $product->id,
                'image' => 'uploads/two.jpg',
                'is_primary' => false,
                'position' => 1,
            ]);

            $this->artisan('shop:catalog-enrich-product-images')->assertSuccessful();

            $after = json_decode((string) file_get_contents($jsonPath), true);
            $this->assertIsArray($after['products'][0]['images'] ?? null);
            $this->assertCount(2, $after['products'][0]['images']);
            $this->assertNotSame('https://example.test/old.webp', $after['products'][0]['image']);
            $this->assertSame($after['products'][0]['images'][0], $after['products'][0]['image']);
        } finally {
            if (is_file($jsonPath)) {
                unlink($jsonPath);
            }
        }
    }
}