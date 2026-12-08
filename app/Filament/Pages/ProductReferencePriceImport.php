<?php

namespace App\Filament\Pages;

use App\Services\Product\ProductReferencePriceExcelParser;
use App\Services\Product\ProductReferencePriceImportService;
use App\Support\AdminAccess;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class ProductReferencePriceImport extends Page
{
    use WithFileUploads;

    protected static ?string $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $navigationLabel = 'بارگذاری قیمت مرجع';

    protected static ?string $slug = 'product-reference-price-import';

    protected static ?string $title = 'بارگذاری قیمت مرجع (اکسل)';

    protected static ?string $navigationGroup = 'فروشگاه';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.product-reference-price-import';

    public $importFile = null;

    public static function canAccess(): bool
    {
        return AdminAccess::canImportProductsInAdmin();
    }

    public function importReferencePrices(
        ProductReferencePriceExcelParser $parser,
        ProductReferencePriceImportService $importer,
    ): void {
        $this->validate([
            'importFile' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ], [], [
            'importFile' => 'فایل اکسل',
        ]);

        /** @var TemporaryUploadedFile $upload */
        $upload = $this->importFile;
        $path = $upload->getRealPath();

        if (! is_string($path) || $path === '') {
            Notification::make()->title('فایل نامعتبر')->danger()->send();

            return;
        }

        $parsed = $parser->parseFile($path);
        $rows = $parsed['rows'];
        $parseErrors = $parsed['errors'];

        if ($rows === [] && $parseErrors !== []) {
            Notification::make()
                ->title('خواندن فایل ناموفق')
                ->body(implode("\n", array_slice($parseErrors, 0, 8)))
                ->danger()
                ->send();

            return;
        }

        if ($rows === []) {
            Notification::make()
                ->title('ردیفی برای به‌روزرسانی یافت نشد')
                ->warning()
                ->send();

            return;
        }

        $result = $importer->importRows($rows, auth()->id());
        $allErrors = array_merge($parseErrors, $result['errors']);

        $this->reset('importFile');

        $body = sprintf('%d محصول: قیمت مرجع به‌روز شد.', $result['updated']);
        if ($allErrors !== []) {
            $body .= "\n".implode("\n", array_slice($allErrors, 0, 8));
            if (count($allErrors) > 8) {
                $body .= "\n… و ".(count($allErrors) - 8).' خطای دیگر';
            }
        }

        Notification::make()
            ->title('بارگذاری قیمت مرجع')
            ->body($body)
            ->success()
            ->send();
    }
}