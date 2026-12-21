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
            'announcement_enabled' => true,
            'announcement_text' => 'جشنواره ویژه شب یلدا در چینی‌بازار',
            'announcement_highlight' => 'انتخاب‌های خاص، قیمت‌های یلدایی',
            'season_label' => 'ویژه‌ترین شب سال · جشنواره یلدایی چینی‌بازار',
            'hero_line_1' => 'یک شب بلند،',
            'hero_line_2_prefix' => 'هزار خاطره با',
            'hero_line_2_highlight' => 'یلدا',
            'hero_intro' => 'امشب، زیبایی را به میز پذیرایی دعوت کن. از درخشش چینی‌های ظریف تا جلوهٔ بلورهای چشم‌نواز؛ انتخاب‌هایی برای ساختن شبی که تا همیشه در خاطر می‌ماند.',
            'hero_cta_primary' => 'کشف پیشنهادهای ویژه',
            'hero_cta_secondary' => 'گشت‌وگذار در فروشگاه',
            'hero_note' => 'انتخابی درخور لحظه‌های خاص',
            'offers_overline' => 'THE YALDA EDITION · 2026',
            'offers_title' => 'درخششِ یلدا، روی میز شما',
            'offers_subtitle' => 'منتخب‌هایی برای پذیرایی باشکوه‌تر در بلندترین شب سال',
            'promo_title' => 'منتخب جشنواره یلدا',
            'promo_subtitle' => 'محصول دلخواهت را پیدا کن و برای خرید وارد صفحهٔ محصول شو.',
            'meta_description' => 'جشنواره یلدا در چینی‌بازار — محصولات با تخفیف، فیلتر درصد و دسته‌بندی.',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalize(array $data): array
    {
        $defaults = $this->defaults();

        $normalized = [
            'enabled' => (bool) ($data['enabled'] ?? $defaults['enabled']),
            'announcement_enabled' => (bool) ($data['announcement_enabled'] ?? $defaults['announcement_enabled']),
            'announcement_text' => trim((string) ($data['announcement_text'] ?? $defaults['announcement_text'])),
            'announcement_highlight' => trim((string) ($data['announcement_highlight'] ?? $defaults['announcement_highlight'])),
            'season_label' => trim((string) ($data['season_label'] ?? $defaults['season_label'])),
            'hero_line_1' => trim((string) ($data['hero_line_1'] ?? $defaults['hero_line_1'])),
            'hero_line_2_prefix' => trim((string) ($data['hero_line_2_prefix'] ?? $defaults['hero_line_2_prefix'])),
            'hero_line_2_highlight' => trim((string) ($data['hero_line_2_highlight'] ?? $defaults['hero_line_2_highlight'])),
            'hero_intro' => trim((string) ($data['hero_intro'] ?? $defaults['hero_intro'])),
            'hero_cta_primary' => trim((string) ($data['hero_cta_primary'] ?? $defaults['hero_cta_primary'])),
            'hero_cta_secondary' => trim((string) ($data['hero_cta_secondary'] ?? $defaults['hero_cta_secondary'])),
            'hero_note' => trim((string) ($data['hero_note'] ?? $defaults['hero_note'])),
            'offers_overline' => trim((string) ($data['offers_overline'] ?? $defaults['offers_overline'])),
            'offers_title' => trim((string) ($data['offers_title'] ?? $defaults['offers_title'])),
            'offers_subtitle' => trim((string) ($data['offers_subtitle'] ?? $defaults['offers_subtitle'])),
            'promo_title' => trim((string) ($data['promo_title'] ?? $defaults['promo_title'])),
            'promo_subtitle' => trim((string) ($data['promo_subtitle'] ?? $defaults['promo_subtitle'])),
            'meta_description' => trim((string) ($data['meta_description'] ?? $defaults['meta_description'])),
        ];

        // سازگاری با نسخهٔ قبلی تنظیمات
        if (isset($data['hero_title']) && $normalized['offers_title'] === $defaults['offers_title']) {
            $legacy = trim((string) $data['hero_title']);
            if ($legacy !== '') {
                $normalized['offers_title'] = $legacy;
            }
        }
        if (isset($data['badge_text']) && $normalized['season_label'] === $defaults['season_label']) {
            $legacy = trim((string) $data['badge_text']);
            if ($legacy !== '') {
                $normalized['season_label'] = $legacy;
            }
        }

        return $normalized;
    }
}