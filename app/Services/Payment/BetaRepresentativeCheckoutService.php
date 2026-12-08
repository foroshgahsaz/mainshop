<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\Payment;
use App\Rules\IranianNationalCode;
use App\Services\Settings\SettingsService;
use App\Support\OrderProformaSplitColumns;
use App\Support\RialAmountInput;
use RuntimeException;

class BetaRepresentativeCheckoutService
{
    public function __construct(
        protected BetaApiClient $api,
        protected BetaInstallmentCatalog $installments,
        protected BetaInquiryDataPresenter $presenter,
        protected SettingsService $settings,
        protected BetaRepresentativeCashGateway $cashGateway,
        protected BetaOrderGatewayAudit $audit,
    ) {}

    /**
     * @return array{
     *     presentation: array{rows: list<array{label: string, value: string}>, available_rial: ?int, raw: array<string, mixed>},
     *     api: array<string, mixed>
     * }
     */
    public function inquireForOrder(Order $order): array
    {
        $nationalCode = $this->nationalCodeFromOrder($order);
        $config = $this->settings->beta();

        [$response, $data] = $this->api->creditInquiry($config, $nationalCode);
        $this->api->assertBusinessSuccess($response, $data, 'استعلام اعتبار بتا ناموفق بود.');

        $this->audit->record($order, 'inquiry', ['national_code' => $nationalCode], $data);

        $order->loadMissing('user');

        return [
            'presentation' => $this->presenter->present($data, $order->user?->phone),
            'api' => $data,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function startMonthOptions(?Order $order = null): array
    {
        $config = $this->settings->beta();
        $data = [];
        $options = [];

        try {
            [, $data] = $this->api->getDateValidate($config);
            $options = $this->api->normalizeStartMonthOptions($data);
        } catch (\Throwable $e) {
            $data = ['error' => $e->getMessage()];
        }

        if ($options === []) {
            $options = $this->api->fallbackStartMonthOptions();
            $data['_used_jalali_fallback'] = true;
        }

        if ($order !== null) {
            $this->audit->record($order, 'date_validate', [], $data);
        }

        return $options;
    }

    /**
     * @param  array{
     *     number_of_installments: int,
     *     start_date_year_month: string,
     *     sale_amount_rial?: int|null
     * }  $choices
     * @return array{
     *     needs_cash_remainder: bool,
     *     credit_toman: int,
     *     cash_remain_toman: int,
     *     cash_gateway: string,
     *     payment_beta_state: array<string, mixed>
     * }
     */
    public function planCheckout(Order $order, int $remainingCreditTomans, array $choices, ?int $inquiryAvailableRial): array
    {
        $installments = (int) ($choices['number_of_installments'] ?? 0);
        $startMonth = trim((string) ($choices['start_date_year_month'] ?? ''));

        if (! $this->installments->isAllowedInstallmentCount($installments)) {
            throw new RuntimeException('تعداد اقساط انتخاب‌شده در تنظیمات بتا فعال نیست.');
        }

        if ($startMonth === '') {
            throw new RuntimeException('ماه شروع اقساط را انتخاب کنید.');
        }

        $remainingRial = max(0, $remainingCreditTomans) * 10;
        $saleRial = isset($choices['sale_amount_rial']) && (int) $choices['sale_amount_rial'] > 0
            ? (int) $choices['sale_amount_rial']
            : $remainingRial;

        if ($inquiryAvailableRial !== null && $inquiryAvailableRial > 0) {
            $saleRial = min($saleRial, $inquiryAvailableRial);
        }

        if ($saleRial <= 0) {
            throw new RuntimeException('مبلغ فروش اعتباری بتا معتبر نیست.');
        }

        $creditToman = (int) floor($saleRial / 10);
        $gatewayAmountRial = $creditToman * 10;
        $needsCash = $creditToman < $remainingCreditTomans;
        $cashRemain = $needsCash ? max(0, $remainingCreditTomans - $creditToman) : 0;
        $cashGw = $this->cashGateway->resolve($order);

        $nationalCode = $this->nationalCodeFromOrder($order);

        return [
            'needs_cash_remainder' => $needsCash,
            'credit_toman' => $creditToman,
            'cash_remain_toman' => $cashRemain,
            'cash_gateway' => $cashGw,
            'payment_beta_state' => [
                'national_code' => $nationalCode,
                'gateway_amount' => $gatewayAmountRial,
                'number_of_installments' => $installments,
                'start_date_year_month' => $startMonth,
                'otp_sent' => false,
                'checkout_confirmed' => true,
                'inquiry_available_rial' => $inquiryAvailableRial,
            ],
        ];
    }

    public function applySplitForCashRemainder(Order $order, int $creditToman, string $cashGateway): void
    {
        OrderProformaSplitColumns::ensureAvailable();

        $order->update([
            'proforma_planned_credit_amount' => $creditToman,
            'proforma_cash_gateway' => $cashGateway,
            'payment_method' => 'beta',
        ]);
    }

    public function attachStateToPayment(Payment $payment, array $betaState, ?array $inquiryApi = null): void
    {
        $existing = is_array($payment->raw_response) ? $payment->raw_response : [];

        if ($inquiryApi !== null) {
            $betaState['inquiry'] = $inquiryApi;
        }

        $payment->update([
            'raw_response' => array_merge($existing, ['beta' => $betaState]),
        ]);
    }

    public function nationalCodeFromOrder(Order $order): string
    {
        $order->loadMissing('user');
        $nationalCode = IranianNationalCode::normalize((string) ($order->user?->national_code ?? ''));

        if ($nationalCode === '' || strlen($nationalCode) !== 10) {
            throw new RuntimeException('کد ملی مشتری برای بتا الزامی است. در پروفایل مشتری ثبت کنید.');
        }

        return $nationalCode;
    }

    public function formatRialDefaultForOrder(Order $order, int $remainingCreditTomans, ?int $availableRial): string
    {
        return number_format($this->maxSaleAmountRial($remainingCreditTomans, $availableRial));
    }

    public function maxSaleAmountRial(int $remainingCreditTomans, ?int $inquiryAvailableRial): int
    {
        $max = max(0, $remainingCreditTomans) * 10;
        if ($inquiryAvailableRial !== null && $inquiryAvailableRial > 0) {
            $max = min($max, $inquiryAvailableRial);
        }

        return $max;
    }

    public function clampSaleAmountRial(int $saleRial, int $remainingCreditTomans, ?int $inquiryAvailableRial): int
    {
        $max = $this->maxSaleAmountRial($remainingCreditTomans, $inquiryAvailableRial);

        return min(max(0, $saleRial), $max);
    }
}