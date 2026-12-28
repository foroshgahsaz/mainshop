<?php

namespace App\Support;

use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * مسیرهای فایل عمومی نباید session/cookie بسازند.
 * خود فایل‌ها روی دیسک می‌مانند؛ فقط پاسخ HTTP سبک‌تر می‌شود.
 */
final class StatelessPublicAsset
{
    /** @return list<class-string> */
    public static function withoutMiddleware(): array
    {
        return [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
        ];
    }

    /** @return array<string, string> */
    public static function cacheHeaders(): array
    {
        return [
            'Cache-Control' => 'public, max-age=31536000',
        ];
    }
}
