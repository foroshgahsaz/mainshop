# نقش‌ها، URLها و احراز هویت

این سند **حیاتی** است. بیشتر سردرگمی‌های «ورود نشد / ریدایرکت نشد» از اشتباه گرفتن مسیر ورود مشتری با پرسنل ناشی می‌شود.

---

## ۱. چهار نوع کاربر در سیستم

| نقش | فیلدهای DB (اصلی) | پنل / UI | URL ورود |
|-----|-------------------|----------|----------|
| **مشتری** | همهٔ فلگ‌های staff خاموش | فروشگاه + `/account` | مودال «ورود» در هدر یا `/login` |
| **تستر درگاه** (اختیاری روی هر کاربر) | `can_shop_gateway_test=1` | فروشگاه: دیدن آیتم‌های `admin_shop_preview`؛ بدون پنل ادمین | همان ورود مشتری |
| **مدیر سیستم** | `is_admin=1`, `status=1` | Filament ادمین | **`/admin/login`** |
| **مدیر فروش** | `is_sales_manager=1`, `is_admin=0`, `status=1` | همان Filament با منوی محدود — CRUD بنکدار | **`/admin/login`** |
| **بنکدار** | `is_bankdar=1`, `bankdar_province_id`, `created_by_sales_manager_id` | منوی محدود — داشبورد اسکوپ‌شده، **ایجاد فقط نماینده**، مشاهده مشتریان نمایندگان، برند/دستهٔ اختصاصی (فقط مشاهده)، محصول/اکسل محدوده، سفارش ایجاد/ویرایش، soft-delete | **`/admin/login`** |
| **حسابداری** | `is_accountant=1`, `is_admin=0`, `status=1` | سفارش/پرداخت، اکسل، PDF؛ لیست **پردازش انبار** + **خروجی‌ها**؛ تأیید پرداخت → انبار؛ **خروج از انبار** → `shipped`؛ یادداشت خصوصی | **`/admin/login`** |
| **نماینده** | `is_representative=1`, `status=1` | Filament نماینده | **`/representative/login`** |

جزئیات سلسله‌مراتب: [dev/11-bankdar-sales-hierarchy.md](11-bankdar-sales-hierarchy.md)

- **API جدا نداریم** — همهٔ session از guard `web` (کوکی Laravel) است.
- در فرم ادمین (`/admin/users` → دسترسی) برای «غیر مشتری» **فقط یک نقش** انتخاب می‌شود (`staff_role` → یک فلگ از `is_admin` / `is_sales_manager` / `is_bankdar` / `is_accountant` / `is_representative` / `is_author`). دادهٔ قدیمی چندنقشی در DB ممکن است باشد؛ اولویت نمایش همان اولویت دستهٔ لیست است.

### لیست `/admin/users` (مدیر کل)

تب‌ها و ستون **دسته** (`User::adminListSegment()`): **مشتریان**، **مدیران فروش** (`is_sales_manager`)، **بنکدارها** (`is_bankdar`)، **مدیران سیستم** (`is_admin`)، **نمایندگان**، **نویسندگان** (`is_author`). اولویت دسته: مدیر سیستم → مدیر فروش → بنکدار → نماینده → نویسنده. همان بخش‌ها در سایدبار ادمین → **کاربران** (به‌جای لینک قدیمی «غیر مشتری») با `?activeTab=` باز می‌شوند.

---

## ۲. مشتری — فروشگاه

### ورود

- دکمه **ورود / ثبت‌نام** در هدر → مودال Livewire (`auth.login-modal`).
- مسیر مستقیم: `/login` (صفحهٔ کامل OTP + رمز).
- JS: `public/shop/js/main.js` → `openLoginModal()` — مودال **بلافاصله** باز می‌شود؛ سپس Livewire `url.intended` را ست می‌کند.

### بعد از ورود

- ریدایرکت به `session('url.intended')` یا داشبورد حساب: `/account`.
- **اینجا وارد پنل ادمین نمی‌شوید.**

