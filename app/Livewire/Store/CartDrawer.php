<?php

namespace App\Livewire\Store;

use App\Services\CartService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

class CartDrawer extends Component
{
    #[On('cart-updated')]
    public function refreshCart(): void {}

    public function updateQuantity(int $itemId, int $quantity, CartService $cart): void
    {
        try {
            $cart->updateQuantity($itemId, $quantity);
            $this->dispatch('cart-updated');
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: collect($e->errors())->flatten()->first(), type: 'error');
        }
    }

    public function removeItem(int $itemId, CartService $cart): void
    {
        $cart->removeItem($itemId);
        $this->dispatch('cart-updated');
        $this->dispatch('toast', message: 'قلم از سبد خرید حذف شد.');
    }

    public function render(CartService $cart)
    {
        $totals = $cart->totals();

        return view('livewire.store.cart-drawer', compact('totals'));
    }
}
