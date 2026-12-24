<div class="container-eli py-10">
    <div class="flex items-center justify-between gap-4 mb-6">
        <h1 class="section-title">نشانی‌های من</h1>
        <button type="button" class="btn btn-primary btn-sm" wire:click="create">افزودن نشانی جدید</button>
    </div>
    @include('store.account._nav')

    <div class="grid gap-6 lg:grid-cols-[1fr_420px]">
        <div class="space-y-4">
            @forelse ($addresses as $address)
                <div class="panel" wire:key="addr-{{ $address->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="text-sm leading-8">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold">{{ $address->title }}</span>
                                @if ($address->is_default)<span class="badge badge-success">پیش‌فرض</span>@endif
                            </div>
                            <div class="muted">{{ $address->receiver_name }} — <bdi class="ltr-num">{{ \App\Support\Persian::digits($address->receiver_mobile) }}</bdi></div>
                            <div class="muted">{{ $address->province }}، {{ $address->city }}، {{ $address->address }} @if($address->plate) پلاک {{ $address->plate }} @endif @if($address->unit) واحد {{ $address->unit }} @endif</div>
                        </div>
                        <div class="flex gap-2">
                            @unless ($address->is_default)
                                <button type="button" class="btn btn-sm btn-soft" wire:click="makeDefault({{ $address->id }})">پیش‌فرض</button>
                            @endunless
                            <button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $address->id }})">ویرایش</button>
                            <button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete({{ $address->id }})" wire:confirm="این نشانی حذف شود؟">حذف</button>
                        </div>
                    </div>
                </div>
            @empty
                <div class="panel text-center py-12"><p class="muted">هنوز نشانی ثبت نکرده‌اید.</p></div>
            @endforelse
        </div>

        @if ($showForm)
            <form wire:submit="save" class="panel space-y-4" style="background: var(--surface-2)">
                <h2 class="font-semibold">{{ $editingId ? 'ویرایش نشانی' : 'نشانی جدید' }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="ad-title">عنوان</label>
                        <input id="ad-title" type="text" class="input" wire:model="form.title">
                        @error('form.title') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="ad-name">نام گیرنده</label>
                        <input id="ad-name" type="text" class="input" wire:model="form.receiver_name">
                        @error('form.receiver_name') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="ad-mobile">موبایل گیرنده</label>
                        <input id="ad-mobile" type="tel" dir="ltr" class="input ltr-num" wire:model="form.receiver_mobile">
                        @error('form.receiver_mobile') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="ad-province">استان</label>
                        <select id="ad-province" class="select" wire:model="form.province">
                            @foreach ($provinces as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                        </select>
                        @error('form.province') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="ad-city">شهر</label>
                        <input id="ad-city" type="text" class="input" wire:model="form.city">
                        @error('form.city') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="ad-postal">کد پستی (اختیاری)</label>
                        <input id="ad-postal" type="text" dir="ltr" class="input ltr-num" wire:model="form.postal_code">
                        @error('form.postal_code') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label" for="ad-address">نشانی کامل</label>
                        <textarea id="ad-address" class="textarea" wire:model="form.address"></textarea>
                        @error('form.address') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="ad-plate">پلاک</label>
                        <input id="ad-plate" type="text" class="input" wire:model="form.plate">
                    </div>
                    <div>
                        <label class="label" for="ad-unit">واحد</label>
                        <input id="ad-unit" type="text" class="input" wire:model="form.unit">
                    </div>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="btn btn-primary">ذخیره نشانی</button>
                    <button type="button" class="btn btn-ghost" wire:click="$set('showForm', false)">انصراف</button>
                </div>
            </form>
        @endif
    </div>
</div>