### فایل‌های کلیدی

| فایل | کار |
|------|-----|
| `app/Livewire/Auth/LoginModal.php` | مودال |
| `app/Livewire/Auth/Concerns/HandlesOtpLogin.php` | OTP مشترک |
| `app/Services/Auth/OtpService.php` | ارسال/تأیید کد |
| `app/Services/Auth/ShopLoginGuard.php` | جلوگیری از ورود staff به عنوان مشتری (در صورت استفاده) |

---

## ۳. مدیر سیستم — `/admin`

### ورود

- **فقط** `https://دامنه/admin/login`
- OTP (تب موبایل) یا نام کاربری/رمز (تب دوم).
- گارد OTP: `app/Services/Auth/AdminLoginGuard.php` — مجاز: `is_admin`، مدیر فروش، بنکدار، یا **حسابداری**.

### بعد از ورود

- ریدایرکت به `/admin` (داشبورد).
- کلاس: `app/Filament/Pages/Auth/Login.php` → `redirectAfterAdminLogin()`.
- binding: `app/Http/Responses/Filament/AdminLoginResponse.php` در `AppServiceProvider`.

### ورود موقت به پنل مدیر فروش / بنکدار / نماینده

- **مدیر سیستم:** در `/admin/users` روی ردیف **مدیر فروش**، **بنکدار** یا **نماینده**: آیکون «ورود به پنل».
- **مدیر فروش:** فقط روی **بنکدارهای زیرمجموعهٔ خودش** (`created_by_sales_manager_id`) همان آیکون را می‌بیند.
- سرویس: `AdminImpersonationService` — سشن سبک (`admin_impersonation.*`)، بدون `remember`؛ `Auth::login` خودش session را migrate می‌کند (بدون `regenerate` دوباره)، همگام `password_hash_*` / `password_hash_sha256_*` برای `AuthenticateSession`، لاگ `admin.impersonation.start|stop`.
- اکشن Filament فقط به روت signed ریدایرکت می‌کند؛ تعویض هویت در `GET /staff/impersonation/start/{user}` (`StartAdminImpersonationController`) انجام می‌شود — نه داخل `livewire.update` (جلوگیری از ۵۰۰).
- خطا روی start با کلید `admin.impersonation.start_failed` لاگ می‌شود.
- مدیر فروش / بنکدار → `/admin` با محدودیت همان نقش؛ نماینده → `/representative`.
- قبل از ورود: `SoftDeletesSchemaRepair::ensureOnce()` به‌صورت best-effort (خرابی repair ورود موقت را نمی‌شکند).

- بنر چسبان «بازگشت به ادمین» / «بازگشت به مدیر فروش» داخل `.main-content` لایه‌اوت ادمین/نماینده → `POST /staff/impersonation/stop` (CSRF + throttle).
- روی Logout کلیدهای سشن پاک می‌شوند.
- بنر فقط وقتی کلید سشن هست رندر می‌شود (بدون کوئری اضافه روی هر درخواست عادی).

### ایجاد مشتری در پنل نماینده — استان قفل

- استان آدرس = استان فعالیت نماینده (`RepresentativeProfile.province_id`، وگرنه `bankdar_province_id` بنکدار).
- در فرم فقط همان استان نمایش و از پیش انتخاب می‌شود (غیرفعال)؛ شهر فقط از همان استان.
- سرویس `RepresentativeCustomerService` استان ارسالی را به استان قفل‌شده بازنویسی می‌کند.

### ایجاد کاربر در ادمین — ایمیل و رمز از کد ملی

