<?php

namespace App\Filament\Resources\PageResource\Pages;

use App\Filament\Resources\PageResource;
use Filament\Actions;
use App\Filament\Resources\Pages\Concerns\GuardsAdminEditLock;
use App\Filament\Resources\Pages\EditRecord;

class EditPage extends EditRecord
{
    use GuardsAdminEditLock;

    protected static string $resource = PageResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->acquireAdminEditLockForRecord();
    }

    protected function getHeaderActions(): array
    {
        return $this->mergeAdminEditLockHeaderActions([
            Actions\DeleteAction::make()->label('حذف'),
        ]);
    }
}
