# استقرار Production — Liara / Kubernetes / چند پاد

## ۱. واقعیت محیط شما

- در پاد ممکن است **`/var/www` بدون `.git` و بدون فایل `.env`** باشد.
- متغیرهای محیط از **پنل Liara / ConfigMap / Secret** تزریق می‌شوند.
- Laravel آن‌ها را مثل `.env` می‌خواند (`env()` / `config()`).

برای دیدن مقادیر **فعال** (نه فایل):

```bash
php artisan tinker --execute='
echo "APP_URL=".config("app.url")."\n";
echo "APP_ENV=".config("app.env")."\n";
echo "CACHE=".config("cache.default")."\n";
echo "SESSION=".config("session.driver")."\n";
echo "DB=".config("database.default")."\n";
'
```

یا:

```bash
php artisan about
```

---

## ۲. چک‌لیست deploy (هر بار)

```bash
cd /var/www   # یا مسیر root اپ
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan shop:deploy-recover
# اگر کارت داریک در /plans یا خانه نبود:
php artisan shop:ensure-darik-credit-plan
```

اگر لاگ `Unknown column 'orders.deleted_at'` یا ۵۰۰ هنگام ورود به پنل بنکدار/مدیر فروش دیدید:

```bash
php artisan shop:repair-soft-deletes
php artisan migrate --force && php artisan shop:deploy-recover
```

مدل‌ها با `ConditionalSoftDeletingScope` دیگر بدون ستون، شرط `deleted_at` نمی‌زنند. اگر `compact(): Undefined variable $province_filled` بود، آخرین master را deploy کنید (فیکس `BankdarHierarchyRepair`).

`shop:deploy-recover` چه می‌کند:

- ساخت فایل‌های min فروشگاه (`shop:minify-assets`) بدون حذف CSS/JS اصلی

- پاک کردن config/route/view/cache و **Filament component cache** (`filament:clear-cached-components`) — **بدون این مرحله، routeهای تازهٔ deploy (صفحهٔ عمومی یا Resource ادمین مثل `/admin/otp-messages`) ممکن است 404 بدهند**
- `migrate --force`
- در صورت سالم بودن Redis: `--optimize` (config/route/view cache)

**Composer as root:** در پاد معمولاً root هستید — `yes` بزنید یا کاربر non-root تعریف کنید.

---

## ۳. متغیرهای حیاتی (پنل cloud)

| متغیر | توضیح |
|--------|--------|
| `APP_KEY` | الزامی — یکسان روی همهٔ پادها |
| `APP_URL` | `https://domain.com` بدون اسلش آخر اشتباه |
| `APP_DEBUG` | `false` در production |
| `DB_*` | MySQL managed |
| `CACHE_STORE` | `redis` یا موقتاً `database` |
| `SESSION_DRIVER` | `redis` یا `database` |
| `QUEUE_CONNECTION` | `redis` + worker جدا |
| `REDIS_*` | host پاد Redis |
| `FILESYSTEM_PUBLIC_ROOT` | `/data` روی دیسک مشترک |
| `LIVEWIRE_TEMP_ROOT` | `/data` یا `/data/livewire-tmp` |
| `SMS_DRIVER` | `smsir` در production |
| `ADMIN_PASSWORD` | فقط برای seed اولیه — در prod کاربر واقعی |

