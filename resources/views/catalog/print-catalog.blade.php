<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body { margin: 0; padding: 0; font-family: vazirmatn, sans-serif; direction: rtl; text-align: right; color: #1a1a1a; }
        .page { page-break-after: always; position: relative; width: 100%; height: 297mm; overflow: hidden; }
        .page:last-child { page-break-after: auto; }

        .cover { text-align: center; padding-top: 42mm; background: #fff9f0; }
        .cover img.logo { height: 28mm; width: auto; margin-bottom: 12mm; }
        .cover h1 { font-family: lalezar, sans-serif; font-size: 32pt; margin: 0 0 8mm; color: #b8860b; }
        .cover p { font-size: 12pt; margin: 4mm 10mm; line-height: 1.7; }

        .qr-page { text-align: center; padding-top: 35mm; background: #fff; }
        .qr-page img.qr { width: 70mm; height: 70mm; }
        .qr-page h2 { font-family: lalezar, sans-serif; font-size: 22pt; margin: 12mm 0 6mm; color: #b8860b; }
        .qr-page p { font-size: 11pt; margin: 3mm 18mm; line-height: 1.8; color: #333; }
        .qr-page .url { font-size: 10pt; direction: ltr; unicode-bidi: embed; color: #666; }

        .divider { background-color: #fef6e8; }
        .divider img { width: 100%; height: 297mm; object-fit: cover; display: block; }
        .divider .fallback { padding: 80mm 20mm; text-align: center; }
        .divider .fallback h2 { font-family: lalezar, sans-serif; font-size: 36pt; color: #b8860b; margin: 0; }
        .divider .fallback p { font-size: 12pt; color: #555; margin-top: 8mm; }

        .products { padding: 10mm 12mm; box-sizing: border-box; background: #fff; }
        .products .section-label { font-size: 9pt; color: #888; margin-bottom: 4mm; text-align: center; }
        .product-row { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .product-row td { vertical-align: top; width: 50%; padding: 0 4mm 8mm; }
        .product-row.single td { width: 100%; }
        .product-main { text-align: center; height: 95mm; line-height: 95mm; background: #fafafa; border: 0.3mm solid #eee; }
        .product-main img { max-width: 88mm; max-height: 90mm; vertical-align: middle; }
        .product-thumbs { text-align: center; margin-top: 3mm; height: 18mm; }
        .product-thumbs img { width: 14mm; height: 14mm; object-fit: cover; margin: 0 1mm; border: 0.2mm solid #ddd; }
        .product-title { font-family: lalezar, sans-serif; font-size: 13pt; text-align: center; margin: 5mm 2mm 0; line-height: 1.35; color: #222; min-height: 16mm; }
    </style>
</head>
<body>

<div class="page cover">
    @if($logoPath)
        <img class="logo" src="{{ $logoPath }}" alt="">
    @endif
    <h1>کاتالوگ محصولات</h1>
    <p>هومن تجارت اعتماد</p>
    <p>چاپ رسمی — نسخه A4 عمودی — بدون قیمت</p>
    <p>سال {{ $yearLabel }} — مشاهده آنلاین با QR صفحه بعد</p>
</div>

<div class="page qr-page">
  @if($qrPath)
    <img class="qr" src="{{ $qrPath }}" alt="QR کاتالوگ">
  @endif
  <h2>کاتالوگ آنلاین</h2>
  <p>با اسکن کد QR یا باز کردن آدرس زیر، نسخهٔ تعاملی فلیپ‌بوک را ببینید.</p>
  <p class="url">{{ $catalogUrl }}</p>
</div>

@foreach($sections as $section)
  <div class="page divider">
    @if($section['divider'])
      <img src="{{ $section['divider'] }}" alt="">
    @else
      <div class="fallback">
        <h2>{{ $section['title'] }}</h2>
        @if(($section['groupTitle'] ?? '') !== '' && $section['groupTitle'] !== $section['title'])
          <p>{{ $section['groupTitle'] }}</p>
        @endif
      </div>
    @endif
  </div>

  @foreach($section['productPages'] as $pageProducts)
    <div class="page products">
      <div class="section-label">{{ $section['title'] }}</div>
      <table class="product-row {{ count($pageProducts) === 1 ? 'single' : '' }}">
        <tr>
          @foreach($pageProducts as $product)
            <td @if(count($pageProducts) === 1) colspan="2" @endif>
              <div class="product-main">
                @if($product['main'])
                  <img src="{{ $product['main'] }}" alt="">
                @endif
              </div>
              @if(count($product['thumbs'] ?? []) > 1)
                <div class="product-thumbs">
                  @foreach($product['thumbs'] as $thumb)
                    @if($thumb)
                      <img src="{{ $thumb }}" alt="">
                    @endif
                  @endforeach
                </div>
              @endif
              <div class="product-title">{{ $product['title'] }}</div>
            </td>
          @endforeach
        </tr>
      </table>
    </div>
  @endforeach
@endforeach

</body>
</html>