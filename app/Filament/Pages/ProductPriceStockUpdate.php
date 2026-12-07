<?php

namespace App\Filament\Pages;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\BankdarCatalogService;
use App\Services\Product\ProductPriceStockUpdateService;
use App\Services\Settings\SettingsService;
use App\Support\AdminAccess;
use App\Support\BulkPricePercentInput;
use App\Support\ShopLabels;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\WithPagination;

class ProductPriceStockUpdate extends Page
{
    use WithPagination;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $navigationLabel = 'بروزرسانی قیمت';

    protected static ?string $slug = 'product-price-stock-update';

    protected static ?string $title = 'بروزرسانی قیمت و موجودی';

    protected static ?string $navigationGroup = 'فروشگاه';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.product-price-stock-update';

    protected string $paginationTheme = 'tailwind';

    public ?int $filterCategoryId = null;

    public ?int $filterBrandId = null;

    /** @var ''|'all'|'in_stock'|'out_of_stock' */
    public string $filterStock = 'all';

    public string $search = '';

    public bool $hideShopPrices = false;

    public bool $disableShopPurchase = false;

    /** @var array<int, int|string> */
    public array $rowPrices = [];

    /** @var array<int, int|string|null> */
    public array $rowReferencePrices = [];

    /** @var array<int, int|string> */
    public array $rowStocks = [];

    /** @var array<int, int|string|null> */
    public array $rowCategories = [];

    /** @var array<int, string|null> */
    public array $rowSkus = [];

    public string $bulkPricePercent = '';

    /** درصد نسبت به قیمت مرجع → به‌روزرسانی قیمت فروش */
    public string $bulkReferencePercent = '';

    public string $bulkStockDelta = '';

    public static function canAccess(): bool
    {
        return AdminAccess::canManageProductsInAdmin();
    }

    public function mount(): void
    {
        $this->resetPage();
        $this->hideShopPrices = ShopLabels::shopPricesHidden();
        $this->disableShopPurchase = ShopLabels::shopPurchaseDisabled();
    }

    public function updatedFilterCategoryId(): void
    {
        $this->resetPage();
        $this->resetRowInputs();
    }

    public function updatedFilterBrandId(): void
    {
        $this->resetPage();
        $this->resetRowInputs();
    }

    public function updatedFilterStock(): void
    {
        $this->resetPage();
        $this->resetRowInputs();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->resetRowInputs();
    }

    public function canManageSiteSalesToggles(): bool
    {
        return AdminAccess::canManageShopInAdmin();
    }

    public function updatedHideShopPrices(SettingsService $settings): void
    {
        abort_unless($this->canManageSiteSalesToggles(), 403);

        $settings->set('site', 'hide_shop_prices', $this->hideShopPrices);

        Notification::make()
            ->title($this->hideShopPrices ? 'نمایش قیمت در سایت خاموش شد' : 'نمایش قیمت در سایت فعال شد')
            ->body($this->hideShopPrices
                ? 'قیمت‌ها در فروشگاه (کارت محصول، سبد، checkout و …) نمایش داده نمی‌شوند.'
                : 'قیمت‌ها در فروشگاه به‌صورت ریال نمایش داده می‌شوند.')
            ->success()
            ->send();
    }

    public function updatedDisableShopPurchase(SettingsService $settings): void
    {
        abort_unless($this->canManageSiteSalesToggles(), 403);

        $settings->set('site', 'disable_shop_purchase', $this->disableShopPurchase);

        Notification::make()
            ->title($this->disableShopPurchase ? 'فروش آنلاین (افزودن به سبد) غیرفعال شد' : 'فروش آنلاین فعال شد')
            ->body($this->disableShopPurchase
                ? 'دکمه «افزودن به سبد» بدون تغییر دیده می‌شود؛ کلیک بدون اثر است. تسویه آنلاین هم غیرفعال است.'
                : 'مشتریان می‌توانند دوباره به سبد اضافه کنند و سفارش ثبت کنند.')
            ->success()
            ->send();
    }

    /** @return LengthAwarePaginator<int, Product> */
    public function getProductsProperty(): LengthAwarePaginator
    {
        return $this->filteredQuery()
            ->paginate(25);
    }

