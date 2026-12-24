@php
    $steps = [1 => 'اطلاعات تماس', 2 => 'نشانی ارسال', 3 => 'روش ارسال', 4 => 'پرداخت آزمایشی'];
@endphp
<div class="container-eli py-10">
    <h1 class="section-title mb-6">تسویه حساب</h1>

    {{-- Stepper --}}
    <ol class="flex items-center gap-1 sm:gap-2 mb-8 overflow-x-auto no-scrollbar pb-1" aria-label="مراحل خرید">
        @foreach ($steps as $num => $label)
            <li class="flex items-center gap-1 sm:gap-2 shrink-0">
                <button type="button" wire:click="goToStep({{ $num }})" class="flex items-center gap-2 px-3 py-2 rounded-full text-xs sm:text-sm transition-all {{ $step === $num ? 'font-semibold' : 'muted' }}" style="{{ $step === $num ? 'background: var(--accent); color: var(--accent-ink)' : ($step > $num ? 'background: var(--accent-soft); color: var(--accent)' : '') }}" @if ($num >= $step) disabled @endif>
                    <span class="w-5 h-5 rounded-full grid place-items-center text-[11px] font-bold" style="{{ $step === $num ? 'background: rgb(255 255 255 / .22)' : 'background: var(--surface-2)' }}">{{ \App\Support\Persian::digits($num) }}</span>
                    {{ $label }}
                </button>
                @if (! $loop->last)<span class="muted">—</span>@endif
            </li>
        @endforeach
    </ol>

    @if (! $totals['has_items'])
        <div class="panel text-center py-16">
            <h2 class="font-semibold text-lg">سبد خرید شما خالی است</h2>
            <p class="muted text-sm mt-2">برای تسویه حساب ابتدا محصولی به سبد خرید اضافه کنید.</p>
            <a href="{{ route('products.index') }}" class="btn btn-primary mt-5">مشاهده محصولات</a>
        </div>
    @else
        <div class="grid gap-8 lg:grid-cols-[1fr_360px]">
            <div class="panel">
                {{-- Step 1 --}}
                @if ($step === 1)
                    <h2 class="font-semibold text-lg mb-2">اطلاعات تماس</h2>
                    <p class="muted text-sm mb-6 leading-8">شماره موبایل شما <bdi class="ltr-num font-semibold">{{ \App\Support\Persian::digits(auth()->user()->mobile) }}</bdi> تایید شده است. سفارش‌ها و پیگیری‌ها با همین شماره ثبت می‌شود.</p>
                    <div class="space-y-4">
                        <div>
                            <label for="co-name" class="label">نام و نام خانوادگی</label>
                            <input id="co-name" type="text" class="input" wire:model="name" required>
                            @error('name') <p class="error-text">{{ $message }}</p> @enderror
                        </div>
                        <button type="button" class="btn btn-primary" wire:click="nextStep">مرحله بعد: نشانی ارسال</button>
                    </div>
                @endif

                {{-- Step 2 --}}
                @if ($step === 2)
                    <div class="flex items-center justify-between mb-5">
                        <h2 class="font-semibold text-lg">نشانی ارسال</h2>
                        <button type="button" class="text-sm text-accent" wire:click="$toggle('newAddress')">{{ $newAddress ? 'انتخاب از نشانی‌های ذخیره‌شده' : 'افزودن نشانی جدید' }}</button>
                    </div>
                    @error('selectedAddressId') <p class="error-text mb-3">{{ $message }}</p> @enderror

                    @if ($newAddress || $addresses->isEmpty())
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="addr-title" class="label">عنوان نشانی</label>
                                <input id="addr-title" type="text" class="input" wire:model="address.title" placeholder="خانه، محل کار...">
                                @error('address.title') <p class="error-text">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="addr-name" class="label">نام گیرنده</label>
                                <input id="addr-name" type="text" class="input" wire:model="address.receiver_name">
                                @error('address.receiver_name') <p class="error-text">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="addr-mobile" class="label">موبایل گیرنده</label>
                                <input id="addr-mobile" type="tel" class="input ltr-num" dir="ltr" wire:model="address.receiver_mobile" placeholder="09123456789">
                                @error('address.receiver_mobile') <p class="error-text">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="addr-province" class="label">استان</label>
                                <select id="addr-province" class="select" wire:model.live="address.province">
                                    @foreach ($provinces as $p)
                                        <option value="{{ $p }}">{{ $p }}</option>
                                    @endforeach
                                </select>
                                @error('address.province') <p class="error-text">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="addr-city" class="label">شهر</label>
                                <input id="addr-city" type="text" class="input" wire:model="address.city">
                                @error('address.city') <p class="error-text">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="addr-postal" class="label">کد پستی (اختیاری)</label>
                                <input id="addr-postal" type="text" inputmode="numeric" class="input ltr-num" dir="ltr" wire:model="address.postal_code">
                                @error('address.postal_code') <p class="error-text">{{ $message }}</p> @enderror
                            </div>
                            <div class="sm:col-span-2">
                                <label for="addr-address" class="label">نشانی کامل</label>
                                <textarea id="addr-address" class="textarea" wire:model="address.address" placeholder="خیابان، کوچه، خیابان فرعی..."></textarea>
                                @error('address.address') <p class="error-text">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="addr-plate" class="label">پلاک</label>
                                <input id="addr-plate" type="text" class="input" wire:model="address.plate">
                            </div>
                            <div>
                                <label for="addr-unit" class="label">واحد</label>
                                <input id="addr-unit" type="text" class="input" wire:model="address.unit">
                            </div>
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach ($addresses as $addr)
                                <label class="flex gap-3 items-start p-4 rounded-2xl cursor-pointer border transition-all" style="border-color: {{ $selectedAddressId === $addr->id ? 'var(--accent)' : 'var(--line)' }}; background: {{ $selectedAddressId === $addr->id ? 'var(--accent-soft)' : 'var(--surface)' }}">
                                    <input type="radio" name="address" class="radio mt-1" value="{{ $addr->id }}" wire:model.live="selectedAddressId">
                                    <span class="text-sm leading-8">
                                        <span class="block font-semibold">{{ $addr->title }} — {{ $addr->receiver_name }} <bdi class="ltr-num">{{ \App\Support\Persian::digits($addr->receiver_mobile) }}</bdi></span>
                                        <span class="block muted">{{ $addr->province }}، {{ $addr->city }}، {{ $addr->address }} @if($addr->plate) پلاک {{ $addr->plate }} @endif @if($addr->unit) واحد {{ $addr->unit }} @endif</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    <div class="flex gap-3 mt-6">
                        <button type="button" class="btn btn-ghost" wire:click="previousStep">مرحله قبل</button>
                        <button type="button" class="btn btn-primary" wire:click="nextStep">مرحله بعد: روش ارسال</button>
                    </div>
                @endif

                {{-- Step 3 --}}
                @if ($step === 3)
                    <h2 class="font-semibold text-lg mb-5">روش ارسال</h2>
                    @error('shippingMethodId') <p class="error-text mb-3">{{ $message }}</p> @enderror
                    @if ($options->isEmpty())
                        <p class="muted text-sm">برای استان {{ $address['province'] }} و این مبلغ سفارش، روش ارسالی در دسترس نیست. لطفا نشانی یا سبد خرید را تغییر دهید.</p>
                    @else
                        <div class="space-y-3">
                            @foreach ($options as $option)
                                <label class="flex gap-3 items-center p-4 rounded-2xl cursor-pointer border transition-all" style="border-color: {{ $shippingMethodId === $option->id ? 'var(--accent)' : 'var(--line)' }}; background: {{ $shippingMethodId === $option->id ? 'var(--accent-soft)' : 'var(--surface)' }}">
                                    <input type="radio" name="shipping" class="radio" value="{{ $option->id }}" wire:model.live="shippingMethodId">
                                    <span class="flex-1 text-sm">
                                        <span class="block font-semibold">{{ $option->name }}</span>
                                        <span class="block muted text-xs mt-0.5">{{ $option->description }} · {{ $option->eta_label }}</span>
                                    </span>
                                    <span class="font-semibold text-sm">{{ $option->computed_cost == 0 ? 'رایگان' : toman($option->computed_cost) }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    <div class="mt-6">
                        <label for="co-note" class="label">توضیحات سفارش (اختیاری)</label>
                        <textarea id="co-note" class="textarea" wire:model="note" maxlength="500" placeholder="مثلا: قبل از ارسال تماس بگیرید"></textarea>
                    </div>

                    <div class="flex gap-3 mt-6">
                        <button type="button" class="btn btn-ghost" wire:click="previousStep">مرحله قبل</button>
                        <button type="button" class="btn btn-primary" wire:click="nextStep">مرحله بعد: بازبینی و پرداخت</button>
                    </div>
                @endif

                {{-- Step 4 --}}
                @if ($step === 4)
                    <h2 class="font-semibold text-lg mb-2">پرداخت آزمایشی</h2>
                    <div class="p-4 rounded-2xl text-sm leading-8 mb-5" style="background: color-mix(in srgb, var(--warning) 13%, transparent); border: 1px dashed var(--warning)">
                        <strong>توجه:</strong> پرداخت در نسخه فعلی کاملا آزمایشی است. هیچ مبلغی از حساب شما برداشت نمی‌شود و این تراکنش در گزارش‌های واقعی فروش حساب نمی‌شود. در صفحه بعد می‌توانید نتیجه پرداخت (موفق، ناموفق، لغو یا انقضا) را شبیه‌سازی کنید.
                    </div>

                    @php
                        $addr = $addresses->firstWhere('id', $selectedAddressId);
                        $chosenMethod = $options->firstWhere('id', $shippingMethodId);
                    @endphp
                    <div class="space-y-3 text-sm leading-8">
                        <div class="flex justify-between gap-4"><span class="muted">گیرنده</span><span>{{ $addr?->receiver_name }} — <bdi class="ltr-num">{{ \App\Support\Persian::digits((string) $addr?->receiver_mobile) }}</bdi></span></div>
                        <div class="flex justify-between gap-4"><span class="muted">نشانی</span><span class="text-end">{{ $addr?->province }}، {{ $addr?->city }}، {{ $addr?->address }}</span></div>
                        <div class="flex justify-between gap-4"><span class="muted">روش ارسال</span><span>{{ $chosenMethod?->name }} ({{ $chosenMethod?->eta_label }})</span></div>
                        <div class="flex justify-between gap-4"><span class="muted">تعداد اقلام</span><span>{{ \App\Support\Persian::digits($totals['quantity']) }} عدد</span></div>
                    </div>

                    @if ($pointsBalance >= (int) setting('loyalty_min_redeem_points', 100) && $maxRedeem['points'] > 0)
                        <div class="mt-6 p-4 rounded-2xl" style="background: var(--surface-2)">
                            <label for="redeem" class="label">استفاده از امتیاز باشگاه مشتریان</label>
                            <div class="flex flex-wrap items-center gap-3">
                                <input id="redeem" type="number" min="0" max="{{ $maxRedeem['points'] }}" step="1" class="input ltr-num !w-40" wire:model.live.debounce.400ms="redeemPoints">
                                <span class="text-xs muted">موجودی قابل استفاده: {{ \App\Support\Persian::digits($maxRedeem['points']) }} امتیاز (هر امتیاز {{ toman(setting('loyalty_point_value_toman', 500)) }})</span>
                                <button type="button" class="btn btn-soft btn-sm" wire:click="$set('redeemPoints', {{ $maxRedeem['points'] }})">استفاده از حداکثر</button>
                            </div>
                            @error('points') <p class="error-text">{{ $message }}</p> @enderror
                        </div>
                    @endif

                    <div class="flex flex-wrap gap-3 mt-6">
                        <button type="button" class="btn btn-ghost" wire:click="previousStep">مرحله قبل</button>
                        <button type="button" class="btn btn-primary btn-lg flex-1 min-w-[220px]" wire:click="placeOrder" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="placeOrder">ثبت سفارش و رفتن به پرداخت آزمایشی</span>
                            <span wire:loading wire:target="placeOrder">در حال ثبت سفارش...</span>
                        </button>
                    </div>
                @endif
            </div>

            {{-- Summary --}}
            <aside class="panel space-y-4 lg:sticky lg:top-24 self-start w-full">
                <h2 class="font-semibold">خلاصه سفارش</h2>
                <ul class="space-y-3 max-h-72 overflow-y-auto">
                    @foreach ($totals['items'] as $item)
                        <li class="flex items-center gap-3 text-sm" wire:key="co-item-{{ $item->id }}">
                            <span class="relative w-12 h-16 rounded-lg overflow-hidden shrink-0" style="background: var(--surface-2)">
                                <img src="{{ $item->product->imageUrl() }}" alt="{{ $item->product->name }}" class="w-full h-full object-cover" loading="lazy">
                                <span class="absolute -top-0 -end-0 badge badge-accent !text-[10px] !px-1.5">{{ \App\Support\Persian::digits($item->quantity) }}</span>
                            </span>
                            <span class="flex-1 min-w-0">
                                <span class="block truncate">{{ $item->product->name }}</span>
                                @if ($item->variant)<span class="block text-xs muted">{{ $item->variant->label() }}</span>@endif
                            </span>
                            <span class="font-medium">{{ toman($item->unitPrice() * $item->quantity) }}</span>
                        </li>
                    @endforeach
                </ul>
                <hr class="divider">
                <div class="space-y-2 text-sm">
                    <div class="flex justify-between"><span class="muted">جمع اقلام</span><span>{{ toman($preview['subtotal']) }}</span></div>
                    @if ($preview['discount'] > 0)
                        <div class="flex justify-between"><span class="muted">تخفیف</span><span class="text-success">− {{ toman($preview['discount']) }}</span></div>
                    @endif
                    <div class="flex justify-between"><span class="muted">ارسال</span><span>{{ $method ? ($preview['shipping'] == 0 ? 'رایگان' : toman($preview['shipping'])) : '—' }}</span></div>
                    @if ($preview['loyalty_discount'] > 0)
                        <div class="flex justify-between"><span class="muted">امتیاز استفاده‌شده</span><span class="text-success">− {{ toman($preview['loyalty_discount']) }}</span></div>
                    @endif
                    @if ($preview['gift_card_amount'] > 0)
                        <div class="flex justify-between"><span class="muted">کارت هدیه</span><span class="text-success">− {{ toman($preview['gift_card_amount']) }}</span></div>
                    @endif
                </div>
                <hr class="divider">
                <div class="flex justify-between font-bold text-lg"><span>قابل پرداخت</span><span>{{ toman($preview['total']) }}</span></div>
                <p class="text-xs muted">قیمت‌ها در سرور محاسبه و هنگام ثبت سفارش دوباره بررسی می‌شوند.</p>
            </aside>
        </div>
    @endif
</div>
