<?php

namespace App\Console\Commands;

use App\Services\Catalog\CatalogStaticAssetMirrorService;
use Illuminate\Console\Command;

class CatalogMirrorStaticAssetsCommand extends Command
{
    protected $signature = 'shop:catalog-mirror-static
                            {--dry-run : بدون دانلود/نوشتن}
                            {--skip-db : فقط URLهای موجود JSON را آینه کند (بدون enrich از DB)}';

    protected $description = 'آینه تصاویر کاتالوگ به public/catalog/assets و بازنویسی JSON با مسیر نسبی (کاملاً استاتیک)';

    public function handle(CatalogStaticAssetMirrorService $mirror): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $enrichFromDb = ! (bool) $this->option('skip-db');

        $this->line($dryRun ? 'حالت dry-run' : 'آینهٔ فایل‌ها…');
        if ($enrichFromDb) {
            $this->line('گالری از DB (images / images_thumb) قبل از دانلود — برای بندانگشتی زیر تصویر اصلی.');
        } else {
            $this->line('فقط URLهای داخل JSON (بدون DB؛ images[] باید از قبل در JSON باشد).');
        }

        $stats = $mirror->mirrorAll($enrichFromDb, $dryRun);

        $this->table(
            ['معیار', 'تعداد'],
            [
                ['فایل JSON', (string) $stats['files']],
                ['دانلود جدید', (string) $stats['downloaded']],
                ['از قبل موجود', (string) $stats['skipped']],
                ['ناموفق', (string) $stats['failed']],
            ]
        );

        if ($stats['failed'] > 0) {
            $this->warn('برخی URLها دانلود نشدند؛ JSON همان URL را نگه داشت.');
        }

        if (! $dryRun && $stats['downloaded'] > 0) {
            $this->info('کاتالوگ اکنون باید فقط از مسیرهای assets/... لود شود — API در مرورگر لازم نیست.');
        }

        return self::SUCCESS;
    }
}