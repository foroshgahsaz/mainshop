<?php

namespace App\Services\Shop;

use App\Models\Category;
use App\Models\Product;
use App\Support\ShopStaffPreview;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class YaldaDiscountListingService
{
    public const DISCOUNT_PERCENT_EXPR = 'CASE WHEN products.price > 0 AND products.sale_price IS NOT NULL AND products.sale_price < products.price THEN ROUND((products.price - products.sale_price) / products.price * 100) ELSE 0 END';

    /** @var list<array{key: string, label: string, min: int, max: int|null}> */
    public const DISCOUNT_BANDS = [
        ['key' => '5-9', 'label' => '۵٪ تا ۹٪', 'min' => 5, 'max' => 9],
        ['key' => '10-19', 'label' => '۱۰٪ تا ۱۹٪', 'min' => 10, 'max' => 19],
        ['key' => '20-29', 'label' => '۲۰٪ تا ۲۹٪', 'min' => 20, 'max' => 29],
        ['key' => '30-39', 'label' => '۳۰٪ تا ۳۹٪', 'min' => 30, 'max' => 39],
        ['key' => '40+', 'label' => '۴۰٪ به بالا', 'min' => 40, 'max' => null],
    ];

    /** @var list<int> */
    public const MIN_PERCENT_CHIPS = [10, 20, 30, 50];

    /**
     * @param  array{category_id?: int|null, discount_band?: string|null, discount_min?: int|null, page?: int}  $filters
     */
    public function paginate(array $filters, int $perPage = 16): LengthAwarePaginator
    {
        $page = max(1, (int) ($filters['page'] ?? 1));

        return $this->baseQuery($filters)
            ->orderByDesc(DB::raw(self::DISCOUNT_PERCENT_EXPR))
            ->orderByDesc('products.id')
            ->paginate($perPage, ['products.*'], 'page', $page);
    }

    /** دسته‌هایی که حداقل یک محصول فعال با تخفیف دارند. */
    public function categoriesWithDiscount(): Collection
    {
        $categoryIds = Product::query()
            ->visibleOnShop(ShopStaffPreview::enabled())
            ->discountedOnShop()
            ->whereNotNull('category_id')
            ->distinct()
            ->pluck('category_id');

        if ($categoryIds->isEmpty()) {
            return collect();
        }

        return Category::query()
            ->whereIn('id', $categoryIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);
    }

    /**
     * @return array{key: string, label: string, min: int, max: int|null}|null
     */
    public function bandDefinition(?string $key): ?array
    {
        if ($key === null || $key === '') {
            return null;
        }

        foreach (self::DISCOUNT_BANDS as $band) {
            if ($band['key'] === $key) {
                return $band;
            }
        }

        return null;
    }

    /**
     * @param  array{category_id?: int|null, discount_band?: string|null, discount_min?: int|null}  $filters
     */
    protected function baseQuery(array $filters): Builder
    {
        $query = Product::query()
            ->with(['images' => fn ($q) => $q->orderBy('position'), 'category', 'brand'])
            ->visibleOnShop(ShopStaffPreview::enabled())
            ->discountedOnShop();

        $categoryId = isset($filters['category_id']) ? (int) $filters['category_id'] : 0;
        if ($categoryId > 0) {
            if (config('shop.catalog.listing_includes_descendants', true)) {
                $ids = app(CategoryTreeService::class)->descendantIdsIncludingSelf($categoryId);
                $query->whereIn('category_id', $ids);
            } else {
                $query->where('category_id', $categoryId);
            }
        }

        $band = $this->bandDefinition($filters['discount_band'] ?? null);
        if ($band !== null) {
            $this->applyMinPercent($query, $band['min']);
            if ($band['max'] !== null) {
                $query->whereRaw('('.self::DISCOUNT_PERCENT_EXPR.') <= ?', [$band['max']]);
            }
        } elseif (isset($filters['discount_min']) && (int) $filters['discount_min'] > 0) {
            $this->applyMinPercent($query, (int) $filters['discount_min']);
        }

        return $query;
    }

    protected function applyMinPercent(Builder $query, int $minPercent): void
    {
        $query->whereRaw('('.self::DISCOUNT_PERCENT_EXPR.') >= ?', [max(0, $minPercent)]);
    }
}