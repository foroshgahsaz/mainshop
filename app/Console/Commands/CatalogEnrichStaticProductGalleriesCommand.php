<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Support\ShopFormatter;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CatalogEnrichStaticProductGalleriesCommand extends Command
{
    protected $signature = 'shop:catalog-enrich-product-images
                            {--dry-run : فقط گزارش؛ بدون نوشتن JSON}';

    protected $description = 'پر کردن فیلد images[] در public/catalog/data/products/*.json از گالری محصول در DB';

    public function handle(): int
    {
        $dir = public_path('catalog/data/products');
        if (! is_dir($dir)) {
            $this->error('پوشه catalog/data/products یافت نشد.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $files = glob($dir.'/*.json') ?: [];
        $updatedProducts = 0;
        $skipped = 0;

        foreach ($files as $file) {
            $raw = file_get_contents($file);
            if ($raw === false) {
                $this->warn('خواندن ناموفق: '.$file);
                continue;
            }

            $data = json_decode($raw, true);
            if (! is_array($data) || ! isset($data['products']) || ! is_array($data['products'])) {
                $this->warn('ساختار JSON نامعتبر: '.basename($file));
                continue;
            }

            $fileChanged = false;

            foreach ($data['products'] as $index => &$product) {
                if (! is_array($product)) {
                    continue;
                }

                $slug = $this->slugFromProductUrl((string) ($product['url'] ?? ''));
                if ($slug === '') {
                    $skipped++;
                    continue;
                }

                $model = Product::query()
                    ->where('slug', $slug)
                    ->with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('position')])
                    ->first();

                if ($model === null || $model->images->isEmpty()) {
                    $skipped++;
                    continue;
                }

                $urls = [];
                foreach ($model->images as $image) {
                    $urls[] = ShopFormatter::sectionImage('product_thumb', $image->image);
                }

                $existing = $product['images'] ?? null;
                if ($existing === $urls) {
                    continue;
                }

                $product['images'] = $urls;
                $product['image'] = $urls[0];
                $fileChanged = true;
                $updatedProducts++;
            }
            unset($product);

            if (! $fileChanged) {
                continue;
            }

            if ($dryRun) {
                $this->line('[dry-run] '.basename($file).' — به‌روز می‌شد');
                continue;
            }

            $encoded = json_encode(
                $data,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
            );

            if ($encoded === false) {
                $this->error('json_encode ناموفق: '.basename($file));
                continue;
            }

            file_put_contents($file, $encoded.PHP_EOL);
            $this->info('نوشته شد: '.basename($file));
        }

        $this->line(sprintf(
            'انجام شد — %d محصول به‌روز، %d رد شد%s.',
            $updatedProducts,
            $skipped,
            $dryRun ? ' (dry-run)' : ''
        ));

        return self::SUCCESS;
    }

    private function slugFromProductUrl(string $url): string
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