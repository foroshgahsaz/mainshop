<?php

return [

    /*
  |--------------------------------------------------------------------------
  | Homepage display image presets
  |--------------------------------------------------------------------------
  |
    | Display image presets per shop section (homepage, listing, product page, etc.).
    | Admin can override via settings group "homepage_images".
  |
  */

    'sections' => [

        'hero' => [
            'label' => 'اسلایدر — دسکتاپ',
            'mode' => 'cover',
            'width' => 2560,
            'height' => 567,
            'quality' => 90,
            'format' => 'webp',
            // Upload preset: بنر تمام‌عرض صفحه اصلی (نسبت 2560×567).
            'enabled' => false,
        ],

        'hero_mobile' => [
            'label' => 'اسلایدر — موبایل',
            'mode' => 'cover',
            'width' => 1000,
            'height' => 500,
            'quality' => 90,
            'format' => 'webp',
            // Upload: بنر موبایل تمام‌عرض با نسبت 2:1 (مثلاً 1000×500 یا 1170×585 @2x).
            'enabled' => false,
        ],

        'categories' => [
            'label' => 'دسته‌بندی‌های منتخب',
            'mode' => 'contain',
            'width' => 240,
            'height' => 240,
            'quality' => 85,
            'format' => 'webp',
            'enabled' => true,
        ],

        'product_families' => [
            'label' => 'خانواده‌های محصول (صفحه اصلی)',
            'mode' => 'contain',
            'width' => 240,
            'height' => 240,
            'quality' => 85,
            'format' => 'webp',
            'enabled' => true,
        ],

        'deals' => [
            'label' => 'فروش ویژه',
            'mode' => 'contain',
            'width' => 400,
            'height' => 400,
            'quality' => 85,
            'format' => 'webp',
            'enabled' => true,
        ],

        'new_products' => [
            'label' => 'جدیدترین محصولات',
            'mode' => 'cover',
            'width' => 400,
            'height' => 500,
            'quality' => 85,
            'format' => 'webp',
            'enabled' => true,
        ],

        'best_sellers' => [
            'label' => 'پرفروش‌ترین‌ها',
            'mode' => 'cover',
            'width' => 320,
            'height' => 400,
            'quality' => 85,
            'format' => 'webp',
            'enabled' => true,
        ],

        'related_products' => [
            'label' => 'محصولات مشابه',
            'mode' => 'cover',
            'width' => 320,
            'height' => 400,
            'quality' => 85,
            'format' => 'webp',
            'enabled' => true,
        ],

        'product_listing' => [
            'label' => 'لیست محصولات (گرید)',
            'mode' => 'cover',
            'width' => 480,
            'height' => 600,
            'quality' => 85,
            'format' => 'webp',
            'enabled' => true,
        ],

        'product_main' => [
            'label' => 'صفحه محصول — تصویر اصلی',
            'mode' => 'cover',
            'width' => 900,
            'height' => 900,
            'quality' => 88,
            'format' => 'webp',
            'enabled' => true,
        ],

        'product_thumb' => [
            'label' => 'صفحه محصول — تامبنیل گالری',
            'mode' => 'cover',
            'width' => 144,
            'height' => 144,
            'quality' => 82,
            'format' => 'webp',
            'enabled' => true,
        ],

        'admin_product_list' => [
            'label' => 'ادمین — لیست محصولات',
            'mode' => 'cover',
            'width' => 44,
            'height' => 44,
            'quality' => 80,
            'format' => 'webp',
            'enabled' => true,
        ],

        'blog' => [
            'label' => 'مجله چینی بازار',
            'mode' => 'cover',
            'width' => 400,
            'height' => 160,
            'quality' => 85,
            'format' => 'webp',
            'enabled' => true,
        ],

        'rep_gallery' => [
            'label' => 'گالری پاپ‌آپ نماینده',
            'mode' => 'contain',
            'width' => 320,
            'height' => 320,
            'quality' => 80,
            'format' => 'webp',
            'enabled' => true,
        ],

        'rep_product_card' => [
            'label' => 'کارت محصول ویزارد نماینده',
            'mode' => 'contain',
            'width' => 400,
            'height' => 300,
            'quality' => 82,
            'format' => 'webp',
            'enabled' => true,
        ],

    ],

];
