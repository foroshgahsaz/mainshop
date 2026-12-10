<?php

namespace App\Filament\Pages;

use App\Filament\Support\CrudSuccessNotification;
use App\Filament\Support\GatewayCheckoutDisplayFields;
use App\Filament\Support\GatewayHomepagePlanFields;
use App\Filament\Support\ShopIconUpload;
use App\Services\Payment\BetaInstallmentCatalog;
use App\Services\Settings\SettingsService;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

class ManageBeta extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationLabel = 'بتا';

    protected static ?string $slug = 'beta';

    protected static ?string $title = 'تنظیمات درگاه اقساطی بتا (بانک رفاه)';

    protected static ?string $navigationGroup = 'درگاه‌ها';

    protected static ?int $navigationSort = 8;

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.manage-general-settings';

    public ?array $data = [];

    public function mount(SettingsService $settings, BetaInstallmentCatalog $catalog): void
    {
        $beta = $settings->beta();
        $options = $beta['installment_options'] ?? '[]';
        if (is_string($options) && $options !== '') {
            $decoded = json_decode($options, true);
            $options = is_array($decoded) ? $decoded : $catalog->defaultFormRows();
        } elseif (! is_array($options)) {
            $options = $catalog->defaultFormRows();
        }

        $this->form->fill([
            'enabled' => $beta['enabled'],
            'api_key' => $beta['api_key'],
            'client_id' => $beta['client_id'],
            'client_secret' => $beta['client_secret'],
            'grant_type' => $beta['grant_type'],
            'api_base_url' => $beta['api_base_url'],
            'token_url' => $beta['token_url'],
            'sale_title_template' => $beta['sale_title_template'],
            'installment_options' => $options,
            'icon' => ShopIconUpload::forForm($beta['icon'] ?? null),
            ...GatewayCheckoutDisplayFields::mountState($beta),
            ...GatewayHomepagePlanFields::mountState($beta),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('عمومی')->schema([
                    Forms\Components\Toggle::make('enabled')
                        ->label('فعال‌سازی بتا')
                        ->helperText('فقط در ویزارد نماینده (طرح پرداخت با درگاه اعتباری beta) — نه checkout فروشگاه'),
                    Forms\Components\TextInput::make('sale_title_template')
                        ->label('عنوان فروش در API')
                        ->helperText('متغیرها: {site} نام سایت، {order} کد سفارش، {tracking}/{payment} کد پرداخت. مثال: خرید از {site}')
                        ->maxLength(120)
                        ->required(),
                    ShopIconUpload::make('icon', 'gateway-icons', 'آیکون درگاه')
                        ->columnSpanFull(),
                ])->columns(2),
                Forms\Components\Section::make('OAuth و API Key (بانکداری باز)')->schema([
                    Forms\Components\TextInput::make('client_id')
                        ->label('Client ID (TerminalName)')
                        ->required(),
                    Forms\Components\TextInput::make('client_secret')
                        ->label('Client Secret')
                        ->password()
                        ->revealable()
                        ->required(),
                    Forms\Components\TextInput::make('api_key')
                        ->label('API Key بتا')
                        ->required(),
                    Forms\Components\TextInput::make('grant_type')
                        ->label('grant_type')
                        ->default('client_credentials')
                        ->required(),
                    Forms\Components\TextInput::make('token_url')
                        ->label('URL توکن OAuth')
                        ->default('https://api.rb24.ir/connect/token')
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('api_base_url')
                        ->label('URL پایه API بتا')
                        ->default('https://api.rb24.ir')
                        ->columnSpanFull(),
                ])->columns(2),
                Forms\Components\Section::make('گزینه‌های اقساط (صفحه OTP نماینده)')->schema([
                    Forms\Components\Repeater::make('installment_options')
                        ->label('تعداد اقساط فعال')
                        ->schema([
                            Forms\Components\TextInput::make('installments')
                                ->label('تعداد قسط')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(63)
                                ->required(),
                            Forms\Components\TextInput::make('label')
                                ->label('برچسب')
                                ->maxLength(80)
                                ->required(),
                            Forms\Components\Toggle::make('enabled')
                                ->label('فعال')
                                ->default(true),
                        ])
                        ->columns(3)
                        ->columnSpanFull()
                        ->helperText('حداکثر ۳۶ قسط طبق مستند بتا. ماه شروع از سرویس date/validate در پاپ‌آپ نماینده و صفحه OTP پر می‌شود.'),
                ]),
                GatewayCheckoutDisplayFields::section(),
                GatewayHomepagePlanFields::section(),
            ])
            ->statePath('data');
    }

    public function save(SettingsService $settings): void
    {
        $data = $this->form->getState();

        $rows = $data['installment_options'] ?? [];
        if (! is_array($rows)) {
            $rows = [];
        }

        $settings->setMany('beta', [
            'enabled' => $data['enabled'] ?? false,
            'api_key' => (string) ($data['api_key'] ?? ''),
            'client_id' => (string) ($data['client_id'] ?? ''),
            'client_secret' => (string) ($data['client_secret'] ?? ''),
            'grant_type' => (string) ($data['grant_type'] ?? 'client_credentials'),
            'api_base_url' => rtrim((string) ($data['api_base_url'] ?? ''), '/'),
            'token_url' => rtrim((string) ($data['token_url'] ?? ''), '/'),
            'sale_title_template' => (string) ($data['sale_title_template'] ?? 'خرید از {site}'),
            'installment_options' => json_encode(array_values($rows), JSON_UNESCAPED_UNICODE),
            'icon' => ShopIconUpload::fromState($data['icon'] ?? null),
            ...GatewayCheckoutDisplayFields::saveState($data),
            ...GatewayHomepagePlanFields::saveState($data),
        ]);

        CrudSuccessNotification::saved()
            ->title('ذخیره شد')
            ->body('تنظیمات درگاه بتا با موفقیت ذخیره شد.')
            ->send();
    }
}