- **کد ملی** در ایجاد کاربر اجباری است (ستاره‌دار).
- با خروج از فیلد **کد ملی** یا **موبایل** (اگر کد ملی ۱۰ رقم معتبر باشد): ایمیل = `{کدملی}@chinibazar.ir` و رمز = `/*{کدملی}/*` (`UserNationalCodeCredentials`). قبل از ذخیره، کاربر soft-delete با همان هویت `forceDelete` می‌شود؛ اگر کاربر **فعال** دیگر همان ایمیل را دارد، ذخیره با پیام خطا رد می‌شود (نه ۵۰۰ SQL).
- لیست کاربران (فقط **مدیر سیستم**): روی رکورد **حذف‌شده** دکمه **حذف نهایی** — `UserForceDeletionService` (سفارش‌ها، پرداخت‌ها، …)؛ غیرقابل بازگشت.
- وقتی کد ملی معتبر است، فیلدهای **ایمیل** و **رمز عبور** فقط نمایشی‌اند (غیرفعال / غیرقابل کلیک) ولی مقدار ایمیل دیده می‌شود.
- نقش غیرمشتری با `ToggleButtons` کارت‌مانند (شبکهٔ کنارهم + آیکون)؛ انتخاب‌شده بنفش پررنگ در `filament-overrides.css` (کلاس `fi-staff-role-toggles`)؛ استایل رادیو/چک‌باکس هم حالت `:checked` را صریح نشان می‌دهد.
- همین منطق روی `saving` مدل هم اعمال می‌شود اگر `national_code` عوض شود.
- **حذف کاربر:** کاربران دیگر soft-delete ندارند. **مدیر سیستم** و **مدیر فروش** (در محدودهٔ زیرمجموعه) می‌توانند حذف کنند؛ بنکدار نمی‌تواند. بدون سفارش = حذف معمولی؛ با سفارش فقط **مدیر سیستم** با «حذف کامل» (`UserForceDeletionService`).
- لیست ادمین: تب **همه** برای مدیر سیستم (جستجو با کد ملی در ستون نام) تا حساب تکراری پیدا شود.
- فیلد «شناسه کیف پول داریک» از فرم ایجاد مشتری نماینده حذف شد؛ داریک فقط در checkout فروشگاه گرفته می‌شود.

### دسترسی پنل

```php
// app/Models/User.php — پنل admin
return $this->status && ($this->is_admin || $this->isSalesManager());
```

### assetهای ورود ادمین

- `public/adminpanel/login.js` — OTP ۶ باکس، submit سفارشی
- `resources/views/filament/pages/auth/login.blade.php`

---

## ۴. مدیر فروش و بنکدار

هر دو **پنل جدا ندارند**. همان **`/admin/login`** با محدودیت route و منو — **نه** پنل نمایندگی (`/representative`).

- **مدیر فروش:** منوی کاربران → **افزودن بنکدار**؛ فقط بنکدارها و زیرمجموعه خودش را می‌بیند.
- **مدیر فروش — محصولات من:** `/admin/products/mine` — `created_by_user_id` = خودش، یا (قدیمی) `created_by` خالی و `last_edited_by_user_id` = خودش؛ backfill اختیاری: `php artisan shop:backfill-product-created-by`.
- **بنکدار:** منوی کاربران → **افزودن نماینده**؛ استان فعالیت نماینده = استان بنکدار (قفل)؛ فقط شهر انتخاب می‌شود.
- **بنکدار — محصولات:** فقط برند/دسته‌هایی که ادمین با `bankdar_id` به او اختصاص داده (`BankdarCatalogService`)؛ لیست محصولات همان محدوده است (تب جدا لازم نیست)؛ افزودن پیش‌نویس فقط با دسته/برند خودش؛ **بارگذاری اکسل** با برند+دسته پیش‌فرض اجباری (خارج از محدوده رد می‌شود؛ SKU متعلق به بنکدار دیگر هم خطای سطری می‌دهد)؛ **بارگذاری قیمت مرجع** (`/admin/product-reference-price-import`) فقط SKU موجود در اسکوپ؛ **بروزرسانی قیمت** (`/admin/product-price-stock-update`) فقط محصولات خودش — ستون قیمت مرجع فقط پنل ادمین/مدیر فروش (روی فروشگاه نمایش داده نمی‌شود)؛ فیلتر برند/دسته و ذخیره/فعال‌سازی هم اسکوپ می‌شود؛ تنظیمات سراسری فروش سایت فقط برای مدیر سیستم.
- **بنکدار — سفارش/کاربر:** ایجاد و ویرایش سفارش؛ soft-delete سفارش/محصول/مشتریِ بدون سفارش (از فروشگاه هم پنهان تا ادمین بازیابی کند). مشتریِ دارای سفارش حذف نمی‌شود.
- **برند/دسته:** فقط مدیر سیستم ایجاد می‌کند و بنکدار مالک را انتخاب می‌کند (`canManageCatalogDefinitionsInAdmin`).
- آواتار سایدبار (حرف اول نام) برای همهٔ نقش‌های غیرمشتری به **ویرایش پروفایل ادمین** (`/admin/users/{id}/edit?tab=profile`) می‌رود، نه `/account` فروشگاه؛ زیر آواتار نام کامل نمایش داده می‌شود.

