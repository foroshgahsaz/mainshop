<x-filament-panels::page>
    @php
        /** @var \App\Models\Order $order */
        $order = $this->record;
    @endphp

    <div class="admin-order" data-admin-order>
        {{-- هدر سفارش — قابل جایگزینی با HTML سفارشی --}}
        <header class="admin-order__header">
            <div class="admin-order__header-main">
                <h1 class="admin-order__title">سفارش #{{ $order->tracking_code }}</h1>
                <p class="admin-order__subtitle">
                    ثبت‌شده {{ $order->created_at?->shopJalali() }}
                    @if($order->user)
                        — مشتری: <strong>{{ $order->user->name }}</strong>
                        @if($order->user->national_code)
                            — کد ملی: <strong dir="ltr">{{ $order->user->national_code }}</strong>
                        @endif
                    @endif
                </p>
            </div>
            <div class="admin-order__header-badges">
                <span class="admin-order__badge admin-order__badge--status admin-order__badge--{{ $order->status }}">
                    {{ \App\Support\ShopLabels::orderStatus($order->status) }}
                </span>
                <span class="admin-order__badge admin-order__badge--payment">
                    {{ \App\Support\ShopLabels::orderPaymentMethodLabel($order) }}
                </span>
                @if($order->isPaid())
                    <span class="admin-order__badge admin-order__badge--paid">پرداخت شده</span>
                @elseif($order->hasSuccessfulPayment())
                    <span class="admin-order__badge">پرداخت ناقص</span>
                @endif
            </div>
        </header>

        <div class="admin-order__layout">
            {{-- ستون اصلی --}}
            <div class="admin-order__main">
                @include('filament.orders.partials.items-table', ['order' => $order])

                @if($this->canAdminEditCoupon)
                    @include('filament.orders.partials.admin-coupon-edit', ['order' => $order])
                @endif

                @if($this->canAdminEditProforma)
                    @include('filament.orders.partials.proforma-items-edit', ['order' => $order])
                    @include('filament.orders.partials.proforma-invoice-lines-edit', ['order' => $order])
                    @include('filament.orders.partials.proforma-admin-modals')
                @elseif($this->canAdminEditShopInvoiceLines)
                    @include('filament.orders.partials.proforma-invoice-lines-edit', ['order' => $order])
                    @include('filament.orders.partials.proforma-admin-modals')
                @endif

                @include('filament.orders.partials.totals', ['order' => $order])

                @include('filament.orders.partials.financial-settlement-summary', ['order' => $order])

                @if($order->payments->isNotEmpty())
                    @include('filament.orders.partials.payments-table', ['order' => $order])
                @endif

                @if ($order->payment_method === 'tara')
                    @php
                        $taraPayment = $order->payments->where('gateway', 'tara')->sortByDesc('id')->first();
                        $taraPreview = app(\App\Services\Payment\TaraIpgPayloadPreview::class);
                        $taraPayload = $taraPayment
                            ? $taraPreview->forPayment($taraPayment, $order)
                            : $taraPreview->forOrder($order);
                    @endphp
                    @if ($taraPayload !== [])
                        @include('filament.partials.tara-ipg-payload-preview', ['payload' => $taraPayload])
                    @endif
                @endif

                @include('filament.orders.partials.notes-timeline', ['order' => $order])
            </div>

            {{-- سایدبار --}}
            <aside class="admin-order__sidebar">
                @include('filament.orders.partials.customer-box', ['order' => $order])
                @include('filament.orders.partials.address-box', ['order' => $order])
                @if(\App\Support\AdminAccess::canManageOrderStatusInAdmin())
                    @include('filament.orders.partials.order-actions', [
                        'order' => $order,
                        'editStatus' => $editStatus,
                        'editTracking' => $editTracking,
                    ])
                @endif
                @include('filament.orders.partials.order-meta', ['order' => $order])
            </aside>
        </div>
    </div>
</x-filament-panels::page>
