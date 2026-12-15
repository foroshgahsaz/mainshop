<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\OrderDeleteActions;
use App\Filament\Support\OrderVoidForAccountingActions;
use App\Models\Order;
use App\Services\Order\OrderService;
use App\Support\AdminAccess;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListWarehouseProcessingOrders extends ListOrders
{
    protected static string $resource = OrderResource::class;

    protected static ?string $slug = 'warehouse-processing';

    protected static ?string $navigationLabel = 'پردازش انبار';

    public function mount(): void
    {
        parent::mount();

        $this->tableFilters = array_replace_recursive($this->tableFilters ?? [], [
            'status' => ['value' => Order::STATUS_WAREHOUSE_PROCESSING],
        ]);
    }

    protected function adminListTitle(): ?string
    {
        return 'پردازش انبار';
    }

    protected function adminListIcon(): ?string
    {
        return 'fa-warehouse';
    }

    public static function canAccess(array $parameters = []): bool
    {
        return AdminAccess::canAccessAdminResource(OrderResource::class);
    }

    public function table(Table $table): Table
    {
        $table = static::getResource()::table($table)
            ->modifyQueryUsing(
                fn (Builder $query): Builder => $query->where('orders.status', Order::STATUS_WAREHOUSE_PROCESSING)
            )
            ->defaultSort('created_at', 'desc');

        if (! AdminAccess::canExitWarehouseInAdmin()) {
            return $table;
        }

        return $table->actions([
            Tables\Actions\ViewAction::make()
                ->label('جزئیات')
                ->icon('heroicon-o-eye')
                ->color('primary')
                ->button()
                ->outlined(),
            OrderVoidForAccountingActions::tableVoidAction(),
            Tables\Actions\Action::make('exitWarehouse')
                ->label('خروج از انبار')
                ->icon('heroicon-o-truck')
                ->color('success')
                ->button()
                ->requiresConfirmation()
                ->modalHeading('خروج از انبار')
                ->modalDescription('وضعیت سفارش به «ارسال شده» تغییر می‌کند و در لیست خروجی‌ها نمایش داده می‌شود.')
                ->visible(fn (Order $record): bool => $record->canExitWarehouse())
                ->action(function (Order $record): void {
                    try {
                        app(OrderService::class)->exitWarehouseToShipped($record, auth()->user());
                        Notification::make()->title('خروج از انبار ثبت شد')->success()->send();
                    } catch (\RuntimeException $e) {
                        Notification::make()->title('خروج از انبار ممکن نیست')->body($e->getMessage())->danger()->send();
                    }
                }),
            Tables\Actions\RestoreAction::make()
                ->label('بازیابی')
                ->visible(fn (Order $record): bool => AdminAccess::isFullAdmin() && $record->trashed()),
            OrderDeleteActions::tableDeleteAction(),
        ]);
    }
}