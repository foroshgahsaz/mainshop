@php
    use App\Support\ShopFormatter;

    $discount = ShopFormatter::discountPercent($product);
    $comparePrice = ShopFormatter::comparePrice($product);
    $image = ShopFormatter::productImageForSection($product, 'product_listing');
@endphp

<article class="yalda-product">
    <a href="{{ route('products.show', $product) }}" class="yalda-product__link">
        <div class="yalda-product__photo">
            @if($discount)
                <span class="yalda-product__sale-tag">{{ $discount }}٪ تخفیف</span>
            @endif
            <img src="{{ $image }}" alt="{{ $product->name }}" loading="lazy" class="yalda-product__img">
        </div>
        <div class="yalda-product__content">
            <div class="yalda-product__category">{{ $product->category?->name ?? $siteName ?? site_name() }}</div>
            <h3 class="yalda-product__title">{{ $product->name }}</h3>
            <div class="yalda-product__price-line">
                <x-shop.price
                    :amount="$product->effective_price"
                    :compare="$comparePrice"
                    inline
                />
            </div>
            <span class="yalda-product__cta">مشاهده محصول <span aria-hidden="true">←</span></span>
        </div>
    </a>
</article>