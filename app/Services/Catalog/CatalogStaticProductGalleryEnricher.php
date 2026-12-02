<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Support\ShopFormatter;
use Illuminate\Support\Str;

class CatalogStaticProductGalleryEnricher
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function enrichCategoryPayload(array $data): array
    {
        if (! isset($data['products']) || ! is_array($data['products'])) {
            return $data;
        }

        foreach ($data['products'] as $index => $product) {
            if (! is_array($product)) {
                continue;
            }

            if (! empty($product['images']) && is_array($product['images'])) {
                continue;
            }

            $slug = $this->slugFromProductUrl((string) ($product['url'] ?? ''));
            if ($slug === '') {
                continue;
            }

            $model = Product::query()
                ->where('slug', $slug)
                ->with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('position')])
                ->first(['id', 'slug']);

            if ($model === null || $model->images->isEmpty()) {
                continue;
            }

            $urls = [];
            foreach ($model->images as $image) {
                $urls[] = ShopFormatter::sectionImage('product_thumb', $image->image);
            }

            $data['products'][$index]['images'] = $urls;
            $data['products'][$index]['image'] = $urls[0];
        }

        return $data;
    }

    public function slugFromProductUrl(string $url): string
    {
        if ($url === '') {
            return '';
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return '';
        }

        $segment = Str::afterLast(rtrim($path, '/'), '/');

        return rawurldecode($segment);
    }
}