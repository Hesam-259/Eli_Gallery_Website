<?php

namespace App\Livewire\Store;

use App\Services\CartService;
use App\Services\ShippingService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.store')]
class CartPage extends Component
{
    public string $couponCode = '';

    public string $giftCardCode = '';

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

    public function applyCoupon(CartService $cart): void
    {
        $result = $cart->applyCoupon($this->couponCode);
        $this->dispatch('toast', message: $result['message'], type: $result['ok'] ? 'success' : 'error');
        if ($result['ok']) {
            $this->couponCode = '';
            $this->dispatch('cart-updated');
        }
    }

    public function removeCoupon(CartService $cart): void
    {
        $cart->removeCoupon();
        $this->dispatch('cart-updated');
    }

    public function applyGiftCard(CartService $cart): void
    {
        $result = $cart->applyGiftCard($this->giftCardCode);
        $this->dispatch('toast', message: $result['message'], type: $result['ok'] ? 'success' : 'error');
        if ($result['ok']) {
            $this->giftCardCode = '';
            $this->dispatch('cart-updated');
        }
    }

    public function removeGiftCard(CartService $cart): void
    {
        $cart->removeGiftCard();
        $this->dispatch('cart-updated');
    }

    public function render(CartService $cart, ShippingService $shipping)
    {
        $totals = $cart->totals();
        $issues = [];
        if ($cartModel = $cart->cart(false)) {
            $issues = $cart->issues($cartModel->items()->with('product', 'variant')->get());
        }

        return view('livewire.store.cart-page', compact('totals', 'issues'))
            ->title('سبد خرید | '.setting('store_name', 'الی گالری'));
    }
}
