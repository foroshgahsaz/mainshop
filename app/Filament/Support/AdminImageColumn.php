<?php

namespace App\Filament\Support;

use App\Services\Media\DisplayImageService;
use App\Support\ShopFormatter;
use Filament\Tables\Columns\ImageColumn;

class AdminImageColumn
{
    /**
     * @param  string|null  $thumbSection  کلید preset در config/homepage-images.php برای لود تصویر به‌اندازهٔ ستون (نه فایل اصلی)
     */
    public static function make(
        string $name,
        int $height = 50,
        ?string $label = null,
        ?string $thumbSection = null
    ): ImageColumn {
        $column = ImageColumn::make($name)
            ->label($label ?? 'تصویر')
            ->height($height)
            ->width($height)
            ->square()
            ->defaultImageUrl(asset('shop/images/products/clothing.svg'))
            ->extraImgAttributes([
                'class' => 'rounded-lg object-cover fi-admin-table-thumb',
                'width' => (string) $height,
                'height' => (string) $height,
                'loading' => 'lazy',
                'decoding' => 'async',
            ]);

        if ($thumbSection !== null) {
            $column
                ->getStateUsing(function ($record) use ($name, $thumbSection): ?string {
                    $path = data_get($record, $name);

                    if (! is_string($path) || $path === '') {
                        return null;
                    }

                    return app(DisplayImageService::class)->url($thumbSection, $path)
                        ?? ShopFormatter::optionalStorageImageUrl($path);
                })
                ->checkFileExistence(false);

            return $column;
        }

        return $column
            ->disk('public')
            ->visibility('public');
    }
}