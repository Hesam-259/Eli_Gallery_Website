<div class="space-y-6">
    @if ($showForm)
        <form wire:submit="save" class="panel space-y-4" style="background: var(--surface-2)">
            <h2 class="font-semibold">{{ $editingId ? 'ویرایش مدیر' : 'مدیر جدید' }}</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <div><label class="label" for="st-name">نام *</label><input id="st-name" type="text" class="input" wire:model="form.name">@error('form.name')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="st-email">ایمیل *</label><input id="st-email" type="email" dir="ltr" class="input ltr-num" wire:model="form.email">@error('form.email')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="st-mobile">موبایل</label><input id="st-mobile" type="tel" dir="ltr" class="input ltr-num" wire:model="form.mobile"></div>
                <div>
                    <label class="label" for="st-role">نقش *</label>
                    <select id="st-role" class="select" wire:model="form.role_id">
                        <option value="">انتخاب کنید</option>
                        @foreach ($roles as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                    </select>
                    @error('form.role_id')<p class="error-text">{{ $message }}</p>@enderror
                </div>
                <div><label class="label" for="st-pass">رمز عبور {{ $editingId ? '(برای تغییر پر کنید)' : '*' }}</label><input id="st-pass" type="password" dir="ltr" class="input ltr-num" wire:model="form.password" autocomplete="new-password">@error('form.password')<p class="error-text">{{ $message }}</p>@enderror</div>
                <div class="flex items-end pb-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" class="checkbox" wire:model="form.is_active"> فعال</label></div>
            </div>
            <div class="flex gap-2"><button type="submit" class="btn btn-primary">ذخیره</button><button type="button" class="btn btn-ghost" wire:click="$set('showForm', false)">انصراف</button></div>
        </form>
    @endif

    <section class="panel">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-semibold">حساب‌های مدیر</h2>
            <button type="button" class="btn btn-primary btn-sm" wire:click="create">مدیر جدید</button>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>نام</th><th>ایمیل</th><th>نقش</th><th>وضعیت</th><th>آخرین ورود</th><th></th></tr></thead>
                <tbody>
                    @foreach ($admins as $admin)
                        <tr wire:key="adm-{{ $admin->id }}">
                            <td class="font-medium">{{ $admin->name }} @if($admin->id === auth()->id())<span class="badge badge-soft">شما</span>@endif</td>
                            <td><bdi class="ltr-num">{{ $admin->email }}</bdi></td>
                            <td>{{ $admin->role?->name ?? '—' }}</td>
                            <td>@if($admin->is_active)<span class="badge badge-success">فعال</span>@else<span class="badge badge-danger">غیرفعال</span>@endif</td>
                            <td class="text-xs muted">{{ optional(\App\Models\LoginEvent::where('user_id', $admin->id)->where('success', true)->latest('id')->first())->created_at ? jalali(\App\Models\LoginEvent::where('user_id', $admin->id)->where('success', true)->latest('id')->first()->created_at, true) : '—' }}</td>
                            <td><div class="flex gap-1 justify-end"><button type="button" class="btn btn-sm btn-soft" wire:click="edit({{ $admin->id }})">ویرایش</button>@if($admin->id !== auth()->id())<button type="button" class="btn btn-sm btn-ghost" wire:click="toggleActive({{ $admin->id }})" wire:confirm="وضعیت این حساب تغییر کند؟">{{ $admin->is_active ? 'غیرفعال' : 'فعال' }}</button>@endif</div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid gap-6 xl:grid-cols-[1fr_1.2fr]">
        <section class="panel">
            <h2 class="font-semibold mb-4">نقش‌ها</h2>
            <div class="space-y-2">
                @foreach ($roles as $role)
                    <button type="button" wire:click="editRole({{ $role->id }})" class="w-full text-start p-3 rounded-xl border transition-all {{ $editingRoleId === $role->id ? '' : 'hover:bg-surface-2' }}" style="border-color: {{ $editingRoleId === $role->id ? 'var(--accent)' : 'var(--line)' }}; background: {{ $editingRoleId === $role->id ? 'var(--accent-soft)' : '' }}" wire:key="role-{{ $role->id }}">
                        <span class="flex items-center justify-between gap-2">
                            <span class="font-medium text-sm">{{ $role->name }} <span class="text-xs muted ltr-num">/{{ $role->slug }}</span></span>
                            <span class="text-xs muted ltr-num">{{ \App\Support\Persian::digits($role->permissions_count) }} دسترسی · {{ \App\Support\Persian::digits($role->users_count) }} کاربر</span>
                        </span>
                        <span class="block text-xs muted mt-0.5">{{ $role->description }}</span>
                    </button>
                @endforeach
            </div>
        </section>

        <section class="panel">
            @if ($editingRole)
                <h2 class="font-semibold mb-1">دسترسی‌های نقش «{{ $editingRole->name }}»</h2>
                <p class="text-xs muted mb-4">تغییرات فقط برای کاربران همین نقش اعمال می‌شود. مجوزها در سرور بررسی می‌شوند، نه فقط در منو.</p>
                @if ($editingRole->slug === 'super-admin')
                    <p class="text-sm muted">نقش مدیر ارشد به همه بخش‌ها دسترسی کامل دارد و قابل تغییر نیست.</p>
                @else
                    <div class="space-y-4 max-h-[55vh] overflow-y-auto pe-1">
                        @foreach ($permissions as $group => $perms)
                            <div>
                                <h3 class="text-xs font-semibold muted mb-2">{{ ['general' => 'عمومی', 'catalog' => 'کاتالوگ', 'inventory' => 'انبار', 'sales' => 'فروش و مشتری', 'marketing' => 'بازاریابی', 'support' => 'پشتیبانی', 'content' => 'محتوا', 'system' => 'سیستم'][$group] ?? $group }}</h3>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach ($perms as $perm)
                                        <label class="flex items-center gap-2 text-sm p-2 rounded-lg" style="background: var(--surface-2)">
                                            <input type="checkbox" class="checkbox" value="{{ $perm->id }}" wire:model="rolePermissions"> {{ $perm->name }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-primary mt-4" wire:click="saveRole">ذخیره دسترسی‌ها</button>
                @endif
            @else
                <p class="text-sm muted">برای مشاهده و ویرایش دسترسی‌ها یک نقش را انتخاب کنید.</p>
            @endif
        </section>
    </div>
</div>
