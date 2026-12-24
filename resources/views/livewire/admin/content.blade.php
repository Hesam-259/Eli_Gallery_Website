<div class="space-y-6">
    <div class="flex flex-wrap gap-2">
        @foreach (['sections' => 'بخش‌های صفحه اصلی', 'banners' => 'بنرها', 'pages' => 'صفحه‌های سایت', 'posts' => 'مقالات مجله'] as $key => $label)
            <button type="button" class="chip {{ $tab === $key ? 'chip-active' : '' }}" wire:click="setTab('{{ $key }}')">{{ $label }}</button>
        @endforeach
    </div>

    @if ($showForm)
        <form wire:submit="save" class="panel space-y-4" style="background: var(--surface-2)">
            @if ($tab === 'sections')
                <h2 class="font-semibold">ویرایش بخش «{{ $form['key'] ?? '' }}» (نوع: {{ $form['type'] ?? '' }})</h2>
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label class="label" for="ct-title">عنوان بخش</label><input id="ct-title" type="text" class="input" wire:model="form.title"></div>
                    <div><label class="label" for="ct-sub">زیرعنوان بخش</label><input id="ct-sub" type="text" class="input" wire:model="form.subtitle"></div>
                    <div><label class="label" for="ct-st">عنوان داخل محتوا</label><input id="ct-st" type="text" class="input" wire:model="form.settings_title"></div>
                    <div><label class="label" for="ct-eyebrow">متن کوچک بالای عنوان</label><input id="ct-eyebrow" type="text" class="input" wire:model="form.eyebrow"></div>
                    <div><label class="label" for="ct-sst">توضیح داخل محتوا</label><input id="ct-sst" type="text" class="input" wire:model="form.settings_subtitle"></div>
                    @if (($form['type'] ?? '') === 'products')
                        <div><label class="label" for="ct-src">منبع محصولات</label><select id="ct-src" class="select" wire:model="form.source"><option value="new">تازه‌رسیده‌ها</option><option value="best_sellers">پرفروش‌ترین‌ها</option><option value="featured">ویژه (انتخاب سردبیر)</option><option value="discounted">تخفیف‌دار</option><option value="trending">پربازدید</option><option value="collection">کالکشن منتخب</option></select></div>
                        <div><label class="label" for="ct-limit">تعداد نمایش</label><input id="ct-limit" type="number" min="1" max="24" class="input ltr-num" wire:model="form.limit"></div>
                    @endif
                    <div><label class="label" for="ct-img">مسیر تصویر <span class="muted text-xs">(مثلا images/demo/coat.jpg یا مسیر آپلود products/...)</span></label><input id="ct-img" type="text" dir="ltr" class="input ltr-num" wire:model="form.image"></div>
                    <div><label class="label" for="ct-link">لینک دکمه</label><input id="ct-link" type="text" dir="ltr" class="input ltr-num" wire:model="form.link"></div>
                    <div><label class="label" for="ct-btn">متن دکمه</label><input id="ct-btn" type="text" class="input" wire:model="form.button"></div>
                    <div><label class="label" for="ct-sort">ترتیب نمایش</label><input id="ct-sort" type="number" class="input ltr-num" wire:model="form.sort_order"></div>
                    <div><label class="label" for="ct-start">زمان شروع نمایش (اختیاری)</label><input id="ct-start" type="datetime-local" dir="ltr" class="input ltr-num" wire:model="form.starts_at"></div>
                    <div><label class="label" for="ct-end">زمان پایان نمایش (اختیاری)</label><input id="ct-end" type="datetime-local" dir="ltr" class="input ltr-num" wire:model="form.ends_at"></div>
                    <div class="md:col-span-2"><label class="label" for="ct-text">متن بلند (بخش داستان یا کالکشن)</label><textarea id="ct-text" class="textarea" wire:model="form.text"></textarea></div>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="form.is_active"> نمایش در صفحه اصلی</label>

            @elseif ($tab === 'banners')
                <h2 class="font-semibold">{{ $editingId ? 'ویرایش بنر' : 'بنر جدید' }}</h2>
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label class="label" for="bn-title">عنوان *</label><input id="bn-title" type="text" class="input" wire:model="form.title"></div>
                    <div><label class="label" for="bn-sub">زیرعنوان</label><input id="bn-sub" type="text" class="input" wire:model="form.subtitle"></div>
                    <div><label class="label" for="bn-link">لینک</label><input id="bn-link" type="text" dir="ltr" class="input ltr-num" wire:model="form.link"></div>
                    <div><label class="label" for="bn-btn">متن دکمه</label><input id="bn-btn" type="text" class="input" wire:model="form.button_text"></div>
                    <div><label class="label" for="bn-img">تصویر</label><input id="bn-img" type="file" class="input" wire:model="image" accept="image/jpeg,image/png,image/webp"></div>
                    <div><label class="label" for="bn-sort">ترتیب</label><input id="bn-sort" type="number" class="input ltr-num" wire:model="form.sort_order"></div>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="form.is_active"> فعال</label>

            @elseif ($tab === 'pages')
                <h2 class="font-semibold">{{ $editingId ? 'ویرایش صفحه' : 'صفحه جدید' }}</h2>
                <div class="grid gap-4 md:grid-cols-2">
                    <div><label class="label" for="pg-title">عنوان *</label><input id="pg-title" type="text" class="input" wire:model="form.title"></div>
                    <div><label class="label" for="pg-slug">نشانی صفحه (slug)</label><input id="pg-slug" type="text" dir="ltr" class="input ltr-num" wire:model="form.slug"><p class="help-text">آدرس نهایی: /pages/نامک</p></div>
                    <div class="md:col-span-2"><label class="label" for="pg-body">متن صفحه (HTML ساده)</label><textarea id="pg-body" class="textarea" rows="8" wire:model="form.body"></textarea></div>
                    <div><label class="label" for="pg-mt">عنوان سئو</label><input id="pg-mt" type="text" class="input" wire:model="form.meta_title"></div>
                    <div><label class="label" for="pg-md">توضیح سئو</label><input id="pg-md" type="text" class="input" wire:model="form.meta_description"></div>
                    <div><label class="label" for="pg-sort">ترتیب</label><input id="pg-sort" type="number" class="input ltr-num" wire:model="form.sort_order"></div>
                </div>
                <div class="flex gap-5 text-sm"><label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.is_active"> منتشرشده</label><label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.show_in_footer"> نمایش در فوتر</label></div>

            @else
                <h2 class="font-semibold">{{ $editingId ? 'ویرایش مقاله' : 'مقاله جدید' }}</h2>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="md:col-span-2"><label class="label" for="po-title">عنوان *</label><input id="po-title" type="text" class="input" wire:model="form.title" required></div>
                    <div><label class="label" for="po-slug">نامک (اختیاری)</label><input id="po-slug" type="text" dir="ltr" class="input ltr-num" wire:model="form.slug"></div>
                    <div><label class="label" for="po-cat">دسته</label><select id="po-cat" class="select" wire:model="form.post_category_id"><option value="">بدون دسته</option>@foreach($postCategories as $pc)<option value="{{ $pc->id }}">{{ $pc->name }}</option>@endforeach</select></div>
                    <div class="md:col-span-2"><label class="label" for="po-ex">خلاصه</label><textarea id="po-ex" class="textarea !min-h-[70px]" wire:model="form.excerpt"></textarea></div>
                    <div class="md:col-span-2"><label class="label" for="po-body">متن مقاله (HTML ساده) *</label><textarea id="po-body" class="textarea" rows="10" wire:model="form.body" required></textarea>@error('form.body')<p class="error-text">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="po-img">تصویر شاخص</label><input id="po-img" type="file" class="input" wire:model="image" accept="image/jpeg,image/png,image/webp"></div>
                    <div><label class="label" for="po-status">وضعیت</label><select id="po-status" class="select" wire:model="form.status"><option value="draft">پیش‌نویس</option><option value="published">منتشرشده</option></select></div>
                    <div><label class="label" for="po-pub">تاریخ انتشار (اختیاری — برای زمان‌بندی)</label><input id="po-pub" type="datetime-local" dir="ltr" class="input ltr-num" wire:model="form.published_at"></div>
                    <div><label class="label" for="po-mt">عنوان سئو</label><input id="po-mt" type="text" class="input" wire:model="form.meta_title"></div>
                    <div><label class="label" for="po-md">توضیح سئو</label><input id="po-md" type="text" class="input" wire:model="form.meta_description"></div>
                </div>
            @endif

            <div class="flex gap-2">
                <button type="submit" class="btn btn-primary">ذخیره</button>
                <button type="button" class="btn btn-ghost" wire:click="$set('showForm', false)">انصراف</button>
            </div>
        </form>
    @endif

    <section class="panel">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-semibold">{{ ['sections' => 'بخش‌های صفحه اصلی (ترتیب و فعال‌سازی)', 'banners' => 'بنرها', 'pages' => 'صفحه‌ها', 'posts' => 'مقالات مجله'][$tab] }}</h2>
            @if ($tab !== 'sections')<button type="button" class="btn btn-primary btn-sm" wire:click="create">افزودن جدید</button>@endif
        </div>

        @if ($tab === 'sections')
            <div class="table-wrap"><table class="table">
                <thead><tr><th>بخش</th><th>نوع</th><th>عنوان</th><th>ترتیب</th><th>وضعیت</th><th></th></tr></thead>
                <tbody>
                    @foreach ($sections as $s)
                        <tr wire:key="sec-{{ $s->id }}">
                            <td><bdi class="ltr-num text-xs">{{ $s->key }}</bdi></td>
                            <td class="text-xs muted">{{ $s->type }}</td>
                            <td>{{ $s->title ?: '—' }}</td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($s->sort_order) }}</td>
                            <td>@if($s->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge">غیرفعال</span>@endif</td>
                            <td><button type="button" class="btn btn-sm btn-soft" wire:click="editSection({{ $s->id }})">ویرایش</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @elseif ($tab === 'banners')
            <div class="table-wrap"><table class="table">
                <thead><tr><th>عنوان</th><th>لینک</th><th>ترتیب</th><th>وضعیت</th><th></th></tr></thead>
                <tbody>
                    @forelse ($banners as $b)
                        <tr wire:key="bn-{{ $b->id }}"><td class="font-medium">{{ $b->title }}</td><td class="text-xs ltr-num" dir="ltr">{{ $b->link }}</td><td class="ltr-num">{{ \App\Support\Persian::digits($b->sort_order) }}</td><td>@if($b->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge">غیرفعال</span>@endif</td><td><div class="flex gap-1 justify-end"><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $b->id }})">ویرایش</button><button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete({{ $b->id }})" wire:confirm="حذف شود؟">حذف</button></div></td></tr>
                    @empty
                        <tr><td colspan="5" class="text-center muted py-6">بنری ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        @elseif ($tab === 'pages')
            <div class="table-wrap"><table class="table">
                <thead><tr><th>عنوان</th><th>نشانی</th><th>فوتر</th><th>وضعیت</th><th></th></tr></thead>
                <tbody>
                    @foreach ($pages as $p)
                        <tr wire:key="pg-{{ $p->id }}"><td class="font-medium">{{ $p->title }}</td><td class="ltr-num text-xs" dir="ltr">/pages/{{ $p->slug }}</td><td>@if($p->show_in_footer)<span class="badge badge-soft">دارد</span>@endif</td><td>@if($p->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge">غیرفعال</span>@endif</td><td><div class="flex gap-1 justify-end"><a href="{{ route('page.show', $p->slug) }}" target="_blank" class="btn btn-sm btn-ghost">مشاهده</a><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $p->id }})">ویرایش</button><button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete({{ $p->id }})" wire:confirm="حذف شود؟">حذف</button></div></td></tr>
                    @endforeach
                </tbody>
            </table></div>
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th>عنوان</th><th>دسته</th><th>وضعیت</th><th>انتشار</th><th>بازدید</th><th></th></tr></thead>
                <tbody>
                    @forelse ($posts as $post)
                        <tr wire:key="po-{{ $post->id }}">
                            <td class="font-medium">{{ $post->title }}<div class="text-xs muted ltr-num" dir="ltr">/blog/{{ $post->slug }}</div></td>
                            <td>{{ $post->category?->name ?? '—' }}</td>
                            <td>@if($post->status === 'published')<span class="badge badge-success">منتشرشده</span>@else<span class="badge badge-soft">پیش‌نویس</span>@endif</td>
                            <td class="text-xs muted">{{ $post->published_at ? jalali($post->published_at) : '—' }}</td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($post->views_count) }}</td>
                            <td><div class="flex gap-1 justify-end"><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $post->id }})">ویرایش</button><button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete({{ $post->id }})" wire:confirm="حذف شود؟">حذف</button></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center muted py-6">مقاله‌ای ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            <div class="mt-4">{{ $posts->onEachSide(2)->links('components.pagination') }}</div>
        @endif
    </section>
</div>
