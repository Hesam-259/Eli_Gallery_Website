<div x-data>
    <div class="overlay" :class="$store.ui.cartOpen && 'open'" @click="$store.ui.closeCart()"></div>
    <aside class="drawer" :class="$store.ui.cartOpen && 'open'" aria-label="سبد خرید">
        <div class="flex items-center justify-between p-5 border-b" style="border-color: var(--line)">
            <h2 class="font-semibold text-lg">سبد خرید @if ($totals['has_items']) <span class="text-sm muted">({{ \App\Support\Persian::digits($totals['quantity']) }} قلم)</span> @endif</h2>
            <button type="button" class="icon-btn" @click="$store.ui.closeCart()" aria-label="بستن سبد خرید"><x-icon name="close" /></button>
        </div>

        <div class="flex-1 overflow-y-auto p-5">
            @if (! $totals['has_items'])
                <div class="flex flex-col items-center justify-center h-full text-center gap-4 py-10">
                    <span class="w-20 h-20 rounded-full grid place-items-center" style="background: var(--surface-2)"><x-icon name="bag" class="w-8 h-8 text-accent" /></span>
                    <p class="muted">سبد خرید شما خالی است.</p>
                    <a href="{{ route('products.index') }}" class="btn btn-primary" @click="$store.ui.closeCart()">شروع خرید</a>
                </div>
            @else
                <ul class="space-y-4">
                    @foreach ($totals['items'] as $item)
                        <li class="flex gap-3" wire:key="drawer-item-{{ $item->id }}">
                            <a href="{{ route('product.show', $item->product->slug) }}" class="w-20 h-24 rounded-xl overflow-hidden shrink-0" style="background: var(--surface-2)">
                                <img src="{{ $item->product->imageUrl() }}" alt="{{ $item->product->name }}" class="w-full h-full object-cover" loading="lazy">
                            </a>
                            <div class="flex-1 min-w-0">
                                <a href="{{ route('product.show', $item->product->slug) }}" class="block text-sm font-medium truncate">{{ $item->product->name }}</a>
                                @if ($item->variant)
                                    <span class="text-xs muted">{{ $item->variant->label() }}</span>
                                @endif
                                <div class="flex items-center justify-between mt-2 gap-2">
                                    <div class="flex items-center gap-1 rounded-full border" style="border-color: var(--line)">
                                        <button type="button" class="w-7 h-7 grid place-items-center" wire:click="updateQuantity({{ $item->id }}, {{ $item->quantity + 1 }})" aria-label="افزایش تعداد"><x-icon name="plus" class="w-3.5 h-3.5" /></button>
                                        <span class="text-sm w-5 text-center ltr-num">{{ \App\Support\Persian::digits($item->quantity) }}</span>
                                        <button type="button" class="w-7 h-7 grid place-items-center" wire:click="updateQuantity({{ $item->id }}, {{ $item->quantity - 1 }})" aria-label="کاهش تعداد"><x-icon name="minus" class="w-3.5 h-3.5" /></button>
                                    </div>
                                    <span class="text-sm font-semibold">{{ toman($item->unitPrice() * $item->quantity) }}</span>
                                </div>
                            </div>
                            <button type="button" class="icon-btn w-8 h-8 self-start" wire:click="removeItem({{ $item->id }})" aria-label="حذف از سبد خرید"><x-icon name="trash" class="w-4 h-4" /></button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        @if ($totals['has_items'])
            <div class="p-5 border-t space-y-3" style="border-color: var(--line); background: var(--surface-2)">
                <div class="flex items-center justify-between text-sm">
                    <span class="muted">جمع اقلام</span>
                    <span class="font-semibold">{{ toman($totals['subtotal']) }}</span>
                </div>
                @if ($totals['discount'] > 0)
                    <div class="flex items-center justify-between text-sm">
                        <span class="muted">تخفیف</span>
                        <span class="text-success">− {{ toman($totals['discount']) }}</span>
                    </div>
                @endif
                <p class="text-xs muted">هزینه ارسال در مرحله تسویه‌حساب محاسبه می‌شود.</p>
                <div class="grid grid-cols-2 gap-2">
                    <a href="{{ route('cart.show') }}" class="btn btn-soft" @click="$store.ui.closeCart()">مشاهده سبد</a>
                    <a href="{{ route('checkout') }}" class="btn btn-primary" @click="$store.ui.closeCart()">تسویه حساب</a>
                </div>
            </div>
        @endif
    </aside>
</div>
