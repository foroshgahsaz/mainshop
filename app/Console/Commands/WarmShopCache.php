<?php

namespace App\Console\Commands;

use App\Services\Cache\ShopCacheService;
use Illuminate\Console\Command;

class WarmShopCache extends Command
{
    protected $signature = 'shop:cache-warm';

    protected $description = 'پیش‌گرم‌کردن کش فروشگاه (صفحه اصلی، دسته‌ها، لیست محصولات)';

    public function handle(ShopCacheService $cache): int
    {
        $driver = config('cache.default');
        $this->info("Cache driver: {$driver}");

        $this->info('در حال گرم‌کردن کش و تامبنیل‌های نمایشی صفحهٔ اصلی...');
        $cache->warm();
        $this->info('✅ کش فروشگاه آماده است (payload + تصاویر /thumb در دیسک).');
        $this->line("Cache driver: {$driver}");

        return self::SUCCESS;
    }
}
