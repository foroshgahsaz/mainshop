<?php

namespace App\Services\Settings;

use Illuminate\Support\Facades\Cache;

class YaldaSettingsService
{
    public const SETTINGS_GROUP = 'yalda';

    protected const CACHE_KEY = 'shop:yalda:settings:all';

    public function __construct(
        protected SettingsService $settings,
    ) {}

    /** @return array<string, mixed> */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, function (): array {
            $defaults = $this->defaults();
            $stored = $this->settings->get(self::SETTINGS_GROUP, 'data');

            if (! is_string($stored) || $stored === '') {
                return $defaults;
            }

            $decoded = json_decode($stored, true);

            if (! is_array($decoded)) {
                return $defaults;
            }

            return array_replace_recursive($defaults, $this->normalize($decoded));
        });
    }

    /** @return array<string, mixed> */
    public function forAdminForm(): array
    {
        return $this->all();
    }

    /** @param  array<string, mixed>  $data */
    public function saveFromAdminForm(array $data): void
    {
        $normalized = $this->normalize($data);
        Cache::forget(self::CACHE_KEY);

        $this->settings->set(
            self::SETTINGS_GROUP,
            'data',
            json_encode($normalized, JSON_UNESCAPED_UNICODE)
        );
    }

    public function isPublished(): bool
    {
        return (bool) ($this->all()['enabled'] ?? true);
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return [
            'enabled' => true,
            'hero_title' => 'یلدایت مبارک — تخفیف‌های ویژه',
            'badge_text' => 'شب یلدا',
            'hero_intro' => 'همهٔ محصولات دارای تخفیف را یک‌جا ببینید؛ با فیلتر درصد تخفیف و دسته‌بندی، هدیهٔ مناسب یلدا را سریع‌تر پیدا کنید.',
            'hero_image' => 'campaigns/yalda/hero.png',
            'cta_label' => 'مشاهده تخفیف‌ها',
            'meta_description' => 'تخفیف‌های ویژه یلدا در چینی بازار — فیلتر بر اساس درصد تخفیف و دسته‌بندی.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalize(array $data): array
    {
        $defaults = $this->defaults();

        return [
            'enabled' => (bool) ($data['enabled'] ?? $defaults['enabled']),
            'hero_title' => trim((string) ($data['hero_title'] ?? $defaults['hero_title'])),
            'badge_text' => trim((string) ($data['badge_text'] ?? $defaults['badge_text'])),
            'hero_intro' => trim((string) ($data['hero_intro'] ?? $defaults['hero_intro'])),
            'hero_image' => trim((string) ($data['hero_image'] ?? $defaults['hero_image'])),
            'cta_label' => trim((string) ($data['cta_label'] ?? $defaults['cta_label'])),
            'meta_description' => trim((string) ($data['meta_description'] ?? $defaults['meta_description'])),
        ];
    }
}