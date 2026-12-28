<?php

namespace App\Console\Commands;

use App\Services\Settings\HomepageSettingsService;
use App\Support\DeployRevision;
use App\Support\ShopStoragePaths;
use App\Support\StoragePermissionFixer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Throwable;

class ShopDeployRecover extends Command
{
    protected $signature = 'shop:deploy-recover {--optimize : Rebuild config/route/view cache after checks}';

    protected $description = 'Clear broken caches after deploy and run migrations (fixes common HTTP 500)';

    public function handle(): int
    {
        $this->ensurePersistentStorageDirectories();

        $revision = DeployRevision::stamp();
        if ($revision !== null) {
            $this->components->info('Deploy revision stamped: '.($revision['short'] ?? $revision['sha']));
        }

        $this->components->info('Clearing cached config, routes, views, and application cache…');

        $this->useDatabaseCacheIfRedisIsDown();

        Artisan::call('optimize:clear');
        $this->line(trim(Artisan::output()));

        if (array_key_exists('filament:clear-cached-components', Artisan::all())) {
            Artisan::call('filament:clear-cached-components');
            $this->line(trim(Artisan::output()));
        }

        // قبل از migrate: اگر SoftDeletes روی مدل هست ولی ستون نیست، کرون/پنل 500 ندهد.
        $softDeletesRepair = app(\App\Services\Shop\SoftDeletesSchemaRepair::class)->ensure();
        if ($softDeletesRepair !== []) {
            $this->components->info('Soft-deletes schema repaired: '.implode(', ', $softDeletesRepair));
        }

        $creditPlanGwRepair = app(\App\Services\Shop\CreditPlanGatewaySchemaRepair::class)->ensure();
        if ($creditPlanGwRepair !== []) {
            $this->components->info('Credit plan gateway schema repaired: '.implode(', ', $creditPlanGwRepair));
        }

        $this->components->info('Running migrations…');
        Artisan::call('migrate', ['--force' => true]);
        $this->line(trim(Artisan::output()));

        $megaRepair = app(\App\Services\Shop\MegaMenuSchemaRepair::class)->ensure();
        if ($megaRepair !== []) {
            $this->components->info('Mega menu schema repaired: '.implode(', ', $megaRepair));
        }

        // بعد از migrate هم دوباره چک — اگر ردیف migrations ثبت شده ولی ستون نبوده.
        $creditPlanGwRepairAfter = app(\App\Services\Shop\CreditPlanGatewaySchemaRepair::class)->ensure();
        if ($creditPlanGwRepairAfter !== []) {
            $this->components->info('Credit plan gateway schema repaired (post-migrate): '.implode(', ', $creditPlanGwRepairAfter));
        }

        if (app(\App\Services\Shop\EnsureDarikCreditPlan::class)->ensure()) {
            $this->components->info('Darik credit plan card ensured on /plans and homepage.');
        }

        $bankdarRepair = app(\App\Services\Representative\BankdarHierarchyRepair::class)
            ->repairMissingSalesManagerLinks();
        if (($bankdarRepair['linked'] ?? 0) > 0 || ($bankdarRepair['province_filled'] ?? 0) > 0) {
            $this->components->info(sprintf(
                'Bankdar hierarchy repaired: %d sales-manager link(s), %d province(s).',
                $bankdarRepair['linked'],
                $bankdarRepair['province_filled'],
            ));
        }

        Artisan::call('shop:migrate-homepage-settings-categories');
        $homepageMigrateOut = trim(Artisan::output());
        if ($homepageMigrateOut !== '' && $homepageMigrateOut !== 'تغییری لازم نبود.') {
            $this->line($homepageMigrateOut);
        }

        $homepageSettings = app(HomepageSettingsService::class);
        if ($homepageSettings->materializeHeroSidebarLinksIfEmpty()) {
            $this->components->info('Homepage hero sidebar links imported from product family settings.');
        }
        $homepageSettings->rebuildAggregatedHeroSidebarLinks();
        $this->components->info('Homepage hero sidebar links rebuilt from category roots (settings / deploy).');

        if (! \App\Support\OrderProformaSplitColumns::available()) {
            $this->components->error(\App\Support\OrderProformaSplitColumns::migrationHint());
        }

        if (array_key_exists('shop:minify-assets', Artisan::all())) {
            $this->components->info('Building minified shop CSS/JS (original files are kept)…');
            Artisan::call('shop:minify-assets');
            $minifyOut = trim(Artisan::output());
            if ($minifyOut !== '') {
                $this->line($minifyOut);
            }
        }

        if (array_key_exists('payments:archive-logs', Artisan::all())) {
            Artisan::call('payments:archive-logs');
            $this->line(trim(Artisan::output()));
        } else {
            $this->components->warn('payments:archive-logs is missing — deploy the latest application image/code (master after PR #150).');
        }

        if (! $this->option('optimize')) {
            $this->warnIfRedisMisconfigured();

            return self::SUCCESS;
        }

        if (! $this->canUseRedis()) {
            $this->components->warn('Redis is not reachable. Skipping config/route/view cache. Use database drivers in .env or enable Redis on the platform.');

            return self::SUCCESS;
        }

        $this->components->info('Caching config, routes, and views…');
        Artisan::call('config:cache');
        Artisan::call('route:cache');
        Artisan::call('view:cache');

        $this->components->info('Deploy recovery finished.');

        return self::SUCCESS;
    }

    protected function ensurePersistentStorageDirectories(): void
    {
        foreach (ShopStoragePaths::persistentDirectories() as $directory) {
            ShopStoragePaths::ensureDirectory($directory);
        }

        StoragePermissionFixer::fix();
    }

    protected function useDatabaseCacheIfRedisIsDown(): void
    {
        if ($this->canUseRedis()) {
            return;
        }

        config([
            'cache.default' => 'database',
            'session.driver' => 'database',
        ]);
    }

    protected function warnIfRedisMisconfigured(): void
    {
        if ($this->canUseRedis()) {
            return;
        }

        $this->newLine();
        $this->components->warn('Redis is configured in .env but not reachable (Connection refused).');
        $this->line('  • Either enable/link Redis on Liara and set REDIS_HOST / REDIS_PASSWORD');
        $this->line('  • Or set CACHE_STORE=database and SESSION_DRIVER=database in environment variables');
        $this->line('  The web app falls back to database when Redis fails, but artisan cache:clear needs a working store.');
    }

    protected function canUseRedis(): bool
    {
        $usesRedis = config('cache.default') === 'redis' || config('session.driver') === 'redis';

        if (! $usesRedis) {
            return true;
        }

        try {
            Redis::connection()->ping();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
