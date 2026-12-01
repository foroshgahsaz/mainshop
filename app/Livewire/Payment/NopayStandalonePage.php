<?php

namespace App\Livewire\Payment;

use App\Livewire\Concerns\PromptsLoginModal;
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

    public function pay(NopayStandalonePaymentService $standalone): void
    {
        if (! auth()->check()) {
            $this->awaitingLogin = true;
            $this->promptLoginModal(route('nopay.standalone'));

            return;
        }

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
            $redirect = $standalone->startPayment(auth()->user(), (int) $this->amount);
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());

            return;
        }

        $this->redirect($redirect);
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