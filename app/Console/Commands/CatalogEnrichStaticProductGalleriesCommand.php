<?php

namespace App\Console\Commands;

use App\Services\Catalog\CatalogStaticProductGalleryEnricher;
use Illuminate\Console\Command;

class CatalogEnrichStaticProductGalleriesCommand extends Command
{
    protected $signature = 'shop:catalog-enrich-product-images
                            {--dry-run : فقط گزارش؛ بدون نوشتن JSON}';

    protected $description = 'پر کردن فیلد images[] در public/catalog/data/products/*.json از گالری محصول در DB';

    public function handle(CatalogStaticProductGalleryEnricher $enricher): int
    {
        $dir = public_path('catalog/data/products');
        if (! is_dir($dir)) {
            $this->error('پوشه catalog/data/products یافت نشد.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $files = glob($dir.'/*.json') ?: [];
        $updatedProducts = 0;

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

            $before = json_encode($data['products'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $data = $enricher->enrichCategoryPayload($data);
            $after = json_encode($data['products'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($before === $after) {
                continue;
            }

            foreach ($data['products'] as $product) {
                if (is_array($product) && ! empty($product['images'])) {
                    $updatedProducts++;
                }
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
            'انجام شد — %d محصول با گالری%s.',
            $updatedProducts,
            $dryRun ? ' (dry-run)' : ''
        ));

        return self::SUCCESS;
    }
}