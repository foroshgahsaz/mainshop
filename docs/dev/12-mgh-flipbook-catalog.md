# کاتالوگ دیجیتال محصولات هومن تجارت اعتماد (`/catalog`)

صفحهٔ **مستقل** از قالب فروشگاه — فقط گیت دسته + فلیپ‌بوک Turn.js (منبع UI: repo `foroshgahsaz/ui` → `catalog/`).

## URL

| مسیر | توضیح |
|------|--------|
| `/catalog` | route `catalog.flipbook` → `public/catalog/index.html` |
| `/catalog/` | همان (قانون `.htaccess`: `RewriteRule ^catalog/?$` تا با وجود پوشهٔ فیزیکی به Laravel برسد) |
| `/catalog/css/*`, `/catalog/js/*`, `/catalog/data/*` | فایل استاتیک از `public/catalog/` (بدون PHP) |

هیچ `layouts.shop`، هدر، فوتر، یا منوی فروشگاه لود نمی‌شود.

## داده

- `public/catalog/data/categories.json` — گیت دسته‌ها
- `public/catalog/data/products/{slug}.json` — محصولات هر زیردسته
  - `image` — تصویر اصلی (لیستینگ یا اول گالری)
  - `images` — آرایهٔ URL بندانگشتی (مثل فروشگاه؛ اختیاری؛ با دستور enrich از DB)
  - `url` — برای تطبیق slug محصول در enrich (بدون لینک «مشاهده محصول» در UI)

به‌روزرسانی فعلاً با جایگزینی JSON (یا `public/catalog/tools/scrape-chinibazar.py`). برای **گالری چندتصویری** روی سرور (با DB):

```bash
php artisan shop:catalog-enrich-product-images
# پیش‌نمایش:
php artisan shop:catalog-enrich-product-images --dry-run
```

دستور `product.url` را به `products.slug` نگاشت می‌کند و `images[]` را با `ShopFormatter::sectionImage('product_thumb', …)` می‌نویسد.

برند: لوگو `public/catalog/assets/hooman-tejarat-etemad-logo.png` (پس‌زمینه شفاف)؛ گیت دسته‌ها سه کارت در یک ردیف؛ اگر گروه فقط یک زیردسته دارد (مثلاً بلور) مستقیم فلیپ‌بوک باز می‌شود + prefetch `data/products/*.json`.

تایپوگرافی: فونت **Lalezar** (همان لینک Google Fonts که در پروژهٔ storefront/pluto استفاده می‌شود) + fallback `Vazirmatn`.

صفحات محصول: اسپینر تا لود تصویر (بدون `loading=lazy` — Turn.js صفحات مخفی را لود نمی‌کند)؛ ردیف بندانگشتی گالری (کلیک → تعویض تصویر اصلی)؛ عنوان و قیمت وسط‌چین؛ بدون دکمهٔ مشاهده در فروشگاه.

## استقرار

فایل‌های `public/catalog/` جزو آرتیفکت deploy هستند؛ پس از deploy نیازی به `migrate` نیست.

بعد از merge: **حداقل یک deploy جدید** (`migrate --force && shop:deploy-recover` در پاد) — تا قبل از آن route و فایل‌های `public/catalog/` روی سرور نیستند و `/catalog` 404 می‌دهد.

Apache: چون `public/catalog/` یک **پوشه** است، بدون قانون اضافه در `public/.htaccess` درخواست `/catalog` به `index.php` نمی‌رسد.