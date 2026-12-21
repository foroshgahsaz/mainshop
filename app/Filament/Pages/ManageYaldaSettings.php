<?php

namespace App\Filament\Pages;

use App\Filament\Support\CrudSuccessNotification;
use App\Filament\Support\ShopMediaPicker;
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
                Forms\Components\Section::make('هیرو و متن‌ها')
                    ->schema([
                        Forms\Components\TextInput::make('badge_text')
                            ->label('برچسب کوچک بالای عنوان')
                            ->maxLength(80),
                        Forms\Components\TextInput::make('hero_title')
                            ->label('عنوان اصلی')
                            ->required()
                            ->maxLength(160),
                        Forms\Components\Textarea::make('hero_intro')
                            ->label('متن توضیح')
                            ->rows(3)
                            ->columnSpanFull(),
                        ShopMediaPicker::image('hero_image', 'campaigns/yalda', 'تصویر هیرو (اختیاری)')
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('cta_label')
                            ->label('متن دکمه اسکرول به محصولات')
                            ->maxLength(80),
                        Forms\Components\Textarea::make('meta_description')
                            ->label('توضیح متا (سئو)')
                            ->rows(2)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
                Forms\Components\Section::make('فیلترهای محصول')
                    ->description('درصد تخفیف از قیمت و sale_price محصول محاسبه می‌شود. بازه‌ها و چیپ‌های حداقل درصد در کد ثابت‌اند (۵–۹٪ تا ۴۰٪+ و چیپ‌های ۱۰، ۲۰، ۳۰، ۵۰).')
                    ->schema([
                        Forms\Components\Placeholder::make('filter_hint')
                            ->label('')
                            ->content('دسته‌بندی‌های فیلتر فقط دسته‌هایی را نشان می‌دهند که حداقل یک محصول فعال با تخفیف دارند.'),
                    ]),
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