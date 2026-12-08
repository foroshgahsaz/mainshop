<?php

namespace App\Services\Product;

use App\Models\Product;
use App\Services\Catalog\BankdarCatalogService;
use Illuminate\Support\Facades\DB;

final class ProductReferencePriceImportService
{
    /**
     * @param  list<array{sku: string, reference_price: int}>  $rows
     * @return array{updated: int, errors: list<string>}
     */
    public function importRows(array $rows, ?int $editorUserId): array
    {
        $updated = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $result = $this->importRow($row, $line, $editorUserId);

            if ($result === true) {
                $updated++;
            } elseif (is_string($result)) {
                $errors[] = $result;
            }
        }

        return compact('updated', 'errors');
    }

    /**
     * @param  array{sku: string, reference_price: int}  $row
     */
    private function importRow(array $row, int $lineNumber, ?int $editorUserId): bool|string
    {
        try {
            return DB::transaction(function () use ($row, $lineNumber, $editorUserId): bool|string {
                $scoped = app(BankdarCatalogService::class)
                    ->scopeProductsForActor(Product::query()->where('sku', $row['sku']));
                $product = $scoped->first();

                if ($product === null) {
                    if (Product::query()->where('sku', $row['sku'])->exists()) {
                        return "سطر {$lineNumber}: SKU «{$row['sku']}» خارج از محدوده شماست.";
                    }

                    return "سطر {$lineNumber}: محصولی با SKU «{$row['sku']}» یافت نشد.";
                }

                $product->update([
                    'reference_price' => max(0, $row['reference_price']),
                    'last_edited_by_user_id' => $editorUserId,
                ]);

                return true;
            });
        } catch (\Throwable $e) {
            report($e);

            return "سطر {$lineNumber}: خطا در ذخیره SKU «{$row['sku']}».";
        }
    }
}