لیست کامل: `.env.example` + [DEVELOPER_GUIDE §14](../DEVELOPER_GUIDE.md#14-config-و-environment).

---

## ۴. Redis قطع است

علائم: `optimize:clear` روی cache خطا، 500 با Connection refused.

- موقت: `CACHE_STORE=database`, `SESSION_DRIVER=database` در پنل → restart پاد → `shop:deploy-recover`
- کد: `AppServiceProvider` در boot اگر Redis نرسد fallback به database می‌کند (برای boot اپ).

---

## ۵. ذخیرهٔ فایل چند پاد (`/data`)

```bash
php artisan shop:sync-public-storage
php artisan shop:fix-storage-permissions
php artisan shop:import-existing-media   # یک بار
php artisan shop:verify-storage
```

مسیر public فایل‌ها اغلب از `routes/web.php` تحت `/data` سرو می‌شود — `FILESYSTEM_PUBLIC_URL` را با دامنه تنظیم کنید.

### لاگ و بک‌آپ دیتابیس (Runflare)

اگر فقط دیسک **`/data`** را mount کرده‌اید و تصاویر بعد از deploy می‌مانند، اما فایل‌های **`storage/logs`** یا **`database-backups`** پاک می‌شوند:

1. در پنل Runflare **دیسک جدا** برای `/storage/logs` یا `/storage/app/database-backups` معمولاً به مسیر واقعی Laravel (`/var/www/storage/...`) وصل نیست — حجم دیسک **۰** می‌ماند.
2. با `FILESYSTEM_PUBLIC_ROOT=/data` اپ از نسخهٔ جدید به‌صورت خودکار لاگ را در **`/data/logs`**، بک‌آپ DB در **`/data/database-backups`** و بک‌آپ فایل‌ها در **`/data/files-backups`** می‌نویسد (همان volume تصاویر؛ پوشه‌های بک‌آپ و logs داخل آرشیو فایل‌ها نیستند). مسیر و نگه‌داری لاگ مثل بک‌آپ در **`config/logs.php`** (نه فقط `shop.php`) تا `config/logging.php` همان دیسک را ببیند.
3. بعد از deploy: `php artisan shop:deploy-recover` (پوشه‌ها را می‌سازد).
4. تشخیص: `php artisan shop:verify-storage` — مسیر فعال لاگ و بک‌آپ را نشان می‌دهد.

اختیاری در env (اگر مسیر دیگری می‌خواهید):

- `SHOP_LOGS_DIRECTORY=/data/logs`
- `LOG_STACK=daily` (با `FILESYSTEM_PUBLIC_ROOT=/data` یا `SHOP_LOGS_DIRECTORY`، پیش‌فرض config خودکار `daily` است — فایل‌های `laravel-YYYY-MM-DD.log`)
- `PAYMENT_LOG_LIST_DAYS=30` — تعداد روز در پنل `/admin/payment-logs`
- پس از deploy ویژگی‌های نماینده (پرداخت ترکیبی / طرح پرداخت): حتماً `php artisan migrate --force && php artisan shop:deploy-recover` — ستون‌های `proforma_planned_credit_amount` و `proforma_cash_gateway` روی `orders`، به‌علاوه `credit_plans.credit_gateway` / `cash_gateway` و `orders.credit_plan_id`
- اگر ذخیره `/admin/credit-plans/*/edit` خطای `Unknown column 'credit_gateway'` داد: `php artisan shop:repair-credit-plan-gateways` یا همان `shop:deploy-recover`
- اگر migrate با `1824 Failed to open the referenced table 'credit_plans'` شکست: migration بدون FK است (ستون `unsignedBigInteger` + index) — آخرین `master` / PR ترمیم را pull کنید و دوباره `migrate --force`
- دسترسی تست درگاه: migration `can_shop_gateway_test` روی `users` — بعد از deploy `migrate --force`
- غیر قابل فروش محصول: migration `products.is_not_for_sale` — `migrate --force`
- `PAYMENT_LOG_ARCHIVE_AFTER_DAYS=30` — بعد از آن فایل plain به `.zip` می‌رود (حذف نمی‌شود)
- `LOG_PAYMENTS_DAYS=45` — نگه‌داری Monolog برای `payments-*.log`
- `DB_BACKUP_DIRECTORY=/data/database-backups`
- `FILES_BACKUP_DIRECTORY=/data/files-backups` — یک نسخه آخر (`FILES_BACKUP_KEEP=1`)؛ scheduler `shop:files-backup` روزانه؛ پنل `/admin/database-backups`
- بازیابی دیتابیس از همان پنل: قبل از import یک بک‌آپ `pre-restore`؛ روی MySQL به `mysql-client` / `DB_BACKUP_MYSQL_PATH` نیاز است؛ تأیید با OTP پیامکی حساب ادمین (مثل `/admin/login`)

**ادمین:** منوی بک‌آپ → زیرمنوی **لاگ** → «لاگ پرداخت» / «لاگ سیستم»؛ کلیک روی نام فایل یا ردیف = دانلود.

---

## ۶. Cron و Queue

**Cron (هر دقیقه):**

```cron
* * * * * cd /var/www && php artisan schedule:run >> /dev/null 2>&1
```

Job مهم: `shop:expire-pending-orders` (هر ۵ دقیقه در `routes/console.php`).

**Queue:**

```bash
php artisan queue:work --sleep=3 --tries=3
```

در K8s معمولاً Deployment جدا برای worker.

---

## ۷. بعد از deploy — smoke test

1. `GET /up` — health Laravel
2. `GET /up/build` — JSON شامل `revision_short` و `stamped_at` (تأیید اینکه سرور همان commit را دارد)
3. صفحهٔ اصلی فروشگاه
3. `/admin/login` — OTP تست
4. آپلود یک تصویر در ادمین (media)
5. `php artisan shop:health-check` (بخش‌های code, storage)

---

## ۸. بدون git روی پاد

نسخهٔ کد را از **`GET /up/build`** یا Liara deploy log بگیرید. `shop:deploy-recover` بعد از هر اجرا commit را در `storage/app/deploy-revision.json` ثبت می‌کند (یا از `GITHUB_SHA` / `DEPLOY_REVISION` در env).

### Webhook تست پس از deploy

وقتی Liara کد جدید را deploy کرد، می‌توانید یک webhook بزنید تا **بدون SSH** همان کارهای دستی انجام شود:

1. در env: `DEPLOY_WEBHOOK_TOKEN` (رشتهٔ طولانی تصادفی)
2. `POST https://your-domain/internal/deploy/webhook`
   - هدر: `X-Deploy-Token: <token>`
   - بدنهٔ اختیاری JSON: `{ "revision": "<commit-sha از GitHub>" }`
3. پاسخ: `deploy-recover` + `cache-warm` + `build` فعلی

این endpoint **`git pull` نمی‌زند** — دریافت کد از Git همان deploy پلتفرم است؛ webhook فقط کش و migrate را هم‌تراز می‌کند.

---

## ۹. کش CDN

بعد از تغییر:

- `public/shop/js/main.js`
- `public/adminpanel/login.js`

CDN یا cache مرورگر را purge کنید.
