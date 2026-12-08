<x-filament-panels::page>
    @php
        /** @var \App\Models\Order $order */
        $order = $this->record->loadMissing(['items', 'user', 'freightCarrier.province', 'freightCarrier.city', 'payments', 'creditPlan']);
        $gatewayDef = app(\App\Services\Payment\PaymentGatewayCatalog::class)->definition((string) $order->payment_method);
        $gatewayLabel = $gatewayDef['label'] ?? \App\Support\ShopLabels::paymentMethod($order->payment_method);
        $gatewayIcon = $gatewayDef['icon'] ?? null;
        $splitPay = app(\App\Services\Representative\RepresentativeProformaSplitPayment::class);
        $catalog = app(\App\Services\Payment\PaymentGatewayCatalog::class);
        $creditPlan = $order->creditPlan;
        $darikCreditPay = (string) $order->payment_method === 'darik';
        $customerDarikCode = \App\Rules\DarikMemberCode::normalize($order->user?->darik_member_code ?? '');
        $customerDarikOk = (bool) preg_match('/^5892\d{12}$/', $customerDarikCode);
        $betaCreditPay = (string) $order->payment_method === 'beta';
        $repProformaPayTargets = 'saveSplitPaymentPlan,payCashPortion,payCreditPortion,payProformaFromPage,requestReReservation,confirmDarikWalletModal,runBetaInquiry,confirmBetaCheckoutModal,submitBetaOtpModal,resendBetaOtpModal';
    @endphp

    <link rel="stylesheet" href="{{ asset('css/rep-order-wizard.css') }}?v={{ filemtime(public_path('css/rep-order-wizard.css')) }}">
    <link rel="stylesheet" href="{{ asset('shop/css/sales-invoice.css') }}?v={{ filemtime(public_path('shop/css/sales-invoice.css')) }}">

    @if (session('payment_status'))
        <div class="rep-payment-flash {{ session('payment_status') === 'success' ? 'rep-payment-flash--ok' : 'rep-payment-flash--fail' }}">
            @if (session('payment_status') === 'success')
                پرداخت با موفقیت ثبت شد.
            @else
                پرداخت ناموفق یا لغو شد.
            @endif
        </div>
    @endif

    <section class="rep-wizard-panel">
        <p class="rep-wizard-hint">
            مشتری: <strong>{{ $order->user?->name }}</strong> ({{ $order->user?->phone }})
        </p>
        <p class="rep-wizard-hint">
            وضعیت: <strong>پیش‌فاکتور ثبت‌شده</strong> — فقط مشاهده
        </p>

        @php
            $invoicePreview = \App\Support\SalesInvoice\SalesInvoiceBuilder::fromOrder(
                $order,
                'پیش‌فاکتور',
                app(\App\Services\Settings\SettingsService::class)->site(),
            );
        @endphp
        <div class="rep-proforma-invoice">
            <div class="si-document--cart-wrap">
                @include('components.sales-invoice.document', ['document' => $invoicePreview, 'context' => 'web'])
            </div>
        </div>

        @if ($order->isProforma())
            <x-rep-proforma-payments-ledger :order="$order" :split="$splitPay" :catalog="$catalog" />
        @endif

        <div class="rep-wizard-actions" style="margin-top: 0.75rem;">
            <a href="{{ route('representative.proforma.pdf', $order) }}"
               class="rep-btn-secondary"
               target="_blank"
               rel="noopener">
                دانلود PDF پیش‌فاکتور
            </a>
        </div>

        @php
            $usesSplit = $splitPay->usesSplitPlan($order);
            $canPay = $order->canRepresentativePayProforma();
            $cashGwDef = $catalog->definition($splitPay->cashGateway($order));
        @endphp

        @if ($order->isProforma() && ! $order->isPaid())
            <div class="rep-payment-info rep-payment-info--split">
                <h3 class="rep-payment-info__title">پرداخت پیش‌فاکتور</h3>
                <p class="rep-wizard-hint rep-payment-info__lead">
                    پرداخت از <strong>پنل نماینده</strong> برای مشتری <strong>{{ $order->user?->name }}</strong> ثبت می‌شود.
                    @if ($creditPlan)
                        طرح: <strong>{{ $creditPlan->name }}</strong>
                        (اعتباری {{ $gatewayLabel }} · نقدی {{ $cashGwDef['label'] ?? '—' }}).
                    @endif
                    @if ($usesSplit)
                        تا وقتی <strong>مجموع اعتبار و نقد</strong> با مبلغ فاکتور برابر نشود، پیش‌فاکتور بسته نمی‌شود.
                    @endif
                </p>

                @if (! $order->payments()->where('status', \App\Models\Payment::STATUS_SUCCESS)->exists())
                    @php
                        $gwType = $catalog->definition((string) $order->payment_method)['type'] ?? 'cash';
                        $canEditSplit = $creditPlan
                            ? $creditPlan->allowsRepresentativeCashPortion()
                            : ($gwType === \App\Services\Payment\PaymentGatewayCatalog::TYPE_CREDIT);
                    @endphp
                    @if ($canEditSplit)
                        <div class="rep-split-plan rep-split-plan--inline">
                            <label class="rep-field rep-field--grow">
                                <span class="rep-field__label">مبلغ نقدی (ریال)</span>
                                <input type="text"
                                       inputmode="numeric"
                                       wire:model.live="plannedCashEditRial"
                                       class="rep-field__input rep-field__input--rial-lg"
                                       placeholder="خالی = کل مبلغ اعتباری"
                                       dir="ltr"
                                       autocomplete="off">
                            </label>
                            <button type="button"
                                    class="rep-btn-secondary"
                                    wire:click="saveSplitPaymentPlan"
                                    wire:loading.attr="disabled"
                                    wire:target="saveSplitPaymentPlan,payCashPortion,payCreditPortion,payProformaFromPage,requestReReservation">
                                <span wire:loading.remove wire:target="saveSplitPaymentPlan">ذخیره طرح</span>
                                <span wire:loading wire:target="saveSplitPaymentPlan">در حال ذخیره…</span>
                            </button>
                            <p class="rep-wizard-hint">مابقی = اعتباری ({{ $gatewayLabel }}) · نقدی از درگاه {{ $cashGwDef['label'] ?? 'نقدی' }}</p>
                        </div>
                    @endif
                @endif

                @if ($usesSplit)
                    <div class="rep-split-summary rep-split-summary--panel">
                        <div class="rep-split-summary__item rep-split-summary__item--credit">
                            <span class="rep-split-summary__label">اعتبار · {{ $gatewayLabel }}</span>
                            <strong>{{ \App\Support\ShopFormatter::money($splitPay->plannedCreditAmount($order)) }}</strong>
                            <span class="rep-split-summary__paid">پرداخت‌شده {{ \App\Support\ShopFormatter::money($splitPay->paidCreditAmount($order)) }}</span>
                        </div>
                        <div class="rep-split-summary__item rep-split-summary__item--cash">
                            <span class="rep-split-summary__label">نقدی · {{ $cashGwDef['label'] ?? '—' }}</span>
                            <strong>{{ \App\Support\ShopFormatter::money($splitPay->plannedCashAmount($order)) }}</strong>
                            <span class="rep-split-summary__paid">پرداخت‌شده {{ \App\Support\ShopFormatter::money($splitPay->paidCashAmount($order)) }}</span>
                        </div>
                        <div class="rep-split-summary__item rep-split-summary__item--total">
                            <span class="rep-split-summary__label">مانده کل سفارش</span>
                            <strong>{{ \App\Support\ShopFormatter::money($order->remainingAmount()) }}</strong>
                        </div>
                    </div>

                    @if ($canPay && $splitPay->remainingCashAmount($order) > 0)
                        <div class="rep-cash-pay-box">
                            <h4 class="rep-cash-pay-box__title">پرداخت نقدی — سداد / بانک ملی</h4>
                            <p class="rep-wizard-hint">
                                مانده نقد: <strong>{{ \App\Support\ShopFormatter::money($splitPay->remainingCashAmount($order)) }}</strong>
                                — اگر فیلد خالی باشد، کل مانده نقدی پرداخت می‌شود.
                            </p>
                            <div class="rep-cash-pay-box__row">
                                <label class="rep-field rep-field--grow">
                                    <span class="rep-field__label">مبلغ این پرداخت (ریال)</span>
                                    <input type="text"
                                           inputmode="numeric"
                                           wire:model.live="cashPayAmount"
                                           class="rep-field__input rep-field__input--rial-lg"
                                           placeholder="مثلاً {{ number_format($splitPay->remainingCashAmount($order) * 10) }}"
                                           dir="ltr"
                                           autocomplete="off">
                                </label>
                                <button type="button"
                                        class="rep-btn-primary"
                                        wire:click="payCashPortion"
                                        wire:loading.attr="disabled"
                                        wire:target="payCashPortion,{{ $repProformaPayTargets }}">
                                    <span wire:loading.remove wire:target="payCashPortion">پرداخت نقدی</span>
                                    <span wire:loading wire:target="payCashPortion">…</span>
                                </button>
                            </div>
                        </div>
                    @endif

                    @if ($darikCreditPay && ! $customerDarikOk)
                        <p class="rep-wizard-hint rep-darik-wallet-hint">
                            برای پرداخت اعتبار داریک، شناسه ۱۶ رقمی کیف پول مشتری (شروع با <span dir="ltr">5892</span>) لازم است — با زدن دکمه پرداخت اعتبار، مودال ورود شناسه باز می‌شود.
                        </p>
                    @endif

                    @if ($betaCreditPay)
                        <p class="rep-wizard-hint">
                            پرداخت بتا: ابتدا <strong>استعلام اعتبار</strong> و انتخاب اقساط در پاپ‌آپ انجام می‌شود. اگر سقف اعتبار از مانده سفارش کمتر باشد، مابقی با درگاه نقدی پیش‌فرض (<strong>سداد / بانک ملی</strong>) پرداخت می‌شود.
                        </p>
                    @endif

                    @if ($canPay && $splitPay->remainingCreditAmount($order) > 0)
                        <button type="button"
                                class="rep-btn-primary rep-payment-info__pay"
                                wire:click="payCreditPortion"
                                wire:loading.attr="disabled"
                                wire:target="payCreditPortion,{{ $repProformaPayTargets }}">
                            <span wire:loading.remove wire:target="payCreditPortion">پرداخت اعتبار ({{ \App\Support\ShopFormatter::money($splitPay->remainingCreditAmount($order)) }})</span>
                            <span wire:loading wire:target="payCreditPortion">در حال اتصال…</span>
                        </button>
                    @endif
                @else
                    <div class="rep-proforma-pay-row">
                        <div class="rep-proforma-gateway">
                            <span class="rep-proforma-gateway__label">درگاه پرداخت</span>
                            <span class="rep-proforma-gateway__value">
                                <x-checkout-option-icon :src="$gatewayIcon" :alt="$gatewayLabel" />
                                <strong>{{ $gatewayLabel }}</strong>
                            </span>
                        </div>
                        <div class="rep-proforma-amount">
                            <span class="rep-proforma-gateway__label">مانده قابل پرداخت</span>
                            <strong class="rep-proforma-amount__value">{{ \App\Support\ShopFormatter::money($order->remainingAmount()) }}</strong>
                        </div>
                    </div>

                    @if ($canPay)
                        <button type="button"
                                class="rep-btn-primary rep-payment-info__pay"
                                wire:click="payProformaFromPage"
                                wire:loading.attr="disabled"
                                wire:target="payProformaFromPage,{{ $repProformaPayTargets }}">
                            <span wire:loading.remove wire:target="payProformaFromPage">پرداخت و رفتن به درگاه</span>
                            <span wire:loading wire:target="payProformaFromPage">در حال اتصال…</span>
                        </button>
                    @endif
                @endif

                @if ($canPay && $order->stock_reserved_until)
                    <p class="rep-wizard-hint rep-proforma-reservation">
                        مهلت رزرو موجودی تا <strong>{{ $order->stock_reserved_until->shopJalali() }}</strong>
                    </p>
                @elseif (! $order->hasActiveStockReservation())
                    @php
                        $reservationRequest = $order->latestReservationRequest()->first();
                    @endphp
                    <p class="rep-wizard-error">
                        @if (! $order->stock_reserved)
                            رزرو موجودی فعال نیست.
                        @else
                            مهلت رزرو تمام شده.
                        @endif
                        برای پرداخت، درخواست رزرو مجدد را برای بنکدار بفرستید.
                    </p>
                    @if ($reservationRequest?->isPending())
                        <p class="rep-wizard-hint rep-reservation-request rep-reservation-request--pending">
                            درخواست رزرو مجدد در {{ $reservationRequest->created_at->shopJalali() }} ثبت شد و در انتظار بررسی بنکدار است.
                        </p>
                    @else
                        @if ($reservationRequest?->status === \App\Models\ProformaReservationRequest::STATUS_REJECTED)
                            <p class="rep-wizard-hint rep-reservation-request rep-reservation-request--rejected">
                                درخواست قبلی رد شد{{ $reservationRequest->response_note ? ': '.$reservationRequest->response_note : '.' }}
                            </p>
                        @endif
                        <button type="button"
                                class="rep-btn-primary rep-payment-info__pay"
                                wire:click="requestReReservation"
                                wire:loading.attr="disabled"
                                wire:target="requestReReservation,{{ $repProformaPayTargets }}">
                            <span wire:loading.remove wire:target="requestReReservation">درخواست رزرو مجدد</span>
                            <span wire:loading wire:target="requestReReservation">در حال ثبت…</span>
                        </button>
                    @endif
                @endif
            </div>

        @elseif ($order->isProforma() && $order->isPaid())
            <p class="rep-wizard-hint rep-payment-info__paid">این پیش‌فاکتور تسویه شده است.</p>
        @endif

        <dl class="rep-proforma-summary">
            <div class="rep-proforma-summary__row">
                <dt>جمع اقلام</dt>
                <dd>{{ \App\Support\ShopFormatter::money((int) $order->total_amount) }}</dd>
            </div>
            @if ($order->freightCarrier)
                <div class="rep-proforma-summary__row">
                    <dt>باربری</dt>
                    <dd>{{ $order->freightCarrier->displayLabel() }}</dd>
                </div>
            @endif
            @if ($creditPlan)
                <div class="rep-proforma-summary__row">
                    <dt>طرح پرداخت</dt>
                    <dd>{{ $creditPlan->name }}</dd>
                </div>
            @endif
            @if ($order->vatAmount() > 0)
                <div class="rep-proforma-summary__row">
                    <dt>ارزش افزوده ({{ config('shop.invoice.vat_percent', 10) }}٪)</dt>
                    <dd>{{ \App\Support\ShopFormatter::money($order->vatAmount()) }}</dd>
                </div>
            @endif
            <div class="rep-proforma-summary__row rep-proforma-summary__row--gateway">
                <dt>درگاه پرداخت</dt>
                <dd class="rep-proforma-summary__gateway">
                    <x-checkout-option-icon :src="$gatewayIcon" :alt="$gatewayLabel" />
                    <span>{{ $gatewayLabel }}</span>
                </dd>
            </div>
            @if ($order->paidAmount() > 0)
                <div class="rep-proforma-summary__row">
                    <dt>پرداخت‌شده</dt>
                    <dd>{{ \App\Support\ShopFormatter::money($order->paidAmount()) }}</dd>
                </div>
            @endif
            <div class="rep-proforma-summary__row rep-proforma-summary__row--total">
                <dt>مبلغ نهایی</dt>
                <dd>{{ \App\Support\ShopFormatter::money((int) $order->final_amount) }}</dd>
            </div>
        </dl>

    </section>

    @if ($showBetaCheckoutModal)
        <div class="rep-darik-wallet-backdrop rep-darik-wallet-backdrop--no-dismiss"
             role="presentation"
             wire:key="rep-beta-checkout-modal">
            <div class="rep-darik-wallet-modal rep-beta-checkout-modal"
                 role="dialog"
                 aria-modal="true"
                 aria-labelledby="repBetaCheckoutTitle">
                <button type="button"
                        class="rep-modal__close rep-darik-wallet-modal__close"
                        wire:click="cancelBetaCheckoutModal"
                        aria-label="بستن">×</button>
                <h3 id="repBetaCheckoutTitle" class="rep-darik-wallet-modal__title">پرداخت اقساطی بتا (رفاه)</h3>
                @php
                    $betaNc = \App\Rules\IranianNationalCode::normalize((string) ($order->user?->national_code ?? ''));
                    $betaNcDisplay = strlen($betaNc) >= 9 && strlen($betaNc) <= 10
                        ? str_pad($betaNc, 10, '0', STR_PAD_LEFT)
                        : $betaNc;
                    $betaPhoneDigits = preg_replace('/\D/u', '', (string) ($order->user?->phone ?? '')) ?? '';
                    if (strlen($betaPhoneDigits) === 10 && str_starts_with($betaPhoneDigits, '9')) {
                        $betaPhoneDigits = '0'.$betaPhoneDigits;
                    }
                @endphp
                <p class="rep-darik-wallet-modal__hint">
                    مشتری: <strong>{{ $order->user?->name }}</strong>
                    @if ($betaNcDisplay !== '')
                        — کد ملی <span dir="ltr">{{ $betaNcDisplay }}</span>
                    @endif
                    @if ($betaPhoneDigits !== '')
                        — موبایل <span dir="ltr">{{ $betaPhoneDigits }}</span>
                    @endif
                </p>

                @if ($betaModalStep === 'inquiry')
                    <p class="rep-wizard-hint">طبق مستند بتا، ابتدا استعلام اعتبار را بگیرید؛ سپس اقساط و مبلغ فروش را تأیید کنید.</p>
                    @if ($betaInquiryError)
                        <p class="rep-beta-inquiry-inline-error" role="alert">{{ $betaInquiryError }}</p>
                    @endif
                    <button type="button"
                            class="rep-btn-primary rep-beta-checkout-modal__inquiry"
                            wire:click="runBetaInquiry"
                            wire:loading.attr="disabled"
                            wire:target="runBetaInquiry">
                        <span wire:loading.remove wire:target="runBetaInquiry">دریافت استعلام اعتبار</span>
                        <span wire:loading wire:target="runBetaInquiry">در حال استعلام…</span>
                    </button>
                @elseif ($betaModalStep === 'otp')
                    @if ($betaInquiryRows !== [])
                        <dl class="rep-beta-inquiry-rows rep-beta-inquiry-rows--compact">
                            @foreach ($betaInquiryRows as $row)
                                <div data-kind="{{ $row['kind'] ?? '' }}">
                                    <dt>{{ $row['label'] }}</dt>
                                    <dd dir="ltr" class="{{ 'rep-beta-inquiry-rows__value--'.($row['kind'] ?? 'text') }}">{{ $row['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                    <p class="rep-wizard-hint">
                        اقساط: <strong>{{ $betaInstallments }}</strong>
                        — ماه شروع: <strong>{{ $betaStartMonthOptions[$betaStartMonth] ?? $betaStartMonth }}</strong>
                        — مبلغ: <strong dir="ltr">{{ $betaSaleAmountRial }}</strong> ریال
                    </p>
                    @if ($betaOtpSent)
                        <p class="rep-wizard-hint rep-beta-otp-hint">
                            رمز یکبارمصرف برای مشتری ارسال شد. پس از دریافت از مشتری، در کادر زیر وارد کنید.
                        </p>
                    @endif
                    @if ($betaOtpError)
                        <p class="rep-beta-inquiry-inline-error" role="alert">{{ $betaOtpError }}</p>
                    @endif
                    <label class="rep-field rep-field--grow rep-beta-otp-field">
                        <span class="rep-field__label">رمز یکبارمصرف (OTP)</span>
                        <input type="text"
                               inputmode="numeric"
                               autocomplete="one-time-code"
                               dir="ltr"
                               wire:model="betaOtpInput"
                               class="rep-field__input rep-beta-otp-input"
                               placeholder="رمز پیامک‌شده">
                    </label>
                    @error('betaOtpInput') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                @elseif ($betaModalStep === 'configure')
                    @if ($betaInquiryRows !== [])
                        <dl class="rep-beta-inquiry-rows">
                            @foreach ($betaInquiryRows as $row)
                                <div data-kind="{{ $row['kind'] ?? '' }}">
                                    <dt>{{ $row['label'] }}</dt>
                                    <dd dir="ltr" class="{{ 'rep-beta-inquiry-rows__value--'.($row['kind'] ?? 'text') }}">{{ $row['value'] }}</dd>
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
                                        wire:click="reloadBetaStartMonths"
                                        wire:loading.attr="disabled"
                                        wire:target="reloadBetaStartMonths">
                                    بارگذاری مجدد ماه‌ها
                                </button>
                            @endif
                        </label>
                        <label class="rep-field rep-field--grow">
                            <span class="rep-field__label">مبلغ فروش اعتباری (ریال)</span>
                            <input type="text"
                                   inputmode="numeric"
                                   dir="ltr"
                                   wire:model="betaSaleAmountRial"
                                   class="rep-field__input rep-field__input--rial-lg"
                                   autocomplete="off">
                        </label>
                    </div>
                    @error('betaInstallments') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                    @error('betaStartMonth') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                    @error('betaSaleAmountRial') <p class="rep-wizard-error">{{ $message }}</p> @enderror
                @endif

                <div class="rep-darik-wallet-modal__actions">
                    @if ($betaModalStep === 'configure')
                        <button type="button"
                                class="rep-btn-primary"
                                wire:click="confirmBetaCheckoutModal"
                                @disabled($betaStartMonth === '' || $betaInstallments < 1)
                                wire:loading.attr="disabled"
                                wire:target="confirmBetaCheckoutModal">
                            <span wire:loading.remove wire:target="confirmBetaCheckoutModal">ارسال رمز به مشتری</span>
                            <span wire:loading wire:target="confirmBetaCheckoutModal">در حال اتصال به بتا…</span>
                        </button>
                    @elseif ($betaModalStep === 'otp')
                        <button type="button"
                                class="rep-btn-primary"
                                wire:click="submitBetaOtpModal"
                                wire:loading.attr="disabled"
                                wire:target="submitBetaOtpModal">
                            <span wire:loading.remove wire:target="submitBetaOtpModal">ثبت فروش و تکمیل پرداخت</span>
                            <span wire:loading wire:target="submitBetaOtpModal">در حال ثبت…</span>
                        </button>
                        <button type="button"
                                class="rep-btn-secondary"
                                wire:click="resendBetaOtpModal"
                                wire:loading.attr="disabled"
                                wire:target="resendBetaOtpModal">
                            ارسال مجدد رمز
                        </button>
                    @endif
                    <button type="button"
                            class="rep-btn-secondary"
                            wire:click="cancelBetaCheckoutModal"
                            wire:loading.attr="disabled"
                            wire:target="runBetaInquiry,confirmBetaCheckoutModal,submitBetaOtpModal,resendBetaOtpModal">
                        انصراف
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if ($showDarikWalletModal)
        <div class="rep-darik-wallet-backdrop"
             role="presentation"
             wire:click="cancelDarikWalletModal"
             wire:key="rep-darik-wallet-modal">
            <div class="rep-darik-wallet-modal"
                 role="dialog"
                 aria-modal="true"
                 aria-labelledby="repDarikWalletTitle"
                 wire:click.stop>
                <h3 id="repDarikWalletTitle" class="rep-darik-wallet-modal__title">شناسه کیف پول داریک مشتری</h3>
                <p class="rep-darik-wallet-modal__hint">
                    برای مشتری <strong>{{ $order->user?->name }}</strong> — ۱۶ رقم که با <span dir="ltr">5892</span> شروع می‌شود (روی کارت یا اپ داریک).
                </p>
                <label class="rep-field__label" for="rep-darik-member-code">شناسه کاربری داریک</label>
                <input id="rep-darik-member-code"
                       type="text"
                       inputmode="numeric"
                       autocomplete="off"
                       dir="ltr"
                       maxlength="16"
                       placeholder="5892xxxxxxxxxxxx"
                       wire:model="darikMemberCodeDraft"
                       class="rep-field__input rep-darik-wallet-modal__input"
                       @keydown.enter.prevent="$wire.confirmDarikWalletModal()">
                @error('darikMemberCodeDraft')
                    <p class="rep-wizard-error">{{ $message }}</p>
                @enderror
                <div class="rep-darik-wallet-modal__actions">
                    <button type="button"
                            class="rep-btn-primary"
                            wire:click="confirmDarikWalletModal"
                            wire:loading.attr="disabled"
                            wire:target="confirmDarikWalletModal">
                        <span wire:loading.remove wire:target="confirmDarikWalletModal">
                            @if ($darikPayIntent === 'credit' || $darikPayIntent === 'full')
                                تأیید و رفتن به پرداخت
                            @else
                                تأیید و ذخیره
                            @endif
                        </span>
                        <span wire:loading wire:target="confirmDarikWalletModal">در حال اتصال…</span>
                    </button>
                    <button type="button"
                            class="rep-btn-secondary"
                            wire:click="cancelDarikWalletModal"
                            wire:loading.attr="disabled"
                            wire:target="confirmDarikWalletModal">
                        انصراف
                    </button>
                </div>
            </div>
        </div>
    @endif

    <x-rep-wizard-busy-overlay
        :targets="$repProformaPayTargets"
        message="در حال پردازش…"
        hint="تا اتصال به درگاه یا ثبت درخواست صبر کنید."
    />
</x-filament-panels::page>
