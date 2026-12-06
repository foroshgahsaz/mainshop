@extends('layouts.shop')

@section('title', 'پرداخت اقساطی بتا | '.site_name())

@section('meta')
    <meta name="robots" content="noindex, nofollow">
@endsection

@section('body_class', 'account-page beta-otp-page')

@section('content')
@php
    $orderTracking = $order?->tracking_code;
    $amountLabel = function_exists('shop_money')
        ? shop_money($payment->amount)
        : number_format((int) $payment->amount).' تومان';
@endphp

<x-account-layout title="پرداخت اقساطی بتا" active="orders">
    @if (session('error'))
        <div class="mb-4 p-3 bg-red-50 text-red-700 rounded-xl text-sm">{{ session('error') }}</div>
    @endif
    @if (session('success'))
        <div class="mb-4 p-3 bg-emerald-50 text-emerald-700 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 p-3 bg-red-50 text-red-700 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    <div class="shop-card p-5 mb-4 darik-otp-card">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
                <p class="text-xs text-gray-400 mb-1">بستر تأمین اعتبار بانک رفاه (بتا)</p>
                <h2 class="font-bold text-navy text-lg">تنظیم اقساط و تأیید OTP</h2>
            </div>
            <span class="text-xs bg-amber-50 text-amber-800 px-3 py-1 rounded-full">فقط نماینده / مشتری</span>
        </div>

        <dl class="grid gap-2 text-sm mb-5 border-b border-gray-100 pb-4">
            @if ($orderTracking)
                <div class="flex justify-between gap-3">
                    <dt class="text-gray-500">کد سفارش</dt>
                    <dd class="font-bold text-navy" dir="ltr">{{ $orderTracking }}</dd>
                </div>
            @endif
            <div class="flex justify-between gap-3">
                <dt class="text-gray-500">کد پرداخت</dt>
                <dd class="font-medium" dir="ltr">{{ $payment->tracking_code }}</dd>
            </div>
            <div class="flex justify-between gap-3 items-center">
                <dt class="text-gray-500">مبلغ</dt>
                <dd class="text-lg font-black text-brand-green">{{ $amountLabel }}</dd>
            </div>
        </dl>

        @if (! empty($checkoutConfirmed) && $selectedInstallments > 0 && $selectedStartMonth !== '')
            <p class="text-sm text-emerald-800 bg-emerald-50 rounded-xl px-3 py-2 mb-4">
                اقساط و مبلغ در پاپ‌آپ نماینده تأیید شده است. فقط ارسال OTP و ثبت نهایی مانده است.
            </p>
        @endif

        @if ($installmentOptions === [])
            <p class="text-sm text-red-600 mb-4">هیچ گزینه قسطی در تنظیمات ادمین (بتا) فعال نیست.</p>
        @else
            <form method="post" action="{{ $requestOtpUrl }}" class="mb-6 space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="beta-installments" class="block text-sm font-bold text-navy mb-2">تعداد اقساط</label>
                        <select
                            id="beta-installments"
                            name="number_of_installments"
                            required
                            class="w-full rounded-xl border-gray-200 text-sm"
                            @if($otpSent || (! empty($checkoutConfirmed) && $selectedInstallments > 0)) disabled @endif
                        >
                            <option value="">انتخاب کنید</option>
                            @foreach ($installmentOptions as $option)
                                <option value="{{ $option['installments'] }}"
                                    @selected((int) old('number_of_installments', $selectedInstallments) === (int) $option['installments'])>
                                    {{ $option['label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="beta-start-month" class="block text-sm font-bold text-navy mb-2">ماه شروع اقساط</label>
                        <p class="text-xs text-gray-500 mb-2">اولین ماهی که قسط از حساب مشتری برداشت می‌شود.</p>
                        <select
                            id="beta-start-month"
                            name="start_date_year_month"
                            required
                            class="w-full rounded-xl border-gray-200 text-sm"
                            @if($otpSent || (! empty($checkoutConfirmed) && $selectedStartMonth !== '')) disabled @endif
                        >
                            <option value="">انتخاب کنید</option>
                            @foreach ($startMonths as $key => $label)
                                <option value="{{ $key }}"
                                    @selected(old('start_date_year_month', $selectedStartMonth) === $key)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        @if ($startMonthsError)
                            <p class="text-xs text-amber-700 mt-1">بارگذاری ماه‌ها از بتا ناموفق: {{ $startMonthsError }}</p>
                        @endif
                    </div>
                </div>
                @unless($otpSent)
                    <button type="submit" class="shop-btn-gold w-full sm:w-auto">
                        ارسال رمز یکبارمصرف به مشتری
                    </button>
                @endunless
            </form>
        @endif

        @if ($otpSent)
            <p class="text-sm text-gray-600 leading-7 mb-4">
                رمز یکبارمصرف برای مشتری ارسال شد. پس از دریافت از مشتری، رمز را وارد کنید تا فروش اقساطی در بتا ثبت شود.
            </p>

            <form method="post" action="{{ $confirmUrl }}" class="darik-otp-form">
                @csrf
                <label for="beta-otp" class="block text-sm font-bold text-navy mb-2">رمز یکبارمصرف (OTP)</label>
                <input
                    id="beta-otp"
                    name="otp"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    required
                    autofocus
                    class="darik-otp-form__input"
                    placeholder="رمز پیامک‌شده"
                    value="{{ old('otp') }}"
                >
                <button type="submit" class="shop-btn-gold darik-otp-form__submit">
                    ثبت فروش و تکمیل پرداخت
                </button>
            </form>
        @endif

        <form method="post" action="{{ $cancelUrl }}" class="mt-4">
            @csrf
            <button type="submit" class="text-sm text-gray-500 hover:text-red-600">انصراف از پرداخت</button>
        </form>
    </div>
</x-account-layout>
@endsection