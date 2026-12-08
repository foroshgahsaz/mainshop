<?php

namespace App\Filament\Representative\Resources\DraftOrderResource\Pages;

use App\Filament\Representative\Resources\DraftOrderResource;
use App\Models\Order;
use App\Rules\DarikMemberCode;
use App\Services\Representative\ProformaReservationRequestService;
use App\Services\Representative\RepresentativeDraftOrderService;
use App\Services\Payment\BetaInstallmentCatalog;
use App\Services\Payment\BetaOrderGatewayAudit;
use App\Services\Payment\BetaRepresentativeCashGateway;
use App\Services\Payment\BetaRepresentativeCheckoutService;
use App\Services\Payment\PaymentGatewayCatalog;
use App\Models\Payment;
use App\Services\Representative\RepresentativeBetaInlinePaymentService;
use App\Services\Representative\RepresentativeProformaPaymentService;
use App\Services\Representative\RepresentativeProformaSplitPayment;
use App\Support\ShopFormatter;
use App\Support\RialAmountInput;
use App\Support\ShopLabels;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

class ViewDraftOrder extends ViewRecord
{
    public string $cashPayAmount = '';

    public string $plannedCashEditRial = '';

    public ?int $plannedCashEdit = null;

    public bool $showDarikWalletModal = false;

    public string $darikMemberCodeDraft = '';

    /** @var 'credit'|'full'|'save'|null پس از تأیید مودال */
    public ?string $darikPayIntent = null;

    public bool $showBetaCheckoutModal = false;

    /** @var 'credit'|'full'|null */
    public ?string $betaPayIntent = null;

    public string $betaModalStep = 'inquiry';

    /** @var list<array{label: string, value: string}> */
    public array $betaInquiryRows = [];

    public ?int $betaInquiryAvailableRial = null;

    /** @var array<string, mixed>|null */
    public ?array $betaInquiryApi = null;

    public int $betaInstallments = 0;

    public string $betaStartMonth = '';

    /** @var array<string, string> */
    public array $betaStartMonthOptions = [];

    /** @var list<array{installments: int, label: string}> */
    public array $betaInstallmentOptions = [];

    public string $betaSaleAmountRial = '';

    public bool $betaInquiryLoading = false;

    public ?string $betaInquiryError = null;

    public ?int $betaPendingPaymentId = null;

    public string $betaOtpInput = '';

    public ?string $betaOtpError = null;

    public bool $betaOtpSent = false;

    protected static string $resource = DraftOrderResource::class;

    protected static string $layout = 'filament-panels::components.layout.representative';

    protected static string $view = 'filament.representative.pages.view-draft-order';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $order = $this->getRecord();

        if (! $order instanceof Order) {
            return;
        }

        app(RepresentativeDraftOrderService::class)->assertRepCanView($order, auth()->user());

        $this->syncPlannedCashEditFromOrder($order);

        $split = app(RepresentativeProformaSplitPayment::class);
        if ($order->canRepresentativePayProforma() && $split->usesSplitPlan($order)) {
            $remainCash = $split->remainingCashAmount($order);
            if ($remainCash > 0) {
                $this->cashPayAmount = RialAmountInput::formatRialFromToman($remainCash);
            }
        }

