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
            هر ردیف یک فراخوانی HTTP از <strong>سرور فروشگاه</strong> به API بانک رفاه است.
            بلوک <strong>درخواست سایت</strong> همان بدنه‌ای است که با <code>POST</code> JSON به URL نشان‌داده‌شده می‌رود (به‌جز <code>otp</code> که در DB ماسک است).
            بلوک <strong>پاسخ بانک</strong> همان JSON خام برگشتی است.
        </p>
        <ol class="admin-order__gateway-exchanges" dir="ltr">
            @foreach ($exchanges as $index => $entry)
                @php
                    $site = is_array($entry['site_request'] ?? null) ? $entry['site_request'] : null;
                    $bank = is_array($entry['bank_response'] ?? null) ? $entry['bank_response'] : null;
                    if ($site === null && ! empty($entry['request'])) {
                        $site = ['method' => 'POST', 'url' => '', 'body' => $entry['request'], 'json' => json_encode($entry['request'], JSON_UNESCAPED_UNICODE)];
                    }
                    if ($bank === null && ! empty($entry['response'])) {
                        $bank = ['http_status' => $entry['http_status'] ?? null, 'body' => $entry['response'], 'json' => json_encode($entry['response'], JSON_UNESCAPED_UNICODE)];
                    }
                @endphp
                <li class="admin-order__gateway-exchange" wire:key="gw-exchange-{{ $payment->id }}-{{ $index }}">
                    <div class="admin-order__gateway-exchange-head">
                        <strong>{{ $entry['operation'] ?? '—' }}</strong>
                        @if (! empty($entry['http_status']))
                            <span class="admin-order__badge">HTTP {{ $entry['http_status'] }}</span>
                        @endif
                        <time>{{ $entry['at'] ?? '' }}</time>
                    </div>
                    @if ($site !== null)
                        <p class="admin-order__gateway-exchange-label">درخواست سایت (ارسالی به API)</p>
                        @if (! empty($site['method']) || ! empty($site['url']))
                            <p class="admin-order__hint" style="margin: 0 0 0.35rem;">
                                <code>{{ $site['method'] ?? 'POST' }} {{ $site['url'] ?? '' }}</code>
                            </p>
                        @endif
                        @if (! empty($site['json']))
                            <pre class="admin-order__raw-json admin-order__raw-json--compact">{{ $site['json'] }}</pre>
                        @elseif (! empty($site['body']))
                            <pre class="admin-order__raw-json admin-order__raw-json--compact">{{ json_encode($site['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                        @endif
                    @endif
                    @if ($bank !== null)
                        <p class="admin-order__gateway-exchange-label">پاسخ بانک</p>
                        @if (! empty($bank['http_status']))
                            <p class="admin-order__hint" style="margin: 0 0 0.35rem;">HTTP {{ $bank['http_status'] }}</p>
                        @endif
                        @if (! empty($bank['json']))
                            <pre class="admin-order__raw-json admin-order__raw-json--compact">{{ $bank['json'] }}</pre>
                        @elseif (! empty($bank['body']))
                            <pre class="admin-order__raw-json admin-order__raw-json--compact">{{ json_encode($bank['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                        @endif
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</section>