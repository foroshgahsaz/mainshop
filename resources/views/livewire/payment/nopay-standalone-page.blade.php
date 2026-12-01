@php
    $statusColors = [
        'ok' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'error' => 'bg-red-100 text-red-800 border-red-200',
        'pending' => 'bg-amber-100 text-amber-800 border-amber-200',
    ];
@endphp

<div class="shop-page-wrap">
    <div class="max-w-site mx-auto px-4 py-6 md:py-10">
        <nav class="flex items-center gap-2 text-xs text-gray-400 mb-6">
            <a href="{{ route('home') }}" class="hover:text-brand-green">خانه</a>
            <span>/</span>
            <span class="text-gray-600">پرداخت نوپی</span>
        </nav>

        @if (session('error'))
            <div class="mb-4 p-3 bg-red-50 text-red-700 rounded-xl text-sm max-w-2xl mx-auto">{{ session('error') }}</div>
        @endif

        @if ($awaitingLogin)
            <div class="max-w-md mx-auto cart-invoice p-6 text-center">
                <p class="text-gray-700 mb-4">برای پرداخت نوپی ابتدا وارد حساب کاربری شوید.</p>
                <p class="text-sm text-gray-400">پس از ورود، فرم پرداخت نمایش داده می‌شود.</p>
            </div>
        @else
            <div class="max-w-2xl mx-auto space-y-6">
                <div class="cart-invoice p-6">
                    <h1 class="text-lg font-bold text-gray-800 mb-2">پرداخت مستقیم نوپی</h1>
                    <p class="text-sm text-gray-500 mb-6 leading-relaxed">
                        مبلغ را به <strong>تومان</strong> وارد کنید. پس از «شروع اتصال» تمام مراحل رفت‌وبرگشت با سرور نوپی
                        <strong>روی همین صفحه</strong> نمایش داده می‌شود؛ سپس با تأیید شما به صفحه پرداخت هدایت می‌شوید.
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

                    <form wire:submit="pay" class="space-y-4 @if($flowComplete) opacity-75 pointer-events-none @endif">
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
                        </div>

                        <button
                            type="submit"
                            class="shop-btn-primary w-full justify-center"
                            wire:loading.attr="disabled"
                            @disabled(empty($userPhone))
                        >
                            <span wire:loading.remove wire:target="pay">شروع اتصال به نوپی</span>
                            <span wire:loading wire:target="pay">در حال اتصال به سرور…</span>
                        </button>
                    </form>

                    @if ($flowComplete)
                        <button type="button" wire:click="resetFlow" class="mt-3 text-sm text-gray-500 underline hover:text-brand-green">
                            پرداخت جدید با مبلغ دیگر
                        </button>
                    @endif
                </div>

                @if (count($flowSteps) > 0)
                    <div class="cart-invoice p-6">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                            <h2 class="text-base font-bold text-gray-800">گزارش مرحله‌به‌مرحله</h2>
                            @if ($orderTracking)
                                <p class="text-xs text-gray-500 dir-ltr">
                                    سفارش <span class="font-mono">{{ $orderTracking }}</span>
                                    @if ($paymentTracking)
                                        · پرداخت <span class="font-mono">{{ $paymentTracking }}</span>
                                    @endif
                                </p>
                            @endif
                        </div>

                        <ol class="space-y-3">
                            @foreach ($flowSteps as $index => $step)
                                @php
                                    $status = $step['status'] ?? 'ok';
                                    $badge = $statusColors[$status] ?? $statusColors['ok'];
                                @endphp
                                <li class="border border-gray-100 rounded-xl p-4 bg-gray-50/80">
                                    <div class="flex items-start gap-3">
                                        <span class="shrink-0 w-7 h-7 rounded-full bg-white border border-gray-200 flex items-center justify-center text-xs font-bold text-gray-600">
                                            {{ $index + 1 }}
                                        </span>
                                        <div class="flex-1 min-w-0">
                                            <div class="flex flex-wrap items-center gap-2 mb-1">
                                                <span class="font-medium text-gray-800 text-sm">{{ $step['label'] ?? '' }}</span>
                                                <span class="text-[10px] px-2 py-0.5 rounded-full border {{ $badge }}">{{ $status }}</span>
                                                <span class="text-[10px] text-gray-400 font-mono dir-ltr">{{ $step['at'] ?? '' }}</span>
                                            </div>
                                            @if (! empty($step['detail']))
                                                <details class="mt-2 text-xs">
                                                    <summary class="cursor-pointer text-brand-green hover:underline select-none">جزئیات فنی</summary>
                                                    <pre class="mt-2 p-3 bg-white border border-gray-200 rounded-lg overflow-x-auto dir-ltr text-left text-[11px] leading-relaxed text-gray-700">{{ json_encode($step['detail'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                                </details>
                                            @endif
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ol>

                        @if ($flowComplete && $redirectUrl)
                            <div class="mt-6 p-4 bg-emerald-50 border border-emerald-200 rounded-xl">
                                <p class="text-sm text-emerald-900 mb-2">هدایت مرورگر به صفحه پرداخت نوپی:</p>
                                <p class="text-xs font-mono dir-ltr break-all text-emerald-800 mb-4">{{ $redirectUrl }}</p>
                                <button type="button" wire:click="goToGateway" class="shop-btn-primary w-full justify-center">
                                    ورود به درگاه نوپی
                                </button>
                                <p class="text-[11px] text-emerald-700/80 mt-2">
                                    بعد از پرداخت، بازگشت به <code class="dir-ltr">/payment/callback/nopay</code> انجام می‌شود.
                                </p>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>