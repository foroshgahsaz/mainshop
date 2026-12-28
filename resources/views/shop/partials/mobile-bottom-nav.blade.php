@php
    $isHome = request()->routeIs('home');
    $isAccount = request()->routeIs('account.*', 'login', 'register');
@endphp

<nav class="mobile-bottom-nav md:hidden" aria-label="منوی پایین موبایل">
    <div class="mobile-bottom-nav__inner">
        <a href="{{ route('home') }}"
           class="mobile-bottom-nav__item {{ $isHome ? 'is-active' : '' }}"
           @if ($isHome) aria-current="page" @endif>
            <span class="mobile-bottom-nav__icon" aria-hidden="true">
                @if ($isHome)
                    <svg class="w-6 h-6" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8h5z" />
                    </svg>
                @else
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 9.75 12 3l9 6.75V19.5a1.5 1.5 0 0 1-1.5 1.5H15v-6.75h-4.5V21H4.5A1.5 1.5 0 0 1 3 19.5V9.75Z" />
                    </svg>
                @endif
            </span>
            <span class="mobile-bottom-nav__label">خانه</span>
        </a>

        <button type="button"
                class="mobile-bottom-nav__item mobile-bottom-nav__item--categories"
                data-open-mobile-menu
                onclick="toggleElement('mobileMenu', true)"
                aria-label="دسته‌بندی"
                aria-controls="mobileMenu"
                aria-expanded="false">
            <span class="mobile-bottom-nav__icon mobile-bottom-nav__icon--categories" aria-hidden="true">
                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <rect x="3" y="3" width="8.5" height="8.5" rx="2.25" fill="currentColor" fill-opacity="0.35"/>
                    <rect x="12.5" y="3" width="8.5" height="8.5" rx="2.25" fill="currentColor"/>
                    <rect x="3" y="12.5" width="8.5" height="8.5" rx="2.25" fill="currentColor"/>
                    <rect x="12.5" y="12.5" width="8.5" height="8.5" rx="2.25" fill="currentColor" fill-opacity="0.35"/>
                </svg>
            </span>
            <span class="mobile-bottom-nav__label">دسته‌بندی</span>
        </button>

        <button type="button"
                class="mobile-bottom-nav__item"
                onclick="toggleSearchModal(true)"
                aria-label="جستجو">
            <span class="mobile-bottom-nav__icon" aria-hidden="true">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <circle cx="11" cy="11" r="7" />
                    <path stroke-linecap="round" d="m20 20-3.5-3.5" />
                </svg>
            </span>
            <span class="mobile-bottom-nav__label">جستجو</span>
        </button>

        @php $cartCount = app(\App\Services\Cart\CartService::class)->count(); @endphp
        <button type="button"
                data-open-cart
                class="mobile-bottom-nav__item"
                aria-label="سبد خرید">
            <span class="mobile-bottom-nav__icon mobile-bottom-nav__icon--cart" aria-hidden="true">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25h9.75m-9.75 0a2.25 2.25 0 0 0-2.25 2.25v.75a2.25 2.25 0 0 0 2.25 2.25h9.75a2.25 2.25 0 0 0 2.25-2.25v-.75a2.25 2.25 0 0 0-2.25-2.25m-9.75 0V9.75A2.25 2.25 0 0 1 9.75 7.5h4.5A2.25 2.25 0 0 1 16.5 9.75v4.5" />
                </svg>
                <span class="mobile-bottom-nav__badge" data-cart-badge @if ($cartCount < 1) hidden @endif>{{ $cartCount > 0 ? $cartCount : '' }}</span>
            </span>
            <span class="mobile-bottom-nav__label">سبد خرید</span>
        </button>

        @auth
            <a href="{{ route('account.dashboard') }}"
               class="mobile-bottom-nav__item {{ $isAccount ? 'is-active' : '' }}"
               @if ($isAccount) aria-current="page" @endif>
                <span class="mobile-bottom-nav__icon" aria-hidden="true">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                        <circle cx="12" cy="7" r="4" />
                    </svg>
                </span>
                <span class="mobile-bottom-nav__label">حساب کاربری</span>
            </a>
        @else
            <button type="button"
                    data-open-login
                    class="mobile-bottom-nav__item"
                    aria-label="ورود / حساب کاربری">
                <span class="mobile-bottom-nav__icon" aria-hidden="true">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                        <circle cx="12" cy="7" r="4" />
                    </svg>
                </span>
                <span class="mobile-bottom-nav__label">حساب کاربری</span>
            </button>
        @endauth
    </div>
</nav>
