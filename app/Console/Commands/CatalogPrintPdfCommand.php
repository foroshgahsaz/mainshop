<?php

namespace App\Console\Commands;

use App\Services\Catalog\CatalogPrintPdfService;
use Illuminate\Console\Command;

class CatalogPrintPdfCommand extends Command
{
    protected $signature = 'shop:catalog-print-pdf
                            {--output= : مسیر خروجی (پیش‌فرض public/catalog/print/catalog-a4.pdf)}
                            {--url= : URL برای QR/متن جلد (پیش‌فرض https://chinibazar.ir/catalog/)}';

    protected $description = 'تولید PDF چاپی A4 عمودی کاتالوگ (QR، divider، ۲ محصول در صفحه، بدون قیمت)';

    public function handle(CatalogPrintPdfService $service): int
    {
        $output = $this->option('output')
            ?: public_path('catalog/print/catalog-a4.pdf');
        if (! str_starts_with($output, '/')) {
            $output = base_path($output);
        }

        $url = (string) ($this->option('url') ?: CatalogPrintPdfService::CATALOG_URL);

        $qr = public_path('catalog/print/catalog-qr.png');
        if (! is_file($qr)) {
            $this->warn('فایل catalog/print/catalog-qr.png نیست؛ QR در PDF ممکن است خالی باشد.');
        }

        try {
            $result = $service->generate($output, $url);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('PDF ذخیره شد: '.$result['path']);
        $this->line('تعداد صفحات: '.$result['pages']);

        return self::SUCCESS;
    }
}