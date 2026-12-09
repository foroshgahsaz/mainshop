<?php

namespace App\Filament\Resources\PostResource\Pages;

use App\Filament\Resources\PostResource;
use Filament\Actions;
use App\Filament\Resources\Pages\Concerns\GuardsAdminEditLock;
use App\Filament\Resources\Pages\EditRecord;

class EditPost extends EditRecord
{
    use GuardsAdminEditLock;

    protected static string $resource = PostResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->acquireAdminEditLockForRecord();
    }

    protected function getHeaderActions(): array
    {
        return $this->mergeAdminEditLockHeaderActions([
            Actions\DeleteAction::make(),
        ]);
    }
}
