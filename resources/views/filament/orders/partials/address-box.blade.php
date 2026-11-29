<section class="admin-order__box admin-order__box--address">
    <h3 class="admin-order__box-title">آدرس تحویل</h3>
    @if($order->address)
        @if($this->canAdminEditShopDeliveryAddress ?? false)
            <form wire:submit="saveDeliveryAddress" class="admin-order__actions-form">
                <div class="admin-order__field">
                    <label class="admin-order__label">گیرنده</label>
                    <input type="text" wire:model="editReceiverName" class="admin-order__input">
                </div>
                <div class="admin-order__field">
                    <label class="admin-order__label">موبایل</label>
                    <input type="text" wire:model="editReceiverPhone" class="admin-order__input" dir="ltr">
                </div>
                <div class="admin-order__field">
                    <label class="admin-order__label">استان</label>
                    <input type="text" wire:model="editAddressProvince" class="admin-order__input">
                </div>
                <div class="admin-order__field">
                    <label class="admin-order__label">شهر</label>
                    <input type="text" wire:model="editAddressCity" class="admin-order__input">
                </div>
                <div class="admin-order__field">
                    <label class="admin-order__label">آدرس</label>
                    <textarea wire:model="editAddressText" class="admin-order__input" rows="3"></textarea>
                </div>
                <div class="admin-order__field">
                    <label class="admin-order__label">کد پستی</label>
                    <input type="text" wire:model="editPostalCode" class="admin-order__input" dir="ltr">
                </div>
                <p class="admin-order__hint">پس از پرداخت هم می‌توانید آدرس را اصلاح کنید (تا قبل از تحویل).</p>
                <button type="submit" class="admin-order__btn admin-order__btn--secondary admin-order__btn--block">
                    ذخیره آدرس
                </button>
            </form>
        @else
            <dl class="admin-order__meta-list">
                <div><dt>گیرنده</dt><dd>{{ $order->address->receiver_name }}</dd></div>
                <div><dt>موبایل</dt><dd dir="ltr">{{ $order->address->receiver_phone }}</dd></div>
                <div><dt>استان / شهر</dt><dd>{{ $order->address->province }} — {{ $order->address->city }}</dd></div>
                <div><dt>آدرس</dt><dd>{{ $order->address->address }}</dd></div>
                <div><dt>کد پستی</dt><dd dir="ltr">{{ $order->address->postal_code }}</dd></div>
            </dl>
        @endif
    @else
        <p class="admin-order__empty">آدرس ثبت نشده</p>
    @endif
</section>

@if($order->note)
<section class="admin-order__box admin-order__box--customer-note">
    <h3 class="admin-order__box-title">یادداشت مشتری هنگام خرید</h3>
    <p class="admin-order__customer-note">{{ $order->note }}</p>
</section>
@endif