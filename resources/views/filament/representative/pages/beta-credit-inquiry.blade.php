<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('css/rep-order-wizard.css') }}?v={{ filemtime(public_path('css/rep-order-wizard.css')) }}">

    <section class="rep-wizard-panel rep-features-tool">
        <header class="rep-wizard-header">
            <h2 class="rep-wizard-title">استعلام اعتبار بتا (رفاه)</h2>
            <p class="rep-wizard-hint">
                کد ملی خریدار را وارد کنید تا مانند جریان مستند بتا، وضعیت اعتبار نمایش داده شود. (بعداً استعلام باجت و سایر سرویس‌ها در همین بخش اضافه می‌شود.)
            </p>
        </header>

        <div class="rep-features-tool__form">
            <label class="rep-field rep-field--grow">
                <span class="rep-field__label">کد ملی</span>
                <input type="text"
                       inputmode="numeric"
                       maxlength="10"
                       dir="ltr"
                       wire:model="nationalCode"
                       class="rep-field__input"
                       placeholder="۰۰۱۲۳۴۵۶۷۸"
                       autocomplete="off">
            </label>
            @error('nationalCode') <p class="rep-wizard-error">{{ $message }}</p> @enderror

            <button type="button"
                    class="rep-btn-primary"
                    wire:click="runInquiry"
                    wire:loading.attr="disabled"
                    wire:target="runInquiry">
                <span wire:loading.remove wire:target="runInquiry">دریافت استعلام</span>
                <span wire:loading wire:target="runInquiry">در حال استعلام…</span>
            </button>
        </div>

        @if ($inquiryRows !== [])
            <dl class="rep-beta-inquiry-rows rep-features-tool__result">
                @foreach ($inquiryRows as $row)
                    <div>
                        <dt>{{ $row['label'] }}</dt>
                        <dd dir="ltr">{{ $row['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
    </section>
</x-filament-panels::page>