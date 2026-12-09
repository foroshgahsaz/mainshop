<?php

namespace App\Livewire\Product;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Cart\CartService;
use App\Services\Cart\ProductCartEligibility;
use App\Services\Payment\PaymentGatewayCatalog;
use App\Services\Settings\SettingsService;
use App\Support\ShopLabels;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use RuntimeException;

class AddToCart extends Component
{
    #[Locked]
    public Product $product;

    public int $quantity = 1;

    public ?int $variantId = null;

    public ?string $selectedLabel = null;

    public ?int $selectedPrice = null;

    public ?int $comparePrice = null;

    public ?int $selectedStock = null;

    public function mount(): void
    {
        $this->product->load(['variants' => fn ($q) => $q->where('is_active', true)]);

        if ($this->product->variants->isEmpty()) {
            $this->selectedPrice = $this->product->effective_price;
            $this->comparePrice = $this->product->hasDiscount() ? $this->product->price : null;
            $this->selectedStock = $this->product->stock;

            return;
        }

        $first = $this->product->variants->first();
        $this->applyVariant(
            $first->id,
            $first->name,
            $first->effective_price,
            ($first->sale_price && $first->sale_price < $first->price) ? $first->price : null,
            $first->stock,
        );
    }

    #[On('variant-changed')]
    public function onVariantChanged(
        int $variantId,
        string $label,
        int $price,
        ?int $comparePrice = null,
        ?string $image = null,
        ?int $stock = null,
    ): void {
        $this->applyVariant($variantId, $label, $price, $comparePrice, $stock);

        if ($image) {
            $this->dispatch('product-image-changed', image: $image);
        }
    }

    public function incrementQuantity(): void
    {
        $this->quantity = min(99, $this->quantity + 1);
    }

    public function decrementQuantity(): void
    {
        $this->quantity = max(1, $this->quantity - 1);
    }

    protected function applyVariant(
        int $variantId,
        string $label,
        int $price,
        ?int $comparePrice,
        ?int $stock,
    ): void {
        $this->variantId = $variantId;
        $this->selectedLabel = $label;
        $this->selectedPrice = $price;
        $this->comparePrice = $comparePrice;
        $this->selectedStock = $stock;

        unset($this->cartAddAllowed);
    }

    protected function resolveSelectedVariant(): ?ProductVariant
    {
        if ($this->variantId === null) {
            return null;
        }

        return $this->product->variants->firstWhere('id', $this->variantId);
    }

    #[Computed]
    public function cartAddAllowed(): bool
    {
        $variant = $this->resolveSelectedVariant();

        return app(ProductCartEligibility::class)->allows($this->product, $variant);
    }

    public function add(CartService $cart): void
    {
        if (! $this->cartAddAllowed) {
            session()->flash('error', app(ProductCartEligibility::class)->denialMessage());

            return;
        }

        if (ShopLabels::shopPricesHidden()) {
            session()->flash('error', 'در حال حاضر خرید آنلاین غیرفعال است. لطفاً تماس بگیرید.');

            return;
        }

        if (ShopLabels::shopPurchaseDisabled()) {
            return;
        }

        try {
            $this->refreshPurchasableState();
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());

            return;
        }

        if ($this->product->isNotForSale()) {
            session()->flash('error', 'این محصول غیر قابل فروش است.');

            return;
        }

        $activeVariants = $this->product->variants->where('is_active', true)->values();
        if ($activeVariants->isNotEmpty() && ! $this->variantId) {
            session()->flash('error', 'لطفاً واریانت محصول را انتخاب کنید.');

            return;
        }

        if (($this->selectedStock ?? 0) < $this->quantity) {
            session()->flash('error', 'موجودی کافی نیست.');

            return;
        }

        try {
            $cart->add($this->product->id, $this->quantity, $this->variantId);
            $this->dispatch('cart-updated');
            $this->js('window.toggleCartSidebar && window.toggleCartSidebar(true)');
        } catch (ModelNotFoundException) {
            session()->flash('error', 'این محصول در فروشگاه یافت نشد.');
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
            $this->syncSelectedStockFromProduct();
        }
    }

    /** بارگذاری مجدد محصول از DB تا موجودی/فعال بودن کهنه نباشد. */
    protected function refreshPurchasableState(): void
    {
        $fresh = Product::query()->find($this->product->id);

        if (! $fresh) {
            throw new RuntimeException('این محصول در فروشگاه یافت نشد.');
        }

        if (! $fresh->is_active) {
            throw new RuntimeException('این محصول فعلاً قابل خرید نیست.');
        }

        $fresh->load(['variants' => fn ($q) => $q->where('is_active', true)]);
        $this->product = $fresh;
        $this->syncSelectedStockFromProduct();
    }

    protected function syncSelectedStockFromProduct(): void
    {
        if ($this->variantId) {
            $variant = $this->product->variants->firstWhere('id', $this->variantId);
            if (! $variant) {
                $this->variantId = null;
                $this->selectedLabel = null;
                $first = $this->product->variants->first();
                if ($first) {
                    $this->applyVariant(
                        $first->id,
                        $first->name,
                        $first->effective_price,
                        ($first->sale_price && $first->sale_price < $first->price) ? $first->price : null,
                        $first->stock,
                    );

                    return;
                }

                $this->selectedStock = (int) $this->product->stock;

                return;
            }

            $this->selectedStock = (int) $variant->stock;

            return;
        }

        $this->selectedStock = (int) $this->product->stock;
    }

    public function render(SettingsService $settings, PaymentGatewayCatalog $catalog)
    {
        $digipay = $settings->digipay();
        $showDigipayInstallmentPromo = ($digipay['enabled'] ?? false)
            && ($digipay['show_product_installment_promo'] ?? false);

        $site = $settings->site();

        return view('livewire.product.add-to-cart', [
            'showDigipayInstallmentPromo' => $showDigipayInstallmentPromo && ! ShopLabels::shopPricesHidden(),
            'digipayIconUrl' => $catalog->iconUrl('digipay'),
            'digipayInstallmentPromoText' => $digipay['product_installment_promo_text'] ?? '',
            'shopPricesHidden' => ShopLabels::shopPricesHidden(),
            'shopPurchaseDisabled' => ShopLabels::shopPurchaseDisabled(),
            'productNotForSale' => $this->product->isNotForSale(),
            'sitePhone' => is_string($site['phone'] ?? null) ? trim($site['phone']) : '',
        ]);
    }
}