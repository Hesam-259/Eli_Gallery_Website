<div class="container-eli py-10">
    <h1 class="section-title mb-8">سبد خرید</h1>

    @if (! empty($issues))
        <div class="panel mb-6 text-sm leading-8" style="border: 1px dashed var(--warning); background: color-mix(in srgb, var(--warning) 10%, transparent)">
            <div class="font-semibold mb-1">برخی اقلام سبد خرید نیاز به بررسی دارند:</div>
            @foreach ($issues as $issue)
                <div>• {{ $issue }}</div>
            @endforeach
        </div>
    @endif

    @if (! $totals['has_items'])
        <div class="panel text-center py-16">
            <span class="w-20 h-20 rounded-full grid place-items-center mx-auto mb-4" style="background: var(--surface-2)"><x-icon name="bag" class="w-8 h-8 text-accent" /></span>
            <h2 class="font-semibold text-lg">سبد خرید شما خالی است</h2>
            <p class="muted text-sm mt-2 leading-8">برای شروع خرید، محصولات الی گالری را ببینید.</p>
            <a href="{{ route('products.index') }}" class="btn btn-primary mt-5">مشاهده محصولات</a>
        </div>
    @else
        <div class="grid gap-8 lg:grid-cols-[1fr_360px]">
            <div class="space-y-4">
                @foreach ($totals['items'] as $item)
                    <div class="panel flex gap-4 items-start" wire:key="cart-item-{{ $item->id }}">
                        <a href="{{ route('product.show', $item->product->slug) }}" class="w-24 h-32 rounded-xl overflow-hidden shrink-0" style="background: var(--surface-2)">
                            <img src="{{ $item->product->imageUrl() }}" alt="{{ $item->product->name }}" class="w-full h-full object-cover" loading="lazy">
                        </a>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <a href="{{ route('product.show', $item->product->slug) }}" class="font-medium hover:text-accent">{{ $item->product->name }}</a>
                                    <div class="text-xs muted mt-1 space-x-2">
                                        @if ($item->variant)
                                            <span>{{ $item->variant->label() }}</span>
                                            <span>·</span>
                                            <bdi class="ltr-num">{{ $item->variant->sku }}</bdi>
                                        @endif
                                    </div>
                                </div>
                                <button type="button" class="icon-btn w-9 h-9" wire:click="removeItem({{ $item->id }})" aria-label="حذف {{ $item->product->name }}"><x-icon name="trash" class="w-4 h-4" /></button>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-3 mt-4">
                                <div class="flex items-center rounded-full border" style="border-color: var(--line)">
                                    <button type="button" class="w-9 h-9 grid place-items-center" wire:click="updateQuantity({{ $item->id }}, {{ $item->quantity + 1 }})" aria-label="افزایش تعداد"><x-icon name="plus" class="w-3.5 h-3.5" /></button>
                                    <span class="w-8 text-center text-sm font-semibold ltr-num">{{ \App\Support\Persian::digits($item->quantity) }}</span>
                                    <button type="button" class="w-9 h-9 grid place-items-center" wire:click="updateQuantity({{ $item->id }}, {{ $item->quantity - 1 }})" aria-label="کاهش تعداد"><x-icon name="minus" class="w-3.5 h-3.5" /></button>
                                </div>
                                <div class="text-end">
                                    <div class="font-semibold">{{ toman($item->unitPrice() * $item->quantity) }}</div>
                                    <div class="text-xs muted">واحد: {{ toman($item->unitPrice()) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <aside class="space-y-4 lg:sticky lg:top-24 self-start w-full">
                <div class="panel space-y-4">
                    <h2 class="font-semibold">کد تخفیف</h2>
                    @if ($totals['coupon_code'] && $totals['coupon'])
                        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl" style="background: var(--surface-2)">
                            <span class="badge badge-success"><bdi class="ltr-num">{{ $totals['coupon_code'] }}</bdi></span>
                            <button type="button" class="text-xs text-danger" wire:click="removeCoupon">حذف کد</button>
                        </div>
                    @else
                        <form wire:submit="applyCoupon" class="flex gap-2">
                            <input type="text" class="input !min-h-[44px] ltr-num" dir="ltr" placeholder="کد تخفیف" wire:model="couponCode" aria-label="کد تخفیف">
                            <button type="submit" class="btn btn-soft btn-sm shrink-0">اعمال</button>
                        </form>
                        @if ($totals['coupon_error'])<p class="error-text">{{ $totals['coupon_error'] }}</p>@endif
                    @endif

                    <h2 class="font-semibold pt-2">کارت هدیه</h2>
                    @if ($totals['gift_card'] && $totals['gift_card_amount'] > 0)
                        <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl" style="background: var(--surface-2)">
                            <span class="badge badge-success"><bdi class="ltr-num">{{ $totals['gift_card']->code }}</bdi> — {{ toman($totals['gift_card_amount']) }}</span>
                            <button type="button" class="text-xs text-danger" wire:click="removeGiftCard">حذف</button>
                        </div>
                    @else
                        <form wire:submit="applyGiftCard" class="flex gap-2">
                            <input type="text" class="input !min-h-[44px] ltr-num" dir="ltr" placeholder="کد کارت هدیه" wire:model="giftCardCode" aria-label="کد کارت هدیه">
                            <button type="submit" class="btn btn-soft btn-sm shrink-0">اعمال</button>
                        </form>
                        @if ($totals['gift_card_error'])<p class="error-text">{{ $totals['gift_card_error'] }}</p>@endif
                    @endif

                    @if ($totals['coupon'] && $totals['coupon']->is_automatic)
                        <p class="text-xs muted">تخفیف خودکار «{{ $totals['coupon']->description }}» اعمال شد.</p>
                    @endif
                </div>

                <div class="panel space-y-3">
                    <div class="flex items-center justify-between text-sm"><span class="muted">جمع اقلام ({{ \App\Support\Persian::digits($totals['quantity']) }} عدد)</span><span>{{ toman($totals['subtotal']) }}</span></div>
                    @if ($totals['discount'] > 0)
                        <div class="flex items-center justify-between text-sm"><span class="muted">تخفیف</span><span class="text-success">− {{ toman($totals['discount']) }}</span></div>
                    @endif
                    <div class="flex items-center justify-between text-sm"><span class="muted">هزینه ارسال</span><span class="text-xs muted">در مرحله بعد محاسبه می‌شود</span></div>
                    <hr class="divider">
                    <div class="flex items-center justify-between font-bold text-lg"><span>مبلغ قابل پرداخت</span><span>{{ toman($totals['total']) }}</span></div>
                    <a href="{{ route('checkout') }}" class="btn btn-primary btn-block btn-lg">ادامه و تسویه حساب</a>
                    <a href="{{ route('products.index') }}" class="btn btn-ghost btn-block">ادامه خرید</a>
                </div>
            </aside>
        </div>
    @endif
</div>
