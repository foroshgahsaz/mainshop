@extends('layouts.shop')

@section('title', ($page['hero_title'] ?? 'یلدا') . ' | ' . ($siteName ?? site_name()))
@section('body_class', 'listing-page yalda-page')

@section('meta')
    <x-seo-meta :seo="\App\Support\SeoPresenter::for(null, [
        'title' => ($page['hero_title'] ?? 'تخفیف‌های یلدا') . ' | ' . ($siteName ?? site_name()),
        'description' => $page['meta_description'] ?? ($page['hero_intro'] ?? ''),
        'url' => route('campaigns.yalda'),
    ])" />
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('shop/css/yalda.css') }}?v=1">
@endpush

@section('content')
@php
    $bandKey = $filters['discount_band'] ?? null;
    $minPercent = $filters['discount_min'] ?? null;
    $categoryId = $filters['category_id'] ?? null;
    $hasActiveFilters = $bandKey || $minPercent || $categoryId;
@endphp

<div class="max-w-site mx-auto px-4 md:px-6 py-6 md:py-10 yalda-page__inner">
    <nav class="listing-breadcrumb mb-4" aria-label="مسیر">
        <a href="{{ route('home') }}">صفحه اصلی</a>
        <span class="listing-breadcrumb__sep" aria-hidden="true">→</span>
        <span class="listing-breadcrumb__current">یلدا</span>
    </nav>

    <header class="yalda-hero mb-8">
        <div class="yalda-hero__content">
            @if(filled($page['badge_text'] ?? null))
                <p class="yalda-hero__badge">{{ $page['badge_text'] }}</p>
            @endif
            <h1 class="yalda-hero__title">{{ $page['hero_title'] ?? 'تخفیف‌های ویژه یلدا' }}</h1>
            @if(filled($page['hero_intro'] ?? null))
                <p class="yalda-hero__intro">{{ $page['hero_intro'] }}</p>
            @endif
            <a href="#yalda-products" class="yalda-hero__cta">{{ $page['cta_label'] ?? 'مشاهده تخفیف‌ها' }}</a>
        </div>
        @if($heroImageUrl ?? null)
            <div class="yalda-hero__media">
                <img src="{{ $heroImageUrl }}" alt="" class="yalda-hero__image" loading="eager" width="480" height="320">
            </div>
        @endif
    </header>

    <section class="yalda-filters" aria-labelledby="yalda-filters-title">
        <h2 id="yalda-filters-title" class="yalda-filters__title">فیلتر تخفیف</h2>

        <form action="{{ route('campaigns.yalda') }}" method="GET" class="yalda-filters__form" id="yalda-products">
            <div class="yalda-filters__group">
                <p class="yalda-filters__label">حداقل درصد تخفیف</p>
                <div class="yalda-chips" role="group" aria-label="حداقل درصد">
                    @php
                        $minBase = array_filter(['category_id' => $categoryId, 'discount_band' => $bandKey]);
                    @endphp
                    <a href="{{ route('campaigns.yalda', $minBase) }}"
                       class="yalda-chip @if(!$minPercent && !$bandKey) yalda-chip--active @endif">همه</a>
                    @foreach($minPercentChips as $chip)
                        @php
                            $chipQuery = array_merge($minBase, ['discount_min' => $chip]);
                            $chipActive = ! $bandKey && (int) $minPercent === (int) $chip;
                        @endphp
                        <a href="{{ route('campaigns.yalda', $chipQuery) }}"
                           class="yalda-chip @if($chipActive) yalda-chip--active @endif">از {{ $chip }}٪</a>
                    @endforeach
                </div>
            </div>

            <div class="yalda-filters__group">
                <p class="yalda-filters__label">بازهٔ تخفیف</p>
                <div class="yalda-chips" role="group" aria-label="بازه درصد">
                    @php
                        $bandBase = array_filter(['category_id' => $categoryId]);
                    @endphp
                    @foreach($discountBands as $band)
                        @php
                            $bandQuery = array_merge($bandBase, ['discount_band' => $band['key']]);
                            $bandActive = $bandKey === $band['key'];
                        @endphp
                        <a href="{{ route('campaigns.yalda', $bandQuery) }}"
                           class="yalda-chip yalda-chip--band @if($bandActive) yalda-chip--active @endif">{{ $band['label'] }}</a>
                    @endforeach
                </div>
                <p class="yalda-filters__hint">اگر بازه انتخاب شود، چیپ حداقل درصد نادیده گرفته می‌شود.</p>
            </div>

            @if($categories->isNotEmpty())
                <div class="yalda-filters__group">
                    <label class="yalda-filters__label" for="yalda-category">دسته‌بندی</label>
                    <select name="category_id" id="yalda-category" class="yalda-filters__select" onchange="this.form.submit()">
                        <option value="">همه دسته‌ها</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" @selected((int) $categoryId === (int) $cat->id)>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                    @if($bandKey)
                        <input type="hidden" name="discount_band" value="{{ $bandKey }}">
                    @elseif($minPercent)
                        <input type="hidden" name="discount_min" value="{{ $minPercent }}">
                    @endif
                </div>
            @endif
        </form>

        @if($hasActiveFilters)
            <p class="yalda-filters__count">
                {{ number_format($products->total()) }} محصول
                — <a href="{{ route('campaigns.yalda') }}" class="yalda-filters__clear">حذف فیلترها</a>
            </p>
        @else
            <p class="yalda-filters__count">{{ number_format($products->total()) }} محصول با تخفیف</p>
        @endif
    </section>

    @if($products->isEmpty())
        <div class="listing-empty">
            <h2 class="listing-empty__title">محصولی با این فیلترها یافت نشد</h2>
            <p class="listing-empty__text">فیلتر دیگری امتحان کنید یا همه تخفیف‌ها را ببینید.</p>
            <a href="{{ route('campaigns.yalda') }}" class="listing-empty__cta">نمایش همه تخفیف‌ها</a>
        </div>
    @else
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4 md:gap-5">
            @foreach($products as $product)
                <x-shop.product-card :product="$product" variant="clothing" section="product_listing" />
            @endforeach
        </div>
        <div class="listing-pagination">{{ $products->withQueryString()->links('shop.pagination') }}</div>
    @endif
</div>
@endsection