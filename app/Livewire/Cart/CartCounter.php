<?php

namespace App\Livewire\Cart;

use App\Services\Cart\CartService;
use Livewire\Attributes\On;
use Livewire\Component;

class CartCounter extends Component
{
    public int $count = 0;

    public function mount(CartService $cart): void
    {
        $this->count = $cart->count();
    }

    #[On('cart-updated')]
    public function refreshCount(CartService $cart): void
    {
        $this->count = $cart->count();
        $this->dispatch('cart-count-updated', count: $this->count);
    }

    public function render()
    {
        return view('livewire.cart.cart-counter');
    }
}
