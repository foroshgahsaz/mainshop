<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogCategoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_api_enriches_gallery_from_database(): void
    {
        $productSlug = 'api-catalog-product-'.uniqid();
        $categorySlug = 'api-catalog-cat';

        $jsonPath = public_path('catalog/data/products/'.$categorySlug.'.json');
        $productUrl = 'https://chinibazar.ir/products/'.rawurlencode($productSlug);
        $payload = [
            'slug' => $categorySlug,
            'products' => [
                [
                    'title' => 'Fixture',
                    'image' => 'https://example.test/old.webp',
                    'price' => '1',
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
                'slug' => $productSlug,
                'price' => 1000,
                'stock' => 1,
                'is_active' => true,
            ]);

            ProductImage::query()->create([
                'product_id' => $product->id,
                'image' => 'uploads/a.jpg',
                'is_primary' => true,
                'position' => 0,
            ]);
            ProductImage::query()->create([
                'product_id' => $product->id,
                'image' => 'uploads/b.jpg',
                'is_primary' => false,
                'position' => 1,
            ]);

            $response = $this->getJson('/catalog/api/category/'.$categorySlug);

            $response->assertOk();
            $response->assertHeader('X-Catalog-Enriched', '1');
            $images = $response->json('products.0.images');
            $thumbs = $response->json('products.0.images_thumb');
            $this->assertIsArray($images);
            $this->assertIsArray($thumbs);
            $this->assertCount(2, $images);
            $this->assertCount(2, $thumbs);
            $this->assertSame($images[0], $response->json('products.0.image'));
        } finally {
            if (is_file($jsonPath)) {
                unlink($jsonPath);
            }
        }
    }
}