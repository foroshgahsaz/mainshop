<section class="admin-order__box admin-order__box--actions">
    <h3 class="admin-order__box-title">مدیریت سفارش</h3>
    @if(\App\Support\AdminAccess::isAccountantOnly())
        <p class="admin-order__hint" style="margin-bottom:1rem;font-size:0.875rem;color:var(--gray-600);">
            پس از تأیید پرداخت، انتقال به <strong>پردازش انبار</strong> یا <strong>باطل (مالی)</strong> برای سفارش‌هایی که از انبار خارج نمی‌شوند (مثلاً تست درگاه) امکان‌پذیر است.
        </p>
        <p class="admin-order__field">
            <span class="admin-order__label">وضعیت فعلی</span>
            <span class="admin-order__badge admin-order__badge--status admin-order__badge--{{ $order->status }}">
                {{ \App\Support\ShopLabels::orderStatus($order->status) }}
            </span>
        </p>
        @if($order->canAdvanceToWarehouseProcessing())
            <button
                type="button"
                wire:click="advanceOrderToWarehouse"
                wire:confirm="وضعیت سفارش به «پردازش انبار» تغییر می‌کند. ادامه می‌دهید؟"
                class="admin-order__btn admin-order__btn--primary admin-order__btn--block"
            >
                تأیید پرداخت — پردازش انبار
            </button>
        @endif
        @if($order->canVoidForAccounting() && \App\Support\AdminAccess::canVoidOrderForAccountingInAdmin())
            <div class="admin-order__field" style="margin-top:0.75rem;">
                <label class="admin-order__label">دلیل باطل (اختیاری)</label>
                <textarea wire:model="accountingVoidReason" class="admin-order__input" rows="2" placeholder="مثلاً تست درگاه"></textarea>
            </div>
            <button
                type="button"
                wire:click="voidOrderForAccounting(accountingVoidReason)"
                wire:confirm="سفارش باطل (مالی) می‌شود، از لیست پردازش خارج می‌شود و در «باطل‌شده‌ها» قرار می‌گیرد. پیامک به مشتری ارسال نمی‌شود. ادامه؟"
                class="admin-order__btn admin-order__btn--secondary admin-order__btn--block"
                style="margin-top:0.5rem;"
            >
                باطل (مالی) — بدون خروج انبار
            </button>
        @endif
        @if($order->canExitWarehouse() && \App\Support\AdminAccess::canExitWarehouseInAdmin())
            <div class="admin-order__field">
                <label class="admin-order__label">کد رهگیری پست (اختیاری)</label>
                <input type="text" wire:model="editTracking" class="admin-order__input" dir="ltr" placeholder="POST-...">
            </div>
            <button
                type="button"
                wire:click="exitWarehouseToShipped"
                wire:confirm="خروج از انبار انجام شود و سفارش به «ارسال شده» و لیست خروجی‌ها برود؟"
                class="admin-order__btn admin-order__btn--primary admin-order__btn--block"
            >
                خروج از انبار
            </button>
        @elseif($order->canExitWarehouse())
            <p class="admin-order__hint" style="font-size:0.875rem;color:var(--gray-500);">
                این سفارش در پردازش انبار است؛ خروج از انبار توسط حسابداری یا ادمین انجام می‌شود.
            </p>
        @elseif(! $order->canAdvanceToWarehouseProcessing() && ! $order->canVoidForAccounting())
            <p class="admin-order__hint" style="font-size:0.875rem;color:var(--gray-500);">
                انتقال به پردازش انبار یا باطل مالی برای این سفارش در حال حاضر ممکن نیست (پرداخت یا وضعیت نامناسب).
            </p>
        @endif
    @else
    <form wire:submit="saveOrderMeta" class="admin-order__actions-form">
        <div class="admin-order__field">
            <label class="admin-order__label">وضعیت سفارش</label>
            <select wire:model="editStatus" class="admin-order__select admin-order__select--full">
                @foreach([
                    'draft' => 'پیش‌نویس نماینده',
                    'proforma' => 'پیش‌فاکتور نماینده',
                    'pending' => 'در انتظار',
                    'processing' => 'در حال پردازش',
                    'warehouse_processing' => 'پردازش انبار',
                    'shipped' => 'ارسال شده',
                    'delivered' => 'تحویل شده',
                    'canceled' => 'لغو شده',
                    'returned' => 'مرجوعی',
                ] as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div class="admin-order__field">
            <label class="admin-order__label">کد رهگیری پست</label>
            <input type="text" wire:model="editTracking" class="admin-order__input" dir="ltr" placeholder="POST-...">
        </div>

        @if($order->isRepresentativeOrder() && ($order->isDraft() || $order->isProforma()))
            <div class="admin-order__field">
                <label class="admin-order__label">باربری (نمایندگی)</label>
                <select wire:model="editFreightCarrierId" class="admin-order__select admin-order__select--full">
                    <option value="">— انتخاب —</option>
                    @foreach($this->freightCarrierOptions as $carrier)
                        <option value="{{ $carrier->id }}">{{ $carrier->displayLabel() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="admin-order__field">
                <label class="admin-order__label">درگاه پرداخت</label>
                <select wire:model="editPaymentGateway" class="admin-order__select admin-order__select--full">
                    @foreach($this->paymentGatewayOptions as $gateway)
                        <option value="{{ $gateway['name'] }}">{{ $gateway['label'] }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <button type="submit" class="admin-order__btn admin-order__btn--primary admin-order__btn--block">
            ذخیره تغییرات
        </button>
    </form>
    @endif
</section>
