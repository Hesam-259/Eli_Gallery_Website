<div class="space-y-6">
    <div class="flex flex-wrap gap-2">
        @foreach (['categories' => 'دسته‌بندی‌ها', 'brands' => 'برندها', 'collections' => 'کالکشن‌ها'] as $key => $label)
            <button type="button" class="chip {{ $tab === $key ? 'chip-active' : '' }}" wire:click="setTab('{{ $key }}')">{{ $label }}</button>
        @endforeach
    </div>

    @if ($showForm)
        <form wire:submit="save" class="panel space-y-4" style="background: var(--surface-2)">
            <h2 class="font-semibold">{{ $editingId ? 'ویرایش' : 'افزودن' }} — {{ ['categories' => 'دسته‌بندی', 'brands' => 'برند', 'collections' => 'کالکشن'][$tab] }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="label" for="c-name">نام *</label>
                    <input id="c-name" type="text" class="input" wire:model="form.name" required>
                    @error('form.name') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="c-slug">نامک انگلیسی (اختیاری)</label>
                    <input id="c-slug" type="text" dir="ltr" class="input ltr-num" wire:model="form.slug">
                    @error('form.slug') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                @if ($tab === 'categories')
                    <div>
                        <label class="label" for="c-parent">دسته والد</label>
                        <select id="c-parent" class="select" wire:model="form.parent_id">
                            <option value="">— دسته اصلی —</option>
                            @foreach ($parents as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                        @error('form.parent_id') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="c-sort">ترتیب نمایش</label>
                        <input id="c-sort" type="number" class="input ltr-num" wire:model="form.sort_order">
                    </div>
                    <div class="md:col-span-2">
                        <label class="label" for="c-desc">توضیحات</label>
                        <textarea id="c-desc" class="textarea !min-h-[70px]" wire:model="form.description"></textarea>
                    </div>
                    <div><label class="label" for="c-mt">عنوان سئو</label><input id="c-mt" type="text" class="input" wire:model="form.meta_title"></div>
                    <div><label class="label" for="c-md">توضیح سئو</label><input id="c-md" type="text" class="input" wire:model="form.meta_description"></div>
                    <div class="flex gap-5 text-sm">
                        <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.is_active"> فعال</label>
                        <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.show_in_menu"> نمایش در منو</label>
                    </div>
                @elseif ($tab === 'brands')
                    <div class="flex items-end gap-5 text-sm">
                        <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.is_active"> فعال</label>
                    </div>
                @else
                    <div class="md:col-span-2">
                        <label class="label" for="c-desc">توضیحات</label>
                        <textarea id="c-desc" class="textarea !min-h-[70px]" wire:model="form.description"></textarea>
                    </div>
                    <div>
                        <label class="label" for="c-sort">ترتیب نمایش</label>
                        <input id="c-sort" type="number" class="input ltr-num" wire:model="form.sort_order">
                    </div>
                    <div class="flex gap-5 text-sm items-end">
                        <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.is_active"> فعال</label>
                        <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.is_featured"> نمایش در کالکشن‌های ویژه</label>
                    </div>
                @endif
                <div>
                    <label class="label" for="c-image">تصویر / لوگو</label>
                    <input id="c-image" type="file" class="input" wire:model="image" accept="image/jpeg,image/png,image/webp">
                    @error('image') <p class="error-text">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary">ذخیره</button>
                <button type="button" class="btn btn-ghost" wire:click="$set('showForm', false)">انصراف</button>
            </div>
        </form>
    @endif

    <section class="panel">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-semibold">{{ ['categories' => 'دسته‌بندی‌ها', 'brands' => 'برندها', 'collections' => 'کالکشن‌ها'][$tab] }}</h2>
            <button type="button" class="btn btn-primary btn-sm" wire:click="create">افزودن جدید</button>
        </div>
        <div class="table-wrap">
            <table class="table">
                @if ($tab === 'categories')
                    <thead><tr><th>نام</th><th>والد</th><th>محصولات</th><th>ترتیب</th><th>وضعیت</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($categories as $c)
                            <tr wire:key="cat-{{ $c->id }}">
                                <td class="font-medium">{{ $c->name }} <span class="text-xs muted ltr-num">/{{ $c->slug }}</span></td>
                                <td>{{ $c->parent?->name ?? '—' }}</td>
                                <td class="ltr-num">{{ \App\Support\Persian::digits($c->products_count) }}</td>
                                <td class="ltr-num">{{ \App\Support\Persian::digits($c->sort_order) }}</td>
                                <td>@if($c->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge">غیرفعال</span>@endif</td>
                                <td><div class="flex gap-1 justify-end"><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $c->id }})">ویرایش</button><button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete({{ $c->id }})" wire:confirm="حذف شود؟">حذف</button></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                @elseif ($tab === 'brands')
                    <thead><tr><th>نام</th><th>محصولات</th><th>وضعیت</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($brands as $b)
                            <tr wire:key="brand-{{ $b->id }}">
                                <td class="font-medium">{{ $b->name }} <span class="text-xs muted ltr-num">/{{ $b->slug }}</span></td>
                                <td class="ltr-num">{{ \App\Support\Persian::digits($b->products_count) }}</td>
                                <td>@if($b->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge">غیرفعال</span>@endif</td>
                                <td><div class="flex gap-1 justify-end"><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $b->id }})">ویرایش</button><button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete({{ $b->id }})" wire:confirm="حذف شود؟">حذف</button></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                @else
                    <thead><tr><th>نام</th><th>محصولات</th><th>ترتیب</th><th>ویژه</th><th>وضعیت</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($collections as $col)
                            <tr wire:key="col-{{ $col->id }}">
                                <td class="font-medium">{{ $col->name }} <span class="text-xs muted ltr-num">/{{ $col->slug }}</span></td>
                                <td class="ltr-num">{{ \App\Support\Persian::digits($col->products_count) }}</td>
                                <td class="ltr-num">{{ \App\Support\Persian::digits($col->sort_order) }}</td>
                                <td>@if($col->is_featured)<span class="badge badge-soft">ویژه</span>@endif</td>
                                <td>@if($col->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge">غیرفعال</span>@endif</td>
                                <td><div class="flex gap-1 justify-end"><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $col->id }})">ویرایش</button><button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete({{ $col->id }})" wire:confirm="حذف شود؟">حذف</button></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                @endif
            </table>
        </div>
    </section>
</div>
