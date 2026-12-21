<?php

namespace App\Filament\Pages;

use App\Filament\Support\CrudSuccessNotification;
use App\Services\Settings\YaldaSettingsService;
use App\Support\AdminAccess;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;

class ManageYaldaSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-gift';

    protected static ?string $navigationLabel = 'یلدا';

    protected static ?string $slug = 'yalda-settings';

    protected static ?string $title = 'مدیریت صفحه یلدا';

    protected static ?string $navigationGroup = 'تنظیمات';

    protected static ?int $navigationSort = 6;

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.manage-general-settings';

    public ?array $data = [];

    public static function canAccess(array $parameters = []): bool
    {
        return AdminAccess::canManageShopInAdmin();
    }

    public function mount(YaldaSettingsService $yalda): void
    {
        $this->form->fill($yalda->forAdminForm());
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('وضعیت و لینک')
                    ->schema([
                        Forms\Components\Toggle::make('enabled')
                            ->label('صفحه فعال باشد')
                            ->default(true)
                            ->inline(false),
                        Forms\Components\Placeholder::make('public_url')
                            ->label('آدرس عمومی')
                            ->content(route('campaigns.yalda')),
                    ]),
                Forms\Components\Section::make('نوار اعلان بالای محتوا')
                    ->description('زیر هدر فروشگاه نمایش داده می‌شود.')
                    ->schema([
                        Forms\Components\Toggle::make('announcement_enabled')
                            ->label('نوار اعلان فعال باشد')
                            ->default(true)
                            ->inline(false),
                        Forms\Components\TextInput::make('announcement_text')
                            ->label('متن اعلان')
                            ->maxLength(200),
                        Forms\Components\TextInput::make('announcement_highlight')
                            ->label('بخش برجسته (طلایی)')
                            ->maxLength(120),
                    ])
                    ->columns(2),
                Forms\Components\Section::make('هیرو')
                    ->description('تصویر جداگانه ندارد؛ صحنهٔ تزئینی CSS نمایش داده می‌شود.')
                    ->schema([
                        Forms\Components\TextInput::make('season_label')
                            ->label('برچسب بالای عنوان')
                            ->maxLength(160)
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('hero_line_1')
                            ->label('خط اول عنوان')
                            ->maxLength(80),
                        Forms\Components\TextInput::make('hero_line_2_prefix')
                            ->label('خط دوم (قبل از کلمه برجسته)')
                            ->maxLength(80),
                        Forms\Components\TextInput::make('hero_line_2_highlight')
                            ->label('کلمه برجسته (طلایی)')
                            ->maxLength(40),
                        Forms\Components\Textarea::make('hero_intro')
                            ->label('متن توضیح')
                            ->rows(3)
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('hero_cta_primary')
                            ->label('دکمه اصلی')
                            ->maxLength(80),
                        Forms\Components\TextInput::make('hero_cta_secondary')
                            ->label('دکمه ثانویه (لینک فروشگاه)')
                            ->maxLength(80),
                        Forms\Components\TextInput::make('hero_note')
                            ->label('یادداشت پایین هیرو')
                            ->maxLength(120)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
                Forms\Components\Section::make('بخش محصولات')
                    ->schema([
                        Forms\Components\TextInput::make('offers_overline')
                            ->label('خط کوچک انگلیسی/تزئینی')
                            ->maxLength(80),
                        Forms\Components\TextInput::make('offers_title')
                            ->label('عنوان بخش محصولات')
                            ->required()
                            ->maxLength(160),
                        Forms\Components\TextInput::make('offers_subtitle')
                            ->label('زیرعنوان')
                            ->maxLength(200)
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('promo_title')
                            ->label('عنوان نوار فیلتر')
                            ->maxLength(120),
                        Forms\Components\TextInput::make('promo_subtitle')
                            ->label('زیرنویس نوار فیلتر')
                            ->maxLength(200)
                            ->columnSpanFull(),
                        Forms\Components\Textarea::make('meta_description')
                            ->label('توضیح متا (سئو)')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function save(YaldaSettingsService $yalda): void
    {
        $data = $this->form->getState();
        $yalda->saveFromAdminForm($data);

        CrudSuccessNotification::saved()
            ->title('ذخیره شد')
            ->body('تنظیمات صفحه یلدا به‌روز شد.')
            ->send();
    }
}