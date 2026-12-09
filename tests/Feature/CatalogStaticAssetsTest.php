<?php

namespace Tests\Feature;

use Tests\TestCase;

class CatalogStaticAssetsTest extends TestCase
{
    public function test_catalog_html_uses_local_vendors_not_cdn(): void
    {
        $html = (string) file_get_contents(public_path('catalog/index.html'));

        $this->assertStringContainsString('vendors/jquery.min.js', $html);
        $this->assertStringContainsString('vendors/turn.min.js', $html);
        $this->assertStringContainsString('css/fonts.css', $html);
        $this->assertStringNotContainsString('cdnjs.cloudflare.com', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
    }

    public function test_product_json_images_use_local_assets_paths(): void
    {
        $dir = public_path('catalog/data/products');
        $files = glob($dir.'/*.json') ?: [];

        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (! is_array($data)) {
                continue;
            }

            if (isset($data['dividerImage']) && is_string($data['dividerImage']) && $data['dividerImage'] !== '') {
                $this->assertStringStartsWith(
                    'assets/',
                    $data['dividerImage'],
                    basename($file).' dividerImage'
                );
            }

            foreach ($data['products'] ?? [] as $index => $product) {
                if (! is_array($product)) {
                    continue;
                }
                foreach (['image', 'images', 'images_thumb'] as $key) {
                    if ($key === 'image' && isset($product['image'])) {
                        $this->assertStringStartsWith(
                            'assets/',
                            (string) $product['image'],
                            basename($file)." product {$index} image"
                        );
                        continue;
                    }
                    if (! isset($product[$key]) || ! is_array($product[$key])) {
                        continue;
                    }
                    foreach ($product[$key] as $url) {
                        $this->assertStringStartsWith(
                            'assets/',
                            (string) $url,
                            basename($file)." product {$index} {$key}"
                        );
                    }
                }
            }
        }
    }
}