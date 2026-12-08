@php
    $exchanges = is_array($payment->raw_response['gateway_exchanges'] ?? null)
        ? $payment->raw_response['gateway_exchanges']
        : [];
@endphp
<section class="admin-order__section admin-order__section--gateway-exchanges">
    <h2 class="admin-order__section-title">گفت‌وگو با درگاه (به ترتیب زمان)</h2>
    @if ($exchanges === [])
        <p class="admin-order__hint">
            برای پرداخت‌های جدید پس از deploy، هر درخواست/پاسخ بتا در
            <code dir="ltr">gateway_exchanges</code>
            ذخیره می‌شود. پرداخت‌های قدیمی فقط آخرین snapshot در بلوک زیر را دارند؛ مسیر audit در یادداشت‌ها را هم ببینید.
        </p>
    @else
        <p class="admin-order__hint">
            هر ردیف یک فراخوانی HTTP از <strong>سرور فروشگاه</strong> به API بانک رفاه است (نه مرورگر مشتری).
            در <code>beta_credit_consume</code> فیلد <code>otp</code> عمداً <code>***</code> ذخیره می‌شود؛ رمز واقعی فقط در همان لحظه به بانک ارسال می‌شود.
            تعداد ارقام ارسالی در <code>otp_digit_count</code> دیده می‌شود.
        </p>
        <ol class="admin-order__gateway-exchanges" dir="ltr">
            @foreach ($exchanges as $index => $entry)
                <li class="admin-order__gateway-exchange" wire:key="gw-exchange-{{ $payment->id }}-{{ $index }}">
                    <div class="admin-order__gateway-exchange-head">
                        <strong>{{ $entry['operation'] ?? '—' }}</strong>
                        @if (! empty($entry['http_status']))
                            <span class="admin-order__badge">HTTP {{ $entry['http_status'] }}</span>
                        @endif
                        <time>{{ $entry['at'] ?? '' }}</time>
                    </div>
                    @if (! empty($entry['request']))
                        <p class="admin-order__gateway-exchange-label">Request</p>
                        <pre class="admin-order__raw-json admin-order__raw-json--compact">{{ json_encode($entry['request'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    @endif
                    @if (! empty($entry['response']))
                        <p class="admin-order__gateway-exchange-label">Response</p>
                        <pre class="admin-order__raw-json admin-order__raw-json--compact">{{ json_encode($entry['response'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</section>