اگر در هدر «داشبورد نمایندگی» می‌بینید، با حساب **نماینده** وارد شده‌اید.

### ایجاد کاربر

- ادمین → کاربران → ویرایش → **مدیر فروش** + **فعال**.
- migration: `database/migrations/2026_10_01_120000_add_is_sales_manager_to_users.php`

### محدودیت‌ها (کد)

| لایه | فایل |
|------|------|
| لیست Resourceهای مجاز | `app/Support/AdminAccess.php` → `SALES_MANAGER_RESOURCES` |
| مسیرهای مجاز Filament | `SALES_MANAGER_ROUTE_PATTERNS` |
| middleware 403 | `app/Http/Middleware/RestrictSalesManagerAdminAccess.php` |
| منوی سایدبار | `resources/views/filament/partials/admin-sidebar.blade.php` |

مدیر فروش و بنکدار معمولاً به این‌ها دسترسی دارند: سفارش، پرداخت، کاربران (لیست/ویرایش محدود)، محصولات، دسته، ویژگی، خانواده/کارخانه/قالب محصول، برند، کتابخانه media، داشبورد، **درخواست‌ها** (رزرو مجدد پیش‌فاکتور نمایندگان زیرمجموعه؛ بنکدار = خودش، مدیر فروش = بنکدارهای ساخته‌شده توسط خودش یا بدون بنکدار).

### مناطق فروش، بنکدار و نماینده

