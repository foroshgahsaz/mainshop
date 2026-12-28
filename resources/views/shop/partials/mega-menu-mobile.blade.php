@php
    $megaMenu = $megaMenu ?? ['has_families' => false, 'families' => []];
    $megaFamilies = $megaMenu['families'] ?? [];
    $hasMegaFamilies = !empty($megaMenu['has_families']) && $megaFamilies !== [];
@endphp

@if($hasMegaFamilies)
    @include('shop.partials.mobile-mega-split', ['megaFamilies' => $megaFamilies])
@else
    <div id="mobileMegaMenu" class="hidden shop-mobile-accordion-panel shop-mobile-accordion-panel--mega">
      <a href="{{ route('products.index') }}" class="py-1 hover:text-brand-green font-bold">همه محصولات</a>
      @foreach(($navCategories ?? collect()) as $cat)
        <a href="{{ route('categories.show', $cat) }}" class="py-1 hover:text-brand-green">{{ $cat->name }}</a>
        @foreach($cat->children as $child)
          <a href="{{ route('categories.show', $child) }}" class="py-1 pr-3 hover:text-brand-green">— {{ $child->name }}</a>
        @endforeach
      @endforeach
    </div>
@endif
