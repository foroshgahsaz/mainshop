<div class="product-buy-box p-4 md:p-5">
    <div class="product-buy-box__seller">
        <div><span class="text-gray-500">فروشنده:</span> <strong class="text-gray-800 mr-1">{{ site_name() }}</strong></div>
        <span class="text-brand-green text-[11px] font-bold bg-emerald-50 px-2 py-1 rounded-lg">عملکرد عالی</span>
    </div>
    @livewire('product.add-to-cart', ['product' => $product], key('product-add-'.$product->id))
    <div class="mt-3">
        @livewire('product.toggle-wishlist', ['product' => $product], key('wishlist-'.$product->id))
    </div>
</div>
