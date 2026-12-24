<div class="space-y-6">
    <div class="flex flex-wrap gap-2">
        @foreach (['coupons' => 'کدهای تخفیف', 'giftcards' => 'کارت هدیه', 'campaigns' => 'کمپین‌ها', 'newsletter' => 'خبرنامه', 'tiers' => 'سطوح وفاداری'] as $key => $label)
            <button type="button" class="chip {{ $tab === $key ? 'chip-active' : '' }}" wire:click="setTab('{{ $key }}')">{{ $label }}</button>
        @endforeach
    </div>

    @if ($showForm && $tab === 'coupons')
        <form wire:submit="save" class="panel space-y-4" style="background: var(--surface-2)">
            <h2 class="font-semibold">{{ $editingId ? ($tab === 'giftcards' ? 'ویرایش کارت هدیه' : 'ویرایش کد تخفیف') : ($tab === 'giftcards' ? 'صدور کارت هدیه' : 'کد تخفیف جدید') }}</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <div><label class="label" for="cp-code">کد *</label><input id="cp-code" type="text" dir="ltr" class="input ltr-num" wire:model="form.code" required>@error('form.code')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="cp-desc">توضیح</label><input id="cp-desc" type="text" class="input" wire:model="form.description"></div>
                <div><label class="label" for="cp-type">نوع</label><select id="cp-type" class="select" wire:model="form.type"><option value="percent">درصدی</option><option value="fixed">مبلغ ثابت (تومان)</option></select></div>
                <div><label class="label" for="cp-val">مقدار * <span class="muted text-xs">(درصد یا تومان)</span></label><input id="cp-val" type="number" class="input ltr-num" wire:model="form.value" required>@error('form.value')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="cp-min">حداقل مبلغ سفارش</label><input id="cp-min" type="number" class="input ltr-num" wire:model="form.min_order_total"></div>
                <div><label class="label" for="cp-max">حداکثر تخفیف (تومان)</label><input id="cp-max" type="number" class="input ltr-num" wire:model="form.max_discount"></div>
                <div><label class="label" for="cp-limit">سقف کل استفاده</label><input id="cp-limit" type="number" class="input ltr-num" wire:model="form.usage_limit"></div>
                <div><label class="label" for="cp-per">سقف هر کاربر</label><input id="cp-per" type="number" class="input ltr-num" wire:model="form.per_user_limit"></div>
                <div><label class="label" for="cp-cat">محدود به دسته (اختیاری)</label><select id="cp-cat" class="select" wire:model="form.category_id"><option value="">همه</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
                <div><label class="label" for="cp-prod">محدود به محصول (اختیاری)</label><select id="cp-prod" class="select" wire:model="form.product_id"><option value="">همه</option>@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                <div><label class="label" for="cp-start">شروع</label><input id="cp-start" type="datetime-local" dir="ltr" class="input ltr-num" wire:model="form.starts_at"></div>
                <div><label class="label" for="cp-end">پایان</label><input id="cp-end" type="datetime-local" dir="ltr" class="input ltr-num" wire:model="form.ends_at">@error('form.ends_at')<p class="error-text">{{ $message }}</p>@enderror</div>
            </div>
            <div class="flex gap-5 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.is_active"> فعال</label>
                <label class="flex items-center gap-2"><input type="checkbox" class="checkbox" wire:model="form.is_automatic"> تخفیف خودکار (بدون نیاز به کد)</label>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary">ذخیره</button><button type="button" class="btn btn-ghost" wire:click="$set('showForm', false)">انصراف</button></div>
        </form>
    @endif

    @if ($showForm && $tab === 'giftcards')
        <form wire:submit="save" class="panel space-y-4" style="background: var(--surface-2)">
            <h2 class="font-semibold">صدور کارت هدیه جدید</h2>
            <div class="grid gap-4 md:grid-cols-4">
                <div><label class="label" for="gc-code">کد (اختیاری — خودکار ساخته می‌شود)</label><input id="gc-code" type="text" dir="ltr" class="input ltr-num" wire:model="form.code">@error('form.code')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="gc-bal">مبلغ (تومان) *</label><input id="gc-bal" type="number" min="10000" class="input ltr-num" wire:model="form.initial_balance">@error('form.initial_balance')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="gc-exp">تاریخ انقضا (اختیاری)</label><input id="gc-exp" type="date" dir="ltr" class="input ltr-num" wire:model="form.expires_at">@error('form.expires_at')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="gc-note">یادداشت گیرنده</label><input id="gc-note" type="text" class="input" wire:model="form.recipient_note"></div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="form.is_test"> کارت آزمایشی (برای تست)</label>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary">صدور کارت هدیه</button><button type="button" class="btn btn-ghost" wire:click="$set('showForm', false)">انصراف</button></div>
        </form>
    @endif

    @if ($showForm && $tab === 'campaigns')
        <form wire:submit="save" class="panel space-y-4" style="background: var(--surface-2)">
            <h2 class="font-semibold">{{ $editingId ? 'ویرایش کمپین' : 'کمپین جدید' }}</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div><label class="label" for="cm-name">نام کمپین *</label><input id="cm-name" type="text" class="input" wire:model="form.name" required></div>
                <div><label class="label" for="cm-channel">کانال</label><select id="cm-channel" class="select" wire:model="form.channel"><option value="in_app">اعلان درون‌برنامه‌ای</option><option value="sms">پیامک</option><option value="email">ایمیل</option></select></div>
                <div><label class="label" for="cm-seg">مخاطبان</label><select id="cm-seg" class="select" wire:model="form.segment">
                    @foreach (['all' => 'همه مشتریان', 'vip' => 'مشتریان VIP و طلایی', 'inactive' => 'مشتریان غیرفعال (۶۰ روز)', 'abandoned_cart' => 'سبد خرید رها شده', 'newsletter' => 'اعضای خبرنامه (ایمیل)'] as $k => $v)
                        <option value="{{ $k }}">{{ $v }} — {{ \App\Support\Persian::digits($segmentCounts[$k] ?? 0) }} نفر</option>
                    @endforeach
                </select></div>
                <div><label class="label" for="cm-subject">عنوان / موضوع</label><input id="cm-subject" type="text" class="input" wire:model="form.subject"></div>
                <div class="md:col-span-2"><label class="label" for="cm-body">متن پیام *</label><textarea id="cm-body" class="textarea" wire:model="form.body" required></textarea></div>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary">ذخیره پیش‌نویس</button><button type="button" class="btn btn-ghost" wire:click="$set('showForm', false)">انصراف</button></div>
        </form>
    @endif

    @if ($showForm && $tab === 'tiers')
        <form wire:submit="save" class="panel space-y-4" style="background: var(--surface-2)">
            <h2 class="font-semibold">{{ $editingId ? 'ویرایش سطح' : 'سطح جدید' }}</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <div><label class="label" for="t-name">نام *</label><input id="t-name" type="text" class="input" wire:model="form.name" required></div>
                <div><label class="label" for="t-slug">شناسه انگلیسی *</label><input id="t-slug" type="text" dir="ltr" class="input ltr-num" wire:model="form.slug" required>@error('form.slug')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="t-min">حداقل امتیاز خرید</label><input id="t-min" type="number" class="input ltr-num" wire:model="form.min_points"></div>
                <div><label class="label" for="t-mult">ضریب کسب امتیاز (مثلا 1.25)</label><input id="t-mult" type="number" step="0.05" min="1" max="5" class="input ltr-num" wire:model="form.earning_multiplier"></div>
                <div><label class="label" for="t-disc">درصد تخفیف ویژه</label><input id="t-disc" type="number" min="0" max="90" class="input ltr-num" wire:model="form.discount_percent"></div>
                <div><label class="label" for="t-sort">ترتیب</label><input id="t-sort" type="number" class="input ltr-num" wire:model="form.sort_order"></div>
                <div class="md:col-span-2"><label class="label" for="t-perks">مزایا</label><input id="t-perks" type="text" class="input" wire:model="form.perks"></div>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="form.is_active"> فعال</label>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary">ذخیره</button><button type="button" class="btn btn-ghost" wire:click="$set('showForm', false)">انصراف</button></div>
        </form>
    @endif

    <section class="panel">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-semibold">{{ ['coupons' => 'کدهای تخفیف', 'giftcards' => 'کارت‌های هدیه', 'campaigns' => 'کمپین‌ها', 'newsletter' => 'اعضای خبرنامه', 'tiers' => 'سطوح باشگاه مشتریان'][$tab] }}</h2>
            @if ($tab !== 'newsletter')
                <button type="button" class="btn btn-primary btn-sm" wire:click="create">{{ $tab === 'giftcards' ? 'صدور کارت هدیه' : 'افزودن جدید' }}</button>
            @endif
        </div>

        @if ($tab === 'coupons')
            <div class="table-wrap"><table class="table">
                <thead><tr><th>کد</th><th>نوع / مقدار</th><th>شرایط</th><th>استفاده</th><th>بازه</th><th>وضعیت</th><th></th></tr></thead>
                <tbody>
                    @forelse ($coupons as $c)
                        <tr wire:key="cp-{{ $c->id }}">
                            <td><bdi class="ltr-num font-semibold">{{ $c->code }}</bdi> @if($c->is_automatic)<span class="badge badge-soft">خودکار</span>@endif<div class="text-xs muted">{{ $c->description }}</div></td>
                            <td>{{ $c->type === 'percent' ? \App\Support\Persian::digits($c->value).'٪' : toman($c->value) }}</td>
                            <td class="text-xs muted">حداقل: {{ toman($c->min_order_total) }} @if($c->max_discount)<br>سقف: {{ toman($c->max_discount) }}@endif @if($c->category)<br>دسته: {{ $c->category->name }}@endif @if($c->product)<br>محصول: {{ \Illuminate\Support\Str::limit($c->product->name, 24) }}@endif</td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($c->used_count) }} / {{ $c->usage_limit ? \App\Support\Persian::digits($c->usage_limit) : '∞' }}</td>
                            <td class="text-xs muted">{{ $c->starts_at ? jalali($c->starts_at) : '—' }} تا {{ $c->ends_at ? jalali($c->ends_at) : '—' }}</td>
                            <td>@if($c->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge">غیرفعال</span>@endif</td>
                            <td><div class="flex gap-1 justify-end"><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $c->id }})">ویرایش</button><button type="button" class="btn btn-sm btn-ghost" wire:click="toggle('coupon', {{ $c->id }})">{{ $c->is_active ? 'غیرفعال' : 'فعال' }}</button><button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete('coupon', {{ $c->id }})" wire:confirm="حذف شود؟">حذف</button></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center muted py-6">کد تخفیفی ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table></div>

        @elseif ($tab === 'giftcards')
            <div class="table-wrap"><table class="table">
                <thead><tr><th>کد</th><th>موجودی اولیه</th><th>موجودی فعلی</th><th>انقضا</th><th>وضعیت</th><th></th></tr></thead>
                <tbody>
                    @forelse ($giftCards as $g)
                        <tr wire:key="gc-{{ $g->id }}">
                            <td><bdi class="ltr-num font-semibold">{{ $g->code }}</bdi> @if($g->is_test)<span class="badge badge-warning">آزمایشی</span>@endif<div class="text-xs muted">{{ $g->recipient_note }}</div></td>
                            <td>{{ toman($g->initial_balance) }}</td>
                            <td>{{ toman($g->balance) }}</td>
                            <td class="text-xs muted">{{ $g->expires_at ? jalali($g->expires_at) : 'بدون انقضا' }}</td>
                            <td>@if($g->isValid())<span class="badge badge-success">قابل استفاده</span>@else<span class="badge">غیرفعال/مصرف‌شده</span>@endif</td>
                            <td><div class="flex gap-1 justify-end"><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $g->id }})">ویرایش</button><button type="button" class="btn btn-sm btn-ghost" wire:click="toggle('giftcard', {{ $g->id }})">{{ $g->is_active ? 'غیرفعال' : 'فعال' }}</button></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center muted py-6">کارت هدیه‌ای ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table></div>

        @elseif ($tab === 'campaigns')
            @if ($campaignResult)
                <div class="p-3 rounded-xl mb-4 text-sm" style="background: var(--surface-2)">{{ $campaignResult }}</div>
            @endif
            @if (in_array(config('eli.sms.driver'), ['log', 'array'], true) || config('mail.default') === 'log')
                <div class="p-3 rounded-xl mb-4 text-xs leading-7" style="background: color-mix(in srgb, var(--warning) 12%, transparent); border: 1px dashed var(--warning)">
                    درایور پیامک: <bdi class="ltr-num">{{ config('eli.sms.driver') }}</bdi> · درایور ایمیل: <bdi class="ltr-num">{{ config('mail.default') }}</bdi>.
                    تا زمانی که درگاه پیامک یا SMTP واقعی در فایل .env تنظیم نشود، ارسال به مشتریان واقعی انجام نمی‌شود و در نتیجه کمپین صادقانه نمایش داده می‌شود.
                </div>
            @endif
            <div class="table-wrap"><table class="table">
                <thead><tr><th>نام</th><th>کانال / مخاطب</th><th>وضعیت</th><th>ارسال‌شده</th><th></th></tr></thead>
                <tbody>
                    @forelse ($campaigns as $c)
                        <tr wire:key="cm-{{ $c->id }}">
                            <td class="font-medium">{{ $c->name }}<div class="text-xs muted">{{ \Illuminate\Support\Str::limit($c->body, 60) }}</div></td>
                            <td class="text-xs">{{ ['in_app' => 'اعلان داخلی', 'sms' => 'پیامک', 'email' => 'ایمیل'][$c->channel] }} / {{ ['all' => 'همه', 'vip' => 'VIP', 'inactive' => 'غیرفعال', 'abandoned_cart' => 'سبد رها شده', 'newsletter' => 'خبرنامه'][$c->segment] }}</td>
                            <td><span class="badge {{ $c->status === 'sent' ? 'badge-success' : (in_array($c->status, ['failed']) ? 'badge-danger' : (in_array($c->status, ['partial', 'logged']) ? 'badge-warning' : 'badge-soft')) }}">{{ ['draft' => 'پیش‌نویس', 'queued' => 'در صف', 'processing' => 'در حال ارسال', 'sent' => 'ارسال‌شده/پذیرفته‌شده', 'partial' => 'ناقص (برخی ارسال/برخی خطا)', 'logged' => 'فقط ثبت در لاگ (تحویل نشده)', 'failed' => 'ناموفق'][$c->status] ?? $c->status }}</span></td>
                            <td class="ltr-num text-xs">{{ \App\Support\Persian::digits($c->sent_count) }} / {{ \App\Support\Persian::digits($c->recipients_count) }}@if($c->logged_count) <span class="muted">(لاگ: {{ \App\Support\Persian::digits($c->logged_count) }})</span>@endif @if($c->failed_count) <span class="text-danger">(ناموفق: {{ \App\Support\Persian::digits($c->failed_count) }})</span>@endif @if($c->uncertain_count) <span class="text-danger">(نامشخص: {{ \App\Support\Persian::digits($c->uncertain_count) }})</span>@endif</td>
                            <td><div class="flex gap-1 justify-end">@if(!in_array($c->status, ['sent', 'queued', 'processing']))<button type="button" class="btn btn-sm btn-primary" wire:click="sendCampaign({{ $c->id }})" wire:confirm="کمپین برای {{ \App\Support\Persian::digits($segmentCounts[$c->segment] ?? 0) }} گیرنده ارسال شود؟">ارسال</button>@endif<button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $c->id }})">ویرایش</button></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center muted py-6">کمپینی ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table></div>

        @elseif ($tab === 'newsletter')
            <div class="table-wrap"><table class="table">
                <thead><tr><th>ایمیل</th><th>وضعیت</th><th>تاریخ عضویت</th><th></th></tr></thead>
                <tbody>
                    @forelse ($subscribers as $s)
                        <tr><td><bdi class="ltr-num">{{ $s->email }}</bdi></td><td>@if($s->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge">لغو شده</span>@endif</td><td class="text-xs muted">{{ jalali($s->subscribed_at) }}</td><td><button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="deleteSubscriber({{ $s->id }})" wire:confirm="حذف شود؟">حذف</button></td></tr>
                    @empty
                        <tr><td colspan="4" class="text-center muted py-6">عضوی ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table></div>

        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th>سطح</th><th>حداقل امتیاز</th><th>ضریب</th><th>تخفیف</th><th>مزایا</th><th>وضعیت</th><th></th></tr></thead>
                <tbody>
                    @foreach ($tiers as $t)
                        <tr wire:key="tier-{{ $t->id }}">
                            <td class="font-medium">{{ $t->name }} <span class="text-xs muted ltr-num">/{{ $t->slug }}</span></td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($t->min_points) }}</td>
                            <td class="ltr-num">{{ $t->earning_multiplier }}</td>
                            <td class="ltr-num">{{ \App\Support\Persian::digits($t->discount_percent) }}٪</td>
                            <td class="text-xs muted">{{ $t->perks }}</td>
                            <td>@if($t->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge">غیرفعال</span>@endif</td>
                            <td><div class="flex gap-1 justify-end"><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $t->id }})">ویرایش</button><button type="button" class="btn btn-sm btn-ghost" wire:click="toggle('tier', {{ $t->id }})">{{ $t->is_active ? 'غیرفعال' : 'فعال' }}</button><button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete('tier', {{ $t->id }})" wire:confirm="حذف شود؟">حذف</button></div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
</div>
