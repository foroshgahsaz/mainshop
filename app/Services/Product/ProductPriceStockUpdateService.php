<?php

namespace App\Services\Product;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ProductPriceStockUpdateService
{
    public function updateRow(
        Product $product,
        int $price,
        ?int $referencePrice,
        int $stock,
        int $categoryId,
        ?string $sku,
        ?int $editorUserId,
    ): Product {
        $normalizedSku = $sku !== null ? trim($sku) : null;
        if ($normalizedSku === '') {
            $normalizedSku = null;
        }

        $product->update([
            'category_id' => $categoryId,
            'price' => max(0, $price),
            'reference_price' => $referencePrice !== null ? max(0, $referencePrice) : null,
            'stock' => max(0, $stock),
            'sku' => $normalizedSku,
            'last_edited_by_user_id' => $editorUserId,
        ]);

        return $product->fresh();
    }

    public function toggleActive(Product $product, ?int $editorUserId): Product
    {
        $product->update([
            'is_active' => ! $product->is_active,
            'last_edited_by_user_id' => $editorUserId,
        ]);

        return $product->fresh();
    }

    public function bulkAdjustPriceOnQuery(Builder $query, float $pricePercent, ?int $editorUserId): int
    {
        if (abs($pricePercent) < 0.000_01) {
            return 0;
        }

        $updated = 0;
        $factor = 1 + ($pricePercent / 100);

        DB::transaction(function () use ($query, $factor, $editorUserId, &$updated): void {
            $query->clone()
                ->reorder()
                ->select(['id', 'price', 'sale_price'])
                ->orderBy('id')
                ->chunkById(200, function ($products) use ($factor, $editorUserId, &$updated): void {
                    foreach ($products as $product) {
                        /** @var Product $product */
                        $newPrice = max(0, (int) round((int) $product->price * $factor));

                        $payload = [
                            'price' => $newPrice,
                            'last_edited_by_user_id' => $editorUserId,
                        ];

                        if ($product->sale_price !== null) {
                            $payload['sale_price'] = max(0, (int) round((int) $product->sale_price * $factor));
                        }

                        Product::query()->whereKey($product->id)->update($payload);
                        $updated++;
                    }
                });
        });

        return $updated;
    }

    /**
     * قیمت فروش (price) از قیمت مرجع × (1 + درصد/100) — فقط ردیف‌های دارای reference_price.
     *
     * @return array{updated: int, skipped: int}
     */
    public function bulkApplySalePriceFromReferenceOnQuery(Builder $query, float $percent, ?int $editorUserId): array
    {
        if (abs($percent) < 0.000_01) {
            return ['updated' => 0, 'skipped' => 0];
        }

        $factor = 1 + ($percent / 100);
        $skipped = (clone $query)
            ->where(function (Builder $q): void {
                $q->whereNull('reference_price')->orWhere('reference_price', '<=', 0);
            })
            ->count();

        $updated = 0;

        DB::transaction(function () use ($query, $factor, $editorUserId, &$updated): void {
            $query->clone()
                ->reorder()
                ->whereNotNull('reference_price')
                ->where('reference_price', '>', 0)
                ->select(['id', 'reference_price'])
                ->orderBy('id')
                ->chunkById(200, function ($products) use ($factor, $editorUserId, &$updated): void {
                    foreach ($products as $product) {
                        /** @var Product $product */
                        $newPrice = max(0, (int) round((int) $product->reference_price * $factor));

                        Product::query()->whereKey($product->id)->update([
                            'price' => $newPrice,
                            'last_edited_by_user_id' => $editorUserId,
                        ]);
                        $updated++;
                    }
                });
        });

        return compact('updated', 'skipped');
    }

    public function bulkAdjustStockOnQuery(Builder $query, int $stockDelta, ?int $editorUserId): int
    {
        if ($stockDelta === 0) {
            return 0;
        }

        $updated = 0;

        DB::transaction(function () use ($query, $stockDelta, $editorUserId, &$updated): void {
            $query->clone()
                ->select('id', 'stock')
                ->orderBy('id')
                ->chunkById(200, function ($products) use ($stockDelta, $editorUserId, &$updated): void {
                    foreach ($products as $product) {
                        /** @var Product $product */
                        Product::query()->whereKey($product->id)->update([
                            'stock' => max(0, (int) $product->stock + $stockDelta),
                            'last_edited_by_user_id' => $editorUserId,
                        ]);
                        $updated++;
                    }
                });
        });

        return $updated;
    }
}
