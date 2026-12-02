# کاتالوگ فلیپ‌بوک MGH (`/catalog/`)

صفحهٔ **مستقل** از قالب فروشگاه — فقط گیت دسته + فلیپ‌بوک Turn.js (منبع UI: repo `foroshgahsaz/ui` → `catalog/`).

## URL

| مسیر | توضیح |
|------|--------|
| `/catalog` | ریدایرکت ۳۰۱ به `/catalog/` |
| `/catalog/` | `public/catalog/index.html` (route `catalog.flipbook`) |
| `/catalog/css/*`, `/catalog/js/*`, `/catalog/data/*` | فایل استاتیک از `public/catalog/` (بدون PHP) |

هیچ `layouts.shop`، هدر، فوتر، یا منوی فروشگاه لود نمی‌شود.

## داده

- `public/catalog/data/categories.json` — گیت دسته‌ها
- `public/catalog/data/products/{slug}.json` — محصولات هر زیردسته (تصاویر معمولاً `https://chinibazar.ir/thumb/...`)

به‌روزرسانی فعلاً با جایگزینی JSON (یا اسکریپت dev در `public/catalog/tools/scrape-chinibazar.py` از repo UI). **هدف بعدی:** `shop:export-mgh-catalog` برای export شبانه بدون بار DB روی هر بازدید.

## استقرار

فایل‌های `public/catalog/` جزو آرتیفکت deploy هستند؛ پس از deploy نیازی به `migrate` نیست.