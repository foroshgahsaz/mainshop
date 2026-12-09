<?php

namespace App\Filament\Resources\Pages\Concerns;

use App\Filament\Widgets\AdminEditLockHeartbeat;
use App\Models\User;
use App\Services\Admin\AdminRecordEditLockService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Livewire\Attributes\On;

trait GuardsAdminEditLock
{
    public bool $adminEditLockActive = false;

    protected function acquireAdminEditLockForRecord(): void
    {
        $record = $this->getRecord();
        $service = app(AdminRecordEditLockService::class);
        $result = $service->acquire($record);

        if ($result->acquired) {
            $this->adminEditLockActive = true;

            return;
        }

        $holder = $service->holderLabel($result->heldBy instanceof User ? $result->heldBy : null);

        Notification::make()
            ->title('در حال ویرایش توسط کاربر دیگر')
            ->body("«{$holder}» هم‌اکنون این مورد را ویرایش می‌کند. تا خروج او یا پایان نشست قفل (حدود ".(int) ($service->ttlSeconds() / 60).' دقیقه بدون فعالیت)، ویرایش برای شما باز نمی‌شود.')
            ->warning()
            ->persistent()
            ->send();

        $this->redirect($this->getResource()::getUrl('index'));
    }

    /** @return array<class-string> */
    protected function getFooterWidgets(): array
    {
        $parent = method_exists(parent::class, 'getFooterWidgets')
            ? parent::getFooterWidgets()
            : [];

        if ($this->adminEditLockActive) {
            $parent[] = AdminEditLockHeartbeat::make([
                'record' => $this->getRecord(),
            ]);
        }

        return $parent;
    }

    /**
     * @param  array<\Filament\Actions\Action|\Filament\Actions\ActionGroup>  $actions
     * @return array<\Filament\Actions\Action|\Filament\Actions\ActionGroup>
     */
    protected function mergeAdminEditLockHeaderActions(array $actions): array
    {
        if ($this->adminEditLockActive) {
            $actions[] = Action::make('releaseEditLock')
                ->label('خروج و آزادسازی قفل')
                ->color('gray')
                ->action(function () {
                    app(AdminRecordEditLockService::class)->release($this->getRecord());
                    $this->adminEditLockActive = false;

                    Notification::make()
                        ->title('قفل ویرایش آزاد شد')
                        ->success()
                        ->send();

                    $this->redirect($this->getResource()::getUrl('index'));
                });
        }

        return $actions;
    }

    public function getSubheading(): ?string
    {
        $base = parent::getSubheading();

        if (! $this->adminEditLockActive) {
            return $base;
        }

        $hint = 'قفل ویرایش شما فعال است — کاربر دیگر تا آزادسازی یا توقف فعالیت نمی‌تواند همزمان ویرایش کند.';

        return $base ? $base.' · '.$hint : $hint;
    }

    protected function beforeSave(): void
    {
        if ($this->adminEditLockActive) {
            app(AdminRecordEditLockService::class)->assertHeldByCurrentUser($this->getRecord());
        }

        if (method_exists(parent::class, 'beforeSave')) {
            parent::beforeSave();
        }
    }

    #[On('admin-edit-lock-lost')]
    public function onAdminEditLockLost(): void
    {
        if (! $this->adminEditLockActive) {
            return;
        }

        $this->adminEditLockActive = false;

        Notification::make()
            ->title('قفل ویرایش از دست رفت')
            ->body('نشست ویرایش منقضی شد یا کاربر دیگری قفل را گرفته است.')
            ->danger()
            ->send();

        $this->redirect($this->getResource()::getUrl('index'));
    }
}