    /** @return array<int, string> */
    public function getCategoryOptionsProperty(): array
    {
        $catalog = app(BankdarCatalogService::class);

        return $catalog
            ->scopeCategoriesForActor(Category::query())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /** @return array<int, string> */
    public function getBrandOptionsProperty(): array
    {
        $catalog = app(BankdarCatalogService::class);

        return $catalog
            ->scopeBrandsForActor(Brand::query())
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public function saveProduct(int $productId, ProductPriceStockUpdateService $service): void
    {
        $categoryRules = ['required', 'integer', 'exists:categories,id'];
        if (AdminAccess::isBankdarOnly()) {
            $allowedCategoryIds = app(BankdarCatalogService::class)
                ->categoryIdsForBankdar((int) auth()->id());
            $categoryRules[] = Rule::in($allowedCategoryIds);
        }

        $this->validate([
            "rowPrices.{$productId}" => ['required', 'integer', 'min:0'],
            "rowReferencePrices.{$productId}" => ['nullable', 'integer', 'min:0'],
            "rowStocks.{$productId}" => ['required', 'integer', 'min:0', 'max:999999'],
            "rowCategories.{$productId}" => $categoryRules,
            "rowSkus.{$productId}" => [
                'nullable',
                'string',
                'max:255',
                Rule::unique(Product::class, 'sku')->ignore($productId),
            ],
        ], [
            "rowCategories.{$productId}.in" => 'این دسته‌بندی خارج از محدوده شماست.',
        ], [
            "rowPrices.{$productId}" => 'قیمت فروش',
            "rowReferencePrices.{$productId}" => 'قیمت مرجع',
            "rowStocks.{$productId}" => 'موجودی',
            "rowCategories.{$productId}" => 'دسته‌بندی',
            "rowSkus.{$productId}" => 'SKU',
        ]);

        $product = $this->findScopedProductOrFail($productId);

        $refRaw = $this->rowReferencePrices[$productId] ?? null;
        $referencePrice = $refRaw === null || $refRaw === '' ? null : (int) $refRaw;

        $service->updateRow(
            $product,
            (int) $this->rowPrices[$productId],
            $referencePrice,
            (int) $this->rowStocks[$productId],
            (int) $this->rowCategories[$productId],
            isset($this->rowSkus[$productId]) ? (string) $this->rowSkus[$productId] : null,
            auth()->id(),
        );

        Notification::make()
            ->title('ذخیره شد')
            ->body('SKU، دسته، قیمت مرجع، قیمت فروش و موجودی «'.$product->name.'» به‌روزرسانی شد.')
            ->success()
            ->send();
    }

    public function toggleProductActive(int $productId, ProductPriceStockUpdateService $service): void
    {
        $product = $this->findScopedProductOrFail($productId);

        $updated = $service->toggleActive($product, auth()->id());

        Notification::make()
            ->title($updated->is_active ? 'محصول فعال شد' : 'محصول غیرفعال شد')
            ->body('«'.$updated->name.'»')
            ->success()
            ->send();
    }

    public function applyBulkPricePercent(ProductPriceStockUpdateService $service): void
    {
        $percent = $this->parseBulkPercentInput($this->bulkPricePercent);
        if ($percent === null) {
            return;
        }

        $count = (clone $this->filteredQuery())->count();

        if ($count === 0) {
            Notification::make()->title('محصولی یافت نشد')->warning()->send();

            return;
        }

        $updated = $service->bulkAdjustPriceOnQuery(
            $this->filteredQuery(),
            $percent,
            auth()->id(),
        );

        $this->bulkPricePercent = '';
        $this->resetRowInputs();
        $this->resetPage();

        Notification::make()
            ->title('درصد قیمت اعمال شد')
            ->body(sprintf('قیمت %d محصول از %d محصول فیلترشده به‌روزرسانی شد.', $updated, $count))
            ->success()
            ->send();
    }

    public function applyBulkSalePriceFromReference(ProductPriceStockUpdateService $service): void
    {
        $percent = $this->parseBulkPercentInput($this->bulkReferencePercent);
        if ($percent === null) {
            return;
        }

        $count = (clone $this->filteredQuery())->count();

        if ($count === 0) {
            Notification::make()->title('محصولی یافت نشد')->warning()->send();

            return;
        }

        $result = $service->bulkApplySalePriceFromReferenceOnQuery(
            $this->filteredQuery(),
            $percent,
            auth()->id(),
        );

        $this->bulkReferencePercent = '';
        $this->resetRowInputs();
        $this->resetPage();

        Notification::make()
            ->title('قیمت فروش از مرجع محاسبه شد')
            ->body(sprintf(
                'قیمت فروش %d محصول به‌روز شد — %d محصول بدون قیمت مرجع (رد شد).',
                $result['updated'],
                $result['skipped'],
            ))
            ->success()
            ->send();
    }

    public function applyBulkStockDelta(ProductPriceStockUpdateService $service): void
    {
        if (trim($this->bulkStockDelta) === '') {
            Notification::make()
                ->title('تغییر موجودی خالی است')
                ->body('مقدار تغییر موجودی را وارد کنید.')
                ->warning()
                ->send();

            return;
        }

        $this->validate([
            'bulkStockDelta' => ['required', 'integer', 'not_in:0', 'between:-999999,999999'],
        ], [], [
            'bulkStockDelta' => 'تغییر موجودی',
        ]);

        $count = (clone $this->filteredQuery())->count();

        if ($count === 0) {
            Notification::make()->title('محصولی یافت نشد')->warning()->send();

            return;
        }

        $updated = $service->bulkAdjustStockOnQuery(
            $this->filteredQuery(),
            (int) $this->bulkStockDelta,
            auth()->id(),
        );

        $this->bulkStockDelta = '';
        $this->resetRowInputs();
        $this->resetPage();

        Notification::make()
            ->title('تغییر موجودی اعمال شد')
            ->body(sprintf('موجودی %d محصول از %d محصول فیلترشده به‌روزرسانی شد.', $updated, $count))
            ->success()
            ->send();
    }

    protected function filteredQuery(): Builder
    {
        $catalog = app(BankdarCatalogService::class);

        $query = Product::query()
            ->with(['category:id,name', 'brand:id,name', 'lastEditedBy:id,name'])
            ->orderByDesc('updated_at');

        $query = $catalog->scopeProductsForActor($query);

        if ($this->filterCategoryId === 0) {
            // بنکدار نباید با «بدون دسته» از اسکوپ خارج شود
            if (! AdminAccess::isBankdarOnly()) {
                $query->whereNull('category_id');
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($this->filterCategoryId) {
            $query->where('category_id', $this->filterCategoryId);
        }

        if ($this->filterBrandId === 0) {
            if (! AdminAccess::isBankdarOnly()) {
                $query->whereNull('brand_id');
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($this->filterBrandId) {
            $query->where('brand_id', $this->filterBrandId);
        }

        match ($this->filterStock) {
            'in_stock' => $query->where('stock', '>', 0),
            'out_of_stock' => $query->where('stock', '<=', 0),
            default => null,
        };

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.$term.'%';
            $query->where(function (Builder $inner) use ($term, $like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like);

                if (ctype_digit($term)) {
                    $inner->orWhere('id', (int) $term);
                }
            });
        }

        return $query;
    }

    protected function findScopedProductOrFail(int $productId): Product
    {
        $product = app(BankdarCatalogService::class)
            ->scopeProductsForActor(Product::query()->whereKey($productId))
            ->first();

        abort_unless($product instanceof Product, 403, 'این محصول خارج از محدوده شماست.');

        return $product;
    }

    protected function resetRowInputs(): void
    {
        $this->rowPrices = [];
        $this->rowReferencePrices = [];
        $this->rowStocks = [];
        $this->rowCategories = [];
        $this->rowSkus = [];
    }

    protected function parseBulkPercentInput(string $raw): ?float
    {
        $percent = BulkPricePercentInput::parse($raw);

        if ($percent === null) {
            Notification::make()
                ->title('درصد نامعتبر است')
                ->body('مثال: 10 برای +۱۰٪، یا -9 برای −۹٪ (خط تیره لاتین).')
                ->warning()
                ->send();

            return null;
        }

        if ($percent <= -99 || $percent > 1000) {
            Notification::make()
                ->title('درصد خارج از محدوده است')
                ->body('بین ‎−۹۹ تا ۱۰۰۰ وارد کنید (صفر مجاز نیست).')
                ->warning()
                ->send();

            return null;
        }

        if (abs($percent) < 0.000_01) {
            Notification::make()
                ->title('درصد صفر مجاز نیست')
                ->warning()
                ->send();

            return null;
        }

        return $percent;
    }

    public function rendering(): void
    {
        foreach ($this->products as $product) {
            if (! array_key_exists($product->id, $this->rowPrices)) {
                $this->rowPrices[$product->id] = (int) $product->price;
            }
            if (! array_key_exists($product->id, $this->rowReferencePrices)) {
                $this->rowReferencePrices[$product->id] = $product->reference_price;
            }
            if (! array_key_exists($product->id, $this->rowStocks)) {
                $this->rowStocks[$product->id] = (int) $product->stock;
            }
            if (! array_key_exists($product->id, $this->rowCategories)) {
                $this->rowCategories[$product->id] = $product->category_id;
            }
            if (! array_key_exists($product->id, $this->rowSkus)) {
                $this->rowSkus[$product->id] = $product->sku ?? '';
            }
        }
    }
}
