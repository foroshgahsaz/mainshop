<?php

namespace App\Filament\Support;

use App\Models\Order;
use App\Services\Order\OrderService;
use App\Support\AdminAccess;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Tables;

class OrderVoidForAccountingActions
{
    public static function tableVoidAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('voidForAccounting')
            ->label('باطل (مالی)')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->button()
            ->visible(fn (Order $record): bool => AdminAccess::canVoidOrderForAccountingInAdmin()
                && $record->canVoidForAccounting())
            ->requiresConfirmation()
            ->modalHeading('باطل‌سازی مالی')
            ->modalDescription('سفارش از لیست پردازش خارج می‌شود و در «باطل‌شده‌ها» (با پرداخت موفق) نمایش داده می‌شود. از انبار خارج نمی‌شود؛ پیامک به مشتری ارسال نمی‌شود.')
            ->form([
                Forms\Components\Textarea::make('reason')
                    ->label('دلیل (اختیاری)')
                    ->placeholder('مثلاً تست درگاه — بدون ارسال کالا')
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->action(function (Order $record, array $data): void {
                try {
                    $reason = isset($data['reason']) ? (string) $data['reason'] : null;
                    app(OrderService::class)->voidForAccounting($record, auth()->user(), $reason);
                    Notification::make()->title('سفارش باطل (مالی) شد')->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title('باطل‌سازی ممکن نیست')->body($e->getMessage())->danger()->send();
                }
            });
    }
}