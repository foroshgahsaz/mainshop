<?php

namespace App\Filament\Representative\Pages;

use App\Rules\IranianNationalCode;
use App\Services\Payment\BetaApiClient;
use App\Services\Payment\BetaInquiryDataPresenter;
use App\Services\Settings\SettingsService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class BetaCreditInquiry extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-magnifying-glass-circle';

    protected static ?string $navigationLabel = 'استعلام بتا';

    protected static ?string $title = 'استعلام اعتبار بتا';

    protected static ?string $slug = 'features/beta-inquiry';

    protected static string $view = 'filament.representative.pages.beta-credit-inquiry';

    protected static string $layout = 'filament-panels::components.layout.representative';

    protected static bool $shouldRegisterNavigation = false;

    public string $nationalCode = '';

    /** @var list<array{label: string, value: string}> */
    public array $inquiryRows = [];

    public bool $loading = false;

    public function runInquiry(
        BetaApiClient $api,
        BetaInquiryDataPresenter $presenter,
        SettingsService $settings,
    ): void {
        $this->validate(
            [
                'nationalCode' => ['required', 'string', new IranianNationalCode],
            ],
            [
                'nationalCode.required' => 'کد ملی را وارد کنید.',
            ]
        );

        $normalized = IranianNationalCode::normalize($this->nationalCode);
        $config = $settings->beta();

        if (! ($config['enabled'] ?? false)) {
            Notification::make()->title('درگاه بتا غیرفعال است')->danger()->send();

            return;
        }

        $this->loading = true;
        $this->inquiryRows = [];

        try {
            [$response, $data] = $api->creditInquiry($config, $normalized);
            $api->assertBusinessSuccess($response, $data, 'استعلام اعتبار بتا ناموفق بود.');
            $this->inquiryRows = $presenter->present($data)['rows'];
        } catch (\Throwable $e) {
            Notification::make()->title('استعلام ناموفق')->body($e->getMessage())->danger()->send();
        } finally {
            $this->loading = false;
        }
    }
}