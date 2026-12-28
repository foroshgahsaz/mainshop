@php
    use App\Support\ShopFormatter;

    $megaMenu = $megaMenu ?? ['has_families' => false, 'families' => []];
    $searchPopup = $searchPopup ?? [];
    $popularSearches = app(\App\Services\Settings\SearchPopupSettingsService::class)->popularSearchLinks();
    $searchPlaceholder = $searchPopup['placeholder'] ?? ('جستجو در تمام محصولات '.site_name().'...');
    $showSearchCategories = (bool) ($searchPopup['show_categories'] ?? true);
    $searchBanner = $searchPopup['banner'] ?? [];
    $bannerEnabled = (bool) ($searchBanner['enabled'] ?? false);
    $bannerImage = filled($searchBanner['image'] ?? null)
        ? ShopFormatter::storageImageUrl($searchBanner['image'])
        : null;
@endphp

<!-- MEGA MENU backdrop + panel (desktop) -->
<div id="megaMenuBackdrop" class="shop-mega-backdrop"></div>
<div id="megaMenuBox"
     class="shop-mega-menu fixed right-0 left-0 w-screen bg-white border-t border-gray-100 shadow-lg {{ !empty($megaMenu['has_families']) ? 'shop-mega-menu--families' : '' }}"
     aria-hidden="true"
     data-mega-menu-url="{{ route('shop.mega-menu') }}">
  <div class="max-w-site mx-auto px-4 md:px-6 py-6" data-mega-menu-desktop>
    @include('shop.partials.mega-menu-fallback')
  </div>
</div>

<!-- SEARCH MODAL -->
<div id="searchModal"
     class="search-modal"
     aria-hidden="true"
     data-suggest-url="{{ route('shop.search.suggest') }}"
     data-min-chars="3">
  <div class="search-modal__panel">
    <div class="search-modal__header">
      <button type="button" class="search-modal__close" onclick="toggleSearchModal(false)" aria-label="بستن">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
          <path d="M5 12h14M12 5l7 7-7 7"/>
        </svg>
      </button>
      <form action="{{ route('products.index') }}" method="GET" class="search-modal__form flex-1" id="searchModalForm">
        <input type="text"
               name="search"
               id="searchModalInput"
               value="{{ request('search') }}"
               class="search-modal__input"
               placeholder="{{ $searchPlaceholder }}"
               autocomplete="off"
               aria-autocomplete="list"
               aria-controls="searchModalLiveResults">
        <svg class="search-modal__icon w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
          <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
        </svg>
      </form>
    </div>

    <div class="search-modal__body">
      <div id="searchModalLiveResults" class="search-modal__live hidden" aria-live="polite"></div>

      <div id="searchModalDefaultContent" class="search-modal__default">
        @if(count($popularSearches) > 0)
          <div>
            <p class="search-modal__section-title">
              <svg class="w-3.5 h-3.5 text-orange-500" fill="currentColor" viewBox="0 0 24 24">
                <path d="M12 23c-1.1 0-2-.9-2-2h4c0 1.1-.9 2-2 2zm6-6H6V9c0-3.31 2.69-6 6-6s6 2.69 6 6v8z"/>
              </svg>
              جستجوهای پر تکرار
            </p>
            <div class="search-modal__tags">
              @foreach($popularSearches as $item)
                <a href="{{ $item['url'] }}"
                   class="search-modal__tag"
                   onclick="toggleSearchModal(false)">{{ $item['term'] }}</a>
              @endforeach
            </div>
          </div>
        @endif

        @if($bannerEnabled)
          <div class="search-modal__promo @if($bannerImage) search-modal__promo--image @endif">
            @if($bannerImage)
              <img src="{{ $bannerImage }}" alt="" class="search-modal__promo-img" loading="lazy">
            @endif
            <div class="search-modal__promo-content">
              @if(filled($searchBanner['subtitle'] ?? null))
                <p class="search-modal__promo-text">{{ $searchBanner['subtitle'] }}</p>
              @endif
              @if(filled($searchBanner['title'] ?? null))
                <p class="search-modal__promo-title">{{ $searchBanner['title'] }}</p>
              @endif
            </div>
            @if(filled($searchBanner['link'] ?? null))
              <a href="{{ $searchBanner['link'] }}"
                 class="search-modal__promo-btn"
                 onclick="toggleSearchModal(false)">{{ $searchBanner['button_text'] ?? 'مشاهده' }}</a>
            @endif
          </div>
        @endif

        @if($showSearchCategories && ($searchCategories ?? collect())->isNotEmpty())
          <div>
            <p class="search-modal__section-title">
              <svg class="w-3.5 h-3.5 text-brand-green" fill="currentColor" viewBox="0 0 24 24">
                <path d="M4 4h7v7H4V4zm9 0h7v7h-7V4zM4 13h7v7H4v-7zm9 0h7v7h-7v-7z"/>
              </svg>
              دسته‌بندی‌ها
            </p>
            <div class="search-modal__categories">
              @foreach($searchCategories->take(6) as $cat)
                <a href="{{ route('categories.show', $cat) }}" class="search-modal__category" onclick="toggleSearchModal(false)">
                  <span class="search-modal__category-icon">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                      <path d="M4 7h16M4 12h10M4 17h6"/>
                    </svg>
                  </span>
                  {{ $cat->name }}
                </a>
              @endforeach
            </div>
          </div>
        @endif
      </div>
    </div>
  </div>
</div>
