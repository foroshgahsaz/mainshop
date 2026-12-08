# آموزش: افزودن درگاه پرداخت جدید

مرجع کوتاه در [DEVELOPER_GUIDE §9.12](../DEVELOPER_GUIDE.md#912-افزودن-درگاه-جدید-recipe). این فایل **گام‌به‌گام با نام فایل** است.

## قبل از شروع

- الگوهای موجود: `ZarinpalGateway` (نقدی REST)، `ParsianGateway` (نقدی SOAP / PEC)، `SadadGateway` (نقدی JSON / سداد)، `TaraGateway` (اعتباری + redirect میانی)، `SnappPayGateway` (اعتباری اقساطی — OAuth password + `payment/v1/token` + verify/settle، مبالغ **ریال**).
- مستندات درگاه سداد در repo: `docs/PHP-master.zip`، `docs/15470-51A234D3-CD9B-4DEB-8D6A-F9D72518FCB9.pdf`؛ مسیر مستعار `/payment/callback/bmi` همان سداد است اگر پنل بانک فقط این URL را بپذیرد.
- درگاه **نوپی (CPG)**: `docs/CPG Ver 2-5.pdf` — `NopayGateway`، `RequestToken` + `VerifyTransaction`.
  - خطای «پاسخ نامعتبر از درگاه»: بدنه غیرJSON از `api_base_url` — لاگ `nopay.cpg.non_json_or_http_error` در `laravel.log`.
  - Wrapper گاهی JSON را به‌صورت رشته برمی‌گرداند (`NopayCpgClient::decodeBody`); کد `-7` = احراز هویت (رمز خام یا AES اشتباه).
  - رمز: اگر `service_password_encrypted` پر باشد عیناً ارسال می‌شود؛ وگرنه AES-128-CBC با `public_key`+`private_key`.
  - `SettingsService::nopay()` رمز خالی `nopay` را با `?:` به `toopi`/env برنمی‌گرداند (`nopayCredential`).
  - `raw_response` پرداخت: `request` + `password_source` قبل از HTTP، سپس `response`؛ صفحه جزئیات پرداخت همیشه بخش «درخواست / پاسخ درگاه» را نشان می‌دهد.
- درگاه **داریک (کیف پول اعتباری)**: `docs/darik.pdf` — `DarikGateway` + `DarikApiClient`؛ جریان `Login` → `Order` → `SendOTP` → صفحه `/payment/darik/{tracking}` → `Confirm` با OTP پنج‌رقمی (بدون redirect خارجی).
- درگاه **بتا (بستر تأمین اعتبار بانک رفاه)**: `docs/BetaApiDoc (4).pdf` — `BetaGateway` + `BetaApiClient`؛ OAuth `api.rb24.ir/connect/token` + API Key؛ فقط **نماینده** (`shop_checkout => false` در config)؛ از طریق **CreditPlan** با `credit_gateway=beta`؛ **ویزارد:** فقط انتخاب طرح/درگاه بتا (بدون پاپ‌آپ)؛ **پیش‌فاکتور نماینده:** یک پاپ‌آپ = استعلام + اقساط + OTP + `consume` (`RepresentativeBetaInlinePaymentService`) بدون خروج به سایت؛ اگر سقف اعتبار کمتر از مانده باشد مابقی **سداد**؛ منوی **امکانات → استعلام بتا**؛ مسیر `/payment/beta/{tracking}` فقط fallback (مثلاً لینک قدیمی).
  - **استعلام:** `POST /credit/{nationalCode}/inquiry` → `{ nationalCode, credit, cellphone }`؛ UI سقف اعتبار + کد ملی (۱۰ رقم) + شماره موبایل.
  - **ماه شروع اقساط:** `GET /beta/1.0/date/validate` — map سال/ماه شمسی (`1404/01` → `1404 - فروردین`). این سرویس در مستند `status` ندارد؛ اگر پاسخ خالی باشد چهار ماه شمسی جاری به‌عنوان fallback. در `request`/`consume` هم `startDateYearMonth` و هم `startDate` (اول همان ماه) ارسال می‌شود. سقف اقساط بانک: ۳۶.
  - **لاگ کامل بانک per سفارش:** ستون JSON `orders.beta_gateway_audit` (`BetaOrderGatewayAudit`) — append-only شامل `inquiry`، `date_validate`، تأیید ویزارد/پیش‌فاکتور، سپس `request`/`consume` روی پرداخت. بدون مایگریشن این ستون، ذخیره رد می‌شود (لاگ `beta_gateway_audit_column_missing`).
  - **جریان نماینده:** ثبت پیش‌فاکتور با درگاه بتا → دکمه پرداخت → پاپ‌آپ: استعلام → اقساط/ماه شروع → `creditRequest` (رمز را **بانک** به موبایل مشتری SMS می‌کند، نه SMS.ir فروشگاه) → ورود OTP در پنل → `consume`. اگر سقف بتا کمتر از مانده باشد، ابتدا مابقی نقدی (سداد) سپس اعتبار. مودال بتا فقط با دکمه **×** یا «انصراف» بسته می‌شود (کلیک روی پس‌زمینه بسته نمی‌کند).
  - **OTP بتا:** طبق مستند بانک به همان `title` / `amount` / `numberOfInstallments` / `startDate*` / `requestId` درخواست حساس است؛ مبلغ ریالی قبل از `request` به ماندهٔ سفارش (و سقف استعلام) محدود می‌شود و مبلغ پرداخت = ریال÷۱۰. در `raw_response.beta.gateway_amount` مبلغ **ریال** ذخیره می‌شود؛ `payments.amount` **تومان** — `BetaGateway::sendSaleOtp` هم‌خوانی را با `amount×10` چک می‌کند. **تاریخچهٔ بانک:** هر `credit/request` و `credit/consume` در `raw_response.gateway_exchanges[]` و یادداشت audit با `metadata` — صفحه `/admin/payments/{id}`. پس از consume ناموفق، `raw_response` دیگر کل state قبلی را پاک نمی‌کند. ارقام فارسی OTP با `BetaOtpInput` نرمال می‌شوند. «ارسال مجدد» تا ۲ دقیقه بعد از درخواست اول مسدود است.
  - **لغو:** قبل از `consume`، انصراف در پنل نماینده یا دکمه **لغو درخواست بتا** در `/admin/orders/{id}` پرداخت `pending` را با `verify(..., cancel)` محلی لغو می‌کند — در `BetaApiClient` سرویس جداگانهٔ عودت/لغو پس از ثبت فروش پیاده‌سازی نشده (برخلاف دیجی‌پی).
- قرارداد: `app/Services/Payment/PaymentGatewayInterface.php`
  - `initiate(Payment, Order): string` — URL یا مسیر redirect
  - `verify(Payment, authority, status): GatewayVerificationResult`

---

## گام ۱ — ثبت در config

**فایل:** `config/payment.php`

```php
'mygateway' => [
    'driver' => MyGateway::class,
    'type' => 'cash', // یا credit — برای فیلتر checkout
    'label' => 'نام فارسی',
    'description' => '...',
    // کلیدهای env پیش‌فرض...
],
```

**فایل:** `.env.example` — متغیرهای env با پیشوند مناسب.

---

## گام ۲ — کلاس درگاه

**فایل:** `app/Services/Payment/MyGateway.php`

- `implements PaymentGatewayInterface`
- تنظیمات را از `SettingsService` بخوانید (مثل `zarinpal()` / `tara()`).
- مبالغ: دیتابیس **تومان**؛ برای API ریال از `AmountConverter`.

`PaymentGatewayManager` از `config('payment.gateways.{name}.driver')` نمونه می‌سازد — تغییر Manager لازم نیست اگر driver در config باشد.

---

## گام ۳ — فعال بودن در UI (حیاتی)

**فایل:** `app/Services/Payment/PaymentGatewayCatalog.php`

بدون این، درگاه در checkout **هرگز enabled نمی‌شود** (`default => false` در `isEnabled`):

1. در `isEnabled(string $name)` یک `case 'mygateway':` اضافه کنید.
2. در `iconUrl()` در صورت آپلود از settings، `match` را گسترش دهید.

`all()` و `enabled()` از config به‌صورت خودکار کلیدهای `gateways` را می‌خوانند.

---

## گام ۴ — تنظیمات ادمین (Settings DB)

**فایل:** `app/Services/Settings/SettingsService.php`

- متد `mygateway(): array` با `enabled`, `merchant_*`, `callback_url`, `icon`, ...
- از `$this->get('mygateway', 'key', default)` استفاده کنید.
- در انتهای آرایه: `...$this->gatewayCheckoutDisplayFields('mygateway')` برای نام/توضیح checkout.

**صفحه Filament (الگو):**

- کپی از `app/Filament/Pages/ManageZarinpal.php` → `ManageMyGateway.php`
- در فرم: `GatewayCheckoutDisplayFields::section()` + `mountState` / `saveState` (مثل زرین‌پال)
- ثبت در `app/Providers/Filament/AdminPanelProvider.php` → `->pages([...])`
- لینک در `resources/views/filament/partials/admin-sidebar.blade.php` (پنل «درگاه‌ها»)
- فقط **مدیر کامل** — مدیر فروش به درگاه‌ها دسترسی ندارد.

---

## گام ۵ — Callback و Route

**فایل:** `routes/web.php` — route GET/POST callback (با `?payment={tracking_code}` مثل موجود).

**فایل:** `app/Http/Controllers/PaymentController.php`

- متد public برای callback یا استفاده از `handleCallback` مشترک.
- `PaymentService::verify($payment, $authority, $status)` را صدا بزنید.

**فایل:** `bootstrap/app.php`

```php
$middleware->validateCsrfTokens(except: [
    'payment/callback',
    'payment/callback/tara',
    'payment/callback/mygateway', // اضافه
]);
```

اگر redirect میانی لازم است (مثل تارا): view در `resources/views/payments/` + متد در Controller.

---

## گام ۶ — مدل Payment

فیلد `payments.gateway` روی نام config (`mygateway`) ذخیره می‌شود — `PaymentService::createForOrder` و `initiate` از `payment_method` سفارش استفاده می‌کنند. مقدار enum/validation در checkout را بررسی کنید:

- `app/Livewire/Checkout/CheckoutPage.php` → `checkoutRules()` — `Rule::in($catalog->enabledNames())`

---

## گام ۷ — جاهایی که درگاه لیست می‌شود

| محل | فایل |
|-----|------|
| Checkout فروشگاه | `CheckoutPage` + `PaymentGatewayCatalog` |
| پرداخت مجدد سفارش | `Livewire/Account/OrderShow.php` |
| ویزارد نماینده | `OrderWizard.php` — `enabled()` |
| پیش‌فاکتور / ادمین سفارش | `ViewOrder.php`, `RepresentativeProformaPaymentService` |

معمولاً بعد از `isEnabled` در Catalog کافی است؛ اگر validation سخت‌گیرانه دارید، همان فایل‌ها را grep کنید: `enabledNames`, `payment_method`.

---

## گام ۸ — تست

- `tests/Feature/` — الگو: `CheckoutAndPaymentLaunchTest.php`, `TaraSplitPaymentTest.php`
- Sandbox درگاه + `SMS_DRIVER=log`
- بعد از deploy: callback واقعی با `APP_URL` درست

---

## گام ۹ — مستندات

- [DEVELOPER_GUIDE §9](../DEVELOPER_GUIDE.md) — پاراگراف درگاه جدید
- این فایل — اگر گام جدید اضافه شد
- `docs/dev/04-code-map.md` — نام کلاس
- `docs/PROJECT-PHASES.md` — اگر بخش محصولی است

---

## خلاصه یک نگاه

```
config/payment.php → MyGateway class
       ↓
PaymentGatewayCatalog::isEnabled + iconUrl  ← فراموش نشود
       ↓
SettingsService + Manage* Filament page
       ↓
routes + PaymentController + CSRF except
       ↓
تست + docs
```
