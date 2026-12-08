<section class="admin-order__box admin-order__box--coupon">
    <h3 class="admin-order__box-title">کد تخفیف پیش‌فاکتور</h3>
    <p class="admin-order__hint">
        کد ثبت‌شده توسط نماینده را تا قبل از اولین پرداخت موفق می‌توانید ویرایش یا حذف کنید.
        @if($order->coupon)
            فعلی: <strong dir="ltr">{{ $order->coupon->code }}</strong>
        @else
            فعلاً کدی ثبت نشده.
        @endif
    </p>
    <div class="admin-order__coupon-form">
        <label class="admin-order__field">
            <span class="admin-order__field-label">کد تخفیف</span>
            <input type="text"
                   class="admin-order__input"
                   wire:model="adminCouponCode"
                   dir="ltr"
                   autocomplete="off"
                   placeholder="مثلاً REP10">
        </label>
        @error('coupon_code')
            <p class="admin-order__field-error">{{ $message }}</p>
        @enderror
        <div class="admin-order__form-actions">
            <button type="button"
                    class="fi-btn relative grid-flow-col items-center justify-center font-semibold outline-none transition duration-75 focus-visible:ring-2 rounded-lg fi-btn-color-primary fi-btn-size-md fi-btn-outlined gap-1.5 px-3 py-2 text-sm inline-grid shadow-sm bg-custom-600 text-white hover:bg-custom-500"
                    wire:click="applyAdminCoupon"
                    wire:loading.attr="disabled"
                    wire:target="applyAdminCoupon,removeAdminCoupon">
                <span wire:loading.remove wire:target="applyAdminCoupon">اعمال / به‌روزرسانی</span>
                <span wire:loading wire:target="applyAdminCoupon">در حال اعمال…</span>
            </button>
            @if($order->coupon_id)
                <button type="button"
                        class="fi-btn relative grid-flow-col items-center justify-center font-semibold outline-none transition duration-75 focus-visible:ring-2 rounded-lg fi-btn-color-gray fi-btn-size-md gap-1.5 px-3 py-2 text-sm inline-grid shadow-sm bg-white text-gray-950 ring-1 ring-gray-300 hover:bg-gray-50"
                        wire:click="removeAdminCoupon"
                        wire:loading.attr="disabled"
                        wire:target="applyAdminCoupon,removeAdminCoupon">
                    حذف کد
                </button>
            @endif
        </div>
    </div>
</section>