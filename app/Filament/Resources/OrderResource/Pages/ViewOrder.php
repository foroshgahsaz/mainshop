<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\OrderDeleteActions;
use App\Models\FreightCarrier;
use App\Models\OrderNote;
use App\Services\Order\OrderActivityLogger;
use App\Services\Order\OrderAdminCouponService;
use App\Services\Order\OrderService;
use App\Services\Order\ShopOrderAdminService;
use App\Models\Payment;
use App\Services\Payment\DigiPayRefundService;
use App\Services\Payment\PaymentGatewayCatalog;
use App\Services\Representative\RepresentativeBetaInlinePaymentService;
use App\Services\Representative\RepresentativeOrderAdminService;
use App\Services\Representative\RepresentativeProformaService;
use App\Support\AdminAccess;
use App\Support\Order\OrderItemLinePricing;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected static string $view = 'filament.orders.view-order';

    public string $newNote = '';

    public string $newNoteType = OrderNote::TYPE_PRIVATE;

    public string $editStatus = '';

    public string $editTracking = '';

    public ?int $editFreightCarrierId = null;

    public string $editPaymentGateway = 'zarinpal';

    /** @var array<int, int> */
    public array $editItemQuantities = [];

    /** @var array<int, string> */
    public array $editItemDiscountTypes = [];

    /** @var array<int, int> */
    public array $editItemDiscountValues = [];

    /** @var list<array{id: int|null, kind: string, title: string, amount: int|string}> */
    public array $editInvoiceLines = [];

    public bool $showInvoiceLineModal = false;

    public ?int $invoiceLineModalIndex = null;

    public string $modalInvoiceLineKind = 'fee';

    public string $modalInvoiceLineTitle = '';

    public string $modalInvoiceLineAmount = '';

    public bool $showItemDiscountModal = false;

    public ?int $itemDiscountModalItemId = null;

    public string $modalItemDiscountType = 'none';

    public int $modalItemDiscountValue = 0;

    public string $editReceiverName = '';

    public string $editReceiverPhone = '';

    public string $editAddressProvince = '';

    public string $editAddressCity = '';

    public string $editAddressText = '';

    public string $editPostalCode = '';

    public string $adminCouponCode = '';

    public string $accountingVoidReason = '';

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->syncFormFields();
        $this->refreshRecord();
    }

    protected function getHeaderActions(): array
    {
        $actions = [
            Actions\Action::make('back')
                ->label('لیست سفارش‌ها')
                ->icon('heroicon-o-arrow-right')
                ->url(OrderResource::getUrl('index'))
                ->color('gray'),
        ];

        $order = $this->record;
        if ($this->canDownloadSalesInvoicePdf()) {
            $actions[] = Actions\Action::make('downloadSalesInvoicePdf')
                ->label($order->isProforma() ? 'PDF پیش‌فاکتور (مشتری)' : 'PDF فاکتور (مشتری)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->url(fn (): string => route('representative.proforma.pdf', $order))
                ->openUrlInNewTab();
            $actions[] = Actions\Action::make('downloadFinancialSalesInvoicePdf')
                ->label($order->isProforma() ? 'PDF پیش‌فاکتور (مالی)' : 'PDF فاکتور (مالی)')
                ->icon('heroicon-o-document-chart-bar')
                ->color('gray')
                ->url(fn (): string => route('representative.proforma.pdf', ['order' => $order, 'financial' => 1]))
                ->openUrlInNewTab();
        }

        if (AdminAccess::canManageShopInAdmin() && ($betaPending = $this->betaPaymentEligibleForCancel()) !== null) {
            $actions[] = Actions\Action::make('betaCancelPending')
                ->label('لغو درخواست بتا')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('لغو درخواست اعتباری بتا')
                ->modalDescription('پرداخت در انتظار بتا (قبل از ثبت نهایی consume) لغو می‌شود. طبق یکپارچه‌سازی فعلی، API جداگانه‌ای برای عودت پس از ثبت فروش در بتا فراخوانی نمی‌شود.')
                ->action(function () use ($betaPending): void {
                    $staff = auth()->user();
                    if ($staff === null) {
                        return;
                    }

                    try {
                        app(RepresentativeBetaInlinePaymentService::class)->cancelPendingByStaff(
                            $betaPending->fresh(),
                            $staff,
                        );
                        $this->refreshRecord();
                        Notification::make()->title('درخواست بتا لغو شد')->success()->send();
                    } catch (\RuntimeException $e) {
                        Notification::make()->title('لغو بتا ناموفق')->body($e->getMessage())->danger()->send();
                    }
                });
        }

        if (AdminAccess::canManageShopInAdmin() && ($digipayPayment = $this->digipayPaymentEligibleForRefund()) !== null) {
            $actions[] = Actions\Action::make('digipayRefund')
                ->label('لغو دیجی‌پی')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('لغو / عودت پرداخت دیجی‌پی')
                ->modalDescription('درخواست عودت وجه به API دیجی‌پی (refunds) ارسال می‌شود. وضعیت پرداخت به «مسترد شده» تغییر می‌کند. در صورت نبود پرداخت موفق دیگر، سفارش می‌تواند به «در انتظار» برگردد.')
                ->action(function (DigiPayRefundService $refunds) use ($digipayPayment): void {
                    try {
                        $refunds->refund($digipayPayment);
                        $this->refreshRecord();
                        Notification::make()->title('درخواست لغو دیجی‌پی ثبت شد')->success()->send();
                    } catch (\RuntimeException $e) {
                        Notification::make()->title('لغو دیجی‌پی ناموفق')->body($e->getMessage())->danger()->send();
                    }
                });
        }

        if (AdminAccess::canAdvanceOrderToWarehouseInAdmin() && $order->canAdvanceToWarehouseProcessing()) {
            $actions[] = Actions\Action::make('confirmWarehouseProcessing')
                ->label('تأیید پرداخت — پردازش انبار')
                ->icon('heroicon-o-building-storefront')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('انتقال به پردازش انبار')
                ->modalDescription('وضعیت سفارش به «پردازش انبار» تغییر می‌کند و در صورت فعال بودن قالب، پیامک به مشتری ارسال می‌شود.')
                ->action(fn () => $this->advanceOrderToWarehouse());
        }

        if (AdminAccess::canExitWarehouseInAdmin() && $order->canExitWarehouse()) {
            $actions[] = Actions\Action::make('exitWarehouse')
                ->label('خروج از انبار')
                ->icon('heroicon-o-truck')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('خروج از انبار')
                ->modalDescription('وضعیت به «ارسال شده» تغییر می‌کند؛ سفارش در منوی «خروجی‌ها» دیده می‌شود و تغییر در تاریخچه ثبت می‌شود.')
                ->action(fn () => $this->exitWarehouseToShipped());
        }

        if (AdminAccess::canVoidOrderForAccountingInAdmin() && $order->canVoidForAccounting()) {
            $actions[] = Actions\Action::make('voidForAccounting')
                ->label('باطل (مالی)')
                ->icon('heroicon-o-no-symbol')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('باطل‌سازی مالی')
                ->modalDescription('سفارش از صف پردازش خارج می‌شود و در «باطل‌شده‌ها» نمایش داده می‌شود. از انبار خارج نمی‌شود و پیامک لغو به مشتری ارسال نمی‌شود.')
                ->form([
                    Forms\Components\Textarea::make('reason')
                        ->label('دلیل (اختیاری)')
                        ->maxLength(500)
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    $this->voidOrderForAccounting(isset($data['reason']) ? (string) $data['reason'] : null);
                });
        }

        $actions[] = OrderDeleteActions::pageDeleteAction();

        if ($order->isProforma() && $order->hasActiveStockReservation()) {
            $actions[] = Actions\Action::make('extendProformaReservation')
                ->label('تمدید رزرو موجودی')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('مهلت رزرو موجودی این پیش‌فاکتور تمدید می‌شود.')
                ->action(function () use ($order): void {
                    $minutes = (int) config('shop.representative.proforma_reservation_extend_minutes', 1440);
                    app(RepresentativeProformaService::class)->extendReservation(
                        $order->fresh(),
                        $minutes,
                        auth()->user(),
                    );
                    $this->refreshRecord();
                    Notification::make()->title('مهلت رزرو تمدید شد')->success()->send();
                });
        }

        return $actions;
    }

    public function getTitle(): string
    {
        return 'سفارش #'.$this->record->tracking_code;
    }

    protected function betaPaymentEligibleForCancel(): ?Payment
    {
        if (! $this->record->relationLoaded('payments')) {
            $this->record->load('payments');
        }

        return RepresentativeBetaInlinePaymentService::findCancelablePendingPayment($this->record);
    }

    protected function digipayPaymentEligibleForRefund(): ?Payment
    {
        if (! $this->record->relationLoaded('payments')) {
            $this->record->load('payments');
        }

        return $this->record->payments
            ->where('gateway', 'digipay')
            ->where('status', Payment::STATUS_SUCCESS)
            ->sortByDesc('id')
            ->first();
    }

    public function addNote(OrderActivityLogger $logger): void
    {
        if (! AdminAccess::canAddOrderNotesInAdmin()) {
            return;
        }

        $rules = [
            'newNote' => ['required', 'string', 'max:2000'],
        ];

        if (AdminAccess::isAccountantOnly()) {
            $this->newNoteType = OrderNote::TYPE_PRIVATE;
            $rules['newNoteType'] = ['required', 'in:private'];
        } else {
            $rules['newNoteType'] = ['required', 'in:private,customer'];
        }

        $this->validate($rules);

        $logger->byUser($this->record, auth()->user(), trim($this->newNote), $this->newNoteType);
        $this->newNote = '';
        $this->refreshRecord();

        Notification::make()->title('یادداشت ثبت شد')->success()->send();
    }

    public function advanceOrderToWarehouse(): void
    {
        if (! AdminAccess::canAdvanceOrderToWarehouseInAdmin()) {
            return;
        }

        try {
            app(OrderService::class)->advanceToWarehouseProcessing($this->record->fresh(), auth()->user());
            $this->refreshRecord();
            $this->syncFormFields();
            Notification::make()->title('سفارش به پردازش انبار منتقل شد')->success()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title('انتقال ممکن نیست')->body($e->getMessage())->danger()->send();
        }
    }

    public function exitWarehouseToShipped(): void
    {
        if (! AdminAccess::canExitWarehouseInAdmin()) {
            return;
        }

        try {
            $tracking = trim($this->editTracking) !== '' ? trim($this->editTracking) : null;
            app(OrderService::class)->exitWarehouseToShipped($this->record->fresh(), auth()->user(), $tracking);
            $this->refreshRecord();
            $this->syncFormFields();
            Notification::make()->title('خروج از انبار ثبت شد')->success()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title('خروج از انبار ممکن نیست')->body($e->getMessage())->danger()->send();
        }
    }

    public function voidOrderForAccounting(?string $reason = null): void
    {
        if (! AdminAccess::canVoidOrderForAccountingInAdmin()) {
            return;
        }

        try {
            app(OrderService::class)->voidForAccounting($this->record->fresh(), auth()->user(), $reason);
            $this->refreshRecord();
            $this->syncFormFields();
            Notification::make()->title('سفارش باطل (مالی) شد')->success()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title('باطل‌سازی ممکن نیست')->body($e->getMessage())->danger()->send();
        }
    }

    public function saveOrderMeta(OrderService $orders): void
    {
        if (AdminAccess::isAccountantOnly()) {
            Notification::make()
                ->title('فقط پردازش انبار')
                ->body('از دکمه «تأیید پرداخت — پردازش انبار» در بالای صفحه استفاده کنید.')
                ->warning()
                ->send();

            return;
        }

        if (! AdminAccess::canEditOrdersInAdmin()) {
            return;
        }

        $this->validate([
            'editStatus' => ['required', 'string'],
            'editTracking' => ['nullable', 'string', 'max:100'],
        ]);

        $order = $this->record;
        $actor = auth()->user();

        if ($this->editStatus !== $order->status) {
            $order = $orders->updateStatus($order, $this->editStatus, $actor);
        }

        $currentTracking = (string) ($order->shipping_tracking_code ?? '');
        if ($this->editTracking !== $currentTracking) {
            $order = $orders->updateTracking($order, $this->editTracking ?: null, $actor);
        }

        $order = $order->fresh();

        if (
            $order->isRepresentativeOrder()
            && ($order->isDraft() || $order->isProforma())
        ) {
            app(RepresentativeOrderAdminService::class)->updateFulfillment(
                $order,
                $this->editFreightCarrierId,
                $this->editPaymentGateway,
                $actor,
            );
        }

        $this->refreshRecord();
        $this->syncFormFields();

        Notification::make()->title('سفارش به‌روزرسانی شد')->success()->send();
    }

    public function saveProformaItems(RepresentativeOrderAdminService $admin): void
    {
        $this->persistProformaItemsToDatabase($admin);

        Notification::make()->title('اقلام پیش‌فاکتور به‌روزرسانی شد')->success()->send();
    }

    public function saveInvoiceLines(RepresentativeOrderAdminService $admin): void
    {
        $this->persistInvoiceLinesToDatabase($admin);
    }

    protected function persistProformaItemsToDatabase(?RepresentativeOrderAdminService $admin = null): void
    {
        if (! $this->canAdminEditProforma) {
            throw ValidationException::withMessages([
                'order' => 'در حال حاضر ویرایش اقلام پیش‌فاکتور مجاز نیست.',
            ]);
        }

        $this->validate([
            'editItemQuantities' => ['required', 'array'],
            'editItemQuantities.*' => ['required', 'integer', 'min:1', 'max:999'],
            'editItemDiscountTypes' => ['required', 'array'],
            'editItemDiscountValues' => ['required', 'array'],
        ]);

        ($admin ?? app(RepresentativeOrderAdminService::class))->syncProformaItems(
            $this->record->fresh(['items']),
            $this->editItemQuantities,
            $this->editItemDiscountTypes,
            $this->editItemDiscountValues,
            auth()->user(),
        );

        $this->refreshRecord();
        $this->syncFormFields();
    }

    protected function persistInvoiceLinesToDatabase(?RepresentativeOrderAdminService $admin = null): void
    {
        if (! $this->canAdminEditProforma && ! $this->canAdminEditShopInvoiceLines) {
            throw ValidationException::withMessages([
                'order' => 'در حال حاضر ویرایش ردیف‌های فاکتور مجاز نیست.',
            ]);
        }

        if ($this->canAdminEditShopInvoiceLines) {
            app(ShopOrderAdminService::class)->syncInvoiceLines(
                $this->record->fresh(['invoiceLines']),
                $this->editInvoiceLines,
                auth()->user(),
            );
        } else {
            ($admin ?? app(RepresentativeOrderAdminService::class))->syncInvoiceLines(
                $this->record->fresh(['invoiceLines']),
                $this->editInvoiceLines,
                auth()->user(),
            );
        }

        $this->refreshRecord();
        $this->syncFormFields();

        Notification::make()->title('ردیف‌های فاکتور ذخیره شد')->success()->send();
    }

    public function saveDeliveryAddress(ShopOrderAdminService $shopAdmin): void
    {
        if (! $this->canAdminEditShopDeliveryAddress) {
            throw ValidationException::withMessages([
                'address' => 'ویرایش آدرس برای این سفارش مجاز نیست.',
            ]);
        }

        $shopAdmin->updateDeliveryAddress($this->record, [
            'receiver_name' => $this->editReceiverName,
            'receiver_phone' => $this->editReceiverPhone,
            'province' => $this->editAddressProvince,
            'city' => $this->editAddressCity,
            'address' => $this->editAddressText,
            'postal_code' => $this->editPostalCode,
        ], auth()->user());

        $this->refreshRecord();
        $this->syncFormFields();

        Notification::make()->title('آدرس تحویل ذخیره شد')->success()->send();
    }

    public function openInvoiceLineModal(?int $index = null): void
    {
        $this->invoiceLineModalIndex = $index;

        if ($index !== null && isset($this->editInvoiceLines[$index])) {
            $line = $this->editInvoiceLines[$index];
            $this->modalInvoiceLineKind = (string) $line['kind'];
            $this->modalInvoiceLineTitle = (string) $line['title'];
            $this->modalInvoiceLineAmount = (string) $line['amount'];
        } else {
            $this->modalInvoiceLineKind = 'fee';
            $this->modalInvoiceLineTitle = '';
            $this->modalInvoiceLineAmount = '';
        }

        $this->showInvoiceLineModal = true;
    }

    public function closeInvoiceLineModal(): void
    {
        $this->showInvoiceLineModal = false;
        $this->invoiceLineModalIndex = null;
    }

    public function confirmInvoiceLineModal(): void
    {
        $this->validate([
            'modalInvoiceLineKind' => ['required', 'in:fee,order_discount'],
            'modalInvoiceLineTitle' => ['required', 'string', 'max:200'],
            'modalInvoiceLineAmount' => ['required', 'integer', 'min:1'],
        ], [], [
            'modalInvoiceLineKind' => 'نوع',
            'modalInvoiceLineTitle' => 'شرح',
            'modalInvoiceLineAmount' => 'مبلغ',
        ]);

        $payload = [
            'id' => $this->invoiceLineModalIndex !== null
                ? ($this->editInvoiceLines[$this->invoiceLineModalIndex]['id'] ?? null)
                : null,
            'kind' => $this->modalInvoiceLineKind,
            'title' => trim($this->modalInvoiceLineTitle),
            'amount' => (int) $this->modalInvoiceLineAmount,
        ];

        if ($this->invoiceLineModalIndex !== null) {
            $this->editInvoiceLines[$this->invoiceLineModalIndex] = $payload;
        } else {
            $this->editInvoiceLines[] = $payload;
        }

        $this->closeInvoiceLineModal();

        $this->persistInvoiceLinesToDatabase();
    }

    public function openItemDiscountModal(int $itemId): void
    {
        $this->itemDiscountModalItemId = $itemId;
        $this->modalItemDiscountType = (string) ($this->editItemDiscountTypes[$itemId] ?? 'none');
        $this->modalItemDiscountValue = (int) ($this->editItemDiscountValues[$itemId] ?? 0);
        $this->showItemDiscountModal = true;
    }

    public function closeItemDiscountModal(): void
    {
        $this->showItemDiscountModal = false;
        $this->itemDiscountModalItemId = null;
    }

    public function confirmItemDiscountModal(): void
    {
        if ($this->itemDiscountModalItemId === null) {
            return;
        }

        $this->validate([
            'modalItemDiscountType' => ['required', 'in:none,fixed,percent'],
            'modalItemDiscountValue' => ['required', 'integer', 'min:0'],
        ]);

        $type = $this->modalItemDiscountType;
        $value = (int) $this->modalItemDiscountValue;

        if ($type === 'none') {
            $value = 0;
        } elseif ($type === 'percent' && ($value < 1 || $value > 100)) {
            throw ValidationException::withMessages([
                'modalItemDiscountValue' => 'درصد تخفیف باید بین ۱ تا ۱۰۰ باشد.',
            ]);
        } elseif ($type === 'fixed' && $value < 1) {
            throw ValidationException::withMessages([
                'modalItemDiscountValue' => 'مبلغ تخفیف باید بزرگ‌تر از صفر باشد.',
            ]);
        }

        $itemId = $this->itemDiscountModalItemId;
        $this->editItemDiscountTypes[$itemId] = $type;
        $this->editItemDiscountValues[$itemId] = $value;

        $this->closeItemDiscountModal();

        $this->persistProformaItemsToDatabase();

        Notification::make()->title('تخفیف ردیف ذخیره شد')->success()->send();
    }

    public function previewItemLineTotal(int $itemId): int
    {
        $item = $this->record->items->firstWhere('id', $itemId);

        if ($item === null) {
            return 0;
        }

        $preview = $item->replicate();
        $preview->quantity = (int) ($this->editItemQuantities[$itemId] ?? $item->quantity);
        $preview->line_discount_type = (string) ($this->editItemDiscountTypes[$itemId] ?? $item->line_discount_type ?? OrderItemLinePricing::DISCOUNT_NONE);
        $preview->line_discount_value = (int) ($this->editItemDiscountValues[$itemId] ?? $item->line_discount_value ?? 0);

        return OrderItemLinePricing::netAmount($preview);
    }

    public function removeInvoiceLineRow(int $index): void
    {
        if (! array_key_exists($index, $this->editInvoiceLines)) {
            return;
        }

        unset($this->editInvoiceLines[$index]);
        $this->editInvoiceLines = array_values($this->editInvoiceLines);

        $this->persistInvoiceLinesToDatabase();
    }

    public function getCanAdminEditProformaProperty(): bool
    {
        $order = $this->record;

        return AdminAccess::canEditOrdersInAdmin()
            && $order->isRepresentativeOrder()
            && $order->isProforma()
            && ! $order->isPaid();
    }

    public function getCanAdminEditShopInvoiceLinesProperty(): bool
    {
        return AdminAccess::canEditOrdersInAdmin()
            && $this->record->canAdminAdjustShopOrderDetails();
    }

    public function getCanAdminEditShopDeliveryAddressProperty(): bool
    {
        return $this->getCanAdminEditShopInvoiceLinesProperty();
    }

    public function getCanAdminEditCouponProperty(): bool
    {
        $order = $this->record;

        return AdminAccess::canEditOrdersInAdmin()
            && $order->isRepresentativeOrder()
            && ($order->isDraft() || $order->isProforma())
            && ! $order->hasSuccessfulPayment();
    }

    public function applyAdminCoupon(OrderAdminCouponService $coupons): void
    {
        if (! $this->canAdminEditCoupon) {
            return;
        }

        $actor = auth()->user();
        if ($actor === null) {
            return;
        }

        try {
            $coupons->apply($this->record->fresh(['coupon', 'items', 'invoiceLines', 'user']), trim($this->adminCouponCode), $actor);
            $this->refreshRecord();
            $this->syncFormFields();
            Notification::make()->title('کد تخفیف اعمال شد')->success()->send();
        } catch (ValidationException $e) {
            throw $e;
        }
    }

    public function removeAdminCoupon(OrderAdminCouponService $coupons): void
    {
        if (! $this->canAdminEditCoupon) {
            return;
        }

        $actor = auth()->user();
        if ($actor === null) {
            return;
        }

        $coupons->remove($this->record->fresh(['coupon']), $actor);
        $this->adminCouponCode = '';
        $this->refreshRecord();
        $this->syncFormFields();
        Notification::make()->title('کد تخفیف حذف شد')->success()->send();
    }

    protected function syncFormFields(): void
    {
        $this->editStatus = $this->record->status;
        $this->editTracking = (string) ($this->record->shipping_tracking_code ?? '');
        $this->editFreightCarrierId = $this->record->freight_carrier_id;
        $enabled = app(PaymentGatewayCatalog::class)->enabledNames();
        $this->editPaymentGateway = (string) ($this->record->payment_method ?: ($enabled[0] ?? 'zarinpal'));

        $this->editItemQuantities = [];
        $this->editItemDiscountTypes = [];
        $this->editItemDiscountValues = [];

        foreach ($this->record->items as $item) {
            $this->editItemQuantities[$item->id] = (int) $item->quantity;
            $this->editItemDiscountTypes[$item->id] = (string) ($item->line_discount_type ?? 'none');
            $this->editItemDiscountValues[$item->id] = (int) ($item->line_discount_value ?? 0);
        }

        $this->editInvoiceLines = $this->record->invoiceLines
            ->map(fn ($line) => [
                'id' => $line->id,
                'kind' => $line->kind,
                'title' => $line->title,
                'amount' => $line->amount,
            ])
            ->values()
            ->all();

        $this->adminCouponCode = (string) ($this->record->coupon?->code ?? '');

        if ($this->record->address) {
            $this->editReceiverName = (string) $this->record->address->receiver_name;
            $this->editReceiverPhone = (string) $this->record->address->receiver_phone;
            $this->editAddressProvince = (string) $this->record->address->province;
            $this->editAddressCity = (string) $this->record->address->city;
            $this->editAddressText = (string) $this->record->address->address;
            $this->editPostalCode = (string) $this->record->address->postal_code;
        }
    }

    /** @return Collection<int, FreightCarrier> */
    public function getFreightCarrierOptionsProperty()
    {
        return FreightCarrier::query()
            ->with(['province', 'city'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /** @return list<array<string, mixed>> */
    public function getPaymentGatewayOptionsProperty(): array
    {
        return app(PaymentGatewayCatalog::class)->enabled();
    }

    protected function canDownloadSalesInvoicePdf(): bool
    {
        if (! AdminAccess::isFullAdmin()
            && ! AdminAccess::isSalesManagerOnly()
            && ! AdminAccess::isBankdarOnly()
            && ! AdminAccess::isAccountantOnly()
        ) {
            return false;
        }

        return $this->record->items->isNotEmpty();
    }

    protected function refreshRecord(): void
    {
        $this->record = $this->record->fresh([
            'user',
            'address',
            'items.product',
            'items.variant',
            'shippingMethod',
            'freightCarrier.province',
            'freightCarrier.city',
            'coupon',
            'payments.paidByRepresentative',
            'payments.user',
            'payments.notes.author',
            'notes.author',
            'invoiceLines',
        ]);
    }
}
