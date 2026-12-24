<?php

namespace App\Livewire\Store;

use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.store')]
class Wishlist extends Component
{
    public function remove(int $productId): void
    {
        auth()->user()->wishlist()->detach($productId);
        $this->dispatch('toast', message: 'از علاقه‌مندی‌ها حذف شد.');
    }

    public function render()
    {
        $products = auth()->user()->wishlist()->with(['images', 'variants', 'category'])->latest('wishlists.created_at')->get();

        return view('livewire.store.wishlist', compact('products'))
            ->title('علاقه‌مندی‌ها | '.setting('store_name', 'الی گالری'));
    }
}
