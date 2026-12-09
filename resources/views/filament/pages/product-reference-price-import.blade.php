<x-filament-panels::page>
    <div class="admin-order product-price-stock-update product-list-import" dir="rtl">
        <section class="ppu-card ppu-card--bulk">
            <header class="ppu-card__head">
                <span class="ppu-card__icon ppu-card__icon--bulk" aria-hidden="true">
                    <i class="fa-solid fa-file-excel"></i>
                </span>
                <div>
                    <h2 class="ppu-card__title">قیمت مرجع با کد کالا (SKU)</h2>
                    <p class="ppu-card__subtitle">
                        فقط <strong>قیمت مرجع</strong> به‌روز می‌شود — قیمت فروش سایت دست نخورده می‌ماند.
                        بعداً در «بروزرسانی قیمت» درصد روی مرجع بزنید تا قیمت فروش محاسبه شود.
                    </p>
                </div>
            </header>

            <div class="ppu-bulk-hint">
                <p>ستون‌ها: <strong>کد کالا</strong> + <strong>قیمت مرجع</strong> (تومان، مثل اکسل لیست محصول).</p>
                <p>محصول باید از قبل با همان SKU وجود داشته باشد.</p>
            </div>

            <div class="pli-upload">
                <input
                    type="file"
                    wire:model="importFile"
                    accept=".xlsx,.xls,.csv,.txt"
                    class="ppu-file-input"
                >
            </div>

            <div class="pli-actions">
                <x-filament::button
                    color="primary"
                    icon="heroicon-o-arrow-up-tray"
                    wire:click="importReferencePrices"
                    wire:loading.attr="disabled"
                    wire:target="importFile,importReferencePrices"
                >
                    بارگذاری و ذخیره قیمت مرجع
                </x-filament::button>
                <a
                    href="{{ route('filament.admin.product-reference-price-import.template') }}"
                    class="pli-template-btn"
                    download
                >
                    دانلود نمونه اکسل
                </a>
            </div>
        </section>
    </div>

    @push('styles')
        @once
            <link rel="stylesheet" href="{{ asset('css/product-price-stock-update.css') }}?v={{ @filemtime(public_path('css/product-price-stock-update.css')) ?: 0 }}">
            <link rel="stylesheet" href="{{ asset('css/product-list-import.css') }}?v={{ @filemtime(public_path('css/product-list-import.css')) ?: 0 }}">
        @endonce
    @endpush
</x-filament-panels::page>