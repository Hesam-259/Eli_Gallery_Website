<div class="space-y-6">
    @if ($showForm)
        <form wire:submit="save" class="panel space-y-5">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-lg">{{ $editingId ? 'ویرایش محصول' : 'محصول جدید' }}</h2>
                <button type="button" class="btn btn-ghost btn-sm" wire:click="$set('showForm', false)">بستن</button>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <div class="md:col-span-2">
                    <label class="label" for="p-name">نام محصول *</label>
                    <input id="p-name" type="text" class="input" wire:model="form.name" required>
                    @error('form.name') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="p-slug">نامک (انگلیسی، اختیاری)</label>
                    <input id="p-slug" type="text" dir="ltr" class="input ltr-num" wire:model="form.slug" placeholder="auto">
                    @error('form.slug') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="p-cat">دسته‌بندی</label>
                    <select id="p-cat" class="select" wire:model="form.category_id">
                        <option value="">بدون دسته</option>
                        @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="p-brand">برند</label>
                    <select id="p-brand" class="select" wire:model="form.brand_id">
                        <option value="">بدون برند</option>
                        @foreach ($brands as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="p-gender">جنسیت</label>
                    <select id="p-gender" class="select" wire:model="form.gender">
                        <option value="women">زنانه</option><option value="men">مردانه</option><option value="unisex">یونیسکس</option><option value="kids">بچگانه</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="p-price">قیمت (تومان) *</label>
                    <input id="p-price" type="number" min="0" class="input ltr-num" wire:model="form.price" required>
                    @error('form.price') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="p-prev">قیمت قبل از تخفیف (اختیاری)</label>
                    <input id="p-prev" type="number" min="0" class="input ltr-num" wire:model="form.previous_price">
                    @error('form.previous_price') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="p-material">جنس</label>
                    <input id="p-material" type="text" class="input" wire:model="form.material">
                </div>
                <div>
                    <label class="label" for="p-badge">برچسب روی کارت (مثلا پرفروش)</label>
                    <input id="p-badge" type="text" class="input" wire:model="form.badge">
                </div>
                <div class="md:col-span-3">
                    <label class="label" for="p-short">توضیح کوتاه</label>
                    <textarea id="p-short" class="textarea !min-h-[70px]" wire:model="form.short_description"></textarea>
                </div>
                <div class="md:col-span-3">
                    <label class="label" for="p-desc">توضیحات کامل</label>
                    <textarea id="p-desc" class="textarea" wire:model="form.description" rows="5"></textarea>
                </div>
                <div>
                    <label class="label" for="p-fabric">جزئیات پارچه</label>
                    <textarea id="p-fabric" class="textarea !min-h-[70px]" wire:model="form.fabric_details"></textarea>
                </div>
                <div>
                    <label class="label" for="p-care">نحوه نگهداری</label>
                    <textarea id="p-care" class="textarea !min-h-[70px]" wire:model="form.care_instructions"></textarea>
                </div>
                <div>
                    <label class="label" for="p-size">راهنمای سایز</label>
                    <textarea id="p-size" class="textarea !min-h-[70px]" wire:model="form.size_guide"></textarea>
                </div>
            </div>

            <div class="flex flex-wrap gap-5 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.is_active"> منتشرشده</label>
                <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.is_featured"> انتخاب سردبیر</label>
                <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.show_in_new_arrivals"> نمایش در تازه‌رسیده‌ها</label>
                <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.show_in_best_sellers"> نمایش در پرفروش‌ها</label>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div><label class="label" for="p-mt">عنوان سئو</label><input id="p-mt" type="text" class="input" wire:model="form.meta_title"></div>
                <div><label class="label" for="p-md">توضیح سئو</label><input id="p-md" type="text" class="input" wire:model="form.meta_description"></div>
            </div>

            {{-- Variants --}}
            <div>
                <div class="flex items-center justify-between mb-2">
                    <h3 class="font-semibold">تنوع‌ها (رنگ / سایز / موجودی)</h3>
                    <button type="button" class="btn btn-soft btn-sm" wire:click="addVariantRow">افزودن تنوع</button>
                </div>
                @error('variants') <p class="error-text mb-2">{{ $message }}</p> @enderror
                <div class="space-y-2">
                    @foreach ($variants as $i => $v)
                        <div class="grid grid-cols-2 md:grid-cols-[1fr_1fr_70px_1fr_90px_90px_60px_40px] gap-2 items-center p-2 rounded-xl" style="background: var(--surface-2)" wire:key="var-{{ $i }}">
                            <input type="text" class="input !min-h-[40px] text-xs" placeholder="کد کالا SKU" dir="ltr" wire:model="variants.{{ $i }}.sku" aria-label="کد کالا">
                            <input type="text" class="input !min-h-[40px] text-xs" placeholder="رنگ" wire:model="variants.{{ $i }}.color" aria-label="رنگ">
                            <input type="color" class="input !min-h-[40px] !p-1" wire:model="variants.{{ $i }}.color_hex" aria-label="کد رنگ">
                            <input type="text" class="input !min-h-[40px] text-xs" placeholder="سایز" wire:model="variants.{{ $i }}.size" aria-label="سایز">
                            <input type="number" class="input !min-h-[40px] text-xs ltr-num" placeholder="اختلاف قیمت" wire:model="variants.{{ $i }}.price_adjustment" aria-label="اختلاف قیمت">
                            <input type="number" min="0" class="input !min-h-[40px] text-xs ltr-num" placeholder="موجودی" wire:model="variants.{{ $i }}.stock_quantity" aria-label="موجودی">
                            <label class="flex items-center gap-1 text-[11px]"><input type="checkbox" class="checkbox !w-4 !h-4" wire:model="variants.{{ $i }}.is_active"> فعال</label>
                            <button type="button" class="icon-btn w-8 h-8 text-danger" wire:click="removeVariantRow({{ $i }})" wire:confirm="این تنوع حذف شود؟" aria-label="حذف تنوع"><x-icon name="trash" class="w-4 h-4" /></button>
                        </div>
                    @endforeach
                </div>
                @error('variants.*.stock_quantity') <p class="error-text mt-2">{{ $message }}</p> @enderror
                <p class="help-text">برای محصولات بدون تنوع رنگی/سایزی، فقط یک ردیف با موجودی لازم است. هر تغییر موجودی در تاریخچه انبار ثبت می‌شود.</p>
            </div>

            {{-- Images --}}
            <div>
                <h3 class="font-semibold mb-2">تصاویر محصول</h3>
                @if ($editing && $editing->images->isNotEmpty())
                    <div class="flex flex-wrap gap-3 mb-3">
                        @foreach ($editing->images as $image)
                            <div class="relative w-24 h-28 rounded-xl overflow-hidden" style="background: var(--surface-2)">
                                <img src="{{ media_url($image->path) }}" alt="" class="w-full h-full object-cover">
                                <button type="button" class="icon-btn !w-7 !h-7 absolute top-1 end-1" style="background: var(--surface)" wire:click="removeImage({{ $image->id }})" wire:confirm="تصویر حذف شود؟" aria-label="حذف تصویر"><x-icon name="close" class="w-3.5 h-3.5" /></button>
                            </div>
                        @endforeach
                    </div>
                @endif
                <input type="file" class="input" wire:model="newImages" multiple accept="image/jpeg,image/png,image/webp">
                @error('newImages.*') <p class="error-text">{{ $message }}</p> @enderror
                <p class="help-text">فرمت JPG، PNG یا WebP — حداکثر ۴ مگابایت برای هر تصویر. تصاویر در سرور بازفشرده و بهینه می‌شوند.</p>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="save">ذخیره محصول</span><span wire:loading wire:target="save">در حال ذخیره...</span>
                </button>
                <button type="button" class="btn btn-ghost" wire:click="$set('showForm', false)">انصراف</button>
            </div>
        </form>
    @endif

    <div class="panel">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div class="flex flex-wrap gap-2 flex-1 min-w-[240px]">
                <input type="search" class="input !min-h-[42px] max-w-xs" placeholder="جستجو نام یا SKU..." wire:model.live.debounce.400ms="search" aria-label="جستجوی محصول">
                <select class="select !min-h-[42px] !w-auto" wire:model.live="category" aria-label="فیلتر دسته">
                    <option value="">همه دسته‌ها</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <button type="button" class="btn btn-primary btn-sm" wire:click="create">محصول جدید</button>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>محصول</th><th>دسته</th><th>قیمت</th><th>موجودی کل</th><th>وضعیت</th><th></th></tr></thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr wire:key="prod-{{ $product->id }}">
                            <td>
                                <div class="flex items-center gap-3">
                                    <img src="{{ $product->imageUrl() }}" alt="" class="w-10 h-12 object-cover rounded-lg" loading="lazy">
                                    <div><div class="font-medium">{{ $product->name }}</div><bdi class="text-xs muted ltr-num">{{ $product->variants->first()?->sku }}</bdi></div>
                                </div>
                            </td>
                            <td>{{ $product->category?->name ?? '—' }}</td>
                            <td>{{ toman($product->price) }}</td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($product->variants->sum(fn ($v) => $v->availableQuantity())) }}</td>
                            <td>@if($product->is_active)<span class="badge badge-success">منتشرشده</span>@else<span class="badge">پیش‌نویس</span>@endif</td>
                            <td>
                                <div class="flex gap-1 justify-end">
                                    <button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $product->id }})">ویرایش</button>
                                    <button type="button" class="btn btn-sm btn-ghost" wire:click="toggleActive({{ $product->id }})">{{ $product->is_active ? 'برداشتن' : 'انتشار' }}</button>
                                    <button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete({{ $product->id }})" wire:confirm="محصول «{{ $product->name }}» حذف شود؟">حذف</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center muted py-6">محصولی یافت نشد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $products->onEachSide(2)->links('components.pagination') }}</div>
    </div>
</div>
