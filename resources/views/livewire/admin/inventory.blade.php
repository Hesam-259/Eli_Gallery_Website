<div class="space-y-6">
    @if ($adjusting)
        <form wire:submit="applyAdjust" class="panel space-y-4" style="background: var(--surface-2)">
            <h2 class="font-semibold">تعدیل موجودی: {{ $adjusting->product?->name }} <span class="text-sm muted">({{ $adjusting->label() }} — <bdi class="ltr-num">{{ $adjusting->sku }}</bdi>)</span></h2>
            <div class="grid gap-4 md:grid-cols-4">
                <div>
                    <label class="label" for="inv-qty">موجودی جدید (کل)</label>
                    <input id="inv-qty" type="number" min="{{ $adjusting->reserved_quantity }}" class="input ltr-num" wire:model="newQuantity" required>
                    @error('newQuantity') <p class="error-text">{{ $message }}</p> @enderror
                    <p class="help-text">رزرو فعال: {{ \App\Support\Persian::digits($adjusting->reserved_quantity) }} — موجودی فعلی: {{ \App\Support\Persian::digits($adjusting->stock_quantity) }}</p>
                </div>
                <div>
                    <label class="label" for="inv-reason">دلیل</label>
                    <select id="inv-reason" class="select" wire:model="reason">
                        <option value="admin_adjust">تعدیل دستی</option>
                        <option value="restock">شارژ موجودی</option>
                        <option value="damaged">کالای آسیب‌دیده</option>
                        <option value="return">مرجوعی مشتری</option>
                        <option value="correction">اصلاح شمارش</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="label" for="inv-note">یادداشت (اختیاری)</label>
                    <input id="inv-note" type="text" class="input" wire:model="note">
                </div>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary">ثبت تغییر</button>
                <button type="button" class="btn btn-ghost" wire:click="$set('adjustId', null)">انصراف</button>
            </div>
            <p class="help-text">هر تغییر با مقدار قبل، مقدار بعد، دلیل، کاربر و زمان در تاریخچه انبار ثبت می‌شود و قابل حذف نیست.</p>
        </form>
    @endif

    <section class="panel">
        <div class="flex flex-wrap gap-2 mb-4">
            <input type="search" class="input !min-h-[42px] max-w-xs" placeholder="جستجو محصول یا SKU..." wire:model.live.debounce.400ms="search" aria-label="جستجوی موجودی">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model.live="lowOnly"> فقط موجودی کم (≤ {{ \App\Support\Persian::digits($threshold) }})</label>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>محصول</th><th>تنوع</th><th>SKU</th><th>موجودی کل</th><th>رزرو</th><th>قابل فروش</th><th>وضعیت</th><th></th></tr></thead>
                <tbody>
                    @forelse ($variants as $variant)
                        <tr wire:key="inv-{{ $variant->id }}">
                            <td class="font-medium">{{ $variant->product?->name }}</td>
                            <td>{{ $variant->label() }}</td>
                            <td><bdi class="ltr-num text-xs">{{ $variant->sku }}</bdi></td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($variant->stock_quantity) }}</td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($variant->reserved_quantity) }}</td>
                            <td class="ltr-num font-semibold">{{ \App\Support\Persian::digits($variant->availableQuantity()) }}</td>
                            <td>
                                @if (! $variant->is_active) <span class="badge">غیرفعال</span>
                                @elseif ($variant->availableQuantity() <= 0) <span class="badge badge-danger">ناموجود</span>
                                @elseif ($variant->stock_quantity <= $threshold) <span class="badge badge-warning">کم</span>
                                @else <span class="badge badge-success">کافی</span>@endif
                            </td>
                            <td><button type="button" class="btn btn-sm btn-soft" wire:click="startAdjust({{ $variant->id }})">تعدیل</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center muted py-6">تنوعی یافت نشد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $variants->onEachSide(2)->links('components.pagination') }}</div>
    </section>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="panel">
            <h2 class="font-semibold mb-3">تاریخچه آخرین تغییرات موجودی</h2>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>زمان</th><th>کالا</th><th>تغییر</th><th>قبل ← بعد</th><th>دلیل</th></tr></thead>
                    <tbody>
                        @forelse ($movements as $m)
                            <tr>
                                <td class="text-xs muted">{{ jalali($m->created_at, true) }}</td>
                                <td class="text-xs">{{ $m->variant?->product?->name }} <span class="muted">({{ $m->variant?->label() }})</span></td>
                                <td class="ltr-num {{ $m->delta >= 0 ? 'text-success' : 'text-danger' }}" dir="ltr">{{ $m->delta >= 0 ? '+' : '' }}{{ \App\Support\Persian::digits($m->delta) }}</td>
                                <td class="ltr-num text-xs">{{ \App\Support\Persian::digits($m->quantity_before) }} ← {{ \App\Support\Persian::digits($m->quantity_after) }}</td>
                                <td class="text-xs">{{ ['admin_adjust' => 'تعدیل دستی', 'initial_stock' => 'ثبت اولیه', 'order_paid' => 'فروش', 'order_restock' => 'بازگشت به انبار', 'restock' => 'شارژ', 'damaged' => 'آسیب', 'return' => 'مرجوعی', 'correction' => 'اصلاح'][$m->reason] ?? $m->reason }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center muted py-5">تغییری ثبت نشده است.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <h2 class="font-semibold mb-3">رزروهای فعال موجودی</h2>
            <p class="text-xs muted mb-3">رزروها هنگام ثبت سفارش ایجاد می‌شوند و پس از پرداخت قطعی یا انقضای ۳۰ دقیقه‌ای آزاد می‌شوند.</p>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>کالا</th><th>سفارش</th><th>تعداد</th><th>انقضا</th></tr></thead>
                    <tbody>
                        @forelse ($reservations as $r)
                            <tr>
                                <td class="text-xs">{{ $r->variant?->product?->name }} ({{ $r->variant?->label() }})</td>
                                <td class="ltr-num text-xs">{{ $r->order_id }}</td>
                                <td class="ltr-num">{{ \App\Support\Persian::digits($r->quantity) }}</td>
                                <td class="text-xs">{{ jalali($r->expires_at, true) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center muted py-5">رزرو فعالی وجود ندارد.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