- **تعریف منطقه (فقط مدیر کل):** `/admin/sales-regions` — فقط **نام + استان(ها)**. دیگر مدیر روی منطقه تعیین نمی‌شود.
- هر استان فقط در یک منطقه (`provinces.sales_region_id`).
- **مدیر فروش → بنکدار:** چند بنکدار برای یک استان مجاز است؛ `users.is_bankdar` + `bankdar_province_id` + `created_by_sales_manager_id`.
- **بنکدار → نماینده:** `representative_profiles.sales_manager_id` = بنکدار؛ استان قفل روی `bankdar_province_id`.
- **اسکوپ سفارش/پرداخت:** مدیر فروش و بنکدار فقط سفارش‌های نمایندگان زیرمجموعه خود را می‌بینند.
- **ویرایش تب دسترسی:** `userEditTab` قبل از `fillForm` — [توضیح قبلی](#).
- منطق: `SalesRegionService` · سند کامل: [11-bankdar-sales-hierarchy.md](11-bankdar-sales-hierarchy.md)

**ندارد:** تنظیمات کلی سایت، درگاه‌ها، کوپن، حذف سفارش (فقط مدیر کامل — در صورت پیاده‌سازی Policy)، و سایر Resourceهای خارج از لیست.

### تست روی سرور (بدون bash `!`)

```bash
php artisan tinker --execute='
$p = "09xxxxxxxxx";
$u = App\Models\User::where("phone", $p)->first();
if ($u === null) { echo "NOT FOUND\n"; exit(1); }
echo "sales_mgr=".(int)$u->is_sales_manager." canAccess=".($u->canAccessPanel(filament()->getPanel("admin")) ? "yes" : "no")."\n";
'
```

### خطای رایج

| علامت | علت |
|--------|-----|
| ورود از مودال فروشگاه | مشتری لاگین می‌شود، نه ادمین |
| `USER NOT FOUND` در tinker | شماره اشتباه یا placeholder |
| بعد از OTP همان login | session / `APP_URL` / `SESSION_SECURE` |
| 403 بعد از ورود | URL خارج از `SALES_MANAGER_ROUTE_PATTERNS` |

---

## ۵. نماینده — `/representative`

- Provider: `app/Providers/Filament/RepresentativePanelProvider.php`
- Login: `app/Filament/Representative/Pages/Auth/Login.php` (ارث از ادمین)
- گارد: `app/Services/Auth/RepresentativeLoginGuard.php`
- **درخواست نمایندگی (عمومی، فعلاً استاتیک):** `/representative/branch/register/` — فرم مرحله‌ای نمایشی + بلوک «مناطق فروش» (فعلاً فقط دفتر تهران، بدون ذخیره در دیتابیس و بدون ادمین). کنترلر: `RepresentativeBranchRegisterController`.
- جزئیات فازها: [../representative/PHASE-PLAN-FA.md](../representative/PHASE-PLAN-FA.md)

---

## ۶. OTP — رفتار مشترک

| تنظیم | محل |
|--------|-----|
| طول کد، TTL | `config/shop.php` → `otp` |
| زمان ارسال مجدد | `SettingsService` + `smsir.resend_minutes` |
| کش کد | `Cache` با کلید `otp:phone:{phone}` |
| درایور SMS | `SMS_DRIVER` → `log` / `smsir` / `kavenegar` |
| آرشیو ارسال | جدول `otp_messages` — بعد از SMS موفق در `OtpService::send` |

لوکال: `SMS_DRIVER=log` — کد در `storage/logs/laravel.log` یا cache (بسته به پیاده‌سازی `LogSmsSender`).

### مدیریت OTP در ادمین

- URL: **`/admin/otp-messages`** — فقط مدیر سیستم (`AdminAccess::canManageShopInAdmin`). مدیر فروش این صفحه را نمی‌بیند.
- اگر بعد از deploy این آدرس 404 داد: کش Filament (`bootstrap/cache/filament/panels/admin.php`) یا `route:cache` قدیمی است — `php artisan shop:deploy-recover` یا دکمه پاک کردن کش در ادمین.
- منو: **کاربران → مدیریت OTP** و **تنظیمات → پیامک → مدیریت OTP**.
- ستون‌ها: شماره موبایل، کد OTP، نام و نام خانوادگی (`users.name` در لحظهٔ ارسال)، زمان ارسال دقیق جلالی (`Y/m/d H:i:s`، `Asia/Tehran`).
- کش OTP بعد از verify پاک می‌شود؛ ردیف لیست باقی می‌ماند.

---

## ۷. Session و «برگشت به لاگین»

بعد از ورود موفق اگر دوباره صفحهٔ login دیدید:

1. `config('app.url')` باید با URL مرورگر یکی باشد (https).
2. `session.secure` روی HTTPS باید `true` باشد.
3. روی K8s/Liara فایل `.env` نیست — متغیرها از پنل inject می‌شوند ([03-production-k8s-liara.md](03-production-k8s-liara.md)).

```bash
php artisan tinker --execute='
echo config("app.url")."\n";
echo config("session.driver")."\n";
echo var_export(config("session.secure"), true)."\n";
'
```

---

## ۸. جدول تصمیم سریع

```
می‌خواهم فروشگاه بخرم     → هدر فروشگاه /login
می‌خواهم ادمین بزنم       → /admin/login
می‌خواهم فقط سفارش ببینم  → /admin/login (مدیر فروش)
می‌خواهم پیش‌فاکتور بزنم  → /representative/login
```
