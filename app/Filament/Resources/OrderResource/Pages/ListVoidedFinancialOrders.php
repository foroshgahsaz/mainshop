<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\Payment;
use App\Support\AdminAccess;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListVoidedFinancialOrders extends ListOrders
{
    protected static string $resource = OrderResource::class;

    protected static ?string $slug = 'voided-financial';

    protected static ?string $navigationLabel = 'باطل‌شده‌ها';

    public function mount(): void
    {
        parent::mount();

        $this->tableFilters = array_replace_recursive($this->tableFilters ?? [], [
            'status' => ['value' => Order::STATUS_CANCELED],
            'has_successful_payment' => ['value' => true],
        ]);
    }

    protected function adminListTitle(): ?string
    {
        return 'باطل‌شده‌ها (پرداخت موفق)';
    }

    protected function adminListIcon(): ?string
    {
        return 'fa-ban';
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
                    ->where('orders.status', Order::STATUS_CANCELED)
                    ->whereHas(
                        'payments',
                        fn (Builder $paymentQuery): Builder => $paymentQuery->where('status', Payment::STATUS_SUCCESS),
                    )
            )
            ->defaultSort('updated_at', 'desc');
    }
}