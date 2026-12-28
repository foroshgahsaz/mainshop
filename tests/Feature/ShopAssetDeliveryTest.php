<?php

namespace Tests\Feature;

use App\Services\Media\DisplayImageService;
use App\Support\ShopAsset;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopAssetDeliveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table): void {
                $table->id();
                $table->string('group')->index();
                $table->string('key');
                $table->text('value')->nullable();
                $table->timestamps();
                $table->unique(['group', 'key']);
            });
        }
    }

    public function test_shop_layout_includes_minified_livewire_once(): void
    {
        $this->assertFalse((bool) config('livewire.inject_assets'));

        $html = view('partials.livewire-scripts')->render();

        $this->assertStringContainsString('vendor/livewire/livewire.min.js', $html);
        $this->assertStringNotContainsString('vendor/livewire/livewire.js?', $html);
    }

    public function test_admin_login_includes_livewire_assets(): void
    {
        $html = $this->get('/admin/login')->assertOk()->getContent();

        $scriptCount = substr_count($html, 'livewire.min.js') + substr_count($html, '/livewire/livewire.js');

        $this->assertSame(1, $scriptCount);
        $this->assertStringContainsString('[wire\\:loading]', $html);
    }

    public function test_thumbnail_response_has_no_session_cookie_and_long_cache(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/test.jpg', $this->minimalJpeg());

        $url = app(DisplayImageService::class)->url('deals', 'products/test.jpg');
        $response = $this->get(parse_url((string) $url, PHP_URL_PATH));

        $response->assertOk();
        $response->assertHeader('Cache-Control', 'max-age=31536000, public');
        $this->assertFalse($response->headers->has('Set-Cookie'));
    }

    public function test_public_data_file_has_no_session_cookie_and_long_cache(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/logo.webp', 'webp-bytes');

        $response = $this->get('/data/products/logo.webp');

        $response->assertOk();
        $response->assertHeader('Cache-Control', 'max-age=31536000, public');
        $this->assertFalse($response->headers->has('Set-Cookie'));
    }

    public function test_shop_asset_url_is_memoized_for_the_request(): void
    {
        ShopAsset::forgetUrlMemo();

        $first = ShopAsset::url('shop/css/custom.css', 'custom_css');
        $second = ShopAsset::url('shop/css/custom.css', 'custom_css');

        $this->assertSame($first, $second);
        $this->assertStringContainsString('shop/css/custom.css', $first);
    }

    protected function minimalJpeg(): string
    {
        return base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDAREAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAb/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAGfAP/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAQUCf//EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQIBAT8Bf//EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEABj8Cf//Z');
    }
}
