@extends('layouts.shop')

@section('title', ($page['offers_title'] ?? 'یلدا') . ' | ' . ($siteName ?? site_name()))
@section('body_class', 'yalda-page')

@section('meta')
    <x-seo-meta :seo="\App\Support\SeoPresenter::for(null, [
        'title' => ($page['offers_title'] ?? 'جشنواره یلدا') . ' | ' . ($siteName ?? site_name()),
        'description' => $page['meta_description'] ?? ($page['hero_intro'] ?? ''),
        'url' => route('campaigns.yalda'),
    ])" />
@endsection

@push('styles')
    <link rel="stylesheet" href="{{ asset('shop/css/yalda.css') }}?v=2">
@endpush

@section('content')
@php
    $bandKey = $filters['discount_band'] ?? null;
    $minPercent = $filters['discount_min'] ?? null;
    $categoryId = $filters['category_id'] ?? null;
    $promoChips = [10, 20, 30];
    $filterBase = array_filter(['category_id' => $categoryId]);
@endphp

@if(!empty($page['announcement_enabled']))
    <div class="yalda-announcement" role="note">
        <span>✦ {{ $page['announcement_text'] ?? '' }}</span>
        @if(filled($page['announcement_highlight'] ?? null))
            <strong>{{ $page['announcement_highlight'] }}</strong>
        @endif
        <span>✦</span>
    </div>
@endif

<section class="yalda-hero">
    <div class="yalda-hero__inner">
        <div class="yalda-hero__copy">
            @if(filled($page['season_label'] ?? null))
                <span class="yalda-season-label"><i aria-hidden="true"></i> {{ $page['season_label'] }}</span>
            @endif
            <h1 class="yalda-hero__title">
                {{ $page['hero_line_1'] ?? '' }}<br>
                {{ $page['hero_line_2_prefix'] ?? '' }}
                <em>{{ $page['hero_line_2_highlight'] ?? 'یلدا' }}</em>
            </h1>
            @if(filled($page['hero_intro'] ?? null))
                <p class="yalda-hero__desc">{{ $page['hero_intro'] }}</p>
            @endif
            <div class="yalda-hero__actions">
                <a class="yalda-gold-btn" href="#offers">{{ $page['hero_cta_primary'] ?? 'کشف پیشنهادهای ویژه' }} <span aria-hidden="true">←</span></a>
                <a class="yalda-ghost-btn" href="{{ route('products.index') }}">{{ $page['hero_cta_secondary'] ?? 'گشت‌وگذار در فروشگاه' }}</a>
            </div>
            @if(filled($page['hero_note'] ?? null))
                <p class="yalda-hero__note"><span aria-hidden="true">✧</span> {{ $page['hero_note'] }} <b>{{ $siteName ?? site_name() }}</b></p>
            @endif
        </div>
        <div class="yalda-stage" aria-hidden="true">
            <div class="yalda-halo"></div>
            <span class="yalda-leaf yalda-leaf--1">❧</span>
            <span class="yalda-leaf yalda-leaf--2">❧</span>
            <div class="yalda-platter">
                <div class="yalda-platter__center">شبِ یلدا<small>CHINI BAZAR · {{ now()->format('Y') }}</small></div>
            </div>
            <div class="yalda-pomegranate"></div>
            <div class="yalda-watermelon"></div>
            <span class="yalda-star yalda-star--a">✦</span>
            <span class="yalda-star yalda-star--b">✧</span>
            <span class="yalda-star yalda-star--c">✦</span>
            <div class="yalda-float-tag"><b>YALDA</b>جشن زیبایی و خاطره</div>
        </div>
    </div>
</section>

<section class="yalda-benefits" aria-label="مزایا">
    <div class="yalda-benefit-row">
        <div class="yalda-benefit"><span class="yalda-benefit__icon">✧</span><div><b>انتخاب‌های چشم‌نواز</b><small>برای میزهای به‌یادماندنی</small></div></div>
        <div class="yalda-benefit"><span class="yalda-benefit__icon">♧</span><div><b>خرید مطمئن</b><small>تجربه خرید از {{ $siteName ?? site_name() }}</small></div></div>
        <div class="yalda-benefit"><span class="yalda-benefit__icon">⌁</span><div><b>تنوع محصولات</b><small>چینی، بلور و پذیرایی</small></div></div>
        <div class="yalda-benefit"><span class="yalda-benefit__icon">♡</span><div><b>پشتیبانی همراه شما</b><small>از انتخاب تا خرید</small></div></div>
    </div>
</section>

<section class="yalda-section" id="offers">
    <div class="yalda-section-heading">
        @if(filled($page['offers_overline'] ?? null))
            <span class="yalda-overline">{{ $page['offers_overline'] }}</span>
        @endif
        <h2>{{ $page['offers_title'] ?? 'درخششِ یلدا، روی میز شما' }}</h2>
        @if(filled($page['offers_subtitle'] ?? null))
            <p>{{ $page['offers_subtitle'] }}</p>
        @endif
        <div class="yalda-heading-ornament" aria-hidden="true">✦</div>
    </div>

    <div class="yalda-promo">
        <div class="yalda-promo__title">
            {{ $page['promo_title'] ?? 'منتخب جشنواره یلدا' }}
            @if(filled($page['promo_subtitle'] ?? null))
                <span>{{ $page['promo_subtitle'] }}</span>
            @endif
        </div>
        <div class="yalda-promo__controls">
            <div class="yalda-filters" role="group" aria-label="فیلتر درصد تخفیف">
                @php
                    $allQuery = $filterBase;
                    if ($bandKey) {
                        $allQuery['discount_band'] = $bandKey;
                    }
                @endphp
                <a href="{{ route('campaigns.yalda', $allQuery) }}"
                   class="yalda-filter @if(!$minPercent && !$bandKey) yalda-filter--active @endif">همه محصولات</a>
                @foreach($promoChips as $chip)
                    @php
                        $chipQuery = array_merge($filterBase, ['discount_min' => $chip]);
                        $chipActive = ! $bandKey && (int) $minPercent === (int) $chip;
                    @endphp
                    <a href="{{ route('campaigns.yalda', $chipQuery) }}"
                       class="yalda-filter @if($chipActive) yalda-filter--active @endif">{{ $chip }}٪ به بالا</a>
                @endforeach
            </div>
            @if($categories->isNotEmpty())
                <form action="{{ route('campaigns.yalda') }}" method="GET" class="yalda-sort-form">
                    @if($bandKey)
                        <input type="hidden" name="discount_band" value="{{ $bandKey }}">
                    @elseif($minPercent)
                        <input type="hidden" name="discount_min" value="{{ $minPercent }}">
                    @endif
                    <select class="yalda-sort" name="category_id" aria-label="دسته‌بندی" onchange="this.form.submit()">
                        <option value="">همه دسته‌بندی‌ها</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id }}" @selected((int) $categoryId === (int) $cat->id)>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>
    </div>

    @if(($discountBands ?? []) !== [])
        <div class="yalda-bands">
            <span class="yalda-bands__label">بازهٔ دقیق:</span>
            @foreach($discountBands as $band)
                @php
                    $bandQuery = array_merge($filterBase, ['discount_band' => $band['key']]);
                    $bandActive = $bandKey === $band['key'];
                @endphp
                <a href="{{ route('campaigns.yalda', $bandQuery) }}"
                   class="yalda-filter yalda-filter--band @if($bandActive) yalda-filter--active @endif">{{ $band['label'] }}</a>
            @endforeach
        </div>
    @endif

    <p class="yalda-results-meta">
        {{ number_format($products->total()) }} محصول
        @if($bandKey || $minPercent || $categoryId)
            — <a href="{{ route('campaigns.yalda') }}">حذف فیلترها</a>
        @endif
    </p>

    @if($products->isEmpty())
        <p class="yalda-empty">محصولی با این فیلتر پیدا نشد.</p>
    @else
        <div class="yalda-products">
            @foreach($products as $product)
                @include('campaigns.partials.yalda-product-card', ['product' => $product])
            @endforeach
        </div>
        <div class="yalda-pagination">{{ $products->withQueryString()->links('shop.pagination') }}</div>
    @endif
</section>
@endsection