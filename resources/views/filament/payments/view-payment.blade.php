<x-filament-panels::page>
    @php
        /** @var \App\Models\Payment $payment */
        $payment = $this->record;
        $order = $payment->order;
    @endphp

    <div class="admin-order admin-payment" data-admin-payment>
        <header class="admin-order__header">
            <div class="admin-order__header-main">
                <h1 class="admin-order__title">پرداخت #{{ $payment->tracking_code }}</h1>
                <p class="admin-order__subtitle">
                    @if($payment->paid_at)
                        پرداخت‌شده {{ $payment->paid_at->shopJalali() }}
                    @else
                        ایجاد‌شده {{ $payment->created_at?->shopJalali() }}
                    @endif
                    @if($order)
                        — سفارش: <a href="{{ \App\Filament\Resources\OrderResource::getUrl('view', ['record' => $order]) }}" class="admin-order__link">#{{ $order->tracking_code }}</a>
                    @endif
                </p>
            </div>
            <div class="admin-order__header-badges">
                <span class="admin-order__badge admin-order__badge--payment-status admin-order__badge--pay-{{ $payment->status }}">
                    {{ \App\Support\ShopLabels::paymentStatus($payment->status) }}
                </span>
                <span class="admin-order__badge">{{ \App\Support\ShopLabels::gateway($payment->gateway) }}</span>
            </div>
        </header>

        <div class="admin-order__layout">
            <div class="admin-order__main">
                <section class="admin-order__section">
                    <h2 class="admin-order__section-title">جزئیات تراکنش</h2>
                    <dl class="admin-order__detail-grid">
                        <div><dt>مبلغ</dt><dd>{{ number_format($payment->amount) }} تومان</dd></div>
                        <div><dt>درگاه</dt><dd>{{ \App\Support\ShopLabels::gateway($payment->gateway) }}</dd></div>
                        <div><dt>کد پیگیری</dt><dd dir="ltr">{{ $payment->tracking_code }}</dd></div>
                        @if($payment->transaction_id)
                            <div><dt>Authority / تراکنش</dt><dd dir="ltr">{{ $payment->transaction_id }}</dd></div>
                        @endif
                        @if($payment->card_number)
                            <div><dt>شماره کارت</dt><dd dir="ltr">{{ $payment->card_number }}</dd></div>
                        @endif
                        <div><dt>تاریخ ایجاد</dt><dd>{{ $payment->created_at?->shopJalali() }}</dd></div>
                        @if($payment->paid_at)
                            <div><dt>تاریخ پرداخت</dt><dd>{{ $payment->paid_at->shopJalali() }}</dd></div>
                        @endif
                    </dl>
                </section>

                @if ($payment->gateway === 'tara')
                    @php
                        $taraPayload = app(\App\Services\Payment\TaraIpgPayloadPreview::class)->forPayment($payment);
                    @endphp
                    @if ($taraPayload !== [])
                        @include('filament.partials.tara-ipg-payload-preview', ['payload' => $taraPayload])
                    @endif
                @endif

                @include('filament.payments.partials.gateway-exchanges', ['payment' => $payment])

                <section class="admin-order__section">
                    <h2 class="admin-order__section-title">وضعیت فعلی درگاه (آخرین snapshot)</h2>
                    @if(is_array($payment->raw_response) && $payment->raw_response !== [])
                        @php
                            $rawSnapshot = $payment->raw_response;
                            unset($rawSnapshot['gateway_exchanges']);
                        @endphp
                        <pre class="admin-order__raw-json" dir="ltr">{{ json_encode($rawSnapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    @else
                        <p class="admin-order__empty">برای این پرداخت هنوز درخواست/پاسخ درگاه ذخیره نشده است. اگر خطا قبل از ارسال به درگاه بوده، دکمه «لاگ فایل پرداخت» را ببینید یا یک پرداخت تست جدید بعد از آخرین deploy بزنید.</p>
                    @endif
                </section>

                @include('filament.payments.partials.notes-timeline', ['payment' => $payment])
            </div>

            <aside class="admin-order__sidebar">
                @if($payment->wasPaidByRepresentative())
                    <section class="admin-order__box">
                        <h3 class="admin-order__box-title">پرداخت نمایندگی</h3>
                        <dl class="admin-order__meta-list">
                            <div><dt>نماینده</dt><dd>{{ $payment->paidByRepresentative?->name }}</dd></div>
                            <div><dt>موبایل نماینده</dt><dd dir="ltr">{{ $payment->paidByRepresentative?->phone }}</dd></div>
                            <div><dt>مشتری</dt><dd>{{ $payment->user?->name }}</dd></div>
                            <div><dt>موبایل مشتری</dt><dd dir="ltr">{{ $payment->user?->phone }}</dd></div>
                        </dl>
                    </section>
                @elseif($payment->user)
                    <section class="admin-order__box">
                        <h3 class="admin-order__box-title">پرداخت‌کننده</h3>
                        <dl class="admin-order__meta-list">
                            <div><dt>نام</dt><dd>{{ $payment->user->name }}</dd></div>
                            <div><dt>موبایل</dt><dd dir="ltr">{{ $payment->user->phone }}</dd></div>
                        </dl>
                    </section>
                @endif

                @if($order)
                    <section class="admin-order__box">
                        <h3 class="admin-order__box-title">سفارش مرتبط</h3>
                        <dl class="admin-order__meta-list">
                            <div><dt>کد</dt><dd dir="ltr">{{ $order->tracking_code }}</dd></div>
                            <div><dt>وضعیت</dt><dd>{{ \App\Support\ShopLabels::orderStatus($order->status) }}</dd></div>
                            <div><dt>مبلغ سفارش</dt><dd>{{ number_format($order->final_amount) }} تومان</dd></div>
                            <div><dt>روش</dt><dd>{{ \App\Support\ShopLabels::paymentMethod($order->payment_method) }}</dd></div>
                        </dl>
                        <a href="{{ \App\Filament\Resources\OrderResource::getUrl('view', ['record' => $order]) }}"
                           class="admin-order__btn admin-order__btn--secondary admin-order__btn--block">
                            مشاهده سفارش
                        </a>
                    </section>
                @endif
            </aside>
        </div>
    </div>
</x-filament-panels::page>
