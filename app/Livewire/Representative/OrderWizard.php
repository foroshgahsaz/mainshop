<?php

namespace App\Livewire\Representative;

use App\Filament\Representative\Resources\DraftOrderResource;
use App\Models\FreightCarrier;
use App\Models\Order;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CreditPlan;
use App\Models\Product;
use App\Models\ProductFamily;
use App\Models\ProductPlant;
use App\Models\ProductTemplate;
use App\Models\User;
use App\Rules\DarikMemberCode;
use App\Services\Media\DisplayImageService;
use App\Services\Payment\BetaInstallmentCatalog;
use App\Services\Payment\BetaOrderGatewayAudit;
use App\Services\Payment\BetaRepresentativeCashGateway;
use App\Services\Payment\BetaRepresentativeCheckoutService;
use App\Services\Payment\PaymentGatewayCatalog;
use App\Services\Representative\RepresentativeCatalogLookup;
use App\Services\Representative\RepresentativeCategoryCatalogLookup;
use App\Services\Representative\RepresentativeDraftCouponService;
use App\Services\Representative\RepresentativeDraftOrderService;
use App\Services\Representative\RepresentativeProformaPaymentService;
use App\Services\Representative\RepresentativeProformaService;
use App\Support\RialAmountInput;
use App\Support\ShopFormatter;
use App\Support\ShopMedia;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class OrderWizard extends Component
{
    use WithPagination;

    #[Url(as: 'order')]
    public ?int $orderId = null;

    public string $step = 'customer';

    public ?int $customerId = null;

    public ?int $familyId = null;

    public ?int $plantId = null;

    public ?int $brandId = null;

    public ?int $templateId = null;

    public ?int $categoryBrowseParentId = null;

    public ?int $categoryLeafId = null;

    /** @var list<int> */
    public array $categoryPath = [];

    public string $productSearch = '';

    public int $quantity = 1;

    /** @var array<int, int> */
    public array $lineQuantities = [];

    public ?int $freightCarrierId = null;

    /** طرح پرداخت از ادمین (`credit_plans`) — درگاه نقدی/اعتباری از روی طرح می‌آید */
    public ?int $creditPlanId = null;

    public string $paymentGateway = '';

    /** سهم اعتبار (تومان) — از روی مبلغ نقدی محاسبه می‌شود */
    public ?int $plannedCreditAmount = null;

    /** @deprecated UI uses plannedCashRial */
    public string $plannedCreditRial = '';

    /** مبلغ نقدی (تومان) که نماینده در ویزارد وارد می‌کند */
    public ?int $plannedCashAmount = null;

    public string $plannedCashRial = '';

    /** مبلغ پرداخت نقدی اول (ریال) — پس از ثبت پیش‌فاکتور به درگاه می‌رود */
    public string $cashPayRial = '';

    public string $cashGateway = '';

    public string $couponCode = '';

    public bool $showProductImagesModal = false;

    public string $productImagesModalTitle = '';

    /** @var list<array{thumb: string, full: string}> */
    public array $productImagesModalItems = [];

    public bool $showDarikWalletModal = false;

    public string $darikMemberCodeDraft = '';

    public bool $showBetaCheckoutModal = false;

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

    public bool $betaCheckoutConfigured = false;

    public ?string $betaInquiryError = null;

    public function mount(): void
    {
        if ($this->orderId === null) {
            return;
        }

        $order = $this->findOwnedRepresentativeOrder();

        if ($order === null) {
            $this->orderId = null;

            return;
        }

        if ($order->isProforma()) {
            // Nested Livewire cannot $this->redirect() during mount (500 Redirector).
            $this->orderId = null;

            return;
        }

        $this->customerId = $order->user_id;
        $filters = $order->catalog_filters ?? [];
        $this->familyId = $filters['family_id'] ?? null;
        $this->plantId = $filters['plant_id'] ?? null;
        $this->brandId = $filters['brand_id'] ?? null;
        $this->templateId = $filters['template_id'] ?? null;
        $this->categoryPath = array_values(array_map(
            intval(...),
            is_array($filters['category_path'] ?? null) ? $filters['category_path'] : [],
        ));
        $this->categoryLeafId = isset($filters['category_id']) ? (int) $filters['category_id'] : null;
        $this->categoryBrowseParentId = $this->categoryPath !== []
            ? (int) $this->categoryPath[array_key_last($this->categoryPath)]
            : null;
        $hasItems = $order->items()->exists();
        if ($hasItems) {
            $this->step = 'review';
        } elseif ($this->usesCategoryCatalog()) {
            $this->step = $this->categoryLeafId !== null ? 'product' : 'category';
        } else {
            $this->step = 'family';
        }
        $this->normalizeStepForCatalog();

        if ($hasItems) {
            $this->refreshDraftLineItems();
            $this->syncLineQuantitiesFromOrder();
            $this->syncFulfillmentFromOrder();
        }
    }

    public function updatedProductSearch(): void
    {
        $this->resetPage();
    }

    public function selectCustomer(int $customerId): void
    {
        $representative = auth()->user();
        $customer = User::query()
            ->whereKey($customerId)
            ->where('created_by_representative_id', $representative?->id)
            ->firstOrFail();

        $order = app(RepresentativeDraftOrderService::class)->createDraft($representative, $customer);

        $this->orderId = $order->id;
        $this->customerId = $customer->id;
        $this->step = $this->usesCategoryCatalog() ? 'category' : 'family';
    }

    public function selectCategory(int $categoryId): void
    {
        $lookup = app(RepresentativeCategoryCatalogLookup::class);

        if ($lookup->shouldDrillIntoCategory($categoryId)) {
            $this->categoryPath[] = $categoryId;
            $this->categoryBrowseParentId = $categoryId;
            $this->categoryLeafId = null;
            $this->brandId = null;
            $this->step = 'category';
        } else {
            $this->categoryPath[] = $categoryId;
            $this->categoryLeafId = $categoryId;
            $this->categoryBrowseParentId = $categoryId;
            $this->brandId = null;
            $this->productSearch = '';
            $this->resetPage();
            $this->step = 'product';
        }

        $this->persistFilters();
    }

    public function goBackInCategory(): void
    {
        if ($this->categoryPath === []) {
            $this->step = 'category';
            $this->categoryBrowseParentId = null;

            return;
        }

        array_pop($this->categoryPath);
        $this->categoryBrowseParentId = $this->categoryPath !== []
            ? (int) $this->categoryPath[array_key_last($this->categoryPath)]
            : null;
        $this->categoryLeafId = null;
        $this->brandId = null;
        $this->step = 'category';
        $this->persistFilters();
    }

    public function selectProductBrand(?int $brandId): void
    {
        $this->brandId = $brandId;
        $this->resetPage();
        $this->persistFilters();
    }

    public function selectFamily(int $familyId): void
    {
        $this->familyId = $familyId;
        $this->plantId = null;
        $this->brandId = null;
        $this->templateId = null;
        $this->persistFilters();
        $lookup = app(RepresentativeCatalogLookup::class);
        $this->step = $lookup->familyHasPlants($familyId) ? 'plant' : 'brand';
    }

    public function selectPlant(int $plantId): void
    {
        $this->plantId = $plantId;
        $this->brandId = null;
        $this->templateId = null;
        $this->persistFilters();
        $this->step = 'brand';
    }

    public function selectBrand(int $brandId): void
    {
        $this->brandId = $brandId;
        $this->templateId = null;
        $this->persistFilters();
        $lookup = app(RepresentativeCatalogLookup::class);
        $this->step = $lookup->brandHasTemplates((int) $this->familyId, $this->plantId, $brandId)
            ? 'template'
            : 'product';
    }

    public function selectTemplate(int $templateId): void
    {
        $this->templateId = $templateId;
        $this->persistFilters();
        $this->productSearch = '';
        $this->resetPage();
        $this->step = 'product';
    }

    public function addProduct(int $productId): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

        $product = Product::query()->findOrFail($productId);

        app(RepresentativeDraftOrderService::class)->addProduct($order, $product, $this->quantity);
        $this->quantity = 1;
        $this->step = 'review';
        unset($this->draftOrder);
        $this->syncLineQuantitiesFromOrder();
        $this->syncFulfillmentFromOrder();
    }

    public function openProductImages(int $productId): void
    {
        $query = Product::query()
            ->with(['images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('position')])
            ->whereKey($productId);

        if ($this->familyId && $this->brandId) {
            $query->where('product_family_id', $this->familyId)->where('brand_id', $this->brandId);
            if ($this->plantId !== null) {
                $query->where('product_plant_id', $this->plantId);
            } else {
                $query->whereNull('product_plant_id');
            }
            if ($this->templateId !== null) {
                $query->where('product_template_id', $this->templateId);
            } else {
                $query->whereNull('product_template_id');
            }
        }

        $product = $query->first();

        if ($product === null) {
            return;
        }

        $this->productImagesModalTitle = $product->name;
        $this->productImagesModalItems = $this->mapProductImageItems($product);
        $this->showProductImagesModal = true;
    }

    public function productListImageUrl(Product $product): ?string
    {
        $path = $product->primary_image_path;

        if (! is_string($path) || $path === '') {
            return null;
        }

        $displayImages = app(DisplayImageService::class);

        return $displayImages->url('rep_product_card', $path) ?? ShopMedia::url($path);
    }

    /**
     * @return list<array{thumb: string, full: string}>
     */
    private function mapProductImageItems(Product $product): array
    {
        $displayImages = app(DisplayImageService::class);

        return $product->images
            ->map(function ($image) use ($displayImages) {
                $path = (string) $image->image;
                $full = ShopMedia::url($path);

                if ($full === null || $full === '') {
                    return null;
                }

                $thumb = $displayImages->url('rep_gallery', $path) ?? $full;

                return [
                    'thumb' => $thumb,
                    'full' => $full,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function closeProductImagesModal(): void
    {
        $this->showProductImagesModal = false;
        $this->productImagesModalTitle = '';
        $this->productImagesModalItems = [];

        $this->dispatch('rep-product-images-modal-closed');
    }

    public function removeItem(int $itemId): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

        app(RepresentativeDraftOrderService::class)->removeItem($order, $itemId);
        unset($this->lineQuantities[$itemId]);
        unset($this->draftOrder);
        $this->syncLineQuantitiesFromOrder();
    }

    public function incrementLineQuantity(int $itemId): void
    {
        $current = (int) ($this->lineQuantities[$itemId] ?? 1);
        if ($current < 999) {
            $this->lineQuantities[$itemId] = $current + 1;
        }
    }

    public function decrementLineQuantity(int $itemId): void
    {
        $current = (int) ($this->lineQuantities[$itemId] ?? 1);
        if ($current > 1) {
            $this->lineQuantities[$itemId] = $current - 1;
        }
    }

    public function refreshReviewTotals(): void
    {
        if (! $this->persistLineQuantities() || ! $this->persistFulfillment()) {
            return;
        }

        Notification::make()
            ->title('محاسبات به‌روزرسانی شد')
            ->success()
            ->send();
    }

    public function applyCoupon(): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

        $this->resetErrorBag('coupon_code');

        try {
            app(RepresentativeDraftCouponService::class)->apply(
                $order,
                $this->couponCode,
                $this->paymentGateway !== '' ? $this->paymentGateway : null,
            );
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, $messages[0] ?? 'کد تخفیف معتبر نیست.');
            }

            return;
        }

        unset($this->draftOrder);
        $this->syncFulfillmentFromOrder();

        Notification::make()
            ->title('کد تخفیف اعمال شد')
            ->success()
            ->send();
    }

    public function removeCoupon(): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

        app(RepresentativeDraftCouponService::class)->remove($order);
        $this->couponCode = '';
        $this->resetErrorBag('coupon_code');
        unset($this->draftOrder);

        Notification::make()
            ->title('کد تخفیف حذف شد')
            ->success()
            ->send();
    }

    public function goToStep(string $step): void
    {
        if (! array_key_exists($step, $this->visibleWizardSteps)) {
            return;
        }

        if ($step !== 'customer' && $this->orderId === null) {
            return;
        }

        $this->step = $step;

        if ($step === 'category' && $this->usesCategoryCatalog() && $this->categoryLeafId !== null) {
            array_pop($this->categoryPath);
            $this->categoryLeafId = null;
            $this->categoryBrowseParentId = $this->categoryPath !== []
                ? (int) $this->categoryPath[array_key_last($this->categoryPath)]
                : null;
            $this->brandId = null;
        }

        if ($step === 'review') {
            $this->refreshDraftLineItems();
            $this->syncLineQuantitiesFromOrder();
            $this->syncFulfillmentFromOrder();
        }
    }

    public function finishDraft(): void
    {
        $this->syncPlannedCashFromRialInput();

        if ($this->paymentGateway === 'darik' && ! $this->customerHasValidDarikCode()) {
            $this->openDarikWizardModal();

            return;
        }

        if (! $this->persistLineQuantities() || ! $this->persistFulfillment()) {
            return;
        }

        $order = $this->findOwnedDraft();

        if ($order === null || ! $order->items()->exists()) {
            $this->addError('order', 'حداقل یک محصول به پیش‌سفارش اضافه کنید.');

            return;
        }

        try {
            $order = app(RepresentativeDraftOrderService::class)->submitProforma($order);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        } catch (RuntimeException $e) {
            $this->addError('order', $e->getMessage());

            return;
        } catch (Throwable $e) {
            Log::error('representative_finish_draft_failed', [
                'order_id' => $order->id,
                'representative_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            $this->addError('order', 'ثبت پیش‌فاکتور ناموفق بود. جزئیات در لاگ سرور (storage/logs/laravel.log) ثبت شد.');

            return;
        }

        Notification::make()
            ->title('پیش‌فاکتور ثبت شد')
            ->body('پس از ثبت، امکان ویرایش توسط نمایندگی وجود ندارد.')
            ->success()
            ->send();

        $this->redirect(
            DraftOrderResource::getUrl('view', ['record' => $order->id], panel: 'representative'),
            navigate: false,
        );
    }

    public function finishDraftAndPayCash(): void
    {
        $this->syncPlannedCashFromRialInput();

        if (! $this->persistLineQuantities() || ! $this->persistFulfillment()) {
            return;
        }

        $order = $this->findOwnedDraft();

        if ($order === null || ! $order->items()->exists()) {
            $this->addError('order', 'حداقل یک محصول به پیش‌سفارش اضافه کنید.');

            return;
        }

        try {
            $order = app(RepresentativeDraftOrderService::class)->submitProforma($order);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }

            return;
        } catch (RuntimeException $e) {
            $this->addError('order', $e->getMessage());

            return;
        } catch (Throwable $e) {
            Log::error('representative_finish_draft_pay_cash_failed', [
                'order_id' => $order->id,
                'representative_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            $this->addError('order', 'ثبت پیش‌فاکتور ناموفق بود.');

            return;
        }

        $representative = auth()->user();

        if ($representative === null) {
            return;
        }

        $amountTomans = RialAmountInput::tomanFromInput($this->cashPayRial);

        if ($amountTomans === null || $amountTomans <= 0) {
            Notification::make()
                ->title('پیش‌فاکتور ثبت شد')
                ->body('مبلغ نقدی را وارد کنید یا از صفحه پیش‌فاکتور پرداخت کنید.')
                ->success()
                ->send();

            $this->redirect(
                DraftOrderResource::getUrl('view', ['record' => $order->id], panel: 'representative'),
                navigate: false,
            );

            return;
        }

        try {
            $url = app(RepresentativeProformaPaymentService::class)
                ->initiateCashPayment($order->fresh(['payments']), $representative, $amountTomans);
            $this->redirect($url, navigate: false);
        } catch (Throwable $e) {
            Notification::make()
                ->title('پیش‌فاکتور ثبت شد؛ اتصال به درگاه نقدی ناموفق بود')
                ->body($e->getMessage())
                ->warning()
                ->send();

            $this->redirect(
                DraftOrderResource::getUrl('view', ['record' => $order->id], panel: 'representative'),
                navigate: false,
            );
        }
    }

    #[Computed]
    public function freightCarriers(): Collection
    {
        if ($this->step !== 'review') {
            return collect();
        }

        return FreightCarrier::query()
            ->with(['province', 'city'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function paymentGateways(): array
    {
        if ($this->step !== 'review') {
            return [];
        }

        return app(PaymentGatewayCatalog::class)->enabled();
    }

    /** @return Collection<int, CreditPlan> */
    #[Computed]
    public function creditPlans(): Collection
    {
        if ($this->step !== 'review') {
            return collect();
        }

        return CreditPlan::query()->forRepresentativeCheckout()->get();
    }

    public function updatedCreditPlanId(?int $value): void
    {
        $this->applyCreditPlanSelection($value, openGatewayModals: true);
    }

    protected function applyCreditPlanSelection(?int $planId, bool $openGatewayModals = false): void
    {
        $this->resetErrorBag('credit_plan_id');
        $this->resetErrorBag('payment_gateway');

        if ($planId === null) {
            $this->paymentGateway = '';
            $this->cashGateway = '';
            $this->betaCheckoutConfigured = false;

            return;
        }

        $plan = CreditPlan::query()->forRepresentativeCheckout()->whereKey($planId)->first();

        if ($plan === null) {
            $this->creditPlanId = null;
            $this->paymentGateway = '';
            $this->cashGateway = '';
            $this->addError('credit_plan_id', 'طرح انتخاب‌شده معتبر نیست یا درگاه‌هایش فعال نیستند.');

            return;
        }

        $this->creditPlanId = (int) $plan->id;
        $creditGw = $plan->filledCreditGateway() ? (string) $plan->credit_gateway : '';
        $cashGw = $plan->filledCashGateway() ? (string) $plan->cash_gateway : '';
        // درگاه اصلی سفارش: اعتباری اگر باشد، وگرنه نقدی (طرح فقط‌نقدی مثل دیبا)
        $this->paymentGateway = $creditGw !== '' ? $creditGw : $cashGw;
        $this->cashGateway = $cashGw;

        if ($plan->isCashOnlyCheckout()) {
            $this->plannedCreditAmount = null;
            $this->plannedCreditRial = '';
            $this->plannedCashAmount = null;
            $this->plannedCashRial = '';
        }

        $this->ensureCashGatewayForPlan($plan);

        if ($creditGw !== 'beta') {
            $this->betaCheckoutConfigured = false;
        }

        if (! $openGatewayModals) {
            return;
        }

        if ($creditGw === 'darik') {
            $this->openDarikWizardModal();
        }
    }

    public function openDarikWizardModal(): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            Notification::make()->title('ابتدا مشتری و محصول را انتخاب کنید')->warning()->send();

            return;
        }

        $order->loadMissing('user');
        $this->darikMemberCodeDraft = (string) ($order->user?->darik_member_code ?? '');
        $this->showDarikWalletModal = true;
        $this->resetValidation(['darikMemberCodeDraft']);
    }

    public function cancelDarikWizardModal(): void
    {
        $this->showDarikWalletModal = false;
        $this->resetValidation(['darikMemberCodeDraft']);
    }

    public function confirmDarikWizardModal(): void
    {
        $this->validate(
            [
                'darikMemberCodeDraft' => ['required', 'string', new DarikMemberCode],
            ],
            [
                'darikMemberCodeDraft.required' => 'شناسه کیف پول داریک را وارد کنید.',
            ]
        );

        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

        $order->loadMissing('user');
        $normalized = DarikMemberCode::normalize($this->darikMemberCodeDraft);
        $customer = $order->user;

        if ($customer && $customer->darik_member_code !== $normalized) {
            $customer->update(['darik_member_code' => $normalized]);
        }

        $this->showDarikWalletModal = false;
        $this->resetValidation(['darikMemberCodeDraft']);

        Notification::make()
            ->title('شناسه داریک ذخیره شد')
            ->body('برای مشتری '.($customer?->name ?? '').' ثبت شد.')
            ->success()
            ->send();
    }

    public function openBetaWizardModal(): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            Notification::make()->title('ابتدا مشتری و محصول را انتخاب کنید')->warning()->send();

            return;
        }

        $checkout = app(BetaRepresentativeCheckoutService::class);
        $installments = app(BetaInstallmentCatalog::class);

        try {
            $checkout->nationalCodeFromOrder($order);
        } catch (\Throwable $e) {
            Notification::make()->title('کد ملی مشتری')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->betaModalStep = 'inquiry';
        $this->betaInquiryError = null;
        $this->betaInquiryRows = [];
        $this->betaInquiryAvailableRial = null;
        $this->betaInquiryApi = null;
        $this->betaInstallments = 0;
        $this->betaStartMonth = '';
        $this->betaInstallmentOptions = $installments->enabledOptions();
        $this->applyBetaStartMonths($checkout->startMonthOptions($order));

        $final = (int) $order->fresh()->final_amount;
        $this->betaSaleAmountRial = $checkout->formatRialDefaultForOrder($order, $final, null);
        $this->showBetaCheckoutModal = true;
        $this->resetValidation(['betaInstallments', 'betaStartMonth', 'betaSaleAmountRial']);
    }

    public function cancelBetaWizardModal(): void
    {
        $this->showBetaCheckoutModal = false;
        $this->betaModalStep = 'inquiry';
        $this->resetValidation(['betaInstallments', 'betaStartMonth', 'betaSaleAmountRial']);
    }

    public function runBetaWizardInquiry(BetaRepresentativeCheckoutService $checkout): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

        $final = (int) $order->fresh()->final_amount;

        $this->betaInquiryError = null;

        try {
            $result = $checkout->inquireForOrder($order);
            $this->betaInquiryRows = $result['presentation']['rows'];
            $this->betaInquiryAvailableRial = $result['presentation']['available_rial'];
            $this->betaInquiryApi = $result['api'];
            $this->betaModalStep = 'configure';
            $this->betaSaleAmountRial = $checkout->formatRialDefaultForOrder(
                $order,
                $final,
                $this->betaInquiryAvailableRial,
            );

            $this->applyBetaStartMonths($checkout->startMonthOptions($order));
            $this->defaultBetaInstallmentsIfNeeded();
        } catch (\Throwable $e) {
            $this->betaInquiryError = $e->getMessage();
        }
    }

    public function confirmBetaWizardModal(BetaRepresentativeCheckoutService $checkout): void
    {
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

        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

        $final = (int) $order->fresh()->final_amount;
        $saleRialDigits = preg_replace('/\D/u', '', $this->betaSaleAmountRial) ?? '';
        $saleRial = $saleRialDigits !== '' ? (int) $saleRialDigits : 0;

        try {
            $plan = $checkout->planCheckout($order, $final, [
                'number_of_installments' => $this->betaInstallments,
                'start_date_year_month' => $this->betaStartMonth,
                'sale_amount_rial' => $saleRial,
            ], $this->betaInquiryAvailableRial);
        } catch (\Throwable $e) {
            Notification::make()->title('تنظیمات بتا')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->plannedCreditAmount = $plan['credit_toman'];
        $this->plannedCreditRial = RialAmountInput::formatRialFromToman($plan['credit_toman']);
        $this->betaCheckoutConfigured = true;

        if ($plan['needs_cash_remainder']) {
            $this->cashGateway = $plan['cash_gateway'];
            $checkout->applySplitForCashRemainder($order, $plan['credit_toman'], $plan['cash_gateway']);
            $cashLabel = app(PaymentGatewayCatalog::class)->definition($plan['cash_gateway'])['label'] ?? $plan['cash_gateway'];
            Notification::make()
                ->title('پرداخت ترکیبی بتا')
                ->body('سهم اعتبار: '.ShopFormatter::money($plan['credit_toman'])
                    .' — مابقی نقدی ('.$cashLabel.'): '.ShopFormatter::money($plan['cash_remain_toman']))
                ->warning()
                ->send();
        } else {
            $order->update(['payment_method' => 'beta']);
            Notification::make()->title('طرح بتا تأیید شد')->success()->send();
        }

        app(BetaOrderGatewayAudit::class)->record($order->fresh(), 'wizard_checkout_confirm', [
            'installments' => $this->betaInstallments,
            'start_month' => $this->betaStartMonth,
            'sale_amount_rial' => $saleRial,
            'inquiry_available_rial' => $this->betaInquiryAvailableRial,
            'plan' => $plan,
        ], is_array($this->betaInquiryApi) ? $this->betaInquiryApi : []);

        $this->cancelBetaWizardModal();
    }

    public function reloadBetaWizardStartMonths(BetaRepresentativeCheckoutService $checkout): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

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

    protected function defaultBetaInstallmentsIfNeeded(): void
    {
        if ((int) $this->betaInstallments > 0 || $this->betaInstallmentOptions === []) {
            return;
        }

        $this->betaInstallments = (int) ($this->betaInstallmentOptions[0]['installments'] ?? 0);
    }

    protected function customerHasValidDarikCode(): bool
    {
        $order = $this->findOwnedDraft();
        $code = DarikMemberCode::normalize($order?->user?->darik_member_code ?? '');

        return (bool) preg_match('/^5892\d{12}$/', $code);
    }

    #[Computed]
    public function activeReservedProformas(): Collection
    {
        if ($this->step !== 'review') {
            return collect();
        }

        $representative = auth()->user();

        if ($representative === null) {
            return collect();
        }

        return app(RepresentativeProformaService::class)->activeReservedProformas($representative);
    }

    #[Computed]
    public function customers(): Collection
    {
        if ($this->step !== 'customer') {
            return collect();
        }

        return User::query()
            ->where('created_by_representative_id', auth()->id())
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['id', 'name', 'phone']);
    }

    #[Computed]
    public function families(): Collection
    {
        if ($this->step !== 'family') {
            return collect();
        }

        return app(RepresentativeCatalogLookup::class)->families();
    }

    #[Computed]
    public function plants(): Collection
    {
        if ($this->step !== 'plant' || ! $this->familyId) {
            return collect();
        }

        return app(RepresentativeCatalogLookup::class)->plants($this->familyId);
    }

    #[Computed]
    public function catalogCategories(): Collection
    {
        if (! $this->usesCategoryCatalog() || $this->step !== 'category') {
            return collect();
        }

        return app(RepresentativeCategoryCatalogLookup::class)
            ->browseCategories($this->categoryBrowseParentId);
    }

    #[Computed]
    public function productBrandFilters(): Collection
    {
        if (! $this->usesCategoryCatalog() || $this->step !== 'product' || $this->categoryLeafId === null) {
            return collect();
        }

        return app(RepresentativeCategoryCatalogLookup::class)
            ->brandsForCategory($this->categoryLeafId);
    }

    #[Computed]
    public function visibleWizardSteps(): array
    {
        if ($this->usesCategoryCatalog()) {
            return [
                'customer' => 'مشتری',
                'category' => 'دسته‌بندی',
                'product' => 'محصول',
                'review' => 'جمع‌بندی',
            ];
        }

        $steps = [
            'customer' => 'مشتری',
            'family' => 'خانواده',
        ];

        if ($this->familyId !== null && $this->catalogLookup()->familyHasPlants($this->familyId)) {
            $steps['plant'] = 'کارخانه';
        }

        $steps['brand'] = 'برند';

        if (
            $this->familyId !== null
            && $this->brandId !== null
            && $this->catalogLookup()->brandHasTemplates($this->familyId, $this->plantId, $this->brandId)
        ) {
            $steps['template'] = 'قالب';
        }

        $steps['product'] = 'محصول';
        $steps['review'] = 'جمع‌بندی';

        return $steps;
    }

    #[Computed]
    public function brands(): Collection
    {
        if ($this->step !== 'brand' || ! $this->familyId) {
            return collect();
        }

        $lookup = $this->catalogLookup();

        if ($lookup->familyHasPlants($this->familyId) && $this->plantId === null) {
            return collect();
        }

        return $lookup->brands($this->familyId, $this->plantId);
    }

    #[Computed]
    public function templates(): Collection
    {
        if ($this->step !== 'template' || ! $this->familyId || ! $this->brandId) {
            return collect();
        }

        $lookup = $this->catalogLookup();

        if ($lookup->familyHasPlants($this->familyId) && $this->plantId === null) {
            return collect();
        }

        return $lookup->templates($this->familyId, $this->plantId, $this->brandId);
    }

    #[Computed]
    public function products(): ?LengthAwarePaginator
    {
        if ($this->usesCategoryCatalog()) {
            if ($this->step !== 'product' || $this->categoryLeafId === null) {
                return null;
            }

            return app(RepresentativeCategoryCatalogLookup::class)->products(
                $this->categoryLeafId,
                $this->brandId,
                trim($this->productSearch),
                $this->getPage(),
            );
        }

        if ($this->step !== 'product' || ! $this->familyId || ! $this->brandId) {
            return null;
        }

        $lookup = $this->catalogLookup();

        if ($lookup->familyHasPlants($this->familyId) && $this->plantId === null) {
            return null;
        }

        if ($lookup->brandHasTemplates($this->familyId, $this->plantId, $this->brandId) && $this->templateId === null) {
            return null;
        }

        return $lookup->products(
            $this->familyId,
            $this->plantId,
            $this->brandId,
            $this->templateId,
            trim($this->productSearch),
            $this->getPage()
        );
    }

    #[Computed]
    public function catalogSelectionSummary(): array
    {
        if ($this->usesCategoryCatalog()) {
            $path = $this->categoryPath;
            $brandId = $this->brandId;

            if ($path === [] && $this->orderId !== null) {
                $filters = $this->findOwnedRepresentativeOrder()?->catalog_filters ?? [];
                $path = array_values(array_map(
                    intval(...),
                    is_array($filters['category_path'] ?? null) ? $filters['category_path'] : [],
                ));
                $brandId ??= $filters['brand_id'] ?? null;
            }

            $names = $path === []
                ? []
                : Category::query()->whereIn('id', $path)->pluck('name', 'id')->all();

            $trail = [];
            foreach ($path as $id) {
                if (isset($names[$id])) {
                    $trail[] = $names[$id];
                }
            }

            return [
                'family' => null,
                'plant' => null,
                'brand' => $brandId ? Brand::query()->whereKey($brandId)->value('name') : null,
                'template' => null,
                'category' => $trail !== [] ? implode(' · ', $trail) : null,
            ];
        }

        $familyId = $this->familyId;
        $plantId = $this->plantId;
        $brandId = $this->brandId;
        $templateId = $this->templateId;

        if ($familyId === null && $this->orderId !== null) {
            $filters = $this->findOwnedRepresentativeOrder()?->catalog_filters ?? [];
            $familyId = $filters['family_id'] ?? null;
            $plantId = $filters['plant_id'] ?? null;
            $brandId = $filters['brand_id'] ?? null;
            $templateId = $filters['template_id'] ?? null;
        }

        return [
            'family' => $familyId ? ProductFamily::query()->whereKey($familyId)->value('name') : null,
            'plant' => $plantId ? ProductPlant::query()->whereKey($plantId)->value('name') : null,
            'brand' => $brandId ? Brand::query()->whereKey($brandId)->value('name') : null,
            'template' => $templateId ? ProductTemplate::query()->whereKey($templateId)->value('name') : null,
            'category' => null,
        ];
    }

    #[Computed]
    public function draftOrder(): ?Order
    {
        if ($this->orderId === null) {
            return null;
        }

        return Order::query()
            ->with(['items', 'coupon', 'user:id,name,phone', 'freightCarrier.province', 'freightCarrier.city'])
            ->whereKey($this->orderId)
            ->where('representative_id', auth()->id())
            ->where('status', Order::STATUS_DRAFT)
            ->first();
    }

    public function formatMoney(int $amount): string
    {
        return ShopFormatter::money($amount);
    }

    public function render()
    {
        return view('livewire.representative.order-wizard');
    }

    private function catalogLookup(): RepresentativeCatalogLookup
    {
        return app(RepresentativeCatalogLookup::class);
    }

    private function normalizeStepForCatalog(): void
    {
        if ($this->usesCategoryCatalog()) {
            if (! array_key_exists($this->step, $this->visibleWizardSteps)) {
                $this->step = 'category';
            }

            return;
        }

        if ($this->step === 'plant' && $this->familyId !== null && ! $this->catalogLookup()->familyHasPlants($this->familyId)) {
            $this->step = 'brand';
        }

        if (
            $this->step === 'template'
            && $this->familyId !== null
            && $this->brandId !== null
            && ! $this->catalogLookup()->brandHasTemplates($this->familyId, $this->plantId, $this->brandId)
        ) {
            $this->step = 'product';
        }

        if (! array_key_exists($this->step, $this->visibleWizardSteps)) {
            $this->step = 'family';
        }
    }

    private function persistFilters(): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

        app(RepresentativeDraftOrderService::class)->syncCatalogFilters($order, [
            'family_id' => $this->familyId,
            'plant_id' => $this->plantId,
            'brand_id' => $this->brandId,
            'template_id' => $this->templateId,
            'category_id' => $this->categoryLeafId,
            'category_path' => $this->categoryPath,
        ]);
    }

    private function usesCategoryCatalog(): bool
    {
        return config('shop.representative.catalog_mode', 'category') === 'category';
    }

    private function findOwnedDraft(): ?Order
    {
        $order = $this->findOwnedRepresentativeOrder();

        return $order?->isDraft() ? $order : null;
    }

    private function findOwnedRepresentativeOrder(): ?Order
    {
        if ($this->orderId === null) {
            return null;
        }

        return Order::query()
            ->whereKey($this->orderId)
            ->where('representative_id', auth()->id())
            ->whereIn('status', [Order::STATUS_DRAFT, Order::STATUS_PROFORMA])
            ->first();
    }

    private function refreshDraftLineItems(): void
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return;
        }

        app(RepresentativeDraftOrderService::class)->recalculateTotals($order);
        unset($this->draftOrder);
        $this->syncLineQuantitiesFromOrder();
    }

    private function syncLineQuantitiesFromOrder(): void
    {
        $order = $this->draftOrder;

        if ($order === null) {
            $this->lineQuantities = [];

            return;
        }

        $quantities = [];
        foreach ($order->items as $item) {
            $quantities[$item->id] = (int) $item->quantity;
        }

        $this->lineQuantities = $quantities;
    }

    private function persistLineQuantities(): bool
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return false;
        }

        $this->resetErrorBag('quantity');

        try {
            app(RepresentativeDraftOrderService::class)->syncItemQuantities($order, $this->lineQuantities);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?? 'تعداد نامعتبر است.';
            $this->addError('quantity', $message);

            return false;
        }

        unset($this->draftOrder);
        $this->syncLineQuantitiesFromOrder();

        return true;
    }

    private function syncFulfillmentFromOrder(): void
    {
        $order = $this->draftOrder;

        if ($order === null) {
            $this->freightCarrierId = null;
            $this->creditPlanId = null;
            $this->paymentGateway = '';
            $this->cashGateway = '';

            return;
        }

        $this->freightCarrierId = $order->freight_carrier_id;
        $this->creditPlanId = $order->credit_plan_id ? (int) $order->credit_plan_id : null;
        if ($this->creditPlanId) {
            $this->applyCreditPlanSelection($this->creditPlanId, openGatewayModals: false);
        } else {
            $this->paymentGateway = '';
            $this->cashGateway = '';
        }
        $finalAmount = (int) $order->final_amount;
        $storedCredit = $order->proforma_planned_credit_amount !== null
            ? (int) $order->proforma_planned_credit_amount
            : null;
        $this->plannedCreditAmount = $storedCredit;

        if ($storedCredit !== null && $storedCredit > 0 && $storedCredit < $finalAmount) {
            $cashTomans = $finalAmount - $storedCredit;
            $this->plannedCashAmount = $cashTomans;
            $this->plannedCashRial = RialAmountInput::formatRialFromToman($cashTomans);
        } else {
            $this->plannedCashAmount = null;
            $this->plannedCashRial = '';
        }
        $this->plannedCreditRial = '';
        if ($this->cashGateway === '') {
            $this->cashGateway = (string) ($order->proforma_cash_gateway ?: '');
        }
        $this->couponCode = (string) ($order->coupon?->code ?? '');
    }

    #[Computed]
    public function appliedCouponDiscount(): int
    {
        $order = $this->draftOrder;

        if ($order === null) {
            return 0;
        }

        return app(RepresentativeDraftCouponService::class)->couponDiscountAmount($order);
    }

    public function updatedPlannedCashRial(string $value): void
    {
        $this->plannedCashRial = RialAmountInput::sanitizeFormattedInput($value);
        $this->plannedCashAmount = $this->plannedCashRial === ''
            ? null
            : RialAmountInput::tomanFromInput($this->plannedCashRial);
    }

    public function updatedCashPayRial(string $value): void
    {
        $this->cashPayRial = RialAmountInput::sanitizeFormattedInput($value);
    }

    private function syncPlannedCashFromRialInput(): void
    {
        if ($this->plannedCashRial === '') {
            $this->plannedCashAmount = null;

            return;
        }

        $this->plannedCashAmount = RialAmountInput::tomanFromInput($this->plannedCashRial);
    }

    private function resolvePlannedCreditTomans(int $finalAmount): ?int
    {
        $cash = $this->plannedCashAmount;

        if ($cash === null || $cash <= 0) {
            return null;
        }

        if ($cash >= $finalAmount) {
            return 0;
        }

        return $finalAmount - $cash;
    }

    protected function ensureCashGatewayForPlan(CreditPlan $plan): void
    {
        if ($this->cashGateway !== '') {
            return;
        }

        if ($plan->filledCashGateway()) {
            $this->cashGateway = (string) $plan->cash_gateway;

            return;
        }

        if (! $plan->filledCreditGateway()) {
            return;
        }

        $order = $this->draftOrder;
        $resolver = app(BetaRepresentativeCashGateway::class);
        if (in_array((string) $plan->credit_gateway, ['beta', 'darik'], true)) {
            $this->cashGateway = $resolver->resolve($order);
        }
    }

    #[Computed]
    public function cashGateways(): array
    {
        return app(PaymentGatewayCatalog::class)->cash();
    }

    public function defaultCashGateway(): string
    {
        $cash = $this->cashGateways;

        foreach ($cash as $gateway) {
            if (($gateway['name'] ?? '') === 'parsian') {
                return 'parsian';
            }
        }

        return (string) ($cash[0]['name'] ?? 'parsian');
    }

    #[Computed]
    public function selectedPaymentGatewayType(): string
    {
        if ($this->paymentGateway === '') {
            return PaymentGatewayCatalog::TYPE_CASH;
        }

        return app(PaymentGatewayCatalog::class)->definition($this->paymentGateway)['type']
            ?? PaymentGatewayCatalog::TYPE_CASH;
    }

    private function persistFulfillment(): bool
    {
        $order = $this->findOwnedDraft();

        if ($order === null) {
            return false;
        }

        $this->resetErrorBag('freight_carrier_id');
        $this->resetErrorBag('payment_gateway');
        $this->resetErrorBag('credit_plan_id');
        $this->resetErrorBag('planned_cash');

        if ($this->freightCarrierId === null) {
            $this->addError('freight_carrier_id', 'باربری را انتخاب کنید.');

            return false;
        }

        if ($this->creditPlanId === null) {
            $this->addError('credit_plan_id', 'طرح پرداخت را انتخاب کنید.');

            return false;
        }

        $this->applyCreditPlanSelection($this->creditPlanId, openGatewayModals: false);

        if ($this->paymentGateway === '') {
            $this->addError('credit_plan_id', 'طرح انتخاب‌شده درگاه معتبر ندارد.');

            return false;
        }

        $this->syncPlannedCashFromRialInput();

        $plan = CreditPlan::query()->find($this->creditPlanId);
        $finalAmount = (int) $order->fresh()->final_amount;
        $cashAmount = $this->plannedCashAmount;

        if ($plan === null) {
            $this->addError('credit_plan_id', 'طرح پرداخت یافت نشد.');

            return false;
        }

        $this->ensureCashGatewayForPlan($plan);

        if ($cashAmount !== null && $cashAmount > $finalAmount) {
            $this->addError('planned_cash', 'مبلغ نقدی نمی‌تواند بیشتر از مبلغ نهایی پیش‌فاکتور باشد.');

            return false;
        }

        if ($plan->isCashOnlyCheckout()) {
            $creditAmount = null;
            $paymentGateway = $this->cashGateway !== '' ? $this->cashGateway : $this->paymentGateway;
        } elseif ($cashAmount !== null && $cashAmount > 0 && $cashAmount >= $finalAmount) {
            if ($this->cashGateway === '') {
                $this->addError('credit_plan_id', 'درگاه نقدی برای این طرح فعال نیست.');

                return false;
            }
            $creditAmount = null;
            $paymentGateway = $this->cashGateway;
        } elseif ($cashAmount !== null && $cashAmount > 0 && $cashAmount < $finalAmount) {
            if ($this->cashGateway === '') {
                $this->addError('credit_plan_id', 'برای پرداخت ترکیبی، درگاه نقدی (مثلاً سداد) لازم است.');

                return false;
            }
            $creditAmount = $finalAmount - $cashAmount;
            $paymentGateway = $this->paymentGateway;
        } else {
            $creditAmount = null;
            $paymentGateway = $this->paymentGateway;
        }

        $this->plannedCreditAmount = $creditAmount;

        try {
            app(RepresentativeDraftOrderService::class)->syncFulfillment(
                $order,
                (int) $this->freightCarrierId,
                $paymentGateway,
                $creditAmount,
                $this->cashGateway,
                $this->creditPlanId,
            );
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, $messages[0] ?? 'مقدار نامعتبر است.');
            }

            return false;
        } catch (\RuntimeException|\InvalidArgumentException $exception) {
            $this->addError('credit_plan_id', $exception->getMessage());

            return false;
        }

        if ($this->couponCode !== '' && $order->coupon_id === null) {
            try {
                app(RepresentativeDraftCouponService::class)->apply(
                    $order->fresh(),
                    $this->couponCode,
                    $paymentGateway,
                );
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    $this->addError($field, $messages[0] ?? 'کد تخفیف معتبر نیست.');
                }

                return false;
            }
        }

        unset($this->draftOrder);
        $this->syncFulfillmentFromOrder();

        return true;
    }
}
