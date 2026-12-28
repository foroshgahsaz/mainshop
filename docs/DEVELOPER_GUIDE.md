# راهنمای جامع توسعه — فروشگاه چینی بازار (ExportOS / mainshop)

> این سند برای زمانی است که به AI دسترسی ندارید. هدف: پیدا کردن سریع فایل‌ها، رفع مشکل، و افزودن قابلیت جدید بدون گم شدن در پروژه.
>
> **فهرست ۰ تا ۱۰۰ و اسناد تکمیلی:** [docs/README.md](README.md) · نقش‌ها/URL: [docs/dev/01-roles-and-auth.md](dev/01-roles-and-auth.md) · Production/K8s: [docs/dev/03-production-k8s-liara.md](dev/03-production-k8s-liara.md)

**Stack:** Laravel 12 · Livewire 3 · Filament 3 · Redis · PHP 8.2+  
**زبان UI:** فارسی (RTL) · **Admin brand:** چینی بازار

---

## فهرست

1. [شروع سریع](#1-شروع-سریع)
2. [نقشه پروژه](#2-نقشه-پروژه)
3. [معماری کلی](#3-معماری-کلی)
4. [فروشگاه (Frontend)](#4-فروشگاه-frontend)
5. [پنل ادمین (Filament)](#5-پنل-ادمین-filament)
6. [مدل‌ها و دیتابیس](#6-مدل‌ها-و-دیتابیس)
7. [لایه سرویس (Business Logic)](#7-لایه-سرویس-business-logic)
8. [سبد، Checkout و سفارش](#8-سبد-checkout-و-سفارش)
9. [پرداخت و درگاه‌ها (جزئیات کامل)](#9-پرداخت-و-درگاه‌ها-جزئیات-کامل)
10. [احراز هویت و OTP](#10-احراز-هویت-و-otp)
11. [Cache و Performance](#11-cache-و-performance)
12. [فایل، تصویر و آپلود](#12-فایل-تصویر-و-آپلود)
13. [SMS و Notification](#13-sms-و-notification)
14. [Config و Environment](#14-config-و-environment)
15. [Deploy (Runflare / Production)](#15-deploy-runflare--production)
16. [عیب‌یابی (Troubleshooting)](#16-عیب‌یابی-troubleshooting)
17. [دستورالعمل افزودن Feature جدید](#17-دستورالعمل-افزودن-feature-جدید)
18. [قراردادهای توسعه](#18-قراردادهای-توسعه)
19. [Variant، Attribute و موجودی](#19-variant-attribute-و-موجودی)
20. [کوپن تخفیف](#20-کوپن-تخفیف)
21. [روش ارسال (Shipping)](#21-روش-ارسال-shipping)
22. [سیستم Settings (DB)](#22-سیستم-settings-db)
23. [محتوا، SEO، منو و اسلایدر](#23-محتوا-seo-منو-و-اسلایدر)
24. [مدیریت سفارش و پرداخت در ادمین](#24-مدیریت-سفارش-و-پرداخت-در-ادمین)
25. [Support، Middleware و Blade Components](#25-support-middleware-و-blade-components)
26. [فهرست کامل تست‌ها](#26-فهرست-کامل-تست‌ها)
27. [چک‌لیست پوشش راهنما](#27-چک‌لیست-پوشش-راهنما)
28. [مستندات تکمیلی (فهرست ۰ تا ۱۰۰)](#28-مستندات-تکمیلی-فهرست-۰-تا-۱۰۰)

---

## 1. شروع سریع

### نصب محلی

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan storage:link
```

### اجرا

```bash
# همه‌چیز با هم
composer dev

# یا جداگانه
php artisan serve
php artisan queue:listen
```

### تست

```bash
composer test
# یا
php artisan test
php artisan test --filter=Checkout
```

### ورود ادمین (بعد از seed)

| فیلد | مقدار |
|------|--------|
| URL | `/admin` |
| موبایل | `09120000000` |
| رمز | مقدار `ADMIN_PASSWORD` در `.env` |

---

## 2. نقشه پروژه

```
mainshop/
├── app/
│   ├── Console/Commands/     # دستورات artisan سفارشی shop:*
│   ├── Contracts/            # Interfaceها (SmsSender)
│   ├── Filament/             # پنل ادمین
│   │   ├── Resources/        # CRUD هر موجودیت
│   │   ├── Pages/            # داشبورد، تنظیمات، ورود
│   │   ├── Widgets/          # نمودار و آمار
│   │   └── Support/          # helperهای Filament
│   ├── Http/Controllers/     # کنترلرهای صفحات ساده فروشگاه
│   ├── Livewire/             # کامپوننت‌های تعاملی فروشگاه
│   ├── Models/               # Eloquent models
│   ├── Notifications/        # ایمیل/دیتابیس notification
│   ├── Observers/            # invalidate cache بعد از save
│   ├── Policies/             # دسترسی user به order/payment
│   ├── Providers/            # AppServiceProvider, AdminPanelProvider
│   ├── Services/             # ⭐ منطق اصلی کسب‌وکار
│   └── Support/              # helperهای کوچک (SEO، format، placeholder)
├── bootstrap/
│   ├── app.php               # routing, middleware, health
│   └── overrides/            # override کلاس Livewire (آپلود)
├── config/
│   ├── shop.php              # TTL کش، OTP، cart، checkout
│   ├── payment.php           # زرین‌پال، تارا
│   ├── sms.php
│   ├── livewire.php
│   └── filesystems.php
├── database/migrations/      # schema
├── database/seeders/         # داده demo
├── docs/                     # همین راهنما
├── public/shop/              # CSS/JS/images فروشگاه (prebuilt)
├── resources/views/
│   ├── shop/                 # blade صفحات controller
│   ├── livewire/             # blade کامپوننت Livewire
│   ├── filament/             # override view ادمین
│   └── layouts/shop.blade.php
├── routes/web.php            # همه route فروشگاه
└── tests/Feature|Unit/
```

### قانون طلایی

| کار | کجا انجام شود |
|-----|----------------|
| منطق کسب‌وکار | `app/Services/` |
| UI تعاملی فروشگاه | `app/Livewire/` + `resources/views/livewire/` |
| CRUD ادمین | `app/Filament/Resources/` |
| صفحات ساده (لیست SEO) | `app/Http/Controllers/` + `resources/views/shop/` |
| تنظیمات | `config/*.php` + جدول `settings` + `.env` |

**Repository Pattern نداریم** — عمداً. از Action/Service استفاده کنید.

---

## 3. معماری کلی

```
[مرورگر]
    ↓
routes/web.php
    ↓
┌─────────────────┬──────────────────────┐
│ Controller      │ Livewire Component   │
│ (صفحه ساده)     │ (سبد، checkout، ...) │
└────────┬────────┴──────────┬───────────┘
         ↓                   ↓
    ShopCacheService    Services (Cart, Checkout, Payment, ...)
         ↓                   ↓
    Models / DB / Redis / Storage
```

### جریان خرید (Happy Path)

```
AddToCart → CartPage → CheckoutPage → placeOrder()
    → PaymentService::initiate() → درگاه
    → callback → verify → Order confirmed → Notification/SMS
```

### جریان cache

```
Model save → Observer → ShopCacheService::forget*()
Request → ShopCacheService::remember() → Redis
```

---

## 4. فروشگاه (Frontend)

### 4.1 Routeها — `routes/web.php`

| URL | Handler | توضیح |
|-----|---------|--------|
| `/` | `HomeController` | صفحه اصلی |
| `/products` | `ProductController@index` | لیست محصول |
| `/products/{slug}` | `ProductController@show` | جزئیات |
| `/categories/{slug}` | `CategoryController` | محصولات دسته |
| `/brands/{slug}` | `BrandController` | محصولات برند |
| `/blog`, `/blog/{slug}` | `BlogController` | وبلاگ |
| `/pages/{slug}` | `PageController` | صفحات CMS |
| `/catalog` | route `catalog.flipbook` + استاتیک زیر `/catalog/*` | کاتالوگ دیجیتال هومن تجارت اعتماد (بدون قالب فروشگاه) — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| `/cart` | `Livewire\Cart\CartPage` | سبد |
| `/checkout` | `Livewire\Checkout\CheckoutPage` | تسویه (auth) |
| `/login`, `/register` | Livewire Auth | OTP |
| `/account/*` | Livewire Account | پنل کاربر |
| `/payment/callback` | `PaymentController` | بازگشت زرین‌پال |
| `/payment/callback/tara` | `PaymentController` | بازگشت تارا |
| `/sitemap.xml` | `SitemapController` | SEO |

**API جدا نداریم** — همه چیز web + Livewire.

### 4.2 Controllerها — `app/Http/Controllers/`

| فایل | کار |
|------|-----|
| `HomeController` | home payload از cache |
| `ProductController` | listing + show |
| `CategoryController`, `BrandController` | فیلتر محصول |
| `PaymentController` | callback درگاه‌ها |
| `CartAddController` | POST افزودن سریع به سبد |
| `SitemapController` | sitemap XML |
| `Concerns/ListsShopProducts.php` | logic مشترک لیست |

### 4.2.1 پیش‌نمایش «نمایش برای مدیر / تست درگاه» (`admin_shop_preview`)

در CRUD دسته، محصول، برند، صفحه، پست و آیتم منو تیک **نمایش برای مدیر / تست درگاه** جدا از **فعال** است. اگر روشن باشد، آیتم در فروشگاه فقط برای این افراد دیده می‌شود:

| کی می‌بیند | شرط |
|-----------|------|
| مدیر سیستم / مدیر فروش | `is_admin` یا `is_sales_manager` |
| تستر درگاه (مشتری یا هر کاربر) | `users.can_shop_gateway_test = 1` — تیک «تست درگاه» در `/admin/users` → دسترسی |

مشتری بدون این تیک هرگز نمی‌بیند (حتی اگر محصول «فعال» باشد).

منطق: `App\Support\ShopStaffPreview` (`viewerCanSeePreview` / `enabled`) و scope `visibleOnShop()`. کش فروشگاه برای این بازدیدکنندگان پسوند `:staff` دارد. نوار ادمین بالای شاپ فقط برای مدیر سیستم/فروش است؛ تستر بنر کوتاه «حالت تست درگاه» می‌بیند.

**ورود تستر:** از مودال فروشگاه با همان شماره؛ پنل ادمین نمی‌گیرد.

**ورود ادمین:** مدیر سیستم از OTP فروشگاه لاگین نمی‌کند (`ShopLoginGuard`); پس از ورود در `/admin` همان سشن در تب فروشگاه اعمال می‌شود. مدیر فروش می‌تواند از مودال ورود فروشگاه هم وارد شود.

### 4.2.2 غیر قابل فروش (`is_not_for_sale`)

تیک در ویرایش محصول (وضعیت و نمایش). محصول در سایت **دیده می‌شود و قیمت نشان داده می‌شود**، ولی:

- دکمه سبد = «غیر قابل فروش» (غیرفعال) + برچسب زیر قیمت
- `CartService` / checkout / افزودن به پیش‌فاکتور نماینده مسدود

با `disable_shop_purchase` سراسری سایت فرق دارد — این فلگ **per محصول** است.

### 4.3 Livewire — `app/Livewire/`

| پوشه | کامپوننت | کار |
|------|----------|-----|
| `Auth/` | `Login`, `Register`, `LoginModal` | OTP + رمز |
| `Cart/` | `CartPage`, `CartSidebar`, `CartCounter` | سبد |
| `Checkout/` | `CheckoutPage` | آدرس، ارسال، کوپن، درگاه |
| `Product/` | `AddToCart`, `VariantSelector`, `Reviews`, `Questions`, `ToggleWishlist` | محصول |
| `Account/` | `OrderList`, `OrderShow`, `AddressManager`, ... | حساب کاربر |
| `Layout/` | `HeaderAuth` | وضعیت login در header |

**Layout پیش‌فرض:** `resources/views/layouts/shop.blade.php`

### 4.4 Viewها — `resources/views/`

```
shop/
  home.blade.php
  products/index.blade.php, show.blade.php
  partials/header.blade.php, footer.blade.php, overlays.blade.php
livewire/
  checkout/checkout-page.blade.php
  cart/cart-page.blade.php
  ...
components/shop/
  product-card.blade.php, deal-card.blade.php
```

### 4.5 Assetهای CSS/JS

| مسیر | توضیح |
|------|--------|
| `public/shop/css/tailwind.css` | Tailwind اصلی (production) |
| `public/shop/css/custom.css` | override و layout (checkout، sidebar) |
| `public/shop/js/main.js` | JS فروشگاه |
| `public/shop/css/product.css` + `public/shop/js/product.js` | صفحه محصول: گالری، **لنز ذره‌بین** روی تصویر (دسکتاپ)، لایت‌باکس با دکمه زوم و تصویر وسط‌چین |
| `resources/css/app.css` | Vite — کم‌استفاده |

> **نکته:** layoutهای جدید را ترجیحاً در `custom.css` بنویسید؛ `tailwind.css` prebuilt است و ممکن است utilityهای `lg:` کامل نباشند.

---

## 5. پنل ادمین (Filament)

### 5.1 تنظیمات پنل

**فایل:** `app/Providers/Filament/AdminPanelProvider.php`

| تنظیم | مقدار |
|-------|--------|
| URL | `/admin` |
| Panel ID | `admin` |
| ورود | **`/admin/login`** — `App\Filament\Pages\Auth\Login` |
| دسترسی | `User::canAccessPanel(admin)` → `status && (is_admin \|\| is_sales_manager \|\| is_bankdar)` |
| مدیر فروش / بنکدار | همان پنل؛ محدودیت در `AdminAccess` + `RestrictSalesManagerAdminAccess` — [dev/01](dev/01-roles-and-auth.md) · [dev/11](dev/11-bankdar-sales-hierarchy.md) |

**نوار بالا (`admin-top-bar`):** دکمهٔ سبز **پاک کردن کش** (کنار مشاهده فروشگاه، فقط `is_admin`) — `cache:clear`، `view:clear`، `route:clear`، `config:clear`، `clear-compiled`.

### 5.2 Resourceها — `app/Filament/Resources/`

| Resource | Model | گروه منو |
|----------|-------|----------|
| `ProductResource` | Product | فروشگاه |
| `CategoryResource` | Category | فروشگاه |
| `BrandResource` | Brand | فروشگاه |
| `AttributeResource` | Attribute | فروشگاه |
| `OrderResource` | Order | فروشگاه |
| `PaymentResource` | Payment | فروشگاه |
| `CouponResource` | Coupon | فروشگاه |
| `ShippingMethodResource` | ShippingMethod | تنظیمات |
| `UserResource` | User | کاربران |
| `PostResource`, `PageResource` | Post, Page | محتوا |
| `HomeSliderResource`, `MenuItemResource` | ... | محتوا |
| `ProductReviewResource`, `ProductQuestionResource` | ... | محتوا |

### 5.3 Relation Managerهای محصول

| فایل | کار |
|------|-----|
| `ImagesRelationManager` | گالری تصویر |
| `VariantsRelationManager` | variant + قیمت + موجودی |
| `AttributesRelationManager` | ویژگی‌های محصول |

### 5.4 صفحات سفارشی

| Page | مسیر admin | کار |
|------|------------|-----|
| `ManageGeneralSettings` | `/admin/manage-general-settings` | نام سایت، لوگو، **بنر بالای هدر** (`top_banner_*`) |
| `ManageIntegrations` | `/admin/manage-integrations` | زرین‌پال، تارا، کاوه‌نگار |

### 5.5 Sidebar سفارشی

`resources/views/filament/partials/admin-sidebar.blade.php` — منوی چندپanel (فروشگاه، درگاه‌ها، ...)

### 5.5.1 قفل همزمانی ویرایش (محصول / پست / صفحه)

شبیه وردپرس: با ورود به صفحهٔ ویرایش، رکورد قفل می‌شود؛ کاربر دوم با اعلان «فلان کاربر در حال ویرایش است» به لیست برمی‌گردد. Heartbeat هر `SHOP_ADMIN_EDIT_LOCK_HEARTBEAT` ثانیه (پیش‌فرض ۴۵)؛ بدون heartbeat بیش از `SHOP_ADMIN_EDIT_LOCK_TTL` ثانیه (پیش‌فرض ۱۲۰) قفل منقضی می‌شود.

| مورد | مقدار |
|------|--------|
| جدول | `admin_edit_locks` |
| سرویس | `App\Services\Admin\AdminRecordEditLockService` |
| Trait | `GuardsAdminEditLock` روی `EditProduct`، `CreateProduct`، `EditPost`، `EditPage` |
| دکمه | «خروج و آزادسازی قفل» در هدر فرم |

پس از deploy فیچر: **`php artisan migrate --force`** (migration `admin_edit_locks`). اگر جدول نباشد قفل موقتاً غیرفعال می‌ماند (ویرایش بدون محافظت همزمان).

### 5.6 Helperهای Filament — `app/Filament/Support/`

| کلاس | کار |
|------|-----|
| `AdminImageColumn` | ستون تصویر جدول؛ پارامتر `$thumbSection` → `/thumb/{section}/…` (مثلاً لیست محصولات ۴۴×۴۴) |
| `SeoFormSchema` | فیلدهای SEO مشترک |
| `RichContentEditor` | ادیتور محتوا |
| `CrudSuccessNotification` | پیام فارسی موفقیت |
| `ShopIconUpload` | آپلود آیکون درگاه/ارسال |

### 5.7 تقویم شمسی در فرم‌های ادمین

همهٔ `DatePicker` / `DateTimePicker` / `TimePicker` فیلامنت با پکیج [`ariaieboy/filament-jalali`](https://github.com/ariaieboy/filament-jalali) و `App\Support\FilamentJalaliPickers::registerDefaults()` به‌صورت سراسری شمسی می‌شوند (شروع هفته شنبه، نمایش `Y/m/d`، منطقهٔ `Asia/Tehran`). جایگزین تقویم میلادی مرورگر در فیلدهایی مثل «تاریخ انتشار» پست یا بازهٔ کوپن است.

---

## 6. مدل‌ها و دیتابیس

### 6.1 مدل‌های اصلی — `app/Models/`

```
Product ─┬─ ProductImage (hasMany)
         ├─ ProductVariant (hasMany)
         ├─ Category, Brand (belongsTo)
         └─ Attribute (belongsToMany)

Order ─┬─ OrderItem (hasMany)
       ├─ Payment (hasMany)
       ├─ User, UserAddress, ShippingMethod, Coupon
       └─ OrderNote (timeline)

User ─ orders, addresses, cart, wishlist, payments
```

### 6.2 وضعیت‌های مهم

**Order:** `pending` → `processing` → `shipped` → `delivered` | `canceled` | `returned`

**Payment:** `pending` → `success` | `failed` | `canceled` | `refunded`

### 6.3 Migrationها

```
database/migrations/
  2026_04_19_*   # جداول اصلی
  2026_05_31_*   # SEO، reviews، settings، sliders
  2026_08_*      # stock_reserved، icons
```

```bash
php artisan migrate
php artisan migrate:status
php artisan migrate:rollback --step=1
```

### 6.4 Seederها

| Seeder | کار |
|--------|-----|
| `DatabaseSeeder` | admin + orchestrate |
| `ShopDemoSeeder` | دسته، برند، slider |
| `SampleProductsSeeder` | محصول demo |
| `SampleOrdersSeeder` | سفارش نمونه |
| `TestShopSeeder` | 2000 محصول (`SEED_HEAVY=true`) |

---

## 7. لایه سرویس (Business Logic)

**همیشه logic را اینجا بگذارید، نه در Controller/Livewire.**

### `app/Services/`

| پوشه | سرویس | مسئولیت |
|------|--------|---------|
| `Cart/` | `CartService` | سبد مهمان (Redis) + user (DB) |
| `Cart/` | `StockService` | رزرو/کاهش/آزادسازی موجودی |
| `Checkout/` | `CheckoutService` | preview، `placeOrder()` |
| `Checkout/` | `CouponService` | اعتبارسنجی کوپن |
| `Order/` | `OrderService` | cancel، ship، expire |
| `Order/` | `OrderActivityLogger` | timeline سفارش |
| `Payment/` | `PaymentService` | create، initiate، verify |
| `Payment/` | `ZarinpalGateway`, `TaraGateway` | درگاه |
| `Payment/` | `PaymentGatewayCatalog` | لیست درگاه برای checkout |
| `Payment/` | `TaraRefundService` | استرداد تارا |
| `Cache/` | `ShopCacheService` | کش فروشگاه |
| `Settings/` | `SettingsService` | تنظیمات DB + env |
| `Auth/` | `OtpService` | OTP + آرشیو `otp_messages` |
| `Auth/` | `ShopLoginGuard` | جدا کردن login ادمین/فروشگاه |
| `Sms/` | `KavenegarSmsSender`, `LogSmsSender` | SMS |
| `Sms/` | `OrderSmsNotifier` | SMS سفارش |
| `Product/` | `VariantGenerator` | ساخت variant از attribute |

### تزریق در Livewire

```php
public function mount(CheckoutService $checkout, ShopCacheService $cache) { ... }
```

---

## 8. سبد، Checkout و سفارش

### سبد مهمان vs لاگین

| حالت | محل ذخیره |
|------|-----------|
| مهمان | Redis/cache — prefix: `cart:guest:` |
| لاگین | جدول `shopping_cart` |

**Merge:** بعد از login سبد مهمان به DB منتقل می‌شود (`CartService`).

**افزودن به سبد:** `CartService::resolvePurchasable` — محصول غیرفعال/حذف‌شده پیام فارسی می‌دهد (نه `ModelNotFound`). قبل از add، `AddToCart` موجودی را از DB تازه می‌کند؛ سقف موجودی روی **جمع** تعداد داخل سبد (مهمان و کاربر) اعمال می‌شود.

**حداقل قیمت سبد:** `ProductCartEligibility` — محصولات زیر `SHOP_CART_MIN_PRICE_TOMAN` (پیش‌فرض ۲٬۰۰۰٬۰۰۰ تومان) به سبد فروشگاه اضافه نمی‌شوند؛ **ادمین کل** (`is_admin`) مستثنی است.

### Checkout — `app/Livewire/Checkout/CheckoutPage.php`

1. انتخاب/ثبت آدرس (inline) — استان/شهر از `provinces`/`cities` (select، نه متن آزاد)، کد پستی با `IranianPostalCode`
2. تا وقتی `addressId` انتخاب/ذخیره نشده، بخش کوپن/درگاه/ثبت سفارش غیرفعال است
3. نام گیرنده (اجباری `*`) از `users.name` پر می‌شود؛ موبایل گیرنده (اجباری `*`) با الگوی `09xxxxxxxxx`. نام فقط در مودال OTP (مرحله `profile`) گرفته می‌شود — کارت جدا در checkout وجود ندارد
4. روش ارسال
5. کوپن
6. درگاه پرداخت
7. `CheckoutService::placeOrder()`
8. redirect به درگاه

**سبد کناری:** لینک «مشاهده سبد کامل» به `/cart` می‌رود؛ در `public/shop/js/main.js` فقط برای غیر-`<a>` با `data-close-cart` از `preventDefault` استفاده می‌شود.

**OTP / پروفایل:** مایگریت یا پاک‌کردن کش لازم نیست — پس از OTP، مرحله `profile` یک فیلد **نام و نام خانوادگی** (`users.name`) و **کد ملی** (`users.national_code`، `IranianNationalCode`) می‌گیرد. `layouts/shop.blade.php` مودال را برای مهمان **و** کاربر لاگین با نام placeholder (`UserDisplayName::isPlaceholder` — «کاربر 1090») رندر می‌کند؛ در این حالت `LoginModal::mount` مستقیم مرحله `profile` را باز می‌کند، دکمه بستن و کلیک بیرون غیرفعال است و تا تکمیل پروفایل در هیچ صفحه‌ای نمی‌توان ادامه داد. `profileUserId` (Locked) در صورت از دست رفتن session بین OTP و profile، کاربر را دوباره login می‌کند. بعد از `saveProfile` redirect با full reload انجام می‌شود.

### سفارش unpaid

- TTL: `SHOP_UNPAID_TTL_MINUTES` (پیش‌فرض 60)
- Scheduler: `shop:expire-pending-orders` هر 5 دقیقه — سفارش فروشگاه با `payment_method != cod` و بدون پرداخت موفق
- موجودی رزرو شده آزاد می‌شود

---

## 9. پرداخت و درگاه‌ها (جزئیات کامل)

### 9.1 نمای کلی

```
CheckoutPage (انتخاب درگاه)
    ↓
CheckoutService::placeOrder()
    ↓
PaymentService::createForOrder()  → رکورد Payment (pending)
    ↓
PaymentService::initiate()        → redirect URL درگاه
    ↓
[کاربر در سایت درگاه پرداخت می‌کند]
    ↓
PaymentController::callback / taraCallback
    ↓
PaymentService::verify()
    ↓
Order paid / partial paid → Notification + SMS
```

### 9.2 فایل‌های کلیدی

| فایل | مسئولیت |
|------|---------|
| `config/payment.php` | تعریف درگاه‌ها، driver class، env |
| `app/Services/Payment/PaymentGatewayInterface.php` | قرارداد: `initiate()`, `verify()` |
| `app/Services/Payment/PaymentGatewayManager.php` | resolve driver از config |
| `app/Services/Payment/PaymentGatewayCatalog.php` | لیست enabled، type، icon برای UI |
| `app/Services/Payment/PaymentService.php` | create، initiate، verify، idempotent |
| `app/Services/Payment/ZarinpalGateway.php` | درگاه نقدی |
| `app/Services/Payment/TaraGateway.php` | درگاه اعتباری |
| `app/Services/Payment/TaraRefundService.php` | استرداد تارا |
| `app/Services/Payment/AmountConverter.php` | تومان ↔ ریال |
| `app/Services/Payment/PaymentActivityLogger.php` | timeline پرداخت |
| `app/Http/Controllers/PaymentController.php` | callback + redirect تارا |
| `resources/views/payments/tara-redirect.blade.php` | صفحه میانی redirect تارا |

### 9.3 درگاه زرین‌پال (cash / نقدی)

| مورد | مقدار |
|------|--------|
| نام config | `zarinpal` |
| type | `cash` |
| کلاس | `ZarinpalGateway` |
| Admin | `/admin/zarinpal` → `ManageZarinpal.php` |
| Callback | `/payment/callback?payment={tracking_code}` |
| CSRF | exempt در `bootstrap/app.php` |

**تنظیمات (اولویت: DB → .env):**

| کلید settings | env |
|---------------|-----|
| `zarinpal.enabled` | — |
| `zarinpal.merchant_id` | `ZARINPAL_MERCHANT_ID` |
| `zarinpal.sandbox` | `ZARINPAL_SANDBOX` |
| `zarinpal.callback_url` | `ZARINPAL_CALLBACK_URL` |
| `zarinpal.amount_unit` | `ZARINPAL_AMOUNT_UNIT` |
| `zarinpal.icon` | — (آپلود admin) |

**API:** Zarinpal v4 — sandbox: `sandbox.zarinpal.com` / production: `payment.zarinpal.com`

### 9.4 درگاه تارا (credit / اعتباری)

| مورد | مقدار |
|------|--------|
| نام config | `tara` |
| type | `credit` |
| کلاس | `TaraGateway` |
| Admin | `/admin/tara` → `ManageTara.php` |
| Callback | `/payment/callback/tara?payment={tracking_code}` |
| Redirect میانی | `/payment/tara/{tracking}` |
| Refund | `TaraRefundService` — API جدا (club) |

**تنظیمات:**

| کلید settings | env |
|---------------|-----|
| `tara.enabled` | — |
| `tara.username` | `TARA_USERNAME` |
| `tara.password` | `TARA_PASSWORD` |
| `tara.service_id` | `TARA_SERVICE_ID` |
| `tara.sandbox` | `TARA_SANDBOX` |
| `tara.base_url` / `sandbox_base_url` | `TARA_BASE_URL` / `TARA_SANDBOX_BASE_URL` |
| `tara.refund_*` | `TARA_REFUND_*` |
| `tara.client_ip` | `TARA_CLIENT_IP` |
| `tara.default_group` | `TARA_DEFAULT_GROUP` |
| `tara.icon` | — (آپلود admin) |

**جریان تارا:** OAuth token → `/api/getToken` → redirect → callback → verify

### 9.5 پرداخت ترکیبی (Split Payment)

سناریو: کاربر بخشی با **تارا (اعتبار)** و مابقی با **زرین‌پال (نقدی)** می‌پردازد.

| مفهوم | فایل/متد |
|--------|-----------|
| مبلغ باقی‌مانده | `Order::remainingAmount()` |
| چند Payment روی یک Order | `payments` relation |
| پرداخت مجدد از حساب کاربر | `Livewire/Account/OrderShow.php` |
| UI انتخاب درگاه باقی‌مانده | `resources/views/livewire/account/order-show.blade.php` |
| تست | `tests/Feature/TaraSplitPaymentTest.php` |

```
سفارش 1,000,000 تومان
  → Payment#1 tara 400,000 success
  → remainingAmount = 600,000
  → Payment#2 zarinpal 600,000 → درگاه
```

### 9.5.1 پیش‌فاکتور نماینده — طرح پرداخت (`CreditPlan`)

در جمع‌بندی ویزارد نماینده، نماینده **درگاه آزاد انتخاب نمی‌کند**؛ یک **طرح** از `/admin` → طرح‌ها (`CreditPlanResource`) برمی‌گزیند. فیلدهای `credit_gateway` و `cash_gateway` اختیاری‌اند ولی **حداقل یکی** باید پر و در کاتالوگ روشن باشد.

| نوع طرح | تنظیم ادمین | رفتار ویزارد |
|---------|-------------|--------------|
| فقط نقدی (مثل دیبا) | فقط `cash_gateway` | کل مبلغ نقدی از همان درگاه |
| فقط اعتباری | فقط `credit_gateway` | فیلد **مبلغ نقدی (ریال)** خالی = کل اعتباری؛ مقدار غیرصفر = ترکیبی |
| ترکیبی / بتا / داریک | `credit_gateway` (+ اختیاری `cash_gateway`) | نماینده **مبلغ نقدی** وارد می‌کند؛ `proforma_planned_credit_amount` = نهایی − نقد؛ نقد پیش‌فرض سداد |

**صفحه پیش‌فاکتور نماینده:** باکس برجسته پرداخت نقدی (سداد)، ویرایش مبلغ نقدی تا قبل از اولین پرداخت موفق.

**ادمین سفارش** (`ViewOrder`): تا قبل از `hasSuccessfulPayment()`، `OrderAdminCouponService` — ویرایش/حذف کد تخفیف پیش‌فاکتور نماینده (`tests/Feature/OrderAdminCouponTest.php`).

| مفهوم | جزئیات |
|--------|--------|
| اسکوپ | `CreditPlan::scopeForRepresentativeCheckout` |
| ذخیره روی سفارش | `orders.credit_plan_id` + `payment_method` + در صورت split: `proforma_*` |
| تست | `tests/Unit/CreditPlanRepresentativeCheckoutTest.php` |

Deploy: `php artisan migrate --force && php artisan shop:deploy-recover`. اگر `Unknown column 'credit_gateway'`: `php artisan shop:repair-credit-plan-gateways`.

### 9.6 PaymentGatewayCatalog — UI checkout

`PaymentGatewayCatalog` درگاه‌های **فعال** را برای checkout برمی‌گرداند:

```php
$catalog->cash();     // فقط type=cash (زرین‌پال)
$catalog->credit();   // فقط type=credit (تارا)
$catalog->enabled();  // همه enabled
$catalog->iconUrl('zarinpal');  // از settings + ShopMedia
$catalog->codEnabled();  // پرداخت در محل (COD) — از settings گروه `cod`
$catalog->codDefinition();  // label/description/icon COD برای checkout
```

**نام نمایشی:** فیلدهای `display_label` / `display_description` در settings هر درگاه (بخش «نمایش در تسویه حساب» در admin)؛ اگر خالی باشد از `config/payment.php` استفاده می‌شود.

**Checkout:** `CheckoutPage` + `PaymentGatewayCatalog` — COD فقط وقتی `cod.enabled` در admin روشن باشد  
**Account pay again:** `OrderShow` — cash/credit جدا

### 9.7 آیکون درگاه و ارسال

| Component | فایل |
|-----------|------|
| آپلود آیکون | `app/Filament/Support/ShopIconUpload.php` |
| مسیر ذخیره | `gateway-icons/` روی disk public |
| URL | `ShopMedia::url()` |
| checkout UI | `resources/views/components/checkout-option-icon.blade.php` |
| shipping icon | `ShippingMethodResource` — فیلد icon |

### 9.8 Admin — منوی درگاه‌ها

Sidebar: `resources/views/filament/partials/admin-sidebar.blade.php` — panel «درگاه‌ها»

| صفحه | slug admin |
|------|------------|
| پرداخت در محل (COD) | `/admin/cod` |
| زرین‌پال | `/admin/zarinpal` |
| تارا | `/admin/tara` |
| سداد | `/admin/sadad` |
| یکپارچه‌سازی (legacy) | `/admin/manage-integrations` |

ثبت در `AdminPanelProvider.php`: `ManageZarinpal`, `ManageTara`, `ManageSadad`, ...

### 9.9 CSRF، سشن و امنیت callback

`bootstrap/app.php`:

```php
$middleware->validateCsrfTokens(except: [
    'payment/callback',
    'payment/callback/tara',
    'payment/callback/sadad',
]);
```

**verify idempotent:** اگر Payment قبلاً `success` بود، دوباره پردازش نمی‌شود (`PaymentService::verify`).

**سشن بعد از بازگشت درگاه:** بازگشت اغلب cross-site است؛ با `SameSite=Lax` کوکی سشن روی POST نمی‌آید و لاراول با `Set-Cookie` سشن خالی، لاگین نماینده/مشتری را پاک می‌کند («بازگشت به پیش‌فاکتور» دوباره لاگین می‌خواهد). `PreserveBrowserSessionOnPaymentCallback` (prepend روی `web`) برای `/payment/callback*` وقتی کوکی سشن نیست → `session.driver=array` و حذف Set-Cookie سشن.

### 9.10 واحد پول

| لایه | واحد |
|------|------|
| DB / Order / Cart | **تومان** |
| ارسال به درگاه | ریال (×10) via `AmountConverter` |
| config | `amount_unit`: `toman` یا `rial` |

### 9.11 عیب‌یابی درگاه

| مشکل | بررسی |
|------|--------|
| درگاه در checkout نیست | `enabled` در admin + `PaymentGatewayCatalog::isEnabled()` |
| verify fail | `storage/logs/laravel.log`، sandbox vs merchant |
| callback 419 | CSRF exempt؟ URL callback در admin درست؟ |
| تارا redirect نمی‌شود | `TARA_CLIENT_IP`، sandbox URL |
| split payment گیر کرد | `Order::remainingAmount()`، status payments |
| آیکون نمی‌آید | `storage:link`، path در settings |

### 9.12 افزودن درگاه جدید (recipe)

**آموزش کامل گام‌به‌گام:** [dev/07-add-payment-gateway.md](dev/07-add-payment-gateway.md)

خلاصه:

1. کلاس جدید implements `PaymentGatewayInterface` در `app/Services/Payment/`
2. ثبت در `config/payment.php` → `gateways.{name}`
3. **`PaymentGatewayCatalog::isEnabled()` و `iconUrl()`** — `match` برای نام درگاه (بدون این در checkout دیده نمی‌شود)
4. `SettingsService::{gateway}()` + صفحه Filament مثل `ManageZarinpal`
5. Route callback در `routes/web.php` + `PaymentController` + CSRF exempt در `bootstrap/app.php`
6. Validation در `CheckoutPage::checkoutRules()` از `enabledNames()`
7. Feature test + به‌روزرسانی مستندات ([00-doc-maintenance.md](dev/00-doc-maintenance.md))

**نمونه SOAP (PEC / پارسیان):** `ParsianGateway`، `PecIpgClient`، مستند نمونه در `docs/PHP.Samples.zip` — `OrderId` = `payments.id`، تأیید با `ConfirmPayment` پس از callback POST.

### 9.13 درگاه سداد (cash / نقدی — بانک ملی)

| مورد | مقدار |
|------|--------|
| نام config | `sadad` |
| type | `cash` |
| کلاس | `SadadGateway`، `SadadIpgClient`، `SadadSign` |
| Admin | `/admin/sadad` → `ManageSadad.php` |
| Callback | `/payment/callback/sadad` (POST — `token`, `ResCode`, `OrderId`)؛ نام مستعار `/payment/callback/bmi` همان کنترلر |
| مستندات پروژه | `docs/PHP-master.zip`، `docs/15470-51A234D3-CD9B-4DEB-8D6A-F9D72518FCB9.pdf`؛ [راهنمای سداد](https://sadadpsp.ir/ipg-dargah-pardakht) |

**جریان:** `PaymentRequest` (JSON + SignData Triple-DES) → redirect `sadad.shaparak.ir/VPG/Purchase?Token=…` → callback → `Advice/Verify`.

**تنظیمات:** `merchant_id`, `terminal_id`, `terminal_key` (Base64), `amount_unit`, `callback_url`, `icon`.

**OrderId** = `payments.id` (مثل پارسیان).

### 9.14 درگاه نوپی (credit — CPG Ver 2-5)

| مورد | مقدار |
|------|--------|
| نام config | `nopay` |
| type | `credit` |
| کلاس | `NopayGateway`، `NopayCpgClient`، `NopayCpgPasswordEncryptor` |
| Admin | `/admin/nopay` → `ManageNopay.php` |
| Callback | `/payment/callback/nopay` — تأیید با API `VerifyTransaction` و `token` ذخیره‌شده |
| مستند | `docs/CPG Ver 2-5.pdf` |

**جریان:** `CPG/Security/Token/RequestToken` (موبایل، amount، returnURL) → redirect به `redirectURL` (معمولاً `op-n-cpg.bmicc.ir:44366/?t=…&rt=…`) → callback → `CPG/Financial/VerifyTransaction`.

**returnURL:** بدون query string ارسال شود (`NopayReturnUrl`) — CPG به انتهای آدرس `?tv=token` می‌چسباند؛ اگر قبلاً `?payment=` بود آدرس بازگشت خراب می‌شود. callback پرداخت را با `tv` / `t` / `token` یا `payment` پیدا می‌کند.

**ERR_CONNECTION_TIMED_OUT روی `op-n-cpg.bmicc.ir`:** Token موفق است؛ مشکل اتصال مرورگر به `redirectURL` است. پشتیبانی نوپی/BMICC؛ ادمین: `payment_page_base_url` برای آدرس جایگزین صفحه پرداخت.

**تنظیمات:** `api_base_url`، `service_username`، `service_password` (متن) یا `service_password_encrypted`، `merchant_number`، `public_key`، `private_key`، `test_mode`، `test_cell_number`.

**رمزنگاری رمز:** اگر `service_password_encrypted` در ادمین پر باشد **عیناً** همان به درگاه می‌رود (اولویت با مقدار پشتیبانی). فقط وقتی encrypted خالی است، رمز متنی با **AES-128-CBC** (`publicKey`+`privateKey`) ساخته می‌شود. ارسال رمز خام = کد **-7**.

**خواندن تنظیمات:** `SettingsService::nopay()` برای `service_password` / `service_password_encrypted` اگر کلید در گروه `nopay` وجود داشته باشد (حتی رشتهٔ خالی) همان را می‌گیرد و با `?:` به `toopi`/env نمی‌افتد — وگرنه با خالی کردن عمدی رمز متنی، رمز قدیمی toopi دوباره AES می‌شد.

**خطای «پاسخ نامعتبر از درگاه نوپی»:** HTTP موفق بوده ولی بدنه JSON قابل‌parse نبوده (`NopayCpgClient`) — معمولاً HTML/خالی یا آدرس اشتباه. Wrapper نوپی گاهی پاسخ را **double-encoded** (رشته JSON) می‌دهد؛ کلاینت یک/چندبار unwrap می‌کند.

**خطای احراز هویت (کد -7):** معمولاً رمز خام یا AES اشتباه (کلید/IV ناقص). در `/admin/nopay` رمز متنی + publicKey/privateKey کامل از فایل Encrypt بگذارید؛ فیلد encrypted قدیمی (RSA) را خالی کنید. اگر پشتیبانی encrypted جدا داده، فقط همان را در «رمز رمزنگاری‌شده» بگذارید و رمز متنی را خالی کنید (یا «پاک کردن رمز متنی»). بعد از ذخیره، دکمهٔ سبز «پاک کردن کش» ادمین را بزنید (`cache:clear` شامل `shop:settings:all`).

**جزئیات پرداخت:** در `raw_response` فیلدهای `request`، `password_source` (`service_password_encrypted` یا `aes_from_service_password`)، و `response` ذخیره می‌شود تا منبع رمز ارسالی مشخص باشد.

### 9.15 درگاه داریک (credit — کیف پول `docs/darik.pdf`)

| مورد | مقدار |
|------|--------|
| نام config | `darik` |
| type | `credit` |
| کلاس | `DarikGateway`, `DarikApiClient` |
| Admin | `/admin/darik` → `ManageDarik.php` |
| OTP UI | `/payment/darik/{tracking}` — صفحه داخل پوسته حساب (شبیه سفارش‌ها)؛ `Confirm` با OTP پنج‌رقمی |
| صفحه طرح | `/plans/darik/` — معرفی کیف پول؛ کارت در `/plans`/خانه با `EnsureDarikCreditPlan` (migrate / deploy-recover / اولین بازدید / `shop:ensure-darik-credit-plan`) |
| شناسه خریدار | `users.darik_member_code` (۱۶ رقم، با `5892`) — checkout فروشگاه و **پیش‌فاکتور نماینده** (`ViewDraftOrder` مودال قبل از پرداخت اعتبار) |

**Checkout:** با انتخاب درگاه داریک مودال شناسه کیف پول باز می‌شود (`CheckoutPage::openDarikWalletModal`)؛ بعد از تأیید، خلاصهٔ شناسه در **خلاصه سفارش** (بالای مبلغ نهایی، با خط جدا) نمایش داده می‌شود. مودال با `@if` رندر می‌شود (نه `wire:ignore`). اگر `custom.min.css` از ادمین فعال است، بعد از deploy یک‌بار `shop:minify-assets` بزنید.

**جریان:** `Login` (ApiKey) → `Order` → `SendOTP` → صفحه سایت → `Confirm`.

---

## 10. احراز هویت و OTP

| فایل | کار |
|------|-----|
| `OtpService` | generate، send، verify؛ بعد از SMS موفق ردیف در `otp_messages` |
| `config/shop.php` → `otp` | length، expire، throttle |
| Cache key | `otp:phone:{phone}` |
| ادمین | `/admin/otp-messages` — `OtpMessageResource` (فقط مدیر سیستم). 404 بعد از deploy → `shop:deploy-recover` یا دکمه پاک کردن کش (کش Filament) |

**Shop login:** مشتری — مودال/`/login` (staff نباید از این مسیر برای ادمین استفاده کند).  
**Admin login:** `/admin/login` — `AdminLoginGuard`: `is_admin` یا `is_sales_manager` یا `is_bankdar` + `status`. جزئیات: [dev/01-roles-and-auth.md](dev/01-roles-and-auth.md) · سلسله‌مراتب بنکدار: [dev/11-bankdar-sales-hierarchy.md](dev/11-bankdar-sales-hierarchy.md)

لیست ادمین شماره، کد، نام (`users.name` در لحظهٔ ارسال) و زمان جلالی با ثانیه را نشان می‌دهد. خطا در ثبت آرشیو، ارسال SMS را متوقف نمی‌کند.

---

## 11. Cache و Performance

### `ShopCacheService` — `app/Services/Cache/ShopCacheService.php`

| Key | TTL پیش‌فرض | محتوا |
|-----|-------------|--------|
| `shop:home:payload` | 600s | slider، دسته، محصولات |
| `shop:header:payload` (+ `:staff`) | 3600s | هدر: منو، برند، `navCategories` یا `megaMenu`، `searchCategories` |
| `shop:categories:*` | 3600s | دسته‌ها |
| `shop:product:{slug}` | 900s | جزئیات محصول |
| `shop:shipping:active` | 3600s | روش ارسال |

### Invalidation — `app/Observers/`

هر save روی Product، Category، Brand، MenuItem، ... → `ShopCacheService::forget*()`

ویرایش یک محصول کش همان محصول، محصولات مرتبط، صفحهٔ اصلی، و **صفحهٔ اول** لیست‌ها را پاک می‌کند. صفحه‌های بعدی لیست تا پایان TTL می‌مانند. تغییر دسته یا برند هنوز کل کش لیست را پاک می‌کند. `ShopCacheService` در هر درخواست یک نمونه است.

### دستورات

```bash
php artisan shop:cache-warm      # payload + هدر/megaMenu + پیش‌ساخت تامبنیل WebP صفحهٔ اصلی (thumbs/)
php artisan cache:clear          # پاک کردن
```

### تصاویر فروشگاه (CPU / TTFB)

- **آپلود ادمین:** `ImageOptimizer` همان لحظه WebP می‌سازد (`config/image-optimizer.php`).
- **نمایش:** برای سکشن‌های `homepage-images` با `enabled: true`، URL به `/thumb/{section}/{path}` می‌رود؛ اولین درخواست هر تصویر روی **همان پاد PHP** resize می‌کند (GD/Imagick). کش فایل: `storage/.../thumbs/{section}/…`.
- **رفع لگ بعد از deploy:** `shop:cache-warm` علاوه بر کش Laravel، تامبنیل‌های صفحهٔ اصلی و **صفحهٔ اول لیست محصولات** (`product_listing`) را روی دیسک می‌سازد تا بازدیدکننده اول CPU نخورد.
- **HTML:** ساخت URL تامبنیل دیگر برای هر `<img>` یک `Storage::exists` هم‌زمان نمی‌زند (`DisplayImageService::url`).
- **فشرده‌سازی CSS/JS:** ادمین → فشرده‌سازی فروشگاه + `shop:minify-assets`. `shop:deploy-recover` فایل‌های min را می‌سازد و **فایل اصلی را پاک نمی‌کند**؛ سرو min فقط وقتی در ادمین فعال باشد.
- **Livewire فروشگاه:** فقط یک اسکریپت `livewire.min.js` از `partials.livewire-scripts`؛ `config/livewire.php` مقدار `inject_assets=false` تا Livewire دوباره تزریق نکند.
- **Livewire پنل:** Filament اسکریپت Livewire را تزریق نمی‌کند. `@livewireStyles` در `filament.hooks.styles` و `@livewireScripts` در `filament.hooks.scripts` لازم است؛ وگرنه فرم ویرایش خالی می‌ماند و دکمه‌های ذخیره/حذف در حالت loading می‌چرخند.
- **فایل عمومی `/thumb` و `/data`:** بدون کوکی session؛ `Cache-Control: public, max-age=31536000`. محتوای فایل عوض نمی‌شود.
- **موج ۲ سرعت:** `rich-content.css` فقط در صفحهٔ محصول، بلاگ و برگه. پیشنهاد جستجو فقط نام و کد کالا را می‌گردد. هیچ محصول، سفارش یا فایلی حذف نمی‌شود.
- **موج ۳ سرعت:** یک `CartCounter` در هدر؛ بج سبد پایین موبایل HTML است و با رویداد `cart-count-updated` همگام می‌شود. صفحهٔ محصول یک باکس خرید دارد و CSS جای آن را برای موبایل/دسکتاپ عوض می‌کند. HTML اول مگا منو فقط لینک دسته‌ها را دارد؛ پنل کامل بعد از اولین باز شدن از `GET /shop/mega-menu` می‌آید. فونت Thin از `fonts.css` لود نمی‌شود (فایل روی دیسک می‌ماند) و Regular پیش‌بارگذاری می‌شود. وزن‌های ۴۰۰/۷۰۰/۸۰۰/۹۰۰ می‌مانند.
- **موج ۴ سرعت:** تصویر پیشنهاد جستجو (`/shop/search/suggest`) از preset `product_thumb` و مسیر `/thumb/...` (WebP کوچک) است نه فایل اصلی `/data/...`. جستجوی صفحهٔ لیست محصولات دیگر روی `description` / `short_description` اسکن نمی‌کند — فقط نام، SKU، نام برند و نام دسته (مثل پیشنهاد + برند/دسته). داده یا فایلی حذف نمی‌شود.

### Production (الزامی)

```env
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
```

```bash
php artisan config:cache
php artisan route:cache
php artisan shop:cache-warm
```

---

## 12. فایل، تصویر و آپلود

### مسیر ذخیره

| نوع | disk | directory |
|-----|------|-----------|
| تصویر محصول | `public` | `products/` |
| variant | `public` | `products/variants/` |
| Livewire temp | `livewire-tmp` | `livewire-tmp/` |

### URL تصاویر

- Helper: `App\Support\ShopMedia::url($path)`
- DB path نسبی: `products/xxx.jpg`
- URL عمومی: `{FILESYSTEM_PUBLIC_URL}/products/xxx.jpg`

### Runflare (volume `/data`)

```env
FILESYSTEM_PUBLIC_ROOT=/data
FILESYSTEM_PUBLIC_URL=https://fm-cgtg-foroshgahsaz.runflare.cloud/data
LIVEWIRE_TEMP_DISK=livewire-tmp
LIVEWIRE_TEMP_ROOT=/data
```

```bash
php artisan shop:ensure-product-images   # placeholder برای تصاویر گم‌شده
php artisan shop:diagnose-uploads        # بررسی path و writable (اگر دستور موجود است)
composer dump-autoload -o                # برای override Livewire
```

### Override آپلود Livewire

`bootstrap/overrides/Livewire/TemporaryUploadedFile.php` — via `bootstrap/livewire-upload.php`

---

## 13. SMS و Notification

### SMS (OTP و تراکنشی)

| Driver | کلاس | زمان |
|--------|------|------|
| `log` | `LogSmsSender` | dev |
| `kavenegar` / sms.ir | `KavenegarSmsSender`, `SmsIrSmsSender` | production |

تنظیم درگاه از ادمین (یکپارچه‌سازی‌ها) یا `.env` — `config/sms.php`

### پیامک‌های تراکنشی (قابل ویرایش)

- ادمین: `/admin/transactional-sms` — `ManageTransactionalSms`
- پیش‌فرض: `config/transactional-sms.php`؛ ذخیره در `settings.transactional_sms`
- ارسال: `TransactionalSmsDispatcher` → `SendTransactionalSmsJob` (`afterResponse()` + queue)
- سفارش/پرداخت: `OrderSmsNotifier` از `CheckoutService`, `PaymentController`, `OrderService`, سرویس‌های نماینده

جزئیات رویدادها و افزودن قالب جدید: [`docs/dev/09-transactional-sms.md`](dev/09-transactional-sms.md)

### Notification — `app/Notifications/`

همه `ShouldQueue` — **queue worker لازم است**

| Notification | رویداد |
|--------------|--------|
| `OrderPlacedNotification` | ثبت سفارش |
| `PaymentSuccessNotification` | پرداخت موفق |
| `OrderShippedNotification` | ارسال |
| `OrderCanceledNotification` | لغو |

```bash
php artisan queue:listen
```

---

## 14. Config و Environment

### فایل‌های مهم

| فایل | محتوا |
|------|--------|
| `config/shop.php` | cache TTL، OTP، cart، unpaid TTL |
| `config/payment.php` | درگاه‌ها |
| `config/sms.php` | SMS |
| `config/livewire.php` | آپلود موقت |
| `config/filesystems.php` | diskها |

### Settings DB

جدول `settings` — groups: `site`, `zarinpal`, `tara`, `kavenegar`  
`SettingsService` اول DB را می‌خواند، بعد `.env`

---

## 15. Deploy (Runflare / Production)

### Checklist

```bash
git pull origin master
composer install --no-dev -o
php artisan migrate --force
php artisan storage:link
composer dump-autoload -o
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan shop:cache-warm
php artisan optimize:clear   # فقط اگر config cache مشکل داشت
chmod -R ug+rwx storage bootstrap/cache
```

### Scheduler (cron)

```bash
* * * * * cd /var/www && php artisan schedule:run >> /dev/null 2>&1
```

### Queue worker

```bash
php artisan queue:work --sleep=3 --tries=3
```

### Multi-pod Kubernetes

- Redis و DB مشترک
- `/data` volume برای فایل‌ها
- `LIVEWIRE_TEMP_ROOT=/data` — **الزامی**

---

## 16. عیب‌یابی (Troubleshooting)

### مشکل → کجا را چک کنم

| مشکل | بررسی |
|------|--------|
| صفحه 500 | `storage/logs/laravel.log` |
| تصویر نمایش نمی‌شود | `storage:link`، `FILESYSTEM_PUBLIC_*`، `shop:ensure-product-images` |
| failed to upload | `shop:diagnose-uploads`، `.env` Runflare، multi-pod |
| سبد خالی می‌شود | `SESSION_DRIVER=redis`، cookie domain |
| OTP نمی‌رسد | `SMS_DRIVER`، Kavenegar settings، `storage/logs` |
| پرداخت verify fail | `storage/logs`، sandbox vs production merchant |
| cache قدیمی | Observer ثبت شده؟ `AppServiceProvider` |
| checkout کند | Redis فعال؟ `shop:cache-warm` |
| notification نمی‌آید | queue worker |
| سفارش unpaid expire نمی‌شود | scheduler/cron |
| Filament 403 | `is_admin=1` و `status=1` |

### دستورات debug

```bash
php artisan route:list --path=admin
php artisan route:list --path=payment
php artisan tinker
php artisan config:show filesystems.disks.public
tail -f storage/logs/laravel.log
```

### تست‌های مرتبط

```bash
php artisan test --filter=Checkout
php artisan test --filter=Tara
php artisan test --filter=ShopLivewire
php artisan test --filter=Seo
```

---

## 17. دستورالعمل افزودن Feature جدید

### A) فیلد جدید به محصول

1. Migration: `php artisan make:migration add_x_to_products_table`
2. Model: `$fillable` + `casts()` در `Product.php`
3. Filament: `ProductResource.php` → form + table
4. Frontend: view/Livewire در صورت نیاز
5. Observer: اگر روی listing اثر دارد → `ProductObserver`
6. Test: Feature test

### B) صفحه جدید فروشگاه (ساده)

1. Route در `routes/web.php`
2. Controller + view در `resources/views/shop/`
3. لینک در `MenuItem` (admin) یا header/footer
4. SEO: `SeoPresenter` یا `@section('meta')`

### C) کامپوننت Livewire جدید

```bash
php artisan make:livewire Shop/MyComponent
```

1. Logic در component یا inject Service
2. View: `resources/views/livewire/shop/my-component.blade.php`
3. Route: `Route::get('/path', MyComponent::class)`

### D) Resource ادمین جدید

```bash
php artisan make:filament-resource MyModel --generate
```

1. Model در `app/Models/`
2. Migration
3. Resource auto-discover می‌شود
4. Sidebar: `admin-sidebar.blade.php` در صورت نیاز

### E) درگاه پرداخت جدید

1. `app/Services/Payment/MyGateway.php` implements `PaymentGatewayInterface`
2. ثبت در `config/payment.php`
3. `PaymentGatewayManager` / `PaymentGatewayCatalog`
4. Route callback در `routes/web.php` + CSRF exempt در `bootstrap/app.php`
5. Feature test

### F) SMS/Notification جدید

1. Notification class در `app/Notifications/`
2. فراخوانی از `OrderService` یا `PaymentService`
3. queue worker

### G) کوپن / تخفیف جدید

1. Logic در `CouponService`
2. `CheckoutService::preview()` و `placeOrder()`
3. Admin: `CouponResource`

---

## 18. قراردادهای توسعه

### باید

- منطق در **Service**
- Validation در **Form Request** یا Filament form rules
- Authorization در **Policy**
- Side effect (cache) در **Observer**
- نام فارسی در UI
- commit message فارسی و واضح
- تست برای flow مالی و auth

### نباید

- Logic سنگین در Blade
- Query مستقیم در Livewire (بدون Service/Model scope)
- Repository اضافی
- TODO ناقص commit کنید
- over-engineering

### ساختار commit

```
verb + توضیح کوتاه فارسی

مثال: رفع خطای آپلود تصویر در Filament relation manager
```

### Branch naming (Cloud Agent)

```
cursor/feature-name-fb08
```

---

## 19. Variant، Attribute و موجودی

### جریان محصول متغیر

```
Product
  → AttributesRelationManager (ویژگی + is_variation)
  → VariantGenerator::generate()  (ترکیب cartesian)
  → VariantsRelationManager (قیمت، stock، SKU، تصویر)
```

| فایل | کار |
|------|-----|
| `AttributesRelationManager` | اتصال attribute به محصول |
| `ValuesRelationManager` | مقادیر هر attribute |
| `VariantsRelationManager` | CRUD variant |
| `VariantGenerator` | ساخت خودکار variant از ترکیب attribute |
| `StockService` | assert، reserve، decrement، release |
| `ProductVariantMatrix` | helper matrix در frontend |
| `Livewire/Product/VariantSelector.php` | انتخاب variant در صفحه محصول |

### موجودی در سفارش

1. `placeOrder()` → `StockService::reserve()` — `orders.stock_reserved = true`
2. پرداخت موفق → `decrement()`
3. لغo / expire → `release()`
4. Migration: `stock_reserved` روی `orders`

---

## 20. کوپن تخفیف

| فایل | کار |
|------|-----|
| `app/Models/Coupon.php` | code، type، amount، min_order، expires |
| `app/Services/Checkout/CouponService.php` | validate، apply، record usage |
| `app/Filament/Resources/CouponResource.php` | admin CRUD |
| `CheckoutPage` | فیلد coupon + preview |
| ویزارد نماینده (جمع‌بندی) | `RepresentativeDraftCouponService` + `CouponService` — همان قوانین کوپن برای مشتری نماینده |

**انواع:** درصد / مبلغ ثابت — متد `Coupon::calculateDiscount()`

**محدوده اعمال (`scope_type`):** `all` (پیش‌فرض، کل سبد) | `products` (جدول واسط `coupon_product`) | `categories` (جدول واسط `coupon_category` — فقط `category_id` مستقیم محصول). تخفیف و حداقل مبلغ سبد روی **جمع اقلام مشمول** محاسبه می‌شود؛ `CouponApplicabilityService` + خطوط سبد (`product_id`, `quantity`, `price`).

**Usage:** جدول `coupon_usages` — یک بار per user (بسته به rule)

---

## 21. روش ارسال (Shipping)

| فایل | کار |
|------|-----|
| `app/Models/ShippingMethod.php` | name، price، icon، is_active |
| `ShippingMethodResource` | admin + آپلود icon |
| `ShopCacheService::shippingMethods()` | cache |
| `ShippingMethodObserver` | invalidate |
| `CheckoutPage` | انتخاب روش ارسال |

**Migration icon:** `2026_08_16_215200_add_icon_to_shipping_methods_table.php`

---

## 22. سیستم Settings (DB)

### جدول `settings`

| column | مثال |
|--------|------|
| group | `zarinpal`, `tara`, `kavenegar`, `site` |
| key | `merchant_id`, `enabled`, `icon` |
| value | string |

### SettingsService — `app/Services/Settings/SettingsService.php`

```php
$settings->get('zarinpal', 'merchant_id');
$settings->set('zarinpal', 'enabled', true);
$settings->zarinpal();  // merge DB + config
$settings->tara();
$settings->kavenegar();
$settings->site();       // نام سایت، لوگو، ...
```

**Cache key:** `shop:settings:all` (TTL 3600)

**Admin pages:**
- `ManageGeneralSettings.php` — `/admin/manage-general-settings`
- `ManageZarinpal.php` — `/admin/zarinpal`
- `ManageTara.php` — `/admin/tara`
- `ManageIntegrations.php` — legacy یکجا

---

## 23. محتوا، SEO، منو و اسلایدر

### SEO

| فایل | کار |
|------|-----|
| `app/Support/SeoPresenter.php` | meta، OG tags |
| `app/Filament/Support/SeoFormSchema.php` | فیلدهای SEO در admin — چیدمان **SEO Studio** (برند + hero + آمار + دو ستون) + تب‌ها + `ViewField` |
| `public/css/seo-studio.css` | استایل scoped با پیشوند `.seo-studio-ui` برای فرم سئو و ریدایرکت |
| `resources/views/filament/components/seo-studio-*.blade.php` | پوسته، سکشن‌ها، آمار، شروع/پایان فرم |
| `app/Models/ShopUrlRedirect.php` + `ShopUrlRedirectResource` | ریدایرکت‌های ۳۰۱/۳۰۲ از مسیر قدیمی به مقصد (ادمین کامل)؛ کش `shop:url_redirects:active:v1` |
| `app/Http/Middleware/HandleShopUrlRedirects.php` | اعمال ریدایرکت برای `GET`/`HEAD` (فروشگاه، نه `/admin` و نه callback) |
| `app/Support/AdminContentSeoAnalyzer.php` | قوانین چراغ‌دار (بدون AI) + بررسی لینک داخلی و پیشنهاد مقصد از محصولات فعال |
| `resources/views/filament/components/seo-analysis-panel.blade.php` | پنل تحلیل دو ستونی (سئو \| خوانایی)، چراغ دایره‌ای، نوار امتیاز شبیه Yoast |
| `resources/views/filament/components/seo-google-preview.blade.php` | پیش‌نمایش snippet در تب «نمایش در گوگل» (`$evaluate` + `$get`) |
| `resources/views/components/seo-meta.blade.php` | render |
| `SitemapController` | `/sitemap.xml` |
| `robots.txt` | route در `web.php` |

**فیلدهای SEO:** `meta_title`, `meta_description`, `meta_keywords`, `focus_keyword`, `og_title`, `og_description`, `og_image`, `canonical`, `robots` روی Product، Page و بقیه (دسته/برند/پست هم `og_title`/`og_description` دارند — migration `2026_11_06_230000_add_og_title_description_to_seo_tables`)

**پنل SEO در ادمین (SEO Studio، بدون AI):** بخش **سئو** — هدر برند + باند بنفش + سه کارت آمار + **چیدمان دو ستونه** (فرم در `ss-main` | گیج امتیاز ترکیبی + چک‌لیست + گزارش در ستون کناری از `seo-analysis-panel`). تب‌ها: **تحلیل سئو** (کلمهٔ تمرکز، کلمات مرتبط، تحلیل)، **نمایش در گوگل** (متا + پیش‌نمایش)، **شبکه‌های اجتماعی**، **پیشرفته** (canonical، robots). دادهٔ تحلیل و پیش‌نمایش با `$evaluate(fn (Get $get) => ...)` از state فرم خوانده می‌شود تا با `live()` واقعاً به‌روز شود (رفع خالی ماندن چراغ‌ها). **ستون سئو** تا وقتی کلید تمرکز خالی است فقط همان را گوشزد می‌کند؛ پس از پر کردن، موارد: حضور عبارت در عنوان متا و توضیح متا، طول آن‌ها، مقدمه، شروع بند اول، بندهای بلند بدون کلید، H2/H3، حجم متن، تراکم تقریبی، alt تصاویر، **لینک داخلی** (در متن بلند، بدون لینک یا فقط بیرونی → چراغ؛ پیشنهاد مسیر `/products/{slug}` از روی اولین واژهٔ کلید). **ستون خوانایی** همیشه فعال است (مستقل از کلید): میانگین طول جمله، سهم جملات خیلی بلند، بندهای سنگین، واژگان پیوند، الگوی سبک جمله، ریتم سرفصل، تکرار کلمهٔ اول بندها. منطق در `AdminContentSeoAnalyzer::analyzeFull()`؛ **ری‌رندر ادمین** با debounce روی فیلدهای متا و rich editor (نه storefront).

**ریدایرکت URL (شبیه Redirect manager پایه):** جدول `shop_url_redirects`؛ ادمین → محتوا → سئو → ریدایرکت‌ها (`ShopUrlRedirectResource`) — فقط **ادمین کامل**؛ فرم create/edit با همان پوستهٔ **SEO Studio** (`seo-redirect-form-*`). میدلور `HandleShopUrlRedirects` بعد از maintenance اجرا می‌شود. ستون **`from_path` حداکثر ۱۹۱ کاراکتر** است (سازگار با ایندِکس `UNIQUE` و `utf8mb4` روی MySQL قدیمی‌تر). از/به به صورت مسیر با `/`؛ مقصد می‌تواند URL خارجی باشد. **تا وقتی migrate اجرا نشده** جدول نیست — میدلور و منوی ریدایرکت بدون خطا رد می‌شوند؛ بعد از `migrate` همه چیز فعال می‌شود.

**فروشگاه:** `@section('meta')` + `<x-seo-meta>` روی صفحات کلیدی؛ `SeoPresenter::for()` می‌تواند `url` و `robots` را override کند.

### CMS

| موجودیت | Resource | Route |
|---------|----------|-------|
| Post (blog) | `PostResource` | `/blog/{slug}` |
| Page | `PageResource` | `/pages/{slug}` — `layout=content` (CMS) یا `product_grid` (تا ۳۰ محصول انتخابی، گرید لیستینگ) |
| HomeSlider | `HomeSliderResource` | home view |
| MenuItem | `MenuItemResource` | header/nav cache |

### MenuItem types

`link`, `mega_trigger`, `mega_promo`, `accordion` — `MenuItemObserver` → cache nav

### مگا منو (درخت دسته)

وقتی حداقل یک `Category` ریشه با `show_in_mega` فعال باشد، payload هدر (`ShopCacheService::headerPayload`) شامل `megaMenu` از `MegaMenuPayloadBuilder` است (کلیدهای `roots` / `has_category_tree` و alias `families` برای سازگاری view). `navCategories` برای مگا خالی می‌شود. HTML اول: لینک‌های `mega-menu-fallback` داخل `overlays.blade.php` و `mobile-menu.blade.php`. پنل کامل بعد از اولین باز شدن منو از `GET /shop/mega-menu` (`ShopMegaMenuController`) می‌آید و `initMegaFamilyTabs` / `initMobileMegaSplit` دوباره وصل می‌شوند. اگر درخواست شکست بخورد همان لینک‌های دسته قابل استفاده‌اند. مهاجرت از مدل خانواده: [dev/10-catalog-category-only.md](dev/10-catalog-category-only.md). تاریخچه خانواده‌محور: [dev/09-mega-menu-families.md](dev/09-mega-menu-families.md).

| موجودیت | Resource / سرویس |
|---------|------------------|
| لینک دستی | `MegaMenuLinkResource` |
| ساختار کش | `MegaMenuPayloadBuilder` |

### Rich content

`RichContentEditor` + `public/shop/css/rich-content.css` — HTML محصول/بلاگ/صفحات؛ دکمه **«بارگذاری و درج ویدئو»** (فایل MP4/WebM یا URL) → `<figure class="rich-content-video">` — `shop.rich_content.video_max_size_kb`

---

## 24. مدیریت سفارش و پرداخت در ادمین

### OrderResource

| Page | URL | کار |
|------|-----|-----|
| List | `/admin/orders` | لیست + فیلتر — ستون کاربر فقط **نام**؛ فیلتر **روش پرداخت** = درگاه‌های فعال (`PaymentGatewayCatalog`) + پرداخت در محل؛ دکمه **خروجی اکسل** (ستون **موبایل مشتری** + فیلترهای جدول) → `GET /admin/orders/export` (`OrderExcelExportService` / OpenSpout) |
| Warehouse queue | `/admin/orders/warehouse-processing` | فقط `warehouse_processing`؛ دکمه **خروج از انبار** و **باطل (مالی)** |
| Outputs | `/admin/orders/outputs` | فقط `shipped` (پس از خروج انبار) |
| Voided (financial) | `/admin/orders/voided-financial` | `canceled` + پرداخت موفق (تست درگاه / بدون خروج انبار) |
| View | `/admin/orders/{id}` | جزئیات، timeline، items؛ دکمه **PDF فاکتور** (همان قالب `pdf/sales-invoice` نماینده) برای سفارش‌های سایت و پیش‌فاکتور |

### کمپین یلدا

| صفحه | URL | کار |
|------|-----|-----|
| لندینگ | `/yalda` | layout فروشگاه؛ نوار اعلان + هیرو CSS + فیلتر و گرید محصول (قیمت آبی) |
| ادمین | `/admin/yalda-settings` | متن هیرو/بخش محصولات، نوار اعلان — `YaldaSettingsService` |

**View custom:** `resources/views/filament/orders/` — items table، notes

**ستون روش پرداخت:** `ShopLabels::orderPaymentMethodLabel()` — نام درگاه از **آخرین پرداخت موفق** (`payments.status=success`، `paid_at`/`id`)؛ در غیر این صورت از `orders.payment_method`.

**ستون نماینده (خرید مستقیم سایت):** `SHOP_DIRECT_REPRESENTATIVE_ID` (پیش‌فرض `81` — چینی بازار) در `CheckoutService::placeOrder` روی `orders.representative_id` ست می‌شود. این سفارش‌ها `isRepresentativeOrder()` نیستند (`isDirectShopRepresentativeAttribution()`). سفارش‌های قدیمی بدون نماینده: `php artisan shop:assign-direct-shop-representative` (یا `--dry-run`).

### PaymentResource

| Page | URL |
|------|-----|
| List | `/admin/payments` |
| View | `/admin/payments/{id}` |

### Activity timeline

| Logger | Model | انواع note |
|--------|-------|-----------|
| `OrderActivityLogger` | `OrderNote` | system، private، customer |
| `PaymentActivityLogger` | `PaymentNote` | status changes |

**Backfill:** `php artisan shop:backfill-order-notes`

### Widgets داشبورد

| Widget | فایل |
|--------|------|
| آمار KPI | `ShopStatsOverview.php` |
| نمودار سفارش | `OrdersTrendChart.php` |
| نقشه | `OrdersMapWidget.php` + `IranCityCoordinates.php` |
| آخرین سفارش‌ها | `LatestOrdersTable.php` — ستون مشتری فقط نام (بدون موبایل) |
| موجودی کم | `LowStockProductsTable.php` |

---

## 25. Support، Middleware و Blade Components

### Support — `app/Support/`

| کلاس | کار |
|------|-----|
| `ShopMedia.php` | URL تصاویر/storage |
| `ShopFormatter.php` | format عدد/پول |
| `ShopLabels.php` | label وضعیت سفارش/پرداخت/درگاه؛ `formatMoney` (تومان UI)؛ `formatInvoiceMoney` / `invoiceAmountInRial` (فاکتور PDF و `sales-invoice`، ×۱۰) |
| `SeoPresenter.php` | SEO |
| `ProductPlaceholder.php` | SVG placeholder تصویر |
| `ProductSpecRows.php` | جدول مشخصات |
| `ProductVariantMatrix.php` | variant matrix |
| `IranCityCoordinates.php` | نقشه admin |

### Middleware

| فایل | کار |
|------|-----|
| `SetPersianLocale.php` | locale=fa |
| `bootstrap/app.php` | trustProxies، CSRF except payment |

### Blade Components — `resources/views/components/`

| Component | کار |
|-----------|-----|
| `shop/product-card.blade.php` | کارت محصول |
| `shop/deal-card.blade.php` | کارت تخفیف |
| `checkout-option-icon.blade.php` | آیکون در checkout |
| `seo-meta.blade.php` | meta tags |

### Filament Support

| کلاس | کار |
|------|-----|
| `FileUploadSanitizer.php` | fix آپلود invalid قبل validation |
| `AdminImageColumn.php` | ستون تصویر |
| `PriceRangeFilter.php` | فیلتر قیمت admin |
| `ShopIconUpload.php` | آپلود icon |

---

## 26. فهرست کامل تست‌ها

| فایل | پوشش |
|------|------|
| `CheckoutAndPaymentLaunchTest.php` | checkout کامل + زرین‌پال |
| `TaraSplitPaymentTest.php` | پرداخت ترکیبی تارا + refund |
| `CheckoutPageTest.php` | layout checkout، icon درگاه/ارسال |
| `ShopLivewireTest.php` | OTP، cart، add-to-cart |
| `OtpMessageAdminTest.php` | آرشیو OTP و صفحه `/admin/otp-messages` |
| `ShopAuthSecurityTest.php` | admin نتواند shop login |
| `SeoRoutesTest.php` | slug routes، sitemap، redirect |
| `LivewireFileUploadControllerTest.php` | آپلود temp |
| `TemporaryUploadedFileOverrideTest.php` | override Livewire |
| `FileUploadSanitizerTest.php` | sanitizer |
| `LivewireUploadFilenameTest.php` | نام فایل کوتاه |
| `ShopMediaTest.php` | URL media |

```bash
php artisan test                    # همه
php artisan test --filter=Tara      # تارا
php artisan test --filter=Checkout  # checkout
```

---

## 27. چک‌لیست پوشش راهنما

| موضوع | بخش |
|-------|-----|
| شروع پروژه | §1 |
| ساختار پوشه‌ها | §2 |
| Routes فروشگاه | §4 |
| Livewire components | §4.3 |
| Filament admin + Resources | §5 |
| Models + migrations | §6 |
| Services layer | §7 |
| سبد و checkout | §8 |
| **زرین‌پال (کامل)** | §9.3 |
| **تارا (کامل)** | §9.4 |
| **پرداخت ترکیبی** | §9.5 |
| **آیکون درگاه** | §9.7 |
| **Admin درگاه‌ها** | §9.8 |
| OTP و auth | §10 |
| Cache + Redis | §11 |
| آپلود + Runflare `/data` | §12 |
| SMS + Kavenegar | §13 |
| .env کامل | §14 |
| Deploy + cron + queue | §15 |
| Troubleshooting | §16 |
| Recipes feature جدید | §17 |
| **Variant + stock** | §19 |
| **کوپن** | §20 |
| **Shipping** | §21 |
| **Settings DB** | §22 |
| **SEO + CMS + Menu** | §23 |
| **Order/Payment admin** | §24 |
| Support helpers | §25 |
| Tests | §26 |

---

## پیوست: فایل‌های کلیدی (Quick Reference)

```
routes/web.php
app/Providers/AppServiceProvider.php
app/Providers/Filament/AdminPanelProvider.php
app/Services/Checkout/CheckoutService.php
app/Services/Payment/PaymentService.php
app/Services/Cart/CartService.php
app/Services/Cache/ShopCacheService.php
app/Livewire/Checkout/CheckoutPage.php
app/Filament/Resources/ProductResource.php
app/Filament/Resources/ProductResource/RelationManagers/ImagesRelationManager.php
config/shop.php
config/payment.php
config/filesystems.php
.env.example
tests/Feature/CheckoutAndPaymentLaunchTest.php
public/shop/css/custom.css
resources/views/layouts/shop.blade.php
```

---

## 28. مستندات تکمیلی (فهرست ۰ تا ۱۰۰)

| سند | محتوا |
|-----|--------|
| [docs/README.md](README.md) | فهرست کامل فازهای ۰–۱۰۰ با لینک |
| [dev/01-roles-and-auth.md](dev/01-roles-and-auth.md) | مشتری / ادمین / مدیر فروش / بنکدار / نماینده |
| [dev/11-bankdar-sales-hierarchy.md](dev/11-bankdar-sales-hierarchy.md) | مدیر فروش → بنکدار → نماینده؛ اسکوپ؛ انتقال مشتری OTP |
| [dev/02-local-setup.md](dev/02-local-setup.md) | نصب لوکال |
| [dev/03-production-k8s-liara.md](dev/03-production-k8s-liara.md) | deploy، env بدون `.env`، Redis، `/data` |
| [dev/04-code-map.md](dev/04-code-map.md) | نقشه فایل و `shop:*` |
| [dev/05-troubleshooting-playbook.md](dev/05-troubleshooting-playbook.md) | عیب‌یابی copy-paste |
| [dev/06-feature-recipes.md](dev/06-feature-recipes.md) | الگوی فیچر جدید |
| [dev/07-add-payment-gateway.md](dev/07-add-payment-gateway.md) | افزودن درگاه پرداخت |
| [dev/08-add-limited-access.md](dev/08-add-limited-access.md) | دسترسی محدود / مدیر فروش |
| [dev/00-doc-maintenance.md](dev/00-doc-maintenance.md) | سیاست به‌روز doc با هر PR |
| [PROJECT-PHASES.md](PROJECT-PHASES.md) | وضعیت فازهای محصول |
| [representative/PHASE-PLAN-FA.md](representative/PHASE-PLAN-FA.md) | پنل نماینده |
| [../AGENTS.md](../AGENTS.md) | اشاره برای Cursor |

---

## Changelog این سند

| تاریخ | توضیح |
|-------|--------|
| 2026-12-28 | سرعت موج ۴: تامبنیل پیشنهاد جستجو (`/thumb/product_thumb`)، جستجوی لیست بدون اسکن description — §11 |
| 2026-12-28 | سرعت موج ۳: یک CartCounter، یک باکس خرید محصول، مگا منوی تنبل، حذف لود فونت Thin — §11 |
| 2026-12-28 | سرعت موج ۲: کش هدفمند محصول، CSS محتوای غنی فقط صفحات لازم، پیشنهاد جستجو روی نام و SKU — §11 |
| 2026-12-28 | رفع پنل: بعد از `inject_assets=false` اسکریپت/استایل Livewire در hookهای Filament لود می‌شود تا ویرایش ادمین داده را نشان دهد — §11 |
| 2026-12-28 | سرعت موج ۱: Livewire یک‌بار (`inject_assets=false` + `livewire.min.js`)؛ `/thumb` و `/data` بدون کوکی session؛ `deploy-recover` فایل min می‌سازد بدون حذف اصل — §11 |
| 2026-12-28 | تست deploy: `GET /up/build` + webhook `POST /internal/deploy/webhook` (`DEPLOY_WEBHOOK_TOKEN`) — [dev/03](dev/03-production-k8s-liara.md) §8 |
| 2026-12-27 | سرعت فروشگاه: حذف `exists` هم‌زمان هنگام ساخت URL تامبنیل؛ `shop:cache-warm` پیش‌ساخت thumbs صفحهٔ اصلی؛ کم‌کردن query هدر (`HeaderAuth` بدون `fresh` هر رندر) — §11 |
| 2026-12-26 | لیست سفارش: **نوپی** — ستون کد پیگیری درگاه = `refNumber` (نه توکن UUID) در `Payment::gatewayTrackingReference` |
| 2026-12-21 | یلدا: تم premium (هیرو CSS، بدون بنر تصویر/بدون بلوک story) + کارت محصول اختصاصی |
| 2026-12-21 | کمپین **یلدا** `/yalda` + تنظیمات `/admin/yalda-settings`؛ `YaldaDiscountListingService` |
| 2026-12-15 | حسابداری: **باطل (مالی)** برای سفارش پرداخت‌شده بدون خروج انبار؛ لیست `/admin/orders/voided-financial` — §24 |
| 2026-12-10 | بتا: wire PascalCase + `StartDateYearMonth` فشرده (`YYYYMM`) مطابق نمونه پشتیبانی — `BetaCreditWirePayload` |
| 2026-12-08 | ادمین پرداخت: تاریخچه `gateway_exchanges` بتا؛ consume همان `request_body` + OTP (بدون `requestId` در credit/request طبق مستند بانک) — [dev/07](dev/07-add-payment-gateway.md) |
| 2026-12-08 | بتا: رفع خطای هم‌خوانی مبلغ هنگام «ارسال رمز» — `gateway_amount` (ریال) در برابر `payment.amount` (تومان×۱۰) — [dev/07](dev/07-add-payment-gateway.md) |
| 2026-12-08 | ویزارد/پیش‌فاکتور نماینده: ورودی **مبلغ نقدی** (بتا/داریک/ترکیبی)، اسکرول چرخ‌موس روی پنل جمع‌بندی؛ ادمین: ویرایش کوپن پیش‌فاکتور تا قبل از پرداخت — §9.5.1 |
| 2026-12-06 | بتا نماینده: جریان یک‌جا در پیش‌فاکتور (استعلام+OTP در پنل، بدون پاپ‌آپ ویزارد و بدون `/payment/beta`) — `RepresentativeBetaInlinePaymentService` — [dev/07](dev/07-add-payment-gateway.md) |
| 2026-12-06 | بتا نماینده: رفع ۵۰۰ پاپ‌آپ (`@disabled` Blade) و redirect تو در تو ویزارد؛ لاگ بانک روی `orders.beta_gateway_audit` — [dev/07](dev/07-add-payment-gateway.md) |
| 2026-12-06 | بتا نماینده: استعلام `{credit, cellphone, nationalCode}`، ماه شروع از `date/validate` (بدون الزام status) + fallback شمسی، `startDate` در request — [dev/07](dev/07-add-payment-gateway.md) |
| 2026-12-06 | بتا نماینده: `orders.beta_gateway_audit`، اصلاح UI پاپ‌آپ (فلش select، کد ملی ۱۰ رقم، بارگذاری `date/validate`) — [dev/07](dev/07-add-payment-gateway.md) |
| 2026-12-05 | ویزارد نماینده (review): پاپ‌آپ بتا و داریک هنگام انتخاب طرح؛ صفحه استعلام بتا UI جدید |
| 2026-12-05 | بتا نماینده: پاپ‌آپ استعلام/اقساط، مابقی نقدی پیش‌فرض سداد، منوی امکانات → استعلام بتا — [dev/07](dev/07-add-payment-gateway.md) |
| 2026-12-05 | ویزارد نماینده: کارت محصول — گرید `max-content`، عنوان/دکمه‌ها همیشه visible |
| 2026-12-05 | درگاه **بتا (رفاه)**: فقط ویزارد نماینده + `CreditPlan.credit_gateway=beta`؛ OTP/اقساط در `/payment/beta/{tracking}` — [dev/07](dev/07-add-payment-gateway.md) |
| 2026-12-03 | کاتالوگ چاپی PDF: `shop:catalog-print-pdf` (A4، QR، divider، ۲ محصول/صفحه، بدون قیمت) — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| 2026-12-03 | کاتالوگ ۱۰۰٪ استاتیک: `shop:catalog-mirror-static`، assets محلی، بدون API/CDN — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| 2026-12-03 | کاتالوگ: کلیک بندانگشتی گالری — `resolveAssetUrl` برای مسیر `/catalog/...` — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| 2026-12-03 | کاتالوگ موبایل: کم‌کردن فضای بالا، لمس بندانگشتی گالری، اسپینر لود تصویر — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| 2026-12-03 | کاتالوگ: `dividerImage` برندهای سرویس چینی (والاس، لورین، فالکن، مارشال، ادزک) — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| 2026-12-03 | کاتالوگ: حذف هرمیتاژ از گیت سرویس چینی؛ `dividerImage` والاس — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| 2026-12-03 | کاتالوگ: `images` با preset `product_main`، `images_thumb` برای بندها، تصویر اصلی full-frame — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| 2026-12-03 | کاتالوگ: API `GET /catalog/api/category/{slug}` (گالری از DB)، حذف قیمت از صفحه محصول، Lalezar + بندانگشتی — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| 2026-12-02 | کاتالوگ `/catalog`: گیت یک‌ردیفی، لوگو PNG شفاف، بلور بدون مودال تک‌فرزند + prefetch JSON — [dev/12](dev/12-mgh-flipbook-catalog.md) |
| 2026-11-29 | حسابداری: منو پردازش انبار + خروجی‌ها؛ خروج از انبار → `shipped` + لاگ؛ یادداشت خصوصی حسابدار |
| 2026-11-29 | سفارش سایت ادمین: روش پرداخت = آخرین پرداخت موفق؛ ویرایش آدرس پس از پرداخت؛ ردیف هزینه/تخفیف فاکتور (`ShopOrderAdminService`) |
| 2026-11-26 | مدیر فروش: **محصولات من** — نمایش legacy بدون `created_by` اگر `last_edited_by` همان مدیر؛ `shop:backfill-product-created-by` |
| 2026-11-26 | مدیر فروش: منوی **محصولات من** (`/admin/products/mine`) — فیلتر `created_by_user_id` + ستون آخرین ویرایش‌کننده؛ فیلد `products.created_by_user_id` |
| 2026-11-25 | جستجوی SKU: دکمه‌های **بازگردانی** و **حذف برای همیشه** (مدیر سیستم) روی محصولات soft-delete — `ProductDeletionService::restore` / `forceDeleteForever` |
| 2026-11-25 | جستجوی سراسری SKU: `/admin/product-sku-lookup` + `php artisan shop:find-sku`؛ شامل حذف‌شده/variant؛ ستون و فیلتر SKU در لیست محصولات |
| 2026-11-25 | مدیر فروش/بنکدار: رفع 403 روی `filament.admin.auth.logout` (`/admin/logout`) در `RestrictSalesManagerAdminAccess` |
| 2026-11-24 | لیست سفارش/پرداخت حسابداری: ستون **کد پیگیری درگاه** (`Payment::gatewayTrackingReference` — مثلاً `trackingCode` دیجی‌پی)؛ شناسه داخلی پرداخت در ستون مخفی |
| 2026-11-24 | حسابداری: رفع 403 جزئیات سفارش (`OrderPolicy`/`PaymentPolicy`)؛ دکمه و سایدبار **پردازش انبار** بدون ویرایش کامل سفارش |
| 2026-11-24 | ذخیره محصول: موجودی خالی در Filament دیگر `stock = null` نمی‌فرستد (۵۰۰ DB) — نرمال‌سازی در فرم، `mutateFormDataBeforeSave` و `Product::saving` |
| 2026-11-24 | نقش **حسابداری** (`is_accountant`): پنل ادمین محدود (سفارش/پرداخت)، فیلتر تاریخ/طرح/اعتباری-نقدی، اکسل، PDF مالی، خلاصه تسویه در جزئیات سفارش |
| 2026-11-24 | **۵۰۰ همه callbackها:** پرانتز گم‌شده در `PaymentController::resolvePayment` (`$tv = trim(...)` ) — کلاس لود نمی‌شد؛ رفع + بهبود بازگشت دیجی‌پی (`providerId`، `type` verify، `DigiPayCallbackUrl`) |
| 2026-11-23 | ادمین محصولات: خروجی اکسل (`/admin/products/export`) — کد کالا، نام، قیمت، قیمت ویژه، تعداد، وضعیت، موجودی |
| 2026-11-23 | درگاه اعتباری **اسنپ‌پی** (`SnappPayGateway`, `/admin/snapppay`, callback `POST state=OK`) — OAuth + token + verify/settle |
| 2026-11-23 | ادمین سفارش‌ها: خروجی اکسل با موبایل مشتری؛ دکمه در هدر لیست (`admin-list-header` + `getCachedHeaderActions`) |
| 2026-11-22 | صفحه اصلی: فروش ویژه بالای جدیدترین؛ گرید `/pages/{slug}` — کارت جمع‌تر، بج تخفیف روی تصویر، ۵۰px فاصله تا فوتر |
| 2026-11-22 | صفحات کمپین: `Page.layout=product_grid` + `product_ids` — ادمین → صفحات؛ URL `/pages/{slug}`؛ `CuratedProductListingService` |
| 2026-11-19 | کاربر: **حذف نهایی** (`UserForceDeletionService`) فقط مدیر سیستم روی رکورد soft-delete — purge سفارش/پرداخت و `forceDelete` |
| 2026-11-19 | کاربر: حذف با سفارش soft-delete مجاز؛ کدملی → ایمیل — purge کاربر حذف‌شده + خطای فارسی اگر حساب فعال تکراری باشد |
| 2026-11-19 | بنر بالای هدر موبایل: ارتفاع ثابت ۳۵px + `object-fit: cover` (GIFهای باریک) |
| 2026-11-19 | بنر بالای هدر: دسکتاپ/موبایل جدا (`top_banner_image_desktop` / `_mobile`، لینک و alt اختیاری موبایل)؛ partial `top-header-banner` |
| 2026-11-18 | ارزش‌افزوده یکسان: `ShopVat` — ۱۰٪ افزایشی روی پایهٔ کالا؛ ردیف در تسویه/سبد، حساب کاربر، ادمین، پیش‌فاکتور نماینده؛ `CheckoutService` / `OrderInvoiceTotalsService`؛ PDF/HTML فاکتور (`SalesInvoiceDocument`، همه سفارش‌ها) |
| 2026-11-18 | صفحه محصول: یادآور ارزش‌افزوده زیر قیمت در باکس خرید (`shop.invoice.vat_percent`، پیش‌فرض ۱۰٪) |
| 2026-11-18 | نماینده + داریک: مودال شناسه ۱۶رقمی مشتری در پیش‌فاکتور؛ ذخیره `darik_member_code` قبل از `initiateCreditPayment` |
| 2026-11-18 | ویزارد نماینده: overlay اسپینر (`rep-wizard-busy-overlay`) + `wire:loading` روی انتقال مراحل/ثبت پیش‌فاکتور؛ جستجوی محصول بدون تیره شدن کل صفحه |
| 2026-11-17 | نوپی: `nopayCredential` — رمز خالی nopay دیگر با `?:` به toopi/env نمی‌افتد؛ `password_source` در `raw_response` |
| 2026-11-17 | نوپی: اولویت با `service_password_encrypted` ادمین (مقدار پشتیبانی)؛ رمز متنی فقط اگر encrypted خالی باشد |
| 2026-11-17 | نوپی: ذخیره request قبل از HTTP + نمایش همیشگی بخش درخواست/پاسخ در جزئیات پرداخت (حتی اگر خالی) |
| 2026-11-17 | نوپی: ذخیره request+response در `payment.raw_response` برای مشاهده در جزئیات پرداخت ادمین |
| 2026-11-16 | نوپی: رمز سرویس AES-128-CBC (publicKey+privateKey/IV) به‌جای RSA؛ فیلد `private_key`؛ رفع خطای احراز هویت -7 |
| 2026-11-16 | نوپی: unwrap پاسخ double-encoded JSON؛ نمایش «خطای احراز هویت (کد -7)» به‌جای «پاسخ نامعتبر» |
| 2026-11-16 | نوپی: خطای «پاسخ نامعتبر» = بدنه غیرJSON؛ لاگ `nopay.cpg.non_json_or_http_error` + پیام واضح‌تر |
| 2026-11-16 | داریک روی /plans و خانه: ensure قبل از کش + مایگریت `ensure_darik_credit_plan_present` + `shop:ensure-darik-credit-plan`؛ کش `shop:plans:index:v2` |
| 2026-11-16 | صفحه اصلی: همه طرح‌های فعال `/plans` در ویجت خانه (بدون سقف ۴ + بدون «مشاهده همه»)؛ EnsureDarikCreditPlan در deploy-recover؛ کش `shop:home:payload:v5`؛ `SHOP_CSS_VERSION`=17 |
| 2026-11-16 | داریک OTP: رفع 500 (`$otp` تعریف‌نشده)؛ صفحه تأیید داخل layout حساب کاربری؛ `SHOP_CSS_VERSION`=16 |
| 2026-11-16 | Checkout: باکس شناسه داریک در خلاصه سفارش (بالای مبلغ نهایی + خط جدا)؛ `SHOP_CSS_VERSION`=15 |
| 2026-11-16 | طرح داریک: صفحه `/plans/darik/` + ردیف `credit_plans` (مایگریت) برای لیست `/plans` و homepage؛ how-to-buy + sitemap |
| 2026-11-16 | افزودن به سبد: پیام فارسی به‌جای ModelNotFound؛ refresh موجودی قبل از add؛ سقف موجودی روی جمع سبد مهمان/کاربر |
| 2026-11-16 | رفع باز نشدن مودال داریک: حذف `wire:ignore.self` + رندر شرطی مودال؛ `SHOP_CSS_VERSION`=14 |
| 2026-11-16 | Checkout: انتخاب داریک → مودال شناسه کیف پول ۱۶رقمی؛ تأیید و ادامه خرید |
| 2026-11-16 | فرم کاربر: نقش غیرمشتری — کارت‌های کنارهم با آیکون؛ انتخاب بنفش واضح (`fi-staff-role-toggles`) |
| 2026-11-16 | لیست کاربران ادمین: soft-deleted با تگ «حذف‌شده» + بازیابی؛ فیلتر حذف نرم پیش‌فرض فعال+حذف‌شده؛ بنکدار/نماینده نمی‌بینند |
| 2026-11-16 | ایجاد مجدد کاربر بعد از soft-delete: unique فقط فعال‌ها؛ `purgeTrashedIdentityConflicts` قبل از create/edit |
| 2026-11-16 | فرم کاربر ادمین: نقش غیرمشتری با `ToggleButtons` (نمایش واضح انتخاب)؛ CSS رادیو `:checked` در `filament-overrides`؛ کد ملی اجباری در ایجاد؛ ایمیل/رمز قفل نمایشی وقتی کد ملی معتبر است |
| 2026-11-12 | ویزارد نماینده — انتخاب محصول: حذف فاصله خالی فیلتر برند (`flex` روی نوار برند)، کارت کامل با نام/قیمت/دکمه، گرید ۲ستونه موبایل و نوار ابزار فشرده |
| 2026-11-12 | 404 مسیر Filament جدید (مثل `/admin/otp-messages`): کش `filament/panels/admin.php` + `route:cache` اگر Resource تازه در کش نباشد پاک می‌شود؛ دکمه کش ادمین `filament:clear-cached-components` |
| 2026-11-12 | ادمین: `/admin/otp-messages` لیست OTPهای ارسال‌شده (شماره، کد، نام، زمان جلالی) — فقط مدیر سیستم |
| 2026-11-12 | تب دسترسی کاربر: پر شدن استان/شهر/مدیر نماینده از `representativeProfile` — `userEditTab` قبل از `fillForm` |
| 2026-11-09 | فشرده‌سازی CSS/JS فروشگاه: `shop:minify-assets` + `/admin/shop-asset-settings` (انتخاب فایل‌های min) |
| 2026-11-09 | خروجی min در `storage/app/public/shop-min` (نه `public/shop`) — رفع Permission denied روی Liara |
| 2026-11-09 | URL فایل‌های min: `route filesystem.public` (`/data/shop-min/...`) — رفع 404 و به‌هم‌ریختگی UI وقتی `FILESYSTEM_PUBLIC_URL` هنوز `/storage` است |
| 2026-11-09 | route `/data/*`: `Content-Type` صریح برای `.css`/`.js` (رفع `text/plain` و استایل نشدن min)؛ Font Awesome فروشگاه از `public/vendor/fontawesome` |
| 2026-11-09 | فونت یکبار از `fonts/yekan/fonts.css`؛ حذف `@font-face` از tailwind؛ اسکرول افقی hero: حذف `100vw` breakout |
| 2026-11-09 | کارایی دسته/هدر: `headerViewData` یک‌بار per-request؛ `shop:cache-warm` شامل header؛ breadcrumb بدون query تکراری؛ `listing_path` پیش‌محاسبه در کش جستجو |
| 2026-11-08 | منوی پایین موبایل: آیتم «دسته‌بندی» → همان `#mobileMenu` منوی همبرگری |
| 2026-11-08 | ادمین دسته: URL ویرایش با **id** (`CategoryResource::getRecordRouteKeyName`) — فروشگاه همچنان مسیر تودرتو از `Category::getRouteKey()` |
| 2026-11-08 | کاروسل زیردسته در لیست: Swiper روی `categories.show` / `products.index` / `brands.show` (قبلاً فقط home و صفحه محصول) |
| 2026-11-08 | URL دسته تودرتو `/categories/{root}/{child}/…`، ریدایرکت ۳۰۱ از اسلاگ تخت؛ کاروسل فقط زیردستهٔ مستقیم در ستون محتوا |
| 2026-11-08 | صفحه دسته: breadcrumb کامل (صفحه اصلی → …)، اسلایدر زیردسته با آیکون پیش‌فرض؛ پیام پاک کش ادمین |
| 2026-11-08 | مگا منو دسکتاپ: آیکون دسته در ریل/ستون/آیتم، تایپوگرافی ریل ۱۵px، فاصله لینک «همه محصولات»، پیام خالی «در حال بارگزاری محصول» |
| 2026-11-08 | درخت دسته استاندارد: `shop:seed-category-taxonomy` / `CategoryTaxonomySeeder` — مگا منو + حذف دسته‌های قبلی — [dev/10](dev/10-catalog-category-only.md) |
| 2026-11-08 | پایان مهاجرت کاتالوگ: `shop:finalize-catalog-category-only`، `CategoryMegaMenuVisibilityService`، deploy-recover همگام‌سازی هیرو/mega؛ حذف پاپ‌آپ خانواده — [dev/10](dev/10-catalog-category-only.md) |
| 2026-11-08 | فاز G: `shop:catalog-diagnose-families`، infer ریشه از محصولات، `SHOP_FAMILY_ROOT_CATEGORY_MAP`، `--write-fk` |
| 2026-11-08 | فاز D/B: هیرو صفحه اصلی از دسته، لیست محصول با زیرشاخه، ادمین بدون خانواده/کارخانه در منو، `shop:migrate-homepage-settings-categories` — [dev/10](dev/10-catalog-category-only.md) |
| 2026-11-08 | کاتالوگ دسته‌محور: مگا منو از `Category.show_in_mega`، ویزارد نماینده `REP_CATALOG_MODE`، `shop:migrate-mega-menu-roots` — [dev/10-catalog-category-only.md](dev/10-catalog-category-only.md) |
| 2026-11-08 | `MegaMenuBootstrapSeeder` / `shop:bootstrap-mega-menu` — ساخت مگا منو از دسته‌های موجود |
| 2026-11-08 | ادمین: لینک مگا منو زیر **محتوا → منوی سایت** (بدون آیتم جدا در نوار Filament) |
| 2026-11-08 | مگا منو: migration idempotent + repair؛ بدون FK سخت‌گیر؛ مخفی شدن منوی ادمین تا migrate کامل |
| 2026-11-08 | فروشگاه: guard اسکیما مگا منو — اگر migrate نشده باشد منوی قدیمی (بدون 500) |
| 2026-11-08 | فروشگاه: مگا منو خانواده‌محور (ریل خانواده + ستون دسته/لینک) — بدون لود اضافه؛ fallback منوی قدیمی تا فعال‌سازی `show_in_mega` — [dev/09-mega-menu-families.md](dev/09-mega-menu-families.md) |
| 2026-11-08 | ادمین: دکمهٔ سبز «پاک کردن کش» در نوار بالا — `POST filament.admin.tools.clear-application-cache` (فقط مدیر سیستم) |
| 2026-11-07 | ادمین: تقویم شمسی سراسری برای Filament Date/DateTime/Time Picker — `ariaieboy/filament-jalali` + `FilamentJalaliPickers` |
| 2026-11-07 | پیش‌نمایش فروشگاه: ستون `admin_shop_preview` (نمایش برای مدیر) روی دسته/محصول/برند/صفحه/پست/منو — فقط `is_admin` یا `is_sales_manager` در سایت می‌بیند؛ `ShopStaffPreview` |
| 2026-11-07 | بنر قسطی صفحهٔ اصلی: تصاویر ۱۲۸۰×۲۰۰ (دسکتاپ) و ۱۰۸۰×۵۰۰ (موبایل)، ارتفاع CSS ۲۰۰px زیر کارت‌های طرح |
| 2026-11-07 | بنر صفحهٔ اصلی خرید قسطی: `home-how-to-buy.webp` (+ نسخهٔ موبایل) — طرح بنفش با کارت‌های باجت‌پی/کالانو/دیجی‌پی/نئوپای |
| 2026-11-07 | صفحهٔ اصلی: ترتیب — جدیدترین محصولات، بنر `/how-to-buy`، همکاران ما؛ بنر `public/shop/images/banners/home-how-to-buy.png` |
| 2026-11-07 | راهنمای خرید اقساطی: `/how-to-buy/` — جدول مقایسه طرح‌ها؛ پایین صفحه بدون نوار سرمه‌ای دوبل (هم‌خوان با فوتر) |
| 2026-11-11 | `/how-to-buy/` — به‌روزرسانی محتوای همان ۷ طرح قبلی (BNPL، کالاپی، نوپی، بتا، تارا، دیجی‌پی، دیبا) در `HowToBuyController` |
| 2026-11-07 | صفحهٔ عمومی درخواست نمایندگی: `/representative/branch/register/` (فرم مرحله‌ای نمایشی، مناطق فروش — فعلاً فقط دفتر تهران، بدون ادمین) |
| 2026-11-03 | **وابستگی‌های امنیتی:** `symfony/yaml` ≥7.4.18 (GHSA-2v3c-qxhr-7vpv)، `vite` ≥6.4.5 (GHSA-8g5g-mxqh-grgj)، `follow-redirects` 1.16.2 (GHSA-mrwp-f3q8-3g9p) |
| 2026-11-02 | لیست فشرده ادمین: `/admin/products` و `/admin/payments` — `admin-product-list.css` (بدون فاصله کنار سایدبار، سطرهای باریک‌تر)؛ چیدمان کلی در `filament-overrides.css` |
| 2026-11-01 | **COD و نام درگاه:** `/admin/cod` (فعال/غیرفعال، عنوان، توضیح، آیکون)؛ هر درگاه → بخش «نمایش در تسویه حساب» (`display_label` / `display_description`)؛ `PaymentGatewayCatalog` + checkout + فیلتر سفارش/کوپن |
| 2026-08-23 | نسخه اول — راهنمای جامع offline |
| 2026-08-23 | نسخه 1.1 — تکمیل درگاه‌ها، variant، coupon، settings، SEO، tests |
| 2026-10-01 | نسخه 1.2 — لینک به docs/README، مدیر فروش، `/admin/login` |
| 2026-10-02 | نسخه 1.3 — dev/07 درگاه، dev/08 دسترسی، PROJECT-PHASES، سیاست doc |
| 2026-10-02 | نسخه 1.4 — پیامک تراکنشی (dev/09)، ادمین ریسپانسیو |
| 2026-10-12 | داشبورد پنل نماینده: `RepresentativeDashboardService` + ویجت‌های Filament در `/representative` |
| 2026-10-12 | داشبوردها بدون سایه `shadow-sm` (override در `filament-overrides.css` روی `.fi-dashboard-page`) |
| 2026-10-12 | رفع 500 داشبورد نماینده (تایم‌زون Jalalian) + `livewire-session-guard.js` و `/session/ping` برای حذف دیالوگ 419 در کل سایت (dev/05 §A) |
| 2026-10-12 | داشبورد نماینده: دکمه «مشتری جدید» کنار «سفارش جدید» |
| 2026-10-12 | درخواست رزرو مجدد پیش‌فاکتور: جدول `proforma_reservation_requests` + `representative_profiles.sales_manager_id` (مدیر منطقه)، `ProformaReservationRequestService`، Resource ادمین «درخواست‌ها» (`ReservationRequestResource`، مجاز برای مدیر فروش، badge تعداد در انتظار در سایدبار) |
| 2026-10-12 | داشبورد ادمین/مدیر فروش: ویجت‌های آمار، نمودار و آخرین سفارش‌ها eager (فقط نقشه lazy) تا درخواست‌های موازی Livewire و 419 کم شود؛ لاگ هشدار fallback ردیس؛ guard 419 تا ۳ reload در دقیقه و بعد پیام غیرمسدودکننده به‌جای دیالوگ |
| 2026-10-12 | مدیر منطقه (مدیر فروش): ایجاد نماینده (`UserResource::canCreate`، فرم ساده، `sales_manager_id` = خودش)، دکمه «افزودن نماینده» روی داشبورد `/admin`، لیست فقط نمایندگان تحت مدیریت خودش |
| 2026-10-14 | رفع ذخیره `/admin/search-popup-settings`: `array_merge` به‌جای `array_replace_recursive` برای لیست جستجوهای پرتکرار |
| 2026-10-14 | `/admin/products`: ستون **تصویر** (تصویر اصلی محصول در لیست) |
| 2026-10-14 | `/admin/products`: ستون قیمت با **تومان** (`ShopLabels::formatMoney` به‌جای `money('irr')`) |
| 2026-10-14 | `/admin/products`: جدول لیست **فشرده** — padding کمتر، عرض ستون‌ها، تصویر ۴۴px، نام دوخط (`lineClamp`) |
| 2026-10-14 | رفع نمایش باریک تصویر در جدول‌های ادمین (`AdminImageColumn` + `width`/`square`، CSS thumb) |
| 2026-12-08 | `/admin/database-backups`: **بازیابی دیتابیس** از لیست یا آپلود `*.sql.gz` / `*.sqlite.gz` — قبل از restore بک‌آپ `pre-restore`، حالت تعمیر موقت، تأیید **OTP همان ورود ادمین** (`DatabaseRestoreService`، `OtpService`) |
| 2026-10-14 | `/admin/database-backups`: بک‌آپ **فایل‌ها** (دستی + `shop:files-backup` روزانه) — `FilesBackupService`، نگه‌داری ۱ نسخه، منبع `FILESYSTEM_PUBLIC_ROOT` |
| 2026-10-14 | `/admin/sales-regions`: لیست — همهٔ استان‌های هر منطقه (badge، بدون محدودیت ۴تایی)؛ ویرایش — جدول **نمایندگان این منطقه** (`SalesRegionService::representativesForRegion`) |
| 2026-10-12 | **مناطق فروش**: جدول `sales_regions` + `provinces.sales_region_id` (هر استان فقط یک منطقه، هر منطقه چند استان، هر مدیر چند منطقه)؛ CRUD ادمین `/admin/sales-regions` (`SalesRegionResource`، منطق `SalesRegionService`)؛ تعریف نماینده: مدیر منطقه الزامی + استان فقط از مناطق همان مدیر؛ مدیر منطقه هنگام ساخت نماینده = خودش؛ لیست «نمایندگان من» = `sales_manager_id` خودش یا استان در مناطق خودش؛ تغییر مدیر منطقه → نمایندگان آن استان‌ها منتقل می‌شوند؛ ستون/فیلتر «مدیر منطقه» در لیست کاربران؛ رفع ارتقای نقش (مدیر فروش دیگر نمی‌تواند `is_admin`/`user_kind`/نقش‌ها را تغییر دهد). تست: `tests/Feature/SalesRegionTest.php` (MariaDB) |
| 2026-10-12 | رفع migration مناطق فروش روی MySQL (خطای 1824 `Failed to open the referenced table 'sales_regions'`): migration idempotent — `sales_regions` با InnoDB (و تبدیل اگر MyISAM ساخته شده)، ستون/ایندکس جدا، FKها فقط اگر نبودند و با try/catch؛ `SalesRegion::deleting` استان‌ها را آزاد می‌کند. اجرای دوبارهٔ `php artisan migrate --force` کافی است |
| 2026-10-12 | منوی **مناطق فروش** جدا از کاربران: آیکون و پنل مستقل در `admin-sidebar` (لیست مناطق، افزودن منطقه) — فقط مدیر کل |
| 2026-10-12 | پنل ادمین تماماً سفید: پس‌زمینه body/shell، هدر و pagination جدول، تب‌های کاربر، صفحه ورود (`filament-overrides.css`، `styles.css`) |
| 2026-10-17 | صفحه محصول — باکس خرید: بنر اقساط دیجی‌پی (آیکون ۴۸×۴۸، متن پیش‌فرض «این درگاه اعتباری دیجی‌پی در ۴ قسط»)؛ ادمین → دیجی‌پی → `show_product_installment_promo` + `product_installment_promo_text` |
| 2026-10-17 | فاکتور و جزئیات سفارش: **کد ملی** خریدار؛ با ثبت `national_code` → ایمیل `{کد}@chinibazar.ir` و رمز `/*{کد}/*` (`UserNationalCodeCredentials`) |
| 2026-10-17 | مودال OTP فروشگاه: پس از کد — **یک فیلد نام کامل** + **کد ملی** در `users.name` / `users.national_code` (`HandlesOtpLogin::saveProfile`) |
| 2026-10-14 | نام کاربر OTP فقط در مودال اجباری (رندر برای کاربر placeholder هم)؛ حذف کارت «تکمیل نام حساب» از checkout؛ `*` روی نام/موبایل گیرنده |
| 2026-10-14 | لیست‌های ادمین: ستون/زیرنویس **موبایل** برای کاربر (`UserTableColumns`، `/admin/users` و سفارش/پرداخت/نظرات و …) |
| 2026-10-14 | `/admin/users`: تب‌های مشتریان، مدیران مناطق، مدیران سیستم، نمایندگان، نویسندگان + ستون/فیلتر **دسته** (`adminListSegment`) |
| 2026-10-14 | `/admin/orders`: ستون کاربر فقط نام — بدون نمایش موبایل زیر نام |
| 2026-10-17 | دیجی‌پی `purchases/deliver`: فیلد `products` = عناوین فارسی `order_items.product_name` (×تعداد) |
| 2026-10-17 | `/admin/orders/{id}` و جزئیات پرداخت: **لغو دیجی‌پی** — عودت API (`refunds?type=`) via `DigiPayRefundService` |
| 2026-10-20 | فوتر و صفحات استاتیک: حذف متن دمو؛ migration footer (cache key)؛ حذف chapino از تماس/درباره؛ seeders بدون overwrite؛ `<title>` از `meta_title`/`title` همان صفحه در ادمین |
| 2026-10-18 | صفحه محصول: **ذره‌بین روی تصویر** (لنز سبز، پیش‌نمایش ~۲.۷۵× داخل لنز)؛ لایت‌باکس: دکمه بزرگنمایی + pan — `product.js` |
| 2026-10-18 | `RichContentEditor`: دکمه **بارگذاری و درج ویدئو**؛ فروشگاه: `RichContentPresenter` — ویدئوها **بالای** متن در `x-shop.rich-content` |
| 2026-10-18 | صفحه اصلی — لینک‌های خانواده: repeater **نام/URL** در ویرایش خانواده (`product_family_homepage_popup_items`); migration `2026_10_18_100000_add_homepage_popup_to_product_families`; `shop:diagnose-family-homepage-popups` |
| 2026-10-21 | پیش‌فاکتور نماینده: قیمت ردیف بدون مالیات، ردیف ارزش افزوده، **جمع کل** (بدون ردیف جمع اقلام بدون مالیات) — `document.blade.php` |
| 2026-10-17 | `/admin/orders/{id}`: دو PDF فاکتور — **مشتری** و **مالی** (`?financial=1`)؛ نسخه مالی: ردیف جدول **ارزش افزوده** بعد از «جمع اقلام» — `shop.invoice.vat_percent` |
| 2026-10-17 | `/admin/orders`: فیلتر روش پرداخت بر اساس **درگاه‌های فعال** (باجت‌پی، دیجی‌پی، …) + `cod`؛ تطبیق `payment_method` و سفارش‌های `online` با `payments.gateway` |
| 2026-10-17 | **فاکتور** (`components/sales-invoice/document`، PDF، رسید پرداخت): نمایش مبالغ **ریال** (`ShopLabels::formatInvoiceMoney`، تومان داخلی ×۱۰) |
| 2026-10-17 | وضعیت سفارش **پردازش انبار** (`warehouse_processing`) بعد از «در حال پردازش»؛ migration `2026_10_17_120000_add_warehouse_processing_status_to_orders` (ENUM MySQL)؛ دکمه تأیید پرداخت؛ SMS `order_warehouse_processing` |
| 2026-11-05 | `hide_shop_prices`: دکمه محصول **تماس بگیرید** (لینک `tel:` اگر تلفن سایت تنظیم باشد) — `AddToCart` |
| 2026-11-12 | `site.disable_shop_purchase` (**غیر قابل فروش**): قیمت نمایان؛ دکمه «افزودن به سبد» عادی و کلیک بی‌اثر (`AddToCart::add` بدون flash) — جدا از `hide_shop_prices` |
| 2026-11-11 | `/admin/product-price-stock-update` — ستون **SKU** قابل ویرایش سطری + جستجوی نام/SKU/شناسه |
| 2026-11-05 | `/admin/product-price-stock-update` — فیلتر **برند** (تغییر گروهی قیمت)، گزینه **عدم نمایش قیمت در سایت** (`site.hide_shop_prices`) |
| 2026-11-05 | فروشگاه: نمایش قیمت **ریال** (`ShopLabels::formatShopMoney`، `x-shop.price`، سبد/checkout)؛ DB همچنان تومان |
| 2026-11-03 | `/admin/product-list-import` — progress bar، نام محصول در حال پردازش، خلاصه موفق/ناموفق (import تدریجی با `wire:poll`) |
| 2026-11-03 | `/admin/product-list-import` — بدون انتخاب دسته؛ محصول جدید `is_active=false` و `category_id` null — دسته/فعال در بروزرسانی قیمت |
| 2026-11-03 | migration `2026_11_03_120000_make_products_category_id_nullable` |
| 2026-11-03 | `/admin/product-price-stock-update` — **select دسته** سطری + ذخیره؛ فیلتر «بدون دسته»؛ دکمه غیرفعال **قرمز** |
| 2026-11-03 | `/admin/product-list-import` — **ورود لیست محصول** از اکسل (کد کالا→SKU، شرح→نام، موجودی، قیمت سایت→تومان) — `ProductExcelImportParser`، `ProductListImportService`؛ نمونه: `filament.admin.product-import.template` |
| 2026-11-03 | `/admin/product-price-stock-update` — دکمه **فعال/غیرفعال** هر ردیف (`toggleActive` در `ProductPriceStockUpdateService`) |
| 2026-10-17 | `/admin/product-price-stock-update` — **بروزرسانی قیمت و موجودی** (فیلتر دسته/موجودی، ویرایش سطری، درصد گروهی قیمت، جمع موجودی) — `ProductPriceStockUpdateService` |
| 2026-10-17 | بروزرسانی قیمت: **اعمال گروهی جدا** — «اعمال درصد قیمت» و «اعمال موجودی» (`bulkAdjustPriceOnQuery` / `bulkAdjustStockOnQuery`) |
| 2026-12-07 | بروزرسانی قیمت: پارس درصد منفی (`BulkPricePercentInput`)، `reorder` در chunk گروهی، هم‌نسبت `sale_price` در صورت وجود |
| 2026-12-07 | **قیمت مرجع:** ستون `products.reference_price`؛ `/admin/product-reference-price-import` (اکسل کد کالا + مرجع)؛ بروزرسانی قیمت: دو ستون مرجع/فروش + «محاسبه قیمت فروش از مرجع» — مرجع فقط ادمین/مدیر فروش |
| 2026-10-17 | `/admin/products` — UI لیست محصولات هماهنگ با صفحه بروزرسانی قیمت (`public/css/admin-product-list.css`، badge برای ID/دسته) |
| 2026-10-14 | لیست/جزئیات سفارش ادمین: برچسب روش پرداخت = نام درگاه (`orderPaymentMethodLabel`)؛ checkout slug درگاه را در `orders.payment_method` ذخیره می‌کند |
| 2026-10-14 | سفارش مستقیم فروشگاه: `representative_id` = `SHOP_DIRECT_REPRESENTATIVE_ID` (پیش‌فرض ۸۱ چینی بازار)؛ backfill `shop:assign-direct-shop-representative` |
| 2026-10-23 | OTP فروشگاه: کاربر با نام+کد ملی کامل دوباره مودال پروفایل نمی‌بیند؛ جستجوی موبایل `User::findByLoginPhone` — `UserDisplayName::isShopProfileComplete` |
| 2026-10-23 | رفع 500 آنالیز کد تخفیف: `CouponAnalyticsPage::mount($record)` بدون پارامتر DI دوم (Livewire + route named arg) |
| 2026-10-23 | ادمین: لاگ پرداخت/سیستم زیر منوی بک‌آپ؛ دانلود با کلیک روی فایل؛ `LOG_STACK` پیش‌فرض `daily` روی `/data`؛ checkout: پیام کد تخفیف فقط مودال؛ درگاه کد تخفیف = Select چندتایی (مثل استان منطقه) |
| 2026-10-26 | `config/logs.php` (الگوی `backup.php`): مسیر `/data/logs`، نگه‌داری ۳۰+ روز لاگ پرداخت، zip آرشیو، پنل `/admin/payment-logs` |
| 2026-10-28 | پنل `/admin/payment-logs`: تایم‌لاین گرافیکی با جستجوی کد رهگیری یا `payment_id`؛ دکمه «پاسخ درگاه» برای نمایش خام `context.gateway_raw`؛ ثبت خام callback، verify و پاسخ initiate/response درگاه‌ها در `PaymentAuditLogger` |
| 2026-10-28 | migration پشتیبان ستون‌های `proforma_*` روی `orders`؛ `OrderProformaSplitColumns`؛ پیام خطای واضح اگر migrate اجرا نشده؛ اصلاح select درگاه نقدی ویزارد نماینده |
| 2026-10-28 | ویزارد نماینده — کارت محصول: `primary_image_path` (نه اولین position)؛ ارتفاع مرحله محصول برای نمایش کامل کارت |
| 2026-10-28 | پیش‌فاکتور PDF: بلوک «پرداخت‌های موفق» (جمع نقد/اعتبار) بالای مهر امضا؛ پرداخت نقدی با مانده پیش‌فرض؛ ledger فشرده |
| 2026-10-28 | ویزارد نماینده — جمع‌بندی: مبلغ اعتبار/نقد به **ریال** با جداکننده (`RialAmountInput`)، دکمه «ثبت + پرداخت نقدی»، ledger زیر فاکتور (سبز/قرمز)، درگاه‌ها compact flex، گرید محصول کوتاه‌تر |
| 2026-10-29 | اسلاگ محصول از نام: `SlugFromTitle` — فقط space/NBSP/tab/خط‌جدید → `-` (نه `\h`؛ حروف فارسی/لاتین حفظ) |
| 2026-10-29 | ادمین محصول: URL ویرایش با **id** (`getRecordRouteKeyName`، `getUrl`، لیست/ریدایrect/create) — فروشگاه همچنان slug |
| 2026-10-29 | فرم محصول: `_slug_name_source` — اسلاگ دستی حفظ می‌شود؛ همگام با نام فقط وقتی اسلاگ از نام ساخته شده |
| 2026-11-05 | درگاه **نوپی** (`NopayGateway`, CPG Ver 2-5): `RequestToken` / `VerifyTransaction`؛ admin `/admin/nopay`؛ callback `/payment/callback/nopay`؛ مستند `docs/CPG Ver 2-5.pdf` |
| 2026-11-07 | ادمین: پنل دو ستونی SEO + خوانایی (`analyzeFull`)، قواعد خوانایی (جمله/بند/پیوند/سرفصل)، UI گرادینت و شمارش چراغ‌ها؛ `focus_keyword` در `SeoFormSchema` |
| 2026-11-07 | ادمین SEO: تب‌های Yoast-like در `SeoFormSchema`، پیش‌نمایش گوگل، چراغ دایره‌ای + نوار امتیاز؛ تحلیل با `$evaluate` در Blade؛ `og_title`/`og_description` برای category/brand/post؛ `RichContentEditor` با `live(debounce)` |
| 2026-11-07 | ریدایرکت URL: `shop_url_redirects`، `HandleShopUrlRedirects`، `ShopUrlRedirectResource` (ادمین کامل)، کش؛ چک لینک داخلی + پیشنهاد `/products/...` در `AdminContentSeoAnalyzer` |
| 2026-11-07 | ریدایرکت: اگر جدول هنوز migrate نشده باشد — `Schema::hasTable` در میدلور و `canViewAny` تا از ۵۰۰ روی production بدون migrate جلوگیری شود |
| 2026-11-07 | ریدایرکت: `from_path` به ۱۹۱ بایت برای ایندکس UNIQUE روی utf8mb4؛ migration اصلاحی `2026_11_07_010000` اگر جدول نیمه‌ساخته باشد |
| 2026-11-07 | ریدایرکت: `2026_11_07_000000` اگر جدول از قبل باشد (migrate نصفه) دیگر `create` تکراری نمی‌زند |
| 2026-11-07 | UI ادمین: پوستهٔ SEO Studio (`seo-studio.css` + ViewField) برای بلوک سئو محصول/محتوا و فرم ریدایرکت |
| 2026-11-07 | SEO فروشگاه: `<x-seo-meta>` روی خانه، لیست محصول/دسته/برند، مجله (لیست+مقاله)، نویسنده، نتیجه پرداخت (`noindex`)؛ `SeoPresenter` پشتیبانی `url`/`robots` override، canonical بدون به‌هم‌خوردن با querystring |
| 2026-11-06 | سداد / بانک ملی: مسیر مستعار `/payment/callback/bmi` → همان `sadadCallback` (برای ReturnUrl ثبت‌شده در پنل بانک) |
| 2026-10-31 | درگاه **سداد** (`SadadGateway`): IPG JSON بانک ملی — `PaymentRequest` / `Verify`، SignData DES-EDE3؛ admin `/admin/sadad`؛ callback `/payment/callback/sadad`؛ مستندات `docs/PHP-master.zip` |
| 2026-11-21 | `shop:fix-storage-permissions` مالکیت فایل‌های `/data/logs/*.log` را به www-data برمی‌گرداند (artisan به‌عنوان root فایل daily را root می‌کند و PHP-FPM نمی‌تواند بنویسد) |
| 2026-11-21 | بلک فرایدی ادمین: بنرها در ۵ اسلات ثابت (`promo_slot_N_*`) به‌جای Repeater+MediaPicker (رفع رفتن همه تصاویر به آخرین ردیف) |
| 2026-11-21 | صفحه کمپین `/blackfriday/` (لندینگ نئونی)، تنظیمات ادمین `مدیریت بلک فرایدی` (`/admin/blackfriday-settings`) — منو، بنرها، اسکرول نرم دکمه «مشاهده تخفیف» به `#products` |
| 2026-11-21 | MediaPicker تأیید پس از آپلود: `storeFiles(false)` مرجع `livewire-file:` نگه می‌دارد (نه فقط basename)؛ merge ترجیح state زنده `mountedFormComponentActionsData` |
| 2026-11-21 | MediaPicker «تأیید و استفاده»: `dehydratedWhenHidden` روی آپلود (تب مخفی)؛ `formRoot` درست برای `selected_path`؛ merge با `mountedFormComponentActionsData`؛ پیام خطای قابل‌مشاهده |
| 2026-11-21 | MediaPicker «تأیید و استفاده»: حذف `beforeFormValidated` اشتباه (متد Filament وجود نداشت) + کپی فایل موقت به `public` هنگام تأیید |
| 2026-11-21 | MediaPicker مدال: آپلود روی دیسک موقت Livewire + `storeFiles(false)` تا قبل از «تأیید» روی `public` کپی نشود (رفع `uploaded` / timeout چند پاد)؛ `ManageGeneralSettings` لوگو/بنر قبلی را با ذخیرهٔ خالی پاک نمی‌کند |
| 2026-10-31 | MediaPicker: اکشن‌های `openMediaCenter` / `clearImage` ثابت روی هر فیلد (Filament با `mountFormComponentAction(statePath, name)` کامپوننت را پیدا می‌کند؛ نام هش‌شده با state path باعث unmount خالی می‌شد) |
| 2026-11-08 | hero: دسکتاپ **2560×567**؛ موبایل **1000×500** (aspect 2:1)؛ `shop:home:payload:v4` |
| 2026-10-31 | اسلایدر hero hub دسکتاپ: نمایش و آپلود **940×406** (`aspect-ratio` + preset `sliders`)؛ موبایل 750×400 (نمایش ≈989×388) |
| 2026-10-31 | hero hub: چیدمان mockup (`home-hero-hub__shell`، اسلایدر چپ / سایدبار راست با `direction:ltr`، `home-hero-hub__cards`) |
| 2026-10-29 | hero: موبایل order اسلایدر→سایدبار؛ دسکتاپ RTL ستون سایدبار راست؛ رفع ناپدید شدن تصویر اسلایدر (flex روی slide، picture block) |
| 2026-10-29 | hero layout fix: پس‌زمینه `#EDF0F2` تمام‌عرض (`home-hero-hub__inner` برای max-width)؛ رفع override `height:auto` روی Swiper؛ `SHOP_CSS_VERSION` / `shop.assets.css_version` |
| 2026-10-29 | hero: پس‌زمینه کل `section.home-hero-hub` = `#EDF0F2`؛ `home-hero-hub__grid` سفید؛ در دسکتاپ ارتفاع اسلایدر = ارتفاع grid (تصویر `object-fit: cover`)؛ لیست سایدبار با خط جداکننده |
| 2026-10-29 | کش صفحه اصلی: `ShopCacheService::HOME_PAYLOAD_KEY` (`shop:home:payload:v2`) — با تغییر ساختار hero نسخه را بالا ببرید تا بعد از deploy چیدمان قدیمی از کش نیاید |
| 2026-10-31 | **طرح‌ها** — ویجت صفحه اصلی: همه طرح‌های فعال `/plans`؛ ردیف کارت‌ها تمام‌عرض؛ موبایل `homePlansSwiper` + `homePartnersSwiper`؛ `/plans` + کش `shop:plans:index:v1` |
| 2026-10-29 | hero سایدبار: لیست بالا فقط زیرمجموعه «سرویس چینی»؛ خانواده‌های `show_on_homepage_sidebar` بدون repeater → ردیف آیکون پایین (flex دایره‌ای) |
| 2026-10-29 | hero سایدبار (قبلی): چند خانوade + `rebuildAggregatedHeroSidebarLinks`؛ MediaPicker repeater |
| 2026-10-29 | hero: قاب سفید + پنل `#EDF0F2`؛ کارت درگاه RTL (لوگو راست در DOM)؛ کش CSS با `?v=filemtime`؛ سه خانوade سریع با fallback نام فارسی |
| 2026-10-28 | hero سایدبار: لینkها در JSON `homepage` (`hero_sidebar_links`) — تنظیم در `/admin/homepage-settings`؛ همگام از خانوade هنگام ذخیره؛ fallback DB خانوade؛ `shop:deploy-recover` اگر JSON خالی باشد از خانوade پر می‌کند |
| 2026-10-28 | hero سایدبار: اگر `hero_sidebar_family_id` لینک نداشت، خانواده «سرویس چینی»/chinese-service که لینک دارد انتخاب می‌شود؛ `forgetHome` همیشه `shop:home:payload` را پاک می‌کند |
| 2026-10-28 | لینک‌های سایدبار hero: **فروشگاه → خانواده محصول → ویرایش** بخش «لینک‌های کنار اسلایدر»؛ میانبر در `/admin/homepage-settings`؛ بدون نیاز به تیک پاپ‌آپ قدیمی |
| 2026-10-28 | صفحه اصلی: باکس hero (اسلایدر جمع‌وجور + لیست پاپ‌آپ خانواده + ۳ خانواده) + کارت طرح درگاه‌ها بالای «جدیدترین»؛ تنظیمات در `/admin/homepage-settings` و هر درگاه → «نمایش در صفحه اصلی» |
| 2026-10-28 | حذف راهنمای Intro.js پنل نماینده (PR #294–#296 برگشت) — بدون `public/rep-panel` و بدون تداخل `/representative` |
| 2026-10-28 | ویزارد نماینده — جمع‌بندی: کارت پرداخت ترکیبی، درگاه‌های نقدی با آیکون (flex)، CTA برجسته ثبت پیش‌فاکتور |
| 2026-10-28 | ویزارد review ارتفاع تا پایین viewport؛ کارت پرداخت ترکیبی گرافیکی؛ CMS `/pages/*`: عنوان بدون چاپینو؛ نوار ادمین «ویرایش این صفحه» |
| 2026-10-26 | رفع لاگ روی `/data/logs`: `config/logging.php` قبل از `shop.php` لود می‌شد — مسیر کانال‌ها با `config/logs.php` + `ShopStoragePaths` و هشدار `shop:verify-storage` |
| 2026-10-26 | درگاه **پارسیان (PEC)**: `ParsianGateway` + `PecIpgClient`؛ `CallBackUrl` بدون query (تطابق پنل پارسیان)، شناسایی پرداخت با `OrderId`؛ تنظیمات `/admin/parsian` |
| 2026-10-27 | پیش‌فاکتور نماینده: طرح اعتبار+نقد (`RepresentativeProformaSplitPayment`)، پرداخت نقد چندمرحله‌ای، ledger پرداخت‌ها |
| 2026-10-27 | ویزارد نماینده — انتخاب محصول: کارت با تصویر اصلی (`rep_product_card`)، گرید؛ رفع گالری (بارگذاری همه تصاویر، بدون lazy+p hidden) |
| 2026-10-27 | ویزارد نماینده: تب‌های کارخانه/قالب فقط وقتی برای خانواده/برند انتخاب‌شده در کاتالوگ وجود دارد (`RepresentativeCatalogLookup` + `OrderWizard`) |
| 2026-10-27 | بازگشت پارسیان: مسیر alias **`/payment/callback/pec`** (همان handler که `/payment/callback/parsian`)؛ پس از verify ریدایرکت به صفحه امضاشده **`payment.result`**؛ رفع TypeError ویجت `OrdersTrendChart` (Carbon) |
| 2026-11-16 | مدیر فروش: ورود موقت به پنل بنکدار زیرمجموعه (همان آیکون ادمین؛ بنر «بازگشت به مدیر فروش») |
| 2026-11-16 | بنکدار: فرم ایجاد کاربر فقط نماینده (حذف رادیو نماینده/مشتری غیرفعال) |
| 2026-11-16 | محصول: تیک **غیر قابل فروش** (`is_not_for_sale`) — قیمت نمایش، خرید/سبد/پیش‌فاکتور نماینده مسدود، برچسب زیر قیمت |
| 2026-11-15 | دسترسی **تست درگاه** (`users.can_shop_gateway_test`): دیدن محصولات `admin_shop_preview` بدون پنل ادمین — §4.2.1 |
| 2026-11-15 | ویزارد نماینده: طرح فقط‌نقدی (مثل دیبا) و فقط‌اعتباری هم پذیرفته می‌شود — حداقل یک درگاه کافی است |
| 2026-11-15 | migration طرح: حذف FK روی `orders.credit_plan_id` (خطای 1824 روی پروداکشن) — فقط ستون + index |
| 2026-11-15 | رفع ۵۰۰ ذخیره طرح: اگر migrate اجرا نشده باشد `CreditPlanGatewaySchemaRepair` ستون‌های `credit_gateway`/`cash_gateway` را می‌سازد (`shop:repair-credit-plan-gateways` / `shop:deploy-recover`) |
| 2026-11-15 | پیش‌فاکتور نماینده: انتخاب **طرح پرداخت** (`CreditPlan` با `credit_gateway`/`cash_gateway`) به‌جای لیست آزاد درگاه؛ چند پرداخت نقدی سپس اعتبار — §9.5.1 |
| 2026-11-14 | پنل نماینده: استان آدرس مشتری قفل روی استان فعالیت (بنکدار) |
| 2026-11-14 | ایجاد کاربر: پر شدن خودکار ایمیل/رمز از کد ملی؛ حذف فیلد داریک از فرم مشتری نماینده |
| 2026-11-14 | بنکدار: اسکوپ `product-price-stock-update` + فیلتر برند/دسته + پیش‌نویس ایجاد محصول در محدوده خودش |
| 2026-11-14 | بنر ورود موقت داخل `main-content` تا متن زیر سایدبار نرود |
| 2026-11-14 | رفع ۵۰۰ روت start ورود موقت: حذف regenerate دوبل + لاگ `start_failed` + repair بی‌صدا |
| 2026-11-14 | رفع ۵۰۰ ورود موقت: تعویض هویت خارج از Livewire (`/staff/impersonation/start/{user}` signed) |
| 2026-11-14 | رفع ۵۰۰ از کانال لاگ `deprecations` تعریف‌نشده + جایگزینی `Request::get` با `query()` |
| 2026-11-14 | رفع ۵۰۰ داشبورد بدون `deleted_at`: `ConditionalSoftDeletingScope` + `shop:repair-soft-deletes` |
| 2026-11-14 | ورود موقت: مدیر فروش هم؛ `SoftDeletesSchemaRepair::ensureOnce` برای جلوگیری از ۵۰۰ داشبورد بدون `deleted_at` |
| 2026-11-14 | مدیر سیستم: ورود موقت به پنل بنکدار/نماینده (`AdminImpersonationService` + بنر بازگشت) |
| 2026-11-14 | رفع ۴۰۴ زیرمجموعه برای مدیر فروش (روت `bankdar-subtree.*`)؛ `SoftDeletesSchemaRepair` برای `orders/users.deleted_at` |
| 2026-11-14 | UI زیرمجموعه بنکدار: هدر آمار + کارت/تایم‌لاین؛ دسترسی بنکدار به درخت خودش |
| 2026-11-14 | زیرمجموعه بنکدار: آیکون‌فقط + دسترسی مدیر فروش به بنکدارهای خودش (`canViewBankdarSubtreeInAdmin`) |
| 2026-11-14 | ادمین: دکمه «مشاهده زیرمجموعه» روی بنکدار → درخت مدیر فروش تا نماینده (`BankdarSubtreePage`) |
| 2026-11-21 | نوپی: returnURL بدون query (رفع `?payment=…?tv=`)؛ callback با پارامتر `tv` |
| 2026-11-21 | رفع ۵۰۰ ادمین کاربر: بدون ValidationException در `User::saving`؛ تب `all_users`؛ impersonate بدون `trashed()` |
| 2026-11-21 | کاربر: حذف soft-delete؛ حذف فقط مدیر سیستم/مدیر فروش؛ تب «همه» + جستجوی کد ملی؛ «حذف کامل» با سفارش |
| 2026-11-19 | کوپن: محدوده اعمال روی محصولات یا دسته‌بندی (`scope_type`, `coupon_product`, `coupon_category`)؛ تخفیف فقط روی اقلام مشمول |
| 2026-11-14 | رفع `BankdarHierarchyRepair` compact (`province_filled`) برای migrate/deploy-recover |
| 2026-11-14 | لیست بنکدار: ستون «مدیر فروش» (`created_by_sales_manager_id`)؛ ترمیم لینک با `BankdarHierarchyRepair` |
| 2026-11-14 | فرم کاربر ادمین: نقش غیرمشتری تکی (`staff_role`؛ فقط یک فلگ) — از 2026-11-16 با ToggleButtons |
| 2026-11-14 | بنکدار: داشبورد اسکوپ‌شده، برند/دسته با `bankdar_id`، محصول/اکسل محدوده، soft-delete سفارش/کاربر/محصول، ایجاد سفارش و مشتری |
| 2026-11-14 | بنکدار: دسترسی صریح محصولات + بارگذاری اکسل (`canManageProductsInAdmin` / `canImportProductsInAdmin`، تست `SalesManagerAccessTest`) |
| 2026-11-12 | بازگشت درگاه: حفظ سشن لاگین (`PreserveBrowserSessionOnPaymentCallback`) تا «بازگشت به پیش‌فاکتور» دوباره لاگین نخواهد |
| 2026-11-12 | سایدبار: زیر نام، نوع نقش/پنل (`adminListSegmentLabel` مثلاً مدیر فروش) |
| 2026-11-12 | سایدبار ادمین/نماینده: آواتار حرف اول → `/admin/users/{id}/edit?tab=profile` (نه `/account`)؛ نام کامل زیر آواتار |
| 2026-11-12 | سایدبار ادمین → کاربران: لینک‌های **مشتریان / مدیران فروش / بنکدارها / مدیران سیستم / نمایندگان / نویسندگان** (تب `adminListSegment`) به‌جای «غیر مشتری» |
| 2026-11-12 | OTP انتقال نمایندگی: قالب Verify sms.ir **`785592`** (`transfer_template_id` در `/admin/sms-ir` و `SMSIR_TRANSFER_TEMPLATE_ID`) — همان پارامتر Code مثل ورود |
| 2026-11-12 | **سلسله‌مراتب بنکدار:** منطقه = نام+استان؛ نقش `is_bankdar`؛ مدیر فروش CRUD بنکدار؛ بنکدار CRUD نماینده با استان قفل؛ اسکوپ سفارش/کاربر؛ انتقال مشتری با OTP روی کد ملی — [dev/11](dev/11-bankdar-sales-hierarchy.md) |
| 2026-10-25 | صفحه استاتیک `/plans/digipay-leasing/` — معرفی خرید اقساطی دیجی‌پی در چینی بازار (`DigipayLeasingController`، `plans-leasing.css`، سقف اعتبار ۲۰۰M) |
| 2026-10-23 | checkout کد تخفیف: پیام دقیق (کف سبد، درگاه، …) + مودال؛ ادمین: آنالیز `/admin/coupons/{id}/analytics` (`CouponAnalyticsPage`)، درگاه‌های مجاز (Select چندتایی)، npm `follow-redirects` ≥1.16.1؛ پس از deploy: `migrate --force` + `optimize:clear` |
| 2026-12-01 | قفل همزمانی ویرایش ادمین برای محصول، پست، صفحه (`admin_edit_locks`، `GuardsAdminEditLock`) |

> اگر بخش جدیدی به پروژه اضافه شد، همین فایل را در `docs/DEVELOPER_GUIDE.md` به‌روز کنید و در صورت نیاز `docs/README.md` و `docs/dev/*`.
