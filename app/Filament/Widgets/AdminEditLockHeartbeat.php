<?php

namespace App\Filament\Widgets;

use App\Services\Admin\AdminRecordEditLockService;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;

class AdminEditLockHeartbeat extends Widget
{
    protected static string $view = 'filament.widgets.admin-edit-lock-heartbeat';

    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public ?Model $record = null;

    public function refreshAdminEditLockHeartbeat(AdminRecordEditLockService $locks): void
    {
        if (! $this->record instanceof Model) {
            return;
        }

        if (! $locks->heartbeat($this->record)) {
            $this->dispatch('admin-edit-lock-lost');
        }
    }
}