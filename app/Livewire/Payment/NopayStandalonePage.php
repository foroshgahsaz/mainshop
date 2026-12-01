<?php

namespace App\Livewire\Payment;

use App\Livewire\Concerns\PromptsLoginModal;
use App\Services\Payment\NopayStandalonePaymentException;
use App\Services\Payment\NopayStandalonePaymentService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.shop')]
#[Title('پرداخت نوپی')]
class NopayStandalonePage extends Component
{
    use PromptsLoginModal;

    public bool $awaitingLogin = false;

    public string $amount = '';

    /** @var list<array{key: string, label: string, status: string, at: string, detail?: array<string, mixed>|string|null}> */
    public array $flowSteps = [];

    public bool $flowComplete = false;

    public ?string $redirectUrl = null;

    public ?string $orderTracking = null;

    public ?string $paymentTracking = null;

    public function mount(NopayStandalonePaymentService $standalone): void
    {
        if (! $standalone->isEnabled()) {
            abort(404);
        }

        if (! auth()->check()) {
            $this->awaitingLogin = true;
            $this->promptLoginModal(route('nopay.standalone'));

            return;
        }
    }

    #[On('shop-user-logged-in')]
    public function onShopUserLoggedIn(): void
    {
        $this->awaitingLogin = false;
    }

    public function resetFlow(): void
    {
        $this->flowSteps = [];
        $this->flowComplete = false;
        $this->redirectUrl = null;
        $this->orderTracking = null;
        $this->paymentTracking = null;
    }

    public function pay(NopayStandalonePaymentService $standalone): void
    {
        if (! auth()->check()) {
            $this->awaitingLogin = true;
            $this->promptLoginModal(route('nopay.standalone'));

            return;
        }

        $this->resetFlow();

        $min = $standalone->minAmount();
        $max = $standalone->maxAmount();

        $this->validate(
            [
                'amount' => ['required', 'integer', 'min:'.$min, 'max:'.$max],
            ],
            [
                'amount.required' => 'مبلغ را وارد کنید.',
                'amount.integer' => 'مبلغ باید عدد صحیح (تومان) باشد.',
                'amount.min' => 'حداقل مبلغ '.number_format($min).' تومان است.',
                'amount.max' => 'حداکثر مبلغ '.number_format($max).' تومان است.',
            ],
        );

        try {
            $result = $standalone->startPayment(auth()->user(), (int) $this->amount);
        } catch (NopayStandalonePaymentException $e) {
            $this->flowSteps = $e->steps;
            session()->flash('error', $e->getMessage());

            return;
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());

            return;
        }

        $this->flowSteps = $result->steps;
        $this->redirectUrl = $result->redirectUrl;
        $this->orderTracking = $result->orderTracking;
        $this->paymentTracking = $result->paymentTracking;
        $this->flowComplete = true;
    }

    public function goToGateway(): void
    {
        if (! $this->flowComplete || blank($this->redirectUrl)) {
            session()->flash('error', 'ابتدا اتصال به درگاه را انجام دهید.');

            return;
        }

        $this->redirect($this->redirectUrl);
    }

    public function render(NopayStandalonePaymentService $standalone)
    {
        return view('livewire.payment.nopay-standalone-page', [
            'minAmount' => $standalone->minAmount(),
            'maxAmount' => $standalone->maxAmount(),
            'userPhone' => auth()->user()?->phone,
        ]);
    }
}