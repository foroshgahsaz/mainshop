# کاتالوگ دیجیتال محصولات هومن تجارت اعتماد (`/catalog`)

صفحهٔ **کاملاً استاتیک** — گیت دسته + فلیپ‌بوک Turn.js؛ **بدون API** در مرورگر و بدون وابستگی به URL خارجی برای تصویر/فونت/JS.

## URL

| مسیر | توضیح |
|------|--------|
| `/catalog` | route `catalog.flipbook` → `public/catalog/index.html` |
| `/catalog/` | همان (`RewriteRule ^catalog/?$`) |
| `/catalog/**` | فقط فایل‌های استاتیک زیر `public/catalog/` |

## ساختار

| مسیر | نقش |
|------|------|
| `data/categories.json` | گیت دسته‌ها |
| `data/products/{slug}.json` | محصولات + متادیتا |
| `assets/products/{slug}/*` | تصاویر آینه‌شده (webp) |
| `assets/hooman-tejarat-etemad-logo.png` | لوگو |
| `vendors/jquery.min.js`, `vendors/turn.min.js` | بدون CDN |
| `fonts/Lalezar-Regular.ttf`, `css/fonts.css` | بدون Google Fonts |
| `js/catalog.js` | فقط `$.getJSON("data/products/…")` |

فیلدهای `sourceUrl` و `product.url` در JSON فقط برای اسکرپ/نگهداری هستند؛ UI آن‌ها را برای بارگذاری تصویر استفاده **نمی‌کند**.

## JSON محصول

- `image`, `images[]`, `images_thumb[]`, `dividerImage` → مسیر نسبی مثل `assets/products/valas/….webp` (صفحه طلایی ۰۱؛ بلور، پارس اپال، لنوکس، FALKEN اپال و برندهای سرویس چینی)
- `images` / `images_thumb` اختیاری؛ اگر نباشد فقط `image` نمایش داده می‌شود

## به‌روزرسانی (CLI — نه در مرورگر)

```bash
# پیشنهادی پس از تغییر DB یا اسکرپ JSON:
php artisan shop:catalog-mirror-static
# فقط URLهای داخل JSON (بدون DB):
php artisan shop:catalog-mirror-static --skip-db
php artisan shop:catalog-mirror-static --dry-run
```

اسکریپت dev (بدون PHP):

```bash
python3 public/catalog/tools/enrich_product_galleries.py  # images[] + images_thumb[] (بندانگشتی زیر عکس اصلی)
python3 public/catalog/tools/mirror_json_assets.py
```

روی سرور با DB (معادل enrich + آینه): **`php artisan shop:catalog-mirror-static`** — بدون `--skip-db`.

بدون آرایهٔ `images` در JSON، UI فقط یک تصویر نشان می‌دهد (بدون ردیف بندانگشتی).

## UI

- `dividerImage`: مسیر `/catalog/assets/...`، `background-image` + reload روی صفحه ۰۱ (موبایل/Turn.js). کش JSON با `?v=` در `catalog.js`.
- prefetch تصاویر پس از mount کتاب (غیرمسدودکننده)
- تعویض دسته از «دسته‌ها»: `showCatalog` قبل از Turn.js، destroy کامل، promise کش JSON
- اسپینر لود با timeout ۱۵s
- موبایل: فلیپ‌بوک وسط عمودی بین نوار ابزار و بالا

## استقرار

`public/catalog/` با deploy می‌آید. بعد از تغییر محصولات در سایت: mirror + commit/push یا mirror روی سرور قبل از serving.