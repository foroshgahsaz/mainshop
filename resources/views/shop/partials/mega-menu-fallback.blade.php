@php
    $megaMenu = $megaMenu ?? ['has_families' => false, 'families' => []];
    $megaFamilies = $megaMenu['families'] ?? [];
    $navCategories = $navCategories ?? collect();
@endphp

<nav class="shop-mega-fallback" aria-label="دسته‌بندی محصولات" data-mega-menu-fallback>
    <a href="{{ route('products.index') }}">همه محصولات</a>
    @if(!empty($megaMenu['has_families']) && $megaFamilies !== [])
        @foreach($megaFamilies as $family)
            <a href="{{ $family['all_products_url'] }}">{{ $family['name'] }}</a>
            @foreach($family['columns'] ?? [] as $column)
                <a href="{{ $column['url'] }}">{{ $column['title'] }}</a>
            @endforeach
        @endforeach
    @else
        @foreach($navCategories as $cat)
            <a href="{{ route('categories.show', $cat) }}">{{ $cat->name }}</a>
            @foreach($cat->children as $child)
                <a href="{{ route('categories.show', $child) }}">{{ $child->name }}</a>
            @endforeach
        @endforeach
    @endif
</nav>
