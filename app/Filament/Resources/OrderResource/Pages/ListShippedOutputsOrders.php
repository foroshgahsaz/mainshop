<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Support\AdminAccess;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListShippedOutputsOrders extends ListOrders
{
    protected static string $resource = OrderResource::class;

    protected static ?string $slug = 'outputs';

    protected static ?string $navigationLabel = 'خروجی‌ها';

    public function mount(): void
    {
        parent::mount();

        $this->tableFilters = array_replace_recursive($this->tableFilters ?? [], [
            'status' => ['value' => Order::STATUS_SHIPPED],
        ]);
    }

    protected function adminListTitle(): ?string
    {
        return 'خروجی‌ها (خروج از انبار)';
    }

    protected function adminListIcon(): ?string
    {
        return 'fa-truck-ramp-box';
    }

    public static function canAccess(array $parameters = []): bool
    {
        return AdminAccess::canAccessAdminResource(OrderResource::class);
    }

    public function table(Table $table): Table
    {
        return static::getResource()::table($table)
            ->modifyQueryUsing(
                fn (Builder $query): Builder => $query
                    ->where('orders.status', Order::STATUS_SHIPPED)
                    ->orderByDesc('shipped_at')
                    ->orderByDesc('orders.id')
            );
    }
}