        if ($this->shouldAutoOpenDarikWalletModal($order)) {
            $this->openDarikWalletModal($order, 'credit');
        }
    }

    public function updatedPlannedCashEditRial(string $value): void
    {
        $this->plannedCashEditRial = RialAmountInput::sanitizeFormattedInput($value);
        $this->plannedCashEdit = $this->plannedCashEditRial === ''
            ? null
            : RialAmountInput::tomanFromInput($this->plannedCashEditRial);
    }

    public function updatedCashPayAmount(string $value): void
    {
        $this->cashPayAmount = RialAmountInput::sanitizeFormattedInput($value);
    }

    public function getTitle(): string|Htmlable
    {
        $order = $this->getRecord();

        return 'پیش‌فاکتور '.$order->tracking_code;
    }

    protected function getHeaderActions(): array
    {
        $order = $this->getRecord();

        $actions = [
            Actions\Action::make('downloadPdf')
                ->label('دانلود PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->url(fn (): string => route('representative.proforma.pdf', $order))
                ->openUrlInNewTab(),
        ];

        if ($order->canRepresentativePayProforma()) {
            $actions[] = Actions\Action::make('payProforma')
                ->label('پرداخت و رفتن به درگاه')
                ->icon('heroicon-o-credit-card')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('پرداخت پیش‌فاکتور')
                ->modalDescription(fn (): string => 'پرداخت برای مشتری '
                    .($order->user?->name ?? '—')
                    .' از درگاه '
                    .ShopLabels::paymentMethod($order->payment_method)
                    .' انجام می‌شود.')
                ->action(fn () => $this->payProformaFromPage(app(RepresentativeProformaPaymentService::class)));
        }

        return $actions;
    }

    public function openDarikWalletModal(Order $order, string $intent): void
    {
        $this->darikMemberCodeDraft = (string) ($order->user?->darik_member_code ?? '');
        $this->darikPayIntent = $intent;
        $this->showDarikWalletModal = true;
        $this->resetValidation(['darikMemberCodeDraft']);
    }

    public function cancelDarikWalletModal(): void
    {
        $this->showDarikWalletModal = false;
        $this->darikPayIntent = null;
        $this->resetValidation(['darikMemberCodeDraft']);
    }

    public function confirmDarikWalletModal(): void
    {
        $this->validate(
            [
                'darikMemberCodeDraft' => ['required', 'string', new DarikMemberCode],
            ],
            [
                'darikMemberCodeDraft.required' => 'شناسه کیف پول داریک را وارد کنید.',
            ]
        );

        $order = $this->getRecord()->fresh(['user']);
        $normalized = DarikMemberCode::normalize($this->darikMemberCodeDraft);

        $customer = $order->user;
        if ($customer && $customer->darik_member_code !== $normalized) {
            $customer->update(['darik_member_code' => $normalized]);
        }

        $intent = $this->darikPayIntent;
        $this->showDarikWalletModal = false;
        $this->darikPayIntent = null;
        $this->resetValidation(['darikMemberCodeDraft']);

        $payments = app(RepresentativeProformaPaymentService::class);

        try {
            if ($intent === 'credit') {
                $this->executePayCreditPortion($payments);
            } elseif ($intent === 'full') {
                $this->executePayProformaFromPage($payments);
            } else {
                Notification::make()
                    ->title('شناسه داریک ذخیره شد')
                    ->body('برای مشتری '.$customer?->name.' ثبت شد. اکنون می‌توانید پرداخت اعتبار را بزنید.')
                    ->success()
                    ->send();
            }
        } catch (\Throwable $e) {
            Notification::make()
                ->title('خطا در اتصال به درگاه')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }

        $this->record = $order->fresh(['payments', 'user', 'freightCarrier']);
    }

    public function requestReReservation(ProformaReservationRequestService $requests): void
    {
        $representative = auth()->user();

        if ($representative === null) {
            return;
        }

        try {
            $requests->request($this->getRecord()->fresh(), $representative);

            Notification::make()
                ->title('درخواست رزرو مجدد ثبت شد')
                ->body('درخواست برای بنکدار ارسال شد. پس از تأیید، امکان پرداخت فعال می‌شود.')
                ->success()
                ->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->title('ثبت درخواست ممکن نیست')
                ->body(collect($e->errors())->flatten()->first())
                ->danger()
                ->send();
        }

        $this->record = $this->getRecord()->fresh();
    }

    public function payProformaFromPage(RepresentativeProformaPaymentService $payments): void
    {
        $order = $this->getRecord()->fresh(['payments', 'user']);

        if ($this->shouldCollectBetaCheckoutBeforeFullGatewayPay($order)) {
            $this->openBetaCheckoutModal($order, 'full');

            return;
        }

        if ($this->shouldCollectDarikWalletBeforeFullGatewayPay($order)) {
            $this->openDarikWalletModal($order, 'full');

            return;
        }

        $this->executePayProformaFromPage($payments);
    }

    public function payCashPortion(RepresentativeProformaPaymentService $payments): void
    {
        $representative = auth()->user();

        if ($representative === null) {
            return;
        }

        $order = $this->getRecord()->fresh(['payments']);
        $split = app(RepresentativeProformaSplitPayment::class);
        $amount = RialAmountInput::tomanFromInput($this->cashPayAmount) ?? 0;

        if ($amount <= 0) {
            $amount = $split->remainingCashAmount($order);
        }

        if ($amount <= 0) {
            Notification::make()->title('مانده نقدی برای پرداخت وجود ندارد')->warning()->send();

            return;
        }

        $remaining = $split->usesSplitPlan($order)
            ? $split->remainingCashAmount($order)
            : $order->remainingAmount();
        if ($amount > $remaining) {
            $amount = $remaining;
        }

        try {
            $url = $payments->initiateCashPayment($order, $representative, $amount);
            $this->redirect($url, navigate: false);
        } catch (\Throwable $e) {
            Notification::make()
                ->title('خطا در اتصال به درگاه نقدی')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function payCreditPortion(RepresentativeProformaPaymentService $payments): void
    {
        $order = $this->getRecord()->fresh(['payments', 'user']);

        if ($this->shouldCollectBetaCheckoutBeforeCreditPay($order)) {
            $this->openBetaCheckoutModal($order, 'credit');

            return;
        }

        if ($this->shouldCollectDarikWalletBeforeCreditPay($order)) {
            $this->openDarikWalletModal($order, 'credit');

            return;
        }

        $this->executePayCreditPortion($payments);
    }

    protected function executePayProformaFromPage(RepresentativeProformaPaymentService $payments): void
    {
        $order = $this->getRecord();
        $representative = auth()->user();

        if ($representative === null) {
            return;
        }

        try {
            $url = $payments->initiateGatewayPayment($order->fresh(['payments', 'user']), $representative);
            $this->redirect($url, navigate: false);
        } catch (\Throwable $e) {
            Notification::make()
                ->title('خطا در اتصال به درگاه')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    protected function executePayCreditPortion(RepresentativeProformaPaymentService $payments): void
    {
        $representative = auth()->user();

        if ($representative === null) {
            return;
        }

        $order = $this->getRecord()->fresh(['payments', 'user']);
        $split = app(RepresentativeProformaSplitPayment::class);
        $amount = $split->remainingCreditAmount($order);

        if ($amount <= 0) {
            Notification::make()->title('سهم اعتباری تسویه شده است')->warning()->send();

            return;
        }

        try {
            $url = $payments->initiateCreditPayment($order, $representative, $amount);
            $this->redirect($url, navigate: false);
        } catch (\Throwable $e) {
            Notification::make()
                ->title('خطا در اتصال به درگاه اعتباری')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    protected function customerHasValidDarikCode(Order $order): bool
    {
        $code = DarikMemberCode::normalize($order->user?->darik_member_code ?? '');

        return (bool) preg_match('/^5892\d{12}$/', $code);
    }

    protected function orderCreditGatewayIsDarik(Order $order): bool
    {
        return (string) $order->payment_method === 'darik';
    }

    protected function orderCreditGatewayIsBeta(Order $order): bool
    {
        return (string) $order->payment_method === 'beta';
    }

    public function openBetaCheckoutModal(Order $order, string $intent): void
    {
        $checkout = app(BetaRepresentativeCheckoutService::class);
        $installments = app(BetaInstallmentCatalog::class);

        try {
            $checkout->nationalCodeFromOrder($order);
        } catch (\Throwable $e) {
            Notification::make()->title('کد ملی مشتری')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->betaPayIntent = $intent;
        $this->betaModalStep = 'inquiry';
        $this->betaInquiryError = null;
        $this->betaInquiryRows = [];
        $this->betaInquiryAvailableRial = null;
        $this->betaInquiryApi = null;
        $this->betaInstallments = 0;
        $this->betaStartMonth = '';
        $this->betaInstallmentOptions = $installments->enabledOptions();
        $this->betaInquiryLoading = false;

        $this->applyBetaStartMonths($checkout->startMonthOptions($order));

        $split = app(RepresentativeProformaSplitPayment::class);
        $remainingCredit = $split->usesSplitPlan($order)
            ? $split->remainingCreditAmount($order)
            : $order->remainingAmount();
        $this->betaSaleAmountRial = $checkout->formatRialDefaultForOrder($order, $remainingCredit, null);

        $this->betaPendingPaymentId = null;
        $this->betaOtpInput = '';
        $this->betaOtpError = null;
        $this->betaOtpSent = false;

        $this->showBetaCheckoutModal = true;
        $this->resetValidation(['betaInstallments', 'betaStartMonth', 'betaSaleAmountRial', 'betaOtpInput']);
    }

    public function cancelBetaCheckoutModal(): void
    {
        $representative = auth()->user();
        if ($representative !== null && $this->betaPendingPaymentId !== null) {
            $pending = Payment::query()->find($this->betaPendingPaymentId);
            if ($pending instanceof Payment) {
                app(RepresentativeBetaInlinePaymentService::class)->cancelPending($pending, $representative);
            }
        }

        $this->showBetaCheckoutModal = false;
        $this->betaPayIntent = null;
        $this->betaModalStep = 'inquiry';
        $this->betaInquiryLoading = false;
        $this->betaPendingPaymentId = null;
        $this->betaOtpInput = '';
        $this->betaOtpError = null;
        $this->betaOtpSent = false;
        $this->resetValidation(['betaInstallments', 'betaStartMonth', 'betaSaleAmountRial', 'betaOtpInput']);
        $this->record = $this->getRecord()->fresh(['payments', 'user', 'freightCarrier']);
    }

    public function runBetaInquiry(BetaRepresentativeCheckoutService $checkout): void
    {
        $this->betaInquiryLoading = true;
        $this->betaInquiryError = null;

        $order = $this->getRecord()->fresh(['user']);
        $split = app(RepresentativeProformaSplitPayment::class);
        $remainingCredit = $split->usesSplitPlan($order)
            ? $split->remainingCreditAmount($order)
            : $order->remainingAmount();

        try {
            $result = $checkout->inquireForOrder($order);
            $this->betaInquiryRows = $result['presentation']['rows'];
            $this->betaInquiryAvailableRial = $result['presentation']['available_rial'];
            $this->betaInquiryApi = $result['api'];
            $this->betaModalStep = 'configure';
            $this->betaSaleAmountRial = $checkout->formatRialDefaultForOrder(
                $order,
                $remainingCredit,
                $this->betaInquiryAvailableRial,
            );

            $this->applyBetaStartMonths($checkout->startMonthOptions($order));
            if ((int) $this->betaInstallments < 1 && $this->betaInstallmentOptions !== []) {
                $this->betaInstallments = (int) ($this->betaInstallmentOptions[0]['installments'] ?? 0);
            }
        } catch (\Throwable $e) {
            $this->betaInquiryError = $e->getMessage();
        } finally {
            $this->betaInquiryLoading = false;
        }
    }

    public function reloadBetaStartMonths(BetaRepresentativeCheckoutService $checkout): void
    {
        $order = $this->getRecord()->fresh(['user']);
        $this->applyBetaStartMonths($checkout->startMonthOptions($order));
        $this->betaInquiryError = $this->betaStartMonthOptions === []
            ? 'ماه شروع اقساط از بانک دریافت نشد. دوباره تلاش کنید.'
            : null;
    }

    /**
     * @param  array<string, string>  $options
     */
    protected function applyBetaStartMonths(array $options): void
    {
        $this->betaStartMonthOptions = $options;

        if ($options === []) {
            $this->betaStartMonth = '';

            return;
        }

        if ($this->betaStartMonth === '' || ! array_key_exists($this->betaStartMonth, $options)) {
            $this->betaStartMonth = (string) array_key_first($options);
        }
    }

    public function confirmBetaCheckoutModal(BetaRepresentativeCheckoutService $checkout): void
    {
        $betaInline = app(RepresentativeBetaInlinePaymentService::class);
        if ($this->betaModalStep === 'inquiry') {
            Notification::make()->title('ابتدا استعلام اعتبار را بزنید')->warning()->send();

            return;
        }

        $this->validate(
            [
                'betaInstallments' => ['required', 'integer', 'min:1', 'max:36'],
                'betaStartMonth' => ['required', 'string', 'max:32'],
                'betaSaleAmountRial' => ['required', 'string'],
            ],
            [
                'betaInstallments.required' => 'تعداد اقساط را انتخاب کنید.',
                'betaStartMonth.required' => 'ماه شروع را انتخاب کنید.',
                'betaSaleAmountRial.required' => 'مبلغ فروش اعتباری (ریال) را وارد کنید.',
            ]
        );

        $representative = auth()->user();
        if ($representative === null) {
            return;
        }

        $order = $this->getRecord()->fresh(['payments', 'user', 'creditPlan']);
        $split = app(RepresentativeProformaSplitPayment::class);
        $remainingCredit = $split->usesSplitPlan($order)
            ? $split->remainingCreditAmount($order)
            : $order->remainingAmount();

        $saleRialDigits = preg_replace('/\D/u', '', $this->betaSaleAmountRial) ?? '';
        $saleRial = $saleRialDigits !== '' ? (int) $saleRialDigits : 0;
        $saleRial = $checkout->clampSaleAmountRial($saleRial, $remainingCredit, $this->betaInquiryAvailableRial);
        $this->betaSaleAmountRial = number_format($saleRial);

        try {
            $plan = $checkout->planCheckout($order, $remainingCredit, [
                'number_of_installments' => $this->betaInstallments,
                'start_date_year_month' => $this->betaStartMonth,
                'sale_amount_rial' => $saleRial,
            ], $this->betaInquiryAvailableRial);
        } catch (\Throwable $e) {
            Notification::make()->title('تنظیمات بتا')->body($e->getMessage())->danger()->send();

            return;
        }

        app(BetaOrderGatewayAudit::class)->record($order->fresh(), 'proforma_checkout_confirm', [
            'installments' => $this->betaInstallments,
            'start_month' => $this->betaStartMonth,
            'sale_amount_rial' => $saleRial,
            'inquiry_available_rial' => $this->betaInquiryAvailableRial,
            'intent' => $this->betaPayIntent,
            'plan' => $plan,
        ], is_array($this->betaInquiryApi) ? $this->betaInquiryApi : []);

        $intent = $this->betaPayIntent;
        $inquiryApi = $this->betaInquiryApi;

        if ($plan['needs_cash_remainder']) {
            $this->cancelBetaCheckoutModal();
            $checkout->applySplitForCashRemainder($order, $plan['credit_toman'], $plan['cash_gateway']);
            $cashLabel = app(PaymentGatewayCatalog::class)->definition($plan['cash_gateway'])['label'] ?? $plan['cash_gateway'];

            Notification::make()
                ->title('سقف اعتبار بتا کمتر از مانده سفارش است')
                ->body('سهم اعتبار: '.ShopFormatter::money($plan['credit_toman'])
                    .' — مابقی نقدی ('.$cashLabel.'): '.ShopFormatter::money($plan['cash_remain_toman'])
                    .'. ابتدا مابقی نقدی را پرداخت کنید.')
                ->warning()
                ->send();

            $this->record = $order->fresh(['payments', 'user', 'freightCarrier']);
            $this->syncPlannedCashEditFromOrder($order->fresh(['payments', 'user', 'freightCarrier', 'creditPlan']));
            $this->cashPayAmount = RialAmountInput::formatRialFromToman($plan['cash_remain_toman']);

            return;
        }

        try {
            $amount = $plan['credit_toman'];

            $payment = $betaInline->createPendingBetaPayment(
                $order->fresh(['payments', 'user']),
                $representative,
                $amount,
                $plan['payment_beta_state'],
                $inquiryApi,
            );

            $betaInline->sendSaleOtp($payment->fresh());

            $this->betaPendingPaymentId = $payment->id;
            $this->betaModalStep = 'otp';
            $this->betaOtpSent = true;
            $this->betaOtpError = null;
            $this->betaOtpInput = '';

            Notification::make()
                ->title('رمز یکبارمصرف ارسال شد')
                ->body('رمز برای موبایل مشتری در سیستم بتا پیامک شد؛ از مشتری بگیرید و در همین پنجره وارد کنید.')
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('خطا در اتصال به بتا')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }

        $this->record = $order->fresh(['payments', 'user', 'freightCarrier']);
    }

    public function resendBetaOtpModal(): void
    {
        $betaInline = app(RepresentativeBetaInlinePaymentService::class);
        if ($this->betaPendingPaymentId === null) {
            return;
        }

        $payment = Payment::query()->find($this->betaPendingPaymentId);

        if (! $payment instanceof Payment) {
            return;
        }

        try {
            $betaInline->sendSaleOtp($payment);
            $this->betaOtpError = null;
            Notification::make()->title('رمز مجدداً ارسال شد')->success()->send();
        } catch (\Throwable $e) {
            $this->betaOtpError = $e->getMessage();
        }
    }

    public function submitBetaOtpModal(): void
    {
        $betaInline = app(RepresentativeBetaInlinePaymentService::class);
        $this->validate(
            [
                'betaOtpInput' => ['required', 'string', 'min:4', 'max:12'],
            ],
            [
                'betaOtpInput.required' => 'رمز یکبارمصرف را وارد کنید.',
            ]
        );

        $representative = auth()->user();
        if ($representative === null || $this->betaPendingPaymentId === null) {
            return;
        }

        $payment = Payment::query()->find($this->betaPendingPaymentId);

        if (! $payment instanceof Payment) {
            Notification::make()->title('پرداخت یافت نشد')->danger()->send();

            return;
        }

        $otp = \App\Support\BetaOtpInput::normalize($this->betaOtpInput);

        try {
            $betaInline->verifyOtp($payment, $representative, $otp);
        } catch (\Throwable $e) {
            $this->betaOtpError = $e->getMessage();

            return;
        }

        $this->showBetaCheckoutModal = false;
        $this->betaModalStep = 'inquiry';
        $this->betaPendingPaymentId = null;
        $this->betaOtpInput = '';
        $this->betaOtpError = null;
        $this->betaOtpSent = false;

        Notification::make()
            ->title('پرداخت اعتباری بتا ثبت شد')
            ->success()
            ->send();

        $this->record = $this->getRecord()->fresh(['payments', 'user', 'freightCarrier', 'creditPlan']);
    }

    protected function shouldCollectBetaCheckoutBeforeCreditPay(Order $order): bool
    {
        if (! $order->canRepresentativePayProforma()) {
            return false;
        }

        return $this->orderCreditGatewayIsBeta($order);
    }

    protected function shouldCollectBetaCheckoutBeforeFullGatewayPay(Order $order): bool
    {
        if (! $order->canRepresentativePayProforma()) {
            return false;
        }

        $split = app(RepresentativeProformaSplitPayment::class);

        if ($split->usesSplitPlan($order) && $split->remainingCashAmount($order) > 0) {
            return false;
        }

        if ($split->usesSplitPlan($order) && $split->remainingCreditAmount($order) <= 0) {
            return false;
        }

        return $this->orderCreditGatewayIsBeta($order);
    }

    protected function shouldCollectDarikWalletBeforeCreditPay(Order $order): bool
    {
        if (! $order->canRepresentativePayProforma()) {
            return false;
        }

        if (! $this->orderCreditGatewayIsDarik($order)) {
            return false;
        }

        return ! $this->customerHasValidDarikCode($order);
    }

    protected function shouldCollectDarikWalletBeforeFullGatewayPay(Order $order): bool
    {
        if (! $order->canRepresentativePayProforma()) {
            return false;
        }

        $split = app(RepresentativeProformaSplitPayment::class);

        if ($split->usesSplitPlan($order) && $split->remainingCashAmount($order) > 0) {
            return false;
        }

        if ($split->usesSplitPlan($order) && $split->remainingCreditAmount($order) <= 0) {
            return false;
        }

        return $this->shouldCollectDarikWalletBeforeCreditPay($order);
    }

    protected function shouldAutoOpenDarikWalletModal(Order $order): bool
    {
        if (! $this->shouldCollectDarikWalletBeforeCreditPay($order)) {
            return false;
        }

        $split = app(RepresentativeProformaSplitPayment::class);

        if ($split->usesSplitPlan($order) && $split->remainingCashAmount($order) > 0) {
            return false;
        }

        return $split->remainingCreditAmount($order) > 0 || ! $split->usesSplitPlan($order);
    }

    public function saveSplitPaymentPlan(RepresentativeDraftOrderService $drafts): void
    {
        $order = $this->getRecord()->fresh(['payments']);

        if ($order->payments()->where('status', \App\Models\Payment::STATUS_SUCCESS)->exists()) {
            Notification::make()
                ->title('تغییر طرح پرداخت ممکن نیست')
                ->body('پس از اولین پرداخت موفق، طرح اعتبار/نقد قابل ویرایش نیست.')
                ->warning()
                ->send();

            return;
        }

        $cash = $this->plannedCashEditRial === ''
            ? 0
            : (int) (RialAmountInput::tomanFromInput($this->plannedCashEditRial) ?? 0);
        $final = (int) $order->final_amount;

        try {
            \App\Support\OrderProformaSplitColumns::ensureAvailable();

            $split = app(RepresentativeProformaSplitPayment::class);
            $plan = $order->creditPlan;

            if ($cash > 0 && $cash < $final) {
                $credit = $final - $cash;
                $split->assertPlanAmounts($final, $credit);
                $cashGw = $order->proforma_cash_gateway
                    ?: $plan?->cash_gateway
                    ?: app(BetaRepresentativeCashGateway::class)->resolve($order)
                    ?: $split->cashGateway($order);
                $payload = [
                    'proforma_planned_credit_amount' => $credit,
                    'proforma_cash_gateway' => $cashGw,
                ];
                if ($plan?->credit_gateway) {
                    $payload['payment_method'] = (string) $plan->credit_gateway;
                }
                $order->update($payload);
            } else {
                $payload = [
                    'proforma_planned_credit_amount' => null,
                    'proforma_cash_gateway' => null,
                ];
                if ($cash >= $final && $order->creditPlan?->cash_gateway) {
                    $payload['payment_method'] = (string) $order->creditPlan->cash_gateway;
                } elseif ($plan?->credit_gateway) {
                    $payload['payment_method'] = (string) $plan->credit_gateway;
                }
                $order->update($payload);
            }

            Notification::make()->title('طرح پرداخت ذخیره شد')->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('خطا')->body($e->getMessage())->danger()->send();
        }

        $this->record = $order->fresh(['payments', 'user', 'freightCarrier']);
    }

    private function syncPlannedCashEditFromOrder(Order $order): void
    {
        $split = app(RepresentativeProformaSplitPayment::class);
        $final = (int) $order->final_amount;

        if ($split->usesSplitPlan($order)) {
            $cash = (int) $split->plannedCashAmount($order);
            $this->plannedCashEdit = $cash > 0 ? $cash : null;
            $this->plannedCashEditRial = $cash > 0
                ? RialAmountInput::formatRialFromToman($cash)
                : '';

            return;
        }

        $this->plannedCashEdit = null;
        $this->plannedCashEditRial = '';

        if ($order->creditPlan?->isCashOnlyCheckout() && $final > 0) {
            $this->plannedCashEdit = $final;
            $this->plannedCashEditRial = RialAmountInput::formatRialFromToman($final);
        }
    }
}