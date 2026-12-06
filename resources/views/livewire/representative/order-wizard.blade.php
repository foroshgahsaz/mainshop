@php
    $wizardSteps = $this->visibleWizardSteps;
    $wizardStepKeys = array_keys($wizardSteps);
    $activeStepIndex = array_search($step, $wizardStepKeys, true);
    $catalogTrail = $this->catalogSelectionSummary;
    $repWizardBusyTargets = implode(',', [
        'goToStep',
        'selectCustomer',
        'selectCategory',
        'goBackInCategory',
        'selectFamily',
        'selectPlant',
        'selectBrand',
        'selectTemplate',
        'selectProductBrand',
        'addProduct',
        'removeItem',
        'incrementLineQuantity',
        'decrementLineQuantity',
        'refreshReviewTotals',
        'finishDraft',
        'finishDraftAndPayCash',
        'applyCoupon',
        'removeCoupon',
        'gotoPage',
        'nextPage',
        'previousPage',
        'runBetaWizardInquiry',
        'confirmBetaWizardModal',
        'confirmDarikWizardModal',
        'openBetaWizardModal',
        'openDarikWizardModal',
    ]);
@endphp
<div @class([
        'rep-order-wizard',
        'rep-order-wizard--review' => $step === 'review',
        'rep-order-wizard--product' => $step === 'product',
    ])
     @rep-product-images-modal-closed.window="document.documentElement.classList.remove('rep-modal-open')">
    <nav class="rep-wizard-stepper" aria-label="مراحل سفارش">
        @foreach ($wizardSteps as $key => $label)
            @php
                $stepIndex = array_search($key, $wizardStepKeys, true);
                $isStepActive = $step === $key;
                $isStepComplete = $activeStepIndex !== false && $stepIndex !== false && $stepIndex < $activeStepIndex;
            @endphp
            <button type="button"
                    wire:click="goToStep('{{ $key }}')"
                    wire:loading.attr="disabled"
                    wire:target="{{ $repWizardBusyTargets }}"
                    @disabled($key !== 'customer' && $orderId === null)
                    class="rep-wizard-stepper__item {{ $isStepActive ? 'is-active' : '' }} {{ $isStepComplete ? 'is-complete' : '' }}"
                    @if ($isStepActive) aria-current="step" @endif>
                <span class="rep-wizard-stepper__label">{{ $label }}</span>
            </button>
        @endforeach
    </nav>

    <div @class([
        'rep-wizard-stage',
        'rep-wizard-stage--products' => $step === 'product',
        'rep-wizard-stage--review' => $step === 'review',
    ])
         wire:loading.class="rep-wizard-stage--busy"
         wire:target="{{ $repWizardBusyTargets }}">
    @if ($step === 'customer')
        <section class="rep-wizard-panel">
            <header class="rep-wizard-header">
                <h2 class="rep-wizard-title">انتخاب مشتری</h2>
                <p class="rep-wizard-hint">حداکثر ۵۰ مشتری اخیر نمایش داده می‌شود. در صورت نیاز از منوی «مشتریان» شخص جدید ثبت کنید.</p>
            </header>
            <div class="rep-wizard-panel__body">
            <ul class="rep-plan-list" role="list">
                @forelse ($this->customers as $customer)
                    <li>
                        <button type="button"
                                class="rep-plan-row"
                                wire:click="selectCustomer({{ $customer->id }})"
                                wire:loading.attr="disabled"
                                wire:target="{{ $repWizardBusyTargets }}">
                            <span class="rep-plan-row__icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            </span>
                            <span class="rep-plan-row__body">
                                <span class="rep-plan-row__title">{{ $customer->name }}</span>
                                <span class="rep-plan-row__meta">{{ $customer->phone }}</span>
                            </span>
                            <span class="rep-plan-row__radio" aria-hidden="true"></span>
                        </button>
                    </li>
                @empty
                    <li class="rep-wizard-empty">مشتری ثبت نشده — از منوی مشتریان یک نفر اضافه کنید.</li>
                @endforelse
            </ul>
            </div>
        </section>
    @endif

    @if ($step === 'category')
        <section class="rep-wizard-panel">
            <header class="rep-wizard-header">
                <h2 class="rep-wizard-title">دسته‌بندی</h2>
                @if ($catalogTrail['category'])
                    <p class="rep-wizard-hint">مسیر: <strong>{{ $catalogTrail['category'] }}</strong></p>
                @else
                    <p class="rep-wizard-hint">یک دستهٔ اصلی یا زیردسته را انتخاب کنید.</p>
                @endif
            </header>
            <div class="rep-wizard-panel__body">
                @if ($categoryPath !== [])
                    <p class="rep-wizard-hint mb-3">
                        <button type="button"
                                class="rep-btn-secondary rep-btn-secondary--compact"
                                wire:click="goBackInCategory"
                                wire:loading.attr="disabled"
                                wire:target="{{ $repWizardBusyTargets }}">بازگشت به سطح قبل</button>
                    </p>
                @endif
                <div class="rep-chip-grid" role="list">
                    @forelse ($this->catalogCategories as $category)
                        <button type="button"
                                role="listitem"
                                class="rep-chip"
                                wire:click="selectCategory({{ $category->id }})"
                                wire:loading.attr="disabled"
                                wire:target="{{ $repWizardBusyTargets }}">
                            {{ $category->name }}
                        </button>
                    @empty
                        <p class="rep-wizard-empty">دسته‌ای با محصول فعال در این سطح نیست.</p>
                    @endforelse
                </div>
            </div>
        </section>
    @endif

    @if ($step === 'family')
        <section class="rep-wizard-panel">
            <header class="rep-wizard-header">
                <h2 class="rep-wizard-title">خانواده محصول</h2>
                <p class="rep-wizard-hint">فقط خانواده‌هایی که محصول فعال و موجود دارند نمایش داده می‌شوند.</p>
            </header>
            <div class="rep-wizard-panel__body">
            <div class="rep-chip-grid" role="list">
                @forelse ($this->families as $family)
                    <button type="button"
                            role="listitem"
                            class="rep-chip {{ $familyId === $family->id ? 'is-selected' : '' }}"
                            wire:click="selectFamily({{ $family->id }})"
                            wire:loading.attr="disabled"
                            wire:target="{{ $repWizardBusyTargets }}">
                        {{ $family->name }}
                    </button>
                @empty
                    <p class="rep-wizard-empty">خانواده فعالی با محصول موجود نیست.</p>
                @endforelse
            </div>
            </div>
        </section>
    @endif

    @if ($step === 'plant')
        <section class="rep-wizard-panel">
            <header class="rep-wizard-header">
                <h2 class="rep-wizard-title">کارخانه</h2>
                @if ($catalogTrail['family'])
                    <p class="rep-wizard-hint">خانواده: <strong>{{ $catalogTrail['family'] }}</strong> — کارخانه‌های مرتبط با این خانواده.</p>
                @endif
            </header>
            <div class="rep-wizard-panel__body">
            <div class="rep-chip-grid" role="list">
                @forelse ($this->plants as $plant)
                    <button type="button"
                            role="listitem"
                            class="rep-chip {{ $plantId === $plant->id ? 'is-selected' : '' }}"
                            wire:click="selectPlant({{ $plant->id }})"
                            wire:loading.attr="disabled"
                            wire:target="{{ $repWizardBusyTargets }}">
                        {{ $plant->name }}
                    </button>
                @empty
                    <p class="rep-wizard-empty">کارخانه‌ای برای این خانواده پیدا نشد.</p>
                @endforelse
            </div>
            </div>
        </section>
    @endif

    @if ($step === 'brand')
        <section class="rep-wizard-panel">
            <header class="rep-wizard-header">
                <h2 class="rep-wizard-title">برند</h2>
                @if ($catalogTrail['family'] || $catalogTrail['plant'])
                    <p class="rep-wizard-hint">
                        @if ($catalogTrail['family']){{ $catalogTrail['family'] }}@endif
                        @if ($catalogTrail['plant']) · {{ $catalogTrail['plant'] }}@endif
                    </p>
                @endif
            </header>
            <div class="rep-wizard-panel__body">
            <div class="rep-chip-grid" role="list">
                @forelse ($this->brands as $brand)
                    <button type="button"
                            role="listitem"
                            class="rep-chip {{ $brandId === $brand->id ? 'is-selected' : '' }}"
                            wire:click="selectBrand({{ $brand->id }})"
                            wire:loading.attr="disabled"
                            wire:target="{{ $repWizardBusyTargets }}">
                        {{ $brand->name }}
                    </button>
                @empty
                    <p class="rep-wizard-empty">برندی برای انتخاب‌های قبلی نیست.</p>
                @endforelse
            </div>
            </div>
        </section>
    @endif

    @if ($step === 'template')
        <section class="rep-wizard-panel">
            <header class="rep-wizard-header">
                <h2 class="rep-wizard-title">قالب محصول</h2>
                @if ($catalogTrail['brand'])
                    <p class="rep-wizard-hint">برند: <strong>{{ $catalogTrail['brand'] }}</strong> — قالب‌های فعال با موجودی برای این برند.</p>
                @endif
            </header>
            <div class="rep-wizard-panel__body">
            <div class="rep-chip-grid" role="list">
                @forelse ($this->templates as $template)
                    <button type="button"
                            role="listitem"
                            class="rep-chip {{ $templateId === $template->id ? 'is-selected' : '' }}"
                            wire:click="selectTemplate({{ $template->id }})"
                            wire:loading.attr="disabled"
                            wire:target="{{ $repWizardBusyTargets }}">
                        {{ $template->name }}
                    </button>
                @empty
                    <p class="rep-wizard-empty">قالبی برای این ترکیب خانواده، کارخانه و برند نیست.</p>
                @endforelse
            </div>
            </div>
        </section>
    @endif

    @if ($step === 'product')
        <section class="rep-wizard-panel rep-wizard-panel--products">
            <div class="rep-product-chrome">
                <header class="rep-wizard-header rep-wizard-header--compact">
                    <h2 class="rep-wizard-title">انتخاب محصول</h2>
                    @if ($catalogTrail['category'])
                        <p class="rep-wizard-hint rep-catalog-trail">دسته: <strong>{{ $catalogTrail['category'] }}</strong></p>
                    @elseif ($catalogTrail['family'] || $catalogTrail['plant'] || $catalogTrail['brand'] || $catalogTrail['template'])
                        <p class="rep-wizard-hint rep-catalog-trail">
                            {{ collect([$catalogTrail['family'], $catalogTrail['plant'], $catalogTrail['brand'], $catalogTrail['template']])->filter()->implode(' · ') }}
                        </p>
                    @endif
                </header>
                @if ($this->productBrandFilters->isNotEmpty())
                    <div class="rep-brand-bar">
                        <p class="rep-wizard-hint">فیلتر برند (اختیاری):</p>
                        <div class="rep-chip-grid" role="list">
                            <button type="button"
                                    role="listitem"
                                    class="rep-chip {{ $brandId === null ? 'is-selected' : '' }}"
                                    wire:click="selectProductBrand(null)"
                                    wire:loading.attr="disabled"
                                    wire:target="{{ $repWizardBusyTargets }}">
                                همه برندها
                            </button>
                            @foreach ($this->productBrandFilters as $brand)
                                <button type="button"
                                        role="listitem"
                                        class="rep-chip {{ (int) $brandId === (int) $brand->id ? 'is-selected' : '' }}"
                                        wire:click="selectProductBrand({{ $brand->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="{{ $repWizardBusyTargets }}">
                                    {{ $brand->name }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="rep-wizard-toolbar rep-wizard-toolbar--products">
                    <label class="rep-field rep-field--grow">
                        <span class="rep-field__label">جستجو</span>
                        <input type="search"
                               wire:model.live.debounce.400ms="productSearch"
                               class="rep-field__input"
                               placeholder="نام یا کد کالا…"
                               autocomplete="off">
                    </label>
                    <label class="rep-field rep-field--qty">
                        <span class="rep-field__label">تعداد افزودن</span>
                        <input type="number" min="1" max="999" wire:model="quantity" class="rep-field__input rep-field__input--qty">
                    </label>
                </div>
            </div>
            <div class="rep-wizard-panel__body rep-wizard-panel__body--products">
            @php $products = $this->products; @endphp
            @if ($products)
                <ul class="rep-product-picker" role="list">
                    @forelse ($products as $product)
                        @php $thumbUrl = $this->productListImageUrl($product); @endphp
                        <li class="rep-product-card" wire:key="rep-product-{{ $product->id }}">
                            <button type="button"
                                    class="rep-product-card__media"
                                    wire:click="openProductImages({{ $product->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="openProductImages"
                                    aria-label="مشاهده تصاویر {{ $product->name }}">
                                @if ($thumbUrl)
                                    <img src="{{ $thumbUrl }}"
                                         alt=""
                                         loading="lazy"
                                         decoding="async"
                                         width="400"
                                         height="300">
                                @else
                                    <span class="rep-product-card__media-placeholder" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
                                        <span>بدون تصویر</span>
                                    </span>
                                @endif
                                @if ($product->images->count() > 1)
                                    <span class="rep-product-card__media-badge">{{ $product->images->count() }} تصویر</span>
                                @endif
                            </button>
                            <div class="rep-product-card__body">
                                <h3 class="rep-product-card__title" title="{{ $product->name }}">{{ $product->name }}</h3>
                                <dl class="rep-product-card__meta">
                                    <div><dt>کد</dt><dd>{{ $product->sku ?: '—' }}</dd></div>
                                    <div><dt>قیمت</dt><dd>{{ $this->formatMoney($product->effective_price) }}</dd></div>
                                    <div><dt>موجودی</dt><dd>{{ $product->stock }}</dd></div>
                                </dl>
                            </div>
                            <div class="rep-product-card__foot">
                                <button type="button"
                                        class="rep-btn-secondary rep-btn-secondary--compact"
                                        wire:click="openProductImages({{ $product->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="openProductImages">
                                    <span wire:loading.remove wire:target="openProductImages">گالری</span>
                                    <span wire:loading wire:target="openProductImages">…</span>
                                </button>
                                <button type="button"
                                        class="rep-btn-primary rep-product-card__add"
                                        wire:click="addProduct({{ $product->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="{{ $repWizardBusyTargets }}">
                                    <span wire:loading.remove wire:target="addProduct">افزودن</span>
                                    <span wire:loading wire:target="addProduct">در حال افزودن…</span>
                                </button>
                            </div>
                        </li>
                    @empty
                        <li class="rep-wizard-empty rep-wizard-empty--full">محصولی مطابق فیلترهای انتخاب‌شده نیست.</li>
                    @endforelse
                </ul>
                @if ($products->hasPages())
                    <nav class="rep-product-picker__pagination" aria-label="صفحه‌بندی محصولات">
                        {{ $products->links(data: ['scrollTo' => false]) }}
                    </nav>
                @endif
            @endif
            </div>
        </section>
    @endif

    @if ($step === 'review')
        <section class="rep-wizard-panel">
            <header class="rep-wizard-header">
                <h2 class="rep-wizard-title">جمع‌بندی پیش‌سفارش</h2>
                <p class="rep-wizard-hint">باربری و درگاه را انتخاب کنید، سپس پیش‌فاکتور را ثبت کنید.</p>
            </header>
            <div class="rep-wizard-panel__body rep-wizard-panel__body--review">
            @php $order = $this->draftOrder; @endphp
            @if ($order)
                <p class="rep-wizard-hint">
                    مشتری: <strong>{{ $order->user?->name }}</strong> ({{ $order->user?->phone }})
                </p>
                @php
                    $catalog = $this->catalogSelectionSummary;
                @endphp
                @if ($catalog['family'] || $catalog['plant'] || $catalog['brand'] || $catalog['template'])
                    <dl class="rep-catalog-summary rep-catalog-summary--cards">
                        @if ($catalog['family'])
                            <div><dt>خانواده</dt><dd>{{ $catalog['family'] }}</dd></div>
                        @endif
                        @if ($catalog['plant'])
                            <div><dt>کارخانه</dt><dd>{{ $catalog['plant'] }}</dd></div>
                        @endif
                        @if ($catalog['brand'])
                            <div><dt>برند</dt><dd>{{ $catalog['brand'] }}</dd></div>
                        @endif
                        @if ($catalog['template'])
                            <div><dt>قالب</dt><dd>{{ $catalog['template'] }}</dd></div>
                        @endif
                    </dl>
                @endif
                <ul class="rep-product-list">
                    @forelse ($order->items as $item)
                        @php
                            $lineQty = (int) ($lineQuantities[$item->id] ?? $item->quantity);
                            $lineTotal = (int) $item->price * $lineQty;
                        @endphp
                        <li class="rep-product-row" wire:key="rep-line-{{ $item->id }}">
                            <div class="rep-product-row-main">
                                <div class="rep-choice-title">{{ $item->product_name }}</div>
                                <div class="rep-choice-meta">
                                    {{ $lineQty }} × {{ $this->formatMoney($item->price) }}
                                    = {{ $this->formatMoney($lineTotal) }}
                                </div>
                            </div>
                            <div class="rep-item-actions">
                                <div class="rep-qty-stepper">
                                    <span class="rep-item-qty-label">تعداد</span>
                                    <div class="rep-qty-stepper-control">
                                        <button type="button"
                                                class="rep-qty-stepper-btn"
                                                wire:click="decrementLineQuantity({{ $item->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="{{ $repWizardBusyTargets }}"
                                                aria-label="کاهش تعداد">−</button>
                                        <input type="number"
                                               class="rep-qty-stepper-input"
                                               min="1"
                                               max="999"
                                               inputmode="numeric"
                                               wire:model.live="lineQuantities.{{ $item->id }}">
                                        <button type="button"
                                                class="rep-qty-stepper-btn"
                                                wire:click="incrementLineQuantity({{ $item->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="{{ $repWizardBusyTargets }}"
                                                aria-label="افزایش تعداد">+</button>
                                    </div>
                                </div>
                                <button type="button"
                                        class="rep-btn-danger"
                                        wire:click="removeItem({{ $item->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="{{ $repWizardBusyTargets }}">
                                    <span wire:loading.remove wire:target="removeItem">حذف</span>
                                    <span wire:loading wire:target="removeItem">…</span>
                                </button>
                            </div>
                        </li>
                    @empty
                        <li class="rep-wizard-empty">هنوز محصولی اضافه نشده.</li>
                    @endforelse
                </ul>
                <div class="rep-fulfillment-grid">
                    <div class="rep-fulfillment-field">
                        <label class="rep-fulfillment-label" for="freightCarrierSelectTrigger">باربری</label>
                        @if ($this->freightCarriers->isEmpty())
                            <button type="button"
                                    id="freightCarrierSelectTrigger"
                                    class="rep-searchable-select__trigger"
                                    disabled>
                                انتخاب باربری…
                            </button>
                            <p class="rep-wizard-hint">باربری فعالی ثبت نشده — از پنل مدیریت، منوی ارسال → باربری‌ها را تعریف کنید.</p>
                        @else
                            <div class="rep-searchable-select"
                                 wire:ignore.self
                                 x-data="{
                                     open: false,
                                     search: '',
                                     selectedId: @entangle('freightCarrierId').live,
                                     carriers: @js($this->freightCarriers->map(fn ($carrier) => [
                                         'id' => $carrier->id,
                                         'label' => $carrier->displayLabel(),
                                     ])->values()->all()),
                                     get filteredCarriers() {
                                         const query = this.search.trim().toLocaleLowerCase('fa');
                                         if (query === '') {
                                             return this.carriers;
                                         }
                                         return this.carriers.filter((carrier) => carrier.label.toLocaleLowerCase('fa').includes(query));
                                     },
                                     get selectedLabel() {
                                         const match = this.carriers.find((carrier) => carrier.id === this.selectedId);
                                         return match ? match.label : '';
                                     },
                                     toggle() {
                                         this.open = !this.open;
                                         if (this.open) {
                                             this.$nextTick(() => this.$refs.freightSearch?.focus());
                                         } else {
                                             this.search = '';
                                         }
                                     },
                                     close() {
                                         this.open = false;
                                         this.search = '';
                                     },
                                     pick(id) {
                                         this.selectedId = id;
                                         this.close();
                                     },
                                 }"
                                 @click.outside="close()"
                                 @keydown.escape.window="close()">
                                <button type="button"
                                        id="freightCarrierSelectTrigger"
                                        class="rep-searchable-select__trigger"
                                        :class="{ 'is-open': open }"
                                        @click="toggle()"
                                        aria-haspopup="listbox"
                                        :aria-expanded="open">
                                    <span class="rep-searchable-select__value" x-text="selectedLabel || 'انتخاب باربری…'"></span>
                                </button>
                                <div class="rep-searchable-select__dropdown" x-show="open" x-cloak>
                                    <div class="rep-searchable-select__search-wrap">
                                        <input type="search"
                                               x-ref="freightSearch"
                                               class="rep-searchable-select__search"
                                               x-model="search"
                                               placeholder="جستجو نام، شماره، شهر یا استان…"
                                               autocomplete="off"
                                               @keydown.enter.prevent>
                                    </div>
                                    <ul class="rep-searchable-select__list" role="listbox">
                                        <template x-for="carrier in filteredCarriers" :key="carrier.id">
                                            <li>
                                                <button type="button"
                                                        class="rep-searchable-select__option"
                                                        :class="{ 'is-selected': selectedId === carrier.id }"
                                                        role="option"
                                                        :aria-selected="selectedId === carrier.id"
                                                        @click="pick(carrier.id)"
                                                        x-text="carrier.label"></button>
                                            </li>
                                        </template>
                                        <li x-show="filteredCarriers.length === 0" class="rep-searchable-select__empty">
                                            موردی برای جستجو پیدا نشد.
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        @endif
                        @error('freight_carrier_id') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="rep-fulfillment-field rep-fulfillment-field--gateways">
                        <span class="rep-fulfillment-label" id="creditPlanLegend">طرح پرداخت</span>
                        @if ($this->creditPlans->isEmpty())
                            <p class="rep-wizard-empty">طرح فعالی با حداقل یک درگاه (نقدی یا اعتباری) تعریف نشده است. در ادمین → طرح‌ها، درگاه نقدی و/یا اعتباری را تنظیم کنید.</p>
                        @else
                            <ul class="rep-gateway-list rep-gateway-list--compact" role="radiogroup" aria-labelledby="creditPlanLegend">
                                @foreach ($this->creditPlans as $plan)
                                    @php
                                        $catalog = app(\App\Services\Payment\PaymentGatewayCatalog::class);
                                        $metaParts = [];
                                        if ($plan->filledCreditGateway()) {
                                            $metaParts[] = 'اعتباری: '.($catalog->definition((string) $plan->credit_gateway)['label'] ?? $plan->credit_gateway);
                                        }
                                        if ($plan->filledCashGateway()) {
                                            $metaParts[] = 'نقدی: '.($catalog->definition((string) $plan->cash_gateway)['label'] ?? $plan->cash_gateway);
                                        }
                                        if ($plan->isCashOnlyCheckout()) {
                                            $metaParts[] = 'فقط نقدی';
                                        } elseif ($plan->isCreditOnlyCheckout()) {
                                            $metaParts[] = 'فقط اعتباری';
                                        }
                                    @endphp
                                    <li wire:key="rep-credit-plan-{{ $plan->id }}">
                                        <label class="rep-gateway-option {{ (int) $creditPlanId === (int) $plan->id ? 'is-selected' : '' }}">
                                            <input type="radio"
                                                   class="rep-gateway-option__input"
                                                   name="repCreditPlan"
                                                   value="{{ $plan->id }}"
                                                   wire:model.live="creditPlanId">
                                            <x-checkout-option-icon :src="\App\Support\ShopMedia::url($plan->icon)" :alt="$plan->name" />
                                            <span class="rep-gateway-option__body">
                                                <span class="rep-gateway-option__title">{{ $plan->name }}</span>
                                                <span class="rep-gateway-option__meta">{{ implode(' · ', $metaParts) }}</span>
                                            </span>
                                            <span class="rep-plan-row__radio" aria-hidden="true"></span>
                                        </label>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @error('credit_plan_id') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                        @error('payment_gateway') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                        @php
                            $selectedPlan = $creditPlanId
                                ? $this->creditPlans->firstWhere('id', (int) $creditPlanId)
                                : null;
                        @endphp
                        @if ($selectedPlan && $order && $selectedPlan->isCashOnlyCheckout())
                            <p class="rep-wizard-hint">
                                این طرح فقط نقدی است — کل مبلغ از درگاه
                                <strong>{{ app(\App\Services\Payment\PaymentGatewayCatalog::class)->definition((string) $selectedPlan->cash_gateway)['label'] ?? $selectedPlan->cash_gateway }}</strong>
                                پرداخت می‌شود.
                            </p>
                        @elseif ($selectedPlan && $order && (string) $selectedPlan->credit_gateway === 'beta')
                            <div class="rep-beta-plan-card" role="region" aria-label="تنظیمات بتا">
                                <h3 class="rep-beta-plan-card__title">پرداخت اقساطی بتا (رفاه)</h3>
                                <p class="rep-wizard-hint">
                                    با انتخاب این طرح، پنجره <strong>استعلام وضعیت بتا</strong> و تعیین اقساط باز می‌شود.
                                    @if ($betaCheckoutConfigured)
                                        <span class="rep-beta-plan-card__ok">تنظیمات بتا تأیید شده است.</span>
                                    @else
                                        <span class="rep-beta-plan-card__warn">هنوز استعلام/اقساط تأیید نشده است.</span>
                                    @endif
                                </p>
                                <button type="button"
                                        class="rep-btn-primary rep-beta-plan-card__btn"
                                        wire:click="openBetaWizardModal"
                                        wire:loading.attr="disabled"
                                        wire:target="openBetaWizardModal,runBetaWizardInquiry,confirmBetaWizardModal">
                                    {{ $betaCheckoutConfigured ? 'ویرایش استعلام وضعیت بتا' : 'استعلام وضعیت بتا' }}
                                </button>
                            </div>
                        @elseif ($selectedPlan && $order && (string) $selectedPlan->credit_gateway === 'darik')
                            <div class="rep-darik-plan-card" role="region" aria-label="شناسه داریک">
                                <p class="rep-wizard-hint">
                                    برای پرداخت داریک، شناسه ۱۶ رقمی کیف پول مشتری (شروع با <span dir="ltr">5892</span>) لازم است.
                                </p>
                                <button type="button"
                                        class="rep-btn-secondary"
                                        wire:click="openDarikWizardModal">
                                    ثبت / ویرایش شناسه کیف پول داریک
                                </button>
                            </div>
                        @elseif ($selectedPlan && $order && $selectedPlan->isCreditOnlyCheckout())
                            <p class="rep-wizard-hint">
                                این طرح فقط اعتباری است — کل مبلغ از درگاه
                                <strong>{{ app(\App\Services\Payment\PaymentGatewayCatalog::class)->definition((string) $selectedPlan->credit_gateway)['label'] ?? $selectedPlan->credit_gateway }}</strong>
                                پرداخت می‌شود.
                            </p>
                        @elseif ($selectedPlan && $order && $selectedPlan->supportsSplitCheckout())
                            <div class="rep-split-plan-card" role="region" aria-label="طرح پرداخت اعتبار و نقد">
                                <div class="rep-split-plan-card__glow" aria-hidden="true"></div>
                                <div class="rep-split-plan-card__ribbon" aria-hidden="true">اعتبار + نقد</div>
                                <div class="rep-split-plan-card__head">
                                    <div class="rep-split-plan-card__head-main">
                                        <span class="rep-split-plan-card__icon" aria-hidden="true">
                                            <svg viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                <circle cx="24" cy="24" r="22" stroke="currentColor" stroke-width="2" opacity="0.35"/>
                                                <path d="M16 28h16M16 22h10M16 16h16" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
                                            </svg>
                                        </span>
                                        <div>
                                            <span class="rep-split-plan-card__badge">پرداخت ترکیبی</span>
                                            <h3 class="rep-split-plan-card__title">سهم اعتبار و پرداخت نقدی چندمرحله‌ای</h3>
                                        </div>
                                    </div>
                                    <p class="rep-split-plan-card__lead">
                                        مبلغ اعتباری را وارد کنید (مثلاً ۲۰ میلیون از ۳۰). مابقی نقدی است و می‌توانید چند بار نقدی بپردازید؛ سپس اعتبار را بزنید.
                                    </p>
                                </div>
                                <label class="rep-field rep-field--grow">
                                    <span class="rep-field__label">مبلغ اعتباری (ریال)</span>
                                    <input type="text"
                                           inputmode="numeric"
                                           wire:model.live="plannedCreditRial"
                                           class="rep-field__input rep-split-plan-card__amount rep-field__input--rial-lg"
                                           placeholder="مثلاً {{ number_format((int) $order->final_amount * 10) }}"
                                           dir="ltr"
                                           autocomplete="off">
                                </label>
                                @error('planned_credit') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                                @php
                                    $plannedCreditTomans = (int) ($plannedCreditAmount ?? 0);
                                    $cashRemainTomans = max(0, (int) $order->final_amount - $plannedCreditTomans);
                                @endphp
                                @if ($cashRemainTomans > 0 && $plannedCreditTomans > 0 && $plannedCreditTomans < (int) $order->final_amount)
                                    <div class="rep-split-cash-pay">
                                        <p class="rep-wizard-hint">
                                            مابقی نقدی: <strong>{{ $this->formatMoney($cashRemainTomans) }}</strong>
                                            — می‌توانید چند قسط نقدی بزنید (مثلاً ۵ + ۵) و بعد اعتبار را پرداخت کنید.
                                        </p>
                                        <div class="rep-split-cash-pay__row">
                                            <label class="rep-field rep-field--grow">
                                                <span class="rep-field__label">مبلغ پرداخت نقدی این مرحله (ریال)</span>
                                                <input type="text"
                                                       inputmode="numeric"
                                                       wire:model.live="cashPayRial"
                                                       class="rep-field__input rep-field__input--rial-lg"
                                                       placeholder="{{ number_format(min($cashRemainTomans, 5000000) * 10) }}"
                                                       dir="ltr"
                                                       autocomplete="off">
                                            </label>
                                            <button type="button"
                                                    class="rep-btn-primary rep-split-cash-pay__btn"
                                                    wire:click="finishDraftAndPayCash"
                                                    wire:loading.attr="disabled"
                                                    wire:target="finishDraftAndPayCash,{{ $repWizardBusyTargets }}">
                                                <span wire:loading.remove wire:target="finishDraftAndPayCash">
                                                    ثبت پیش‌فاکتور و پرداخت
                                                    @if (trim($cashPayRial) !== '')
                                                        {{ $cashPayRial }} ریال
                                                    @else
                                                        نقدی
                                                    @endif
                                                </span>
                                                <span wire:loading wire:target="finishDraftAndPayCash">در حال اتصال…</span>
                                            </button>
                                        </div>
                                    </div>
                                @elseif ($plannedCreditTomans <= 0)
                                    <p class="rep-wizard-hint">اگر مبلغ اعتباری را خالی بگذارید، کل فاکتور نقدی از درگاه طرح پرداخت می‌شود.</p>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
                <div class="rep-coupon-box" role="region" aria-label="کد تخفیف">
                    <span class="rep-coupon-box__label">کد تخفیف</span>
                    <p class="rep-wizard-hint rep-coupon-box__hint">
                        همان قوانین فروشگاه (حداقل سبد، درگاه مجاز، سقف استفاده برای مشتری) اعمال می‌شود.
                    </p>
                    <div class="rep-coupon-box__row">
                        <input type="text"
                               wire:model="couponCode"
                               class="rep-field__input rep-coupon-box__input @error('coupon_code') rep-field__input--error @enderror"
                               placeholder="کد را وارد کنید"
                               autocomplete="off"
                               @disabled($order->coupon_id !== null)>
                        @if ($order->coupon_id !== null)
                            <button type="button"
                                    class="rep-btn-secondary"
                                    wire:click="removeCoupon"
                                    wire:loading.attr="disabled"
                                    wire:target="{{ $repWizardBusyTargets }}">
                                <span wire:loading.remove wire:target="removeCoupon">حذف</span>
                                <span wire:loading wire:target="removeCoupon">…</span>
                            </button>
                        @else
                            <button type="button"
                                    class="rep-btn-primary rep-coupon-box__apply"
                                    wire:click="applyCoupon"
                                    wire:loading.attr="disabled"
                                    wire:target="{{ $repWizardBusyTargets }}">
                                <span wire:loading.remove wire:target="applyCoupon">اعمال</span>
                                <span wire:loading wire:target="applyCoupon">…</span>
                            </button>
                        @endif
                    </div>
                    @error('coupon_code') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                    @if ($order->coupon)
                        <p class="rep-coupon-box__applied">
                            کد <strong>{{ $order->coupon->code }}</strong> اعمال شد
                            @if ($this->appliedCouponDiscount > 0)
                                — تخفیف {{ $this->formatMoney($this->appliedCouponDiscount) }}
                            @endif
                        </p>
                    @endif
                </div>
                <div class="rep-order-totals-card">
                    <div class="rep-order-totals-card__rows">
                        <div class="rep-order-totals-card__row">
                            <span>جمع اقلام</span>
                            <strong>{{ $this->formatMoney((int) $order->total_amount) }}</strong>
                        </div>
                        @if ($this->appliedCouponDiscount > 0)
                            <div class="rep-order-totals-card__row rep-order-totals-card__row--discount">
                                <span>تخفیف کد</span>
                                <strong>−{{ $this->formatMoney($this->appliedCouponDiscount) }}</strong>
                            </div>
                        @endif
                        @if ($order->freightCarrier)
                            <div class="rep-order-totals-card__row">
                                <span>باربری</span>
                                <strong>{{ $order->freightCarrier->displayLabel() }}</strong>
                            </div>
                        @endif
                        @if ($order->vatAmount() > 0)
                            <div class="rep-order-totals-card__row">
                                <span>ارزش افزوده ({{ config('shop.invoice.vat_percent', 10) }}٪)</span>
                                <strong>{{ $this->formatMoney($order->vatAmount()) }}</strong>
                            </div>
                        @endif
                        <div class="rep-order-totals-card__row">
                            <span>درگاه</span>
                            <strong>{{ \App\Support\ShopLabels::paymentMethod($order->payment_method) }}</strong>
                        </div>
                        <div class="rep-order-totals-card__row rep-order-totals-card__row--final">
                            <span>مبلغ نهایی</span>
                            <strong>{{ $this->formatMoney((int) $order->final_amount) }}</strong>
                        </div>
                    </div>
                </div>
                <div class="rep-review-cta" role="region" aria-label="اقدامات پیش‌فاکتور">
                    <p class="rep-review-cta__hint">
                        پس از تغییر تعداد، باربری یا درگاه، اول <strong>بروزرسانی</strong> را بزنید؛ سپس پیش‌فاکتور را ثبت کنید.
                    </p>
                    <button type="button"
                            class="rep-review-cta__add-product"
                            wire:click="goToStep('product')"
                            wire:loading.attr="disabled"
                            wire:target="{{ $repWizardBusyTargets }}">
                        <span class="rep-review-cta__add-icon" aria-hidden="true">+</span>
                        <span>افزودن محصول دیگر</span>
                    </button>
                    <div class="rep-review-cta__actions">
                        <button type="button"
                                class="rep-review-cta__update"
                                wire:click="refreshReviewTotals"
                                wire:loading.attr="disabled"
                                wire:target="refreshReviewTotals,finishDraft,{{ $repWizardBusyTargets }}">
                            <span wire:loading.remove wire:target="refreshReviewTotals">بروزرسانی مبالغ</span>
                            <span wire:loading wire:target="refreshReviewTotals">در حال محاسبه…</span>
                        </button>
                        <button type="button"
                                class="rep-review-cta__submit"
                                wire:click="finishDraft"
                                wire:loading.attr="disabled"
                                wire:target="finishDraft,refreshReviewTotals,{{ $repWizardBusyTargets }}">
                            <span wire:loading.remove wire:target="finishDraft">ثبت پیش‌فاکتور</span>
                            <span wire:loading wire:target="finishDraft">در حال ثبت…</span>
                            <span class="rep-review-cta__submit-note" wire:loading.remove wire:target="finishDraft">بدون ویرایش بعدی</span>
                        </button>
                    </div>
                </div>
            @endif
            @error('order') <p class="rep-wizard-error">{{ $message }}</p> @enderror
            @if ($step === 'review' && $this->activeReservedProformas->isNotEmpty())
                <div class="rep-active-proformas" role="region" aria-label="پیش‌فاکتورهای با رزرو فعال">
                    <p class="rep-active-proformas__title">پیش‌فاکتورهای با رزرو فعال</p>
                    <p class="rep-active-proformas__hint">برای ثبت پیش‌فاکتور جدید، یکی را پرداخت کنید یا منتظر انقضای رزرو بمانید.</p>
                    <ul class="rep-active-proformas__list">
                        @foreach ($this->activeReservedProformas as $reservedOrder)
                            <li class="rep-active-proformas__item">
                                <a class="rep-active-proformas__link"
                                   href="{{ \App\Filament\Representative\Resources\DraftOrderResource::getUrl('view', ['record' => $reservedOrder->id], panel: 'representative') }}">
                                    <span class="rep-active-proformas__code">#{{ $reservedOrder->tracking_code }}</span>
                                    @if ($reservedOrder->user)
                                        <span class="rep-active-proformas__customer">{{ $reservedOrder->user->name }}</span>
                                    @endif
                                    <span class="rep-active-proformas__amount">{{ $this->formatMoney((int) $reservedOrder->final_amount) }}</span>
                                    @if ($reservedOrder->stock_reserved_until)
                                        <span class="rep-active-proformas__until">انقضای رزرو: {{ $reservedOrder->stock_reserved_until->shopJalali() }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @error('quantity') <p class="rep-wizard-error">{{ $message }}</p> @enderror
            </div>
        </section>
    @endif
    </div>

    <x-rep-wizard-busy-overlay :targets="$repWizardBusyTargets" />

    @teleport('body')
        <div wire:loading.flex
             wire:target="openProductImages"
             class="rep-modal-backdrop rep-modal-backdrop--preparing"
             aria-live="polite"
             aria-busy="true">
            <div class="rep-modal rep-modal--compact" role="status">
                <div class="rep-modal__spinner" aria-hidden="true"></div>
                <p class="rep-modal__status">در حال آماده‌سازی تصاویر…</p>
                <p class="rep-modal__status rep-modal__status--hint">لطفاً چند لحظه صبر کنید.</p>
            </div>
        </div>
    @endteleport

    @if ($showProductImagesModal)
        @teleport('body')
            <div class="rep-modal-backdrop"
                 wire:click="closeProductImagesModal"
                 x-data
                 x-init="document.documentElement.classList.add('rep-modal-open')"
                 x-on:keydown.escape.window="$wire.closeProductImagesModal()">
                <div class="rep-modal rep-modal--gallery"
                     role="dialog"
                     aria-modal="true"
                     wire:click.stop
                     x-data="{ fullImageUrl: null }">
                    <div class="rep-modal__header">
                        <h3 class="rep-modal__title">{{ $productImagesModalTitle }}</h3>
                        <button type="button" class="rep-modal__close" wire:click="closeProductImagesModal" aria-label="بستن">×</button>
                    </div>
                    <div class="rep-modal__body">
                        <div class="rep-product-gallery">
                            @forelse ($productImagesModalItems as $index => $image)
                                <button type="button"
                                        class="rep-product-gallery__item rep-product-gallery__trigger"
                                        x-data="{ loaded: false, failed: false }"
                                        x-on:click="fullImageUrl = @js($image['full'])">
                                    <div class="rep-product-gallery__skeleton"
                                         x-bind:class="{ 'is-hidden': loaded || failed }"
                                         aria-hidden="true"></div>
                                    <img src="{{ $image['thumb'] }}"
                                         alt="{{ $productImagesModalTitle }}"
                                         loading="eager"
                                         decoding="async"
                                         width="160"
                                         height="160"
                                         class="rep-product-gallery__img"
                                         x-bind:class="{ 'is-loaded': loaded && !failed, 'is-failed': failed }"
                                         x-on:load="loaded = true"
                                         x-on:error="failed = true; loaded = true">
                                    <span class="rep-product-gallery__error" x-show="failed" x-cloak>بارگذاری نشد</span>
                                </button>
                            @empty
                                <p class="rep-wizard-empty">تصویری برای این محصول ثبت نشده است.</p>
                            @endforelse
                        </div>
                        @if (count($productImagesModalItems) > 0)
                            <p class="rep-modal__status rep-modal__status--hint">پیش‌نمایش سبک برای سرعت بیشتر است. برای کیفیت کامل روی تصویر کلیک کنید.</p>
                        @endif
                    </div>
                    <div class="rep-modal-fullimage"
                         x-show="fullImageUrl"
                         x-cloak
                         x-on:click.self="fullImageUrl = null"
                         x-on:keydown.escape.window="fullImageUrl = null">
                        <button type="button" class="rep-modal-fullimage__close" x-on:click="fullImageUrl = null" aria-label="بستن">×</button>
                        <img :src="fullImageUrl" alt="{{ $productImagesModalTitle }}" class="rep-modal-fullimage__img">
                    </div>
                </div>
            </div>
        @endteleport
    @endif

    @if ($showBetaCheckoutModal)
        @php $modalOrder = $this->draftOrder; @endphp
        <div class="rep-darik-wallet-backdrop"
             role="presentation"
             wire:click="cancelBetaWizardModal"
             wire:key="rep-wizard-beta-modal">
            <div class="rep-darik-wallet-modal rep-beta-checkout-modal"
                 role="dialog"
                 aria-modal="true"
                 wire:click.stop>
                <h3 class="rep-darik-wallet-modal__title">پرداخت اقساطی بتا (رفاه)</h3>
                @php
                    $betaNc = \App\Rules\IranianNationalCode::normalize((string) ($modalOrder?->user?->national_code ?? ''));
                    $betaNcDisplay = strlen($betaNc) >= 9 && strlen($betaNc) <= 10
                        ? str_pad($betaNc, 10, '0', STR_PAD_LEFT)
                        : $betaNc;
                    $betaPhoneDigits = preg_replace('/\D/u', '', (string) ($modalOrder?->user?->phone ?? '')) ?? '';
                    if (strlen($betaPhoneDigits) === 10 && str_starts_with($betaPhoneDigits, '9')) {
                        $betaPhoneDigits = '0'.$betaPhoneDigits;
                    }
                @endphp
                <p class="rep-darik-wallet-modal__hint">
                    مشتری: <strong>{{ $modalOrder?->user?->name ?? '—' }}</strong>
                    @if ($betaNcDisplay !== '')
                        — کد ملی <span dir="ltr">{{ $betaNcDisplay }}</span>
                    @endif
                    @if ($betaPhoneDigits !== '')
                        — موبایل <span dir="ltr">{{ $betaPhoneDigits }}</span>
                    @endif
                </p>
                @if ($betaModalStep === 'inquiry')
                    <p class="rep-wizard-hint">ابتدا استعلام اعتبار بانک رفاه را بگیرید؛ سپس تعداد اقساط، ماه شروع و مبلغ فروش را تأیید کنید.</p>
                    @if ($betaInquiryError)
                        <p class="rep-beta-inquiry-inline-error" role="alert">{{ $betaInquiryError }}</p>
                    @endif
                    <button type="button"
                            class="rep-btn-primary rep-beta-checkout-modal__inquiry"
                            wire:click="runBetaWizardInquiry"
                            wire:loading.attr="disabled"
                            wire:target="runBetaWizardInquiry">
                        <span wire:loading.remove wire:target="runBetaWizardInquiry">دریافت استعلام اعتبار</span>
                        <span wire:loading wire:target="runBetaWizardInquiry">در حال استعلام…</span>
                    </button>
                @else
                    @if ($betaInquiryRows !== [])
                        <dl class="rep-beta-inquiry-rows">
                            @foreach ($betaInquiryRows as $row)
                                <div data-kind="{{ $row['kind'] ?? '' }}">
                                    <dt>{{ $row['label'] }}</dt>
                                    <dd dir="ltr" class="rep-beta-inquiry-rows__value--{{ $row['kind'] ?? 'text' }}">{{ $row['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                    <div class="rep-beta-checkout-modal__fields">
                        <label class="rep-field">
                            <span class="rep-field__label">تعداد اقساط</span>
                            <select wire:model="betaInstallments" class="rep-field__input rep-fulfillment-select">
                                <option value="0">انتخاب کنید</option>
                                @foreach ($betaInstallmentOptions as $option)
                                    <option value="{{ $option['installments'] }}">{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="rep-field">
                            <span class="rep-field__label">ماه شروع اقساط</span>
                            <select wire:model="betaStartMonth" class="rep-field__input rep-fulfillment-select">
                                <option value="">انتخاب کنید</option>
                                @foreach ($betaStartMonthOptions as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="rep-beta-checkout-modal__month-help">
                                اولین ماهی که قسط از حساب مشتری برداشت می‌شود (تقویم شمسی بانک رفاه).
                            </p>
                            @if ($betaStartMonthOptions === [])
                                <button type="button"
                                        class="rep-btn-secondary rep-beta-checkout-modal__reload-months"
                                        wire:click="reloadBetaWizardStartMonths"
                                        wire:loading.attr="disabled"
                                        wire:target="reloadBetaWizardStartMonths">
                                    بارگذاری مجدد ماه‌ها
                                </button>
                            @endif
                        </label>
                        <label class="rep-field">
                            <span class="rep-field__label">مبلغ فروش اعتباری (ریال)</span>
                            <input type="text" inputmode="numeric" dir="ltr" wire:model="betaSaleAmountRial" class="rep-field__input rep-field__input--rial-lg">
                        </label>
                    </div>
                    @error('betaInstallments') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                    @error('betaStartMonth') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                    @error('betaSaleAmountRial') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                @endif
                <div class="rep-darik-wallet-modal__actions">
                    @if ($betaModalStep !== 'inquiry')
                        <button type="button"
                                class="rep-btn-primary"
                                wire:click="confirmBetaWizardModal"
                                @if ($betaStartMonth === '' || $betaInstallments < 1) disabled @endif
                                wire:loading.attr="disabled"
                                wire:target="confirmBetaWizardModal">
                            <span wire:loading.remove wire:target="confirmBetaWizardModal">تأیید و ذخیره در پیش‌سفارش</span>
                            <span wire:loading wire:target="confirmBetaWizardModal">در حال ذخیره…</span>
                        </button>
                    @endif
                    <button type="button" class="rep-btn-secondary" wire:click="cancelBetaWizardModal">انصراف</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showDarikWalletModal)
        @php $modalOrder = $this->draftOrder; @endphp
        <div class="rep-darik-wallet-backdrop"
             role="presentation"
             wire:click="cancelDarikWizardModal"
             wire:key="rep-wizard-darik-modal">
            <div class="rep-darik-wallet-modal"
                 role="dialog"
                 aria-modal="true"
                 wire:click.stop>
                <h3 class="rep-darik-wallet-modal__title">شناسه کیف پول داریک مشتری</h3>
                <p class="rep-darik-wallet-modal__hint">
                    برای مشتری <strong>{{ $modalOrder?->user?->name ?? '—' }}</strong> — ۱۶ رقم با شروع <span dir="ltr">5892</span>
                </p>
                <input type="text"
                       inputmode="numeric"
                       maxlength="16"
                       dir="ltr"
                       placeholder="5892xxxxxxxxxxxx"
                       wire:model="darikMemberCodeDraft"
                       class="rep-field__input rep-darik-wallet-modal__input">
                @error('darikMemberCodeDraft') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                <div class="rep-darik-wallet-modal__actions">
                    <button type="button" class="rep-btn-primary" wire:click="confirmDarikWizardModal">تأیید و ذخیره</button>
                    <button type="button" class="rep-btn-secondary" wire:click="cancelDarikWizardModal">انصراف</button>
                </div>
            </div>
        </div>
    @endif
</div>
