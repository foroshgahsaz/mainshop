# کاتالوگ دیجیتال محصولات هومن تجارت اعتماد (استاتیک)

دو مرحله:

1. **صفحه دسته‌بندی** (استایل جدا، الهام از چینی‌بازار) — سه دسته اصلی + پاپ‌آپ زیرمجموعه
2. **فلیپ‌بوک** — پس از انتخاب زیردسته، محصولات از داده استاتیک `data/products/*.json` (منبع: [chinibazar.ir](https://chinibazar.ir))

## اجرا

```bash
cd catalog
python3 -m http.server 8080 --bind 127.0.0.1
```

## ساختار

| مسیر | توضیح |
|------|--------|
| `data/categories.json` | درخت دسته‌ها (مطابق منوی چینی‌بازار) |
| `data/products/*.json` | لیست محصولات هر زیردسته |
| `tools/scrape-chinibazar.py` | به‌روزرسانی داده از سایت |
| `js/category-gate.js` | UI انتخاب دسته + مودال |
| `js/catalog.js` | ساخت صفحات و turn.js |
| `partials/mgh-static-book.html` | آرشیو HTML قدیمی (نام فایل تاریخی) |

## به‌روزرسانی محصولات

```bash
python3 tools/scrape-chinibazar.py
```

## مرحله بعد (داینامیک)

جایگزینی `$.getJSON` با API لاراول و حذف اسکرپ دستی؛ ساختار `categories.json` و قالب صفحات محصول ثابت می‌ماند.