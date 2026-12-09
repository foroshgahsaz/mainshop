<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('css/rep-order-wizard.css') }}?v={{ filemtime(public_path('css/rep-order-wizard.css')) }}">

    <div class="rep-beta-inquiry-page">
        <div class="rep-beta-inquiry-hero">
            <div class="rep-beta-inquiry-hero__glow" aria-hidden="true"></div>
            <div class="rep-beta-inquiry-hero__content">
                <span class="rep-beta-inquiry-hero__badge">بانک رفاه · بستر بتا</span>
                <h1 class="rep-beta-inquiry-hero__title">استعلام اعتبار خریدار</h1>
                <p class="rep-beta-inquiry-hero__lead">
                    کد ملی مشتری را وارد کنید تا مانند جریان رسمی API، وضعیت اعتبار و سقف قابل استفاده نمایش داده شود.
                    به‌زودی استعلام <strong>باجت</strong> و سایر درگاه‌ها در همین بخش «امکانات» اضافه می‌شود.
                </p>
            </div>
        </div>

        <div class="rep-beta-inquiry-shell">
            <div class="rep-beta-inquiry-card">
                <div class="rep-beta-inquiry-card__icon" aria-hidden="true">
                    <svg viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <rect x="4" y="10" width="40" height="28" rx="6" stroke="currentColor" stroke-width="2"/>
                        <path d="M4 18h40" stroke="currentColor" stroke-width="2"/>
                        <circle cx="14" cy="30" r="3" fill="currentColor"/>
                    </svg>
                </div>
                <label class="rep-field rep-beta-inquiry-card__field">
                    <span class="rep-field__label">کد ملی خریدار</span>
                    <input type="text"
                           inputmode="numeric"
                           maxlength="10"
                           dir="ltr"
                           wire:model="nationalCode"
                           class="rep-field__input rep-beta-inquiry-card__input"
                           placeholder="۰۰۱۲۳۴۵۶۷۸"
                           autocomplete="off"
                           @keydown.enter.prevent="$wire.runInquiry()">
                </label>
                @error('nationalCode')
                    <p class="rep-wizard-error">{{ $message }}</p>
                @enderror
                <button type="button"
                        class="rep-btn-primary rep-beta-inquiry-card__submit"
                        wire:click="runInquiry"
                        wire:loading.attr="disabled"
                        wire:target="runInquiry">
                    <span wire:loading.remove wire:target="runInquiry">دریافت استعلام</span>
                    <span wire:loading wire:target="runInquiry">در حال ارتباط با بتا…</span>
                </button>
            </div>

            @if ($inquiryRows !== [])
                <div class="rep-beta-inquiry-result" role="region" aria-label="نتیجه استعلام">
                    <h2 class="rep-beta-inquiry-result__title">نتیجه استعلام</h2>
                    <dl class="rep-beta-inquiry-result__grid">
                            @foreach ($inquiryRows as $row)
                            <div class="rep-beta-inquiry-result__row" data-kind="{{ $row['kind'] ?? '' }}">
                                <dt>{{ $row['label'] }}</dt>
                                <dd dir="ltr">{{ $row['value'] }}</dd>
                            </div>
                            @endforeach
                    </dl>
                </div>
            @elseif (! $loading)
                <p class="rep-beta-inquiry-empty">پس از وارد کردن کد ملی، دکمه دریافت استعلام را بزنید.</p>
            @endif
        </div>
    </div>
</x-filament-panels::page>