<?php

namespace App\Services\Catalog;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class CatalogStaticAssetMirrorService
{
    public function __construct(
        private readonly CatalogStaticProductGalleryEnricher $galleryEnricher
    ) {}

    /**
     * @return array{files: int, downloaded: int, skipped: int, failed: int}
     */
    public function mirrorAll(bool $enrichFromDb, bool $dryRun = false): array
    {
        $stats = ['files' => 0, 'downloaded' => 0, 'skipped' => 0, 'failed' => 0];
        $dir = public_path('catalog/data/products');
        $files = is_dir($dir) ? glob($dir.'/*.json') : [];

        foreach ($files ?: [] as $file) {
            $this->mirrorCategoryFile($file, $enrichFromDb, $dryRun, $stats);
        }

        return $stats;
    }

    /**
     * @param  array{files: int, downloaded: int, skipped: int, failed: int}  $stats
     */
    private function mirrorCategoryFile(string $file, bool $enrichFromDb, bool $dryRun, array &$stats): void
    {
        $raw = file_get_contents($file);
        if ($raw === false) {
            return;
        }

        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return;
        }

        $categorySlug = (string) ($data['slug'] ?? pathinfo($file, PATHINFO_FILENAME));

        if ($enrichFromDb) {
            $data = $this->galleryEnricher->enrichCategoryPayload($data);
        }

        if (isset($data['dividerImage'])) {
            $data['dividerImage'] = $this->mirrorUrl(
                (string) $data['dividerImage'],
                $categorySlug,
                'divider',
                $dryRun,
                $stats
            );
        }

        if (isset($data['products']) && is_array($data['products'])) {
            foreach ($data['products'] as $index => &$product) {
                if (! is_array($product)) {
                    continue;
                }

                if (isset($product['image'])) {
                    $product['image'] = $this->mirrorUrl(
                        (string) $product['image'],
                        $categorySlug,
                        'product-'.$index.'-main',
                        $dryRun,
                        $stats
                    );
                }

                foreach (['images', 'images_thumb'] as $listKey) {
                    if (! isset($product[$listKey]) || ! is_array($product[$listKey])) {
                        continue;
                    }
                    foreach ($product[$listKey] as $imgIndex => $url) {
                        $product[$listKey][$imgIndex] = $this->mirrorUrl(
                            (string) $url,
                            $categorySlug,
                            'product-'.$index.'-'.$listKey.'-'.$imgIndex,
                            $dryRun,
                            $stats
                        );
                    }
                }
            }
            unset($product);
        }

        $stats['files']++;

        if ($dryRun) {
            return;
        }

        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($encoded !== false) {
            file_put_contents($file, $encoded.PHP_EOL);
        }
    }

    /**
     * @param  array{files: int, downloaded: int, skipped: int, failed: int}  $stats
     */
    private function mirrorUrl(string $url, string $categorySlug, string $fallbackName, bool $dryRun, array &$stats): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }

        if (! Str::startsWith($url, ['http://', 'https://'])) {
            return ltrim($url, '/');
        }

        $path = parse_url($url, PHP_URL_PATH);
        $basename = $path ? basename($path) : '';
        if ($basename === '' || $basename === '/') {
            $basename = Str::slug($fallbackName).'.webp';
        }

        $basename = $this->safeBasename($basename);
        $relative = 'assets/products/'.$categorySlug.'/'.$basename;
        $absolute = public_path('catalog/'.$relative);

        if (is_file($absolute)) {
            $stats['skipped']++;

            return $relative;
        }

        if ($dryRun) {
            $stats['downloaded']++;

            return $relative;
        }

        if (! is_dir(dirname($absolute))) {
            mkdir(dirname($absolute), 0755, true);
        }

        try {
            $response = Http::timeout(45)->retry(2, 500)->get($url);
            if (! $response->successful()) {
                $stats['failed']++;

                return $url;
            }

            $body = $response->body();
            if ($body === '') {
                $stats['failed']++;

                return $url;
            }

            file_put_contents($absolute, $body);
            $stats['downloaded']++;

            return $relative;
        } catch (\Throwable) {
            $stats['failed']++;

            return $url;
        }
    }

    private function safeBasename(string $basename): string
    {
        $basename = preg_replace('/[^a-zA-Z0-9._\-]+/', '-', $basename) ?? 'asset.webp';

        return $basename !== '' ? $basename : 'asset.webp';
    }
}