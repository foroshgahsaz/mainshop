<?php

namespace App\Services\Cart;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class ProductCartEligibility
{
    public function minimumPriceToman(): int
    {
        return (int) config('shop.cart.min_price_toman', 2_000_000);
    }

    public function effectivePriceToman(Product $product, ?ProductVariant $variant = null): int
    {
        if ($variant !== null) {
            return (int) $variant->effective_price;
        }

        return (int) $product->effective_price;
    }

    public function isExempt(?User $user = null): bool
    {
        $user ??= Auth::user();

        return (bool) $user?->isAdmin();
    }

    public function allows(Product $product, ?ProductVariant $variant = null, ?User $user = null): bool
    {
        if ($this->isExempt($user)) {
            return true;
        }

        return $this->effectivePriceToman($product, $variant) >= $this->minimumPriceToman();
    }

    public function assertAllows(Product $product, ?ProductVariant $variant = null, ?User $user = null): void
    {
        if ($this->allows($product, $variant, $user)) {
            return;
        }

        throw new RuntimeException($this->denialMessage());
    }

    public function denialMessage(): string
    {
        $min = number_format($this->minimumPriceToman());

        return "افزودن به سبد برای محصولات زیر {$min} تومان امکان‌پذیر نیست.";
    }
}