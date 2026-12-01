<div class="shop-page-wrap">
    <div class="max-w-site mx-auto px-4 py-6 md:py-10">
        <nav class="flex items-center gap-2 text-xs text-gray-400 mb-6">
            <a href="{{ route('home') }}" class="hover:text-brand-green">خانه</a>
            <span>/</span>
            <span class="text-gray-600">پرداخت نوپی</span>
        </nav>

        @if (session('error'))
            <div class="mb-4 p-3 bg-red-50 text-red-700 rounded-xl text-sm">{{ session('error') }}</div>
        @endif

        @if ($awaitingLogin)
            <div class="max-w-md mx-auto cart-invoice p-6 text-center">
                <p class="text-gray-700 mb-4">برای پرداخت نوپی ابتدا وارد حساب کاربری شوید.</p>
                <p class="text-sm text-gray-400">پس از ورود، فرم پرداخت نمایش داده می‌شود.</p>
            </div>
        @else
            <div class="max-w-md mx-auto cart-invoice p-6">
                <h1 class="text-lg font-bold text-gray-800 mb-2">پرداخت مستقیم نوپی</h1>
                <p class="text-sm text-gray-500 mb-6 leading-relaxed">
                    مبلغ را به <strong>تومان</strong> وارد کنید. پس از تأیید، به درگاه نوپی هدایت می‌شوید.
                    این مسیر جدا از سبد خرید است و برای تست یا تسویهٔ مستقیم استفاده می‌شود.
                </p>

                @if (empty($userPhone))
                    <div class="mb-4 p-3 bg-amber-50 text-amber-800 rounded-xl text-sm">
                        شماره موبایل حساب تکمیل نشده است.
                        <a href="{{ route('account.profile') }}" class="text-brand-green font-medium underline">پروفایل</a>
                    </div>
                @else
                    <p class="text-sm text-gray-600 mb-4">
                        موبایل پرداخت‌کننده:
                        <span class="font-mono dir-ltr inline-block">{{ $userPhone }}</span>
                    </p>
                @endif

                <form wire:submit="pay" class="space-y-4">
                    <div>
                        <label for="nopay-amount" class="block text-sm font-medium text-gray-700 mb-1">مبلغ (تومان)</label>
                        <input
                            id="nopay-amount"
                            type="number"
                            inputmode="numeric"
                            min="{{ $minAmount }}"
                            max="{{ $maxAmount }}"
                            wire:model="amount"
                            class="w-full rounded-xl border border-gray-200 px-4 py-3 text-left dir-ltr focus:border-brand-green focus:ring-brand-green"
                            placeholder="{{ number_format($minAmount) }}"
                            required
                        />
                        @error('amount')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-gray-400">
                            از {{ number_format($minAmount) }} تا {{ number_format($maxAmount) }} تومان
                        </p>
                    </div>

                    <button
                        type="submit"
                        class="shop-btn-primary w-full justify-center"
                        wire:loading.attr="disabled"
                        @disabled(empty($userPhone))
                    >
                        <span wire:loading.remove wire:target="pay">ادامه و پرداخت در نوپی</span>
                        <span wire:loading wire:target="pay">در حال اتصال…</span>
                    </button>
                </form>
            </div>
        @endif
    </div>
</div>