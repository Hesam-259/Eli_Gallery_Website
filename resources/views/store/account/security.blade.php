@component('layouts.store', ['title' => 'امنیت حساب | '.setting('store_name', 'الی گالری')])
    <div class="container-eli py-10">
        <h1 class="section-title mb-6">امنیت حساب</h1>
        @include('store.account._nav')

        @if (session('status'))<div class="p-3 rounded-xl mb-4 text-sm" style="background: color-mix(in srgb, var(--success) 12%, transparent); color: var(--success)">{{ session('status') }}</div>@endif

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="panel">
                <h2 class="font-semibold mb-3">روش ورود</h2>
                <p class="text-sm muted leading-8">ورود به حساب فقط با شماره موبایل تاییدشده و رمز یک‌بارمصرف انجام می‌شود. رمز عبوری برای حساب شما ذخیره نشده است.</p>
                <p class="text-sm mt-3">موبایل تاییدشده: <bdi class="ltr-num font-semibold">{{ \App\Support\Persian::digits(auth()->user()->mobile) }}</bdi></p>
            </section>

            <section class="panel">
                <h2 class="font-semibold mb-3">نشست‌های فعال</h2>
                @if (count($sessions))
                    <ul class="space-y-2 text-xs muted">
                        @foreach ($sessions as $s)
                            <li class="flex items-center justify-between gap-2 pb-2 border-b" style="border-color: var(--line)">
                                <span class="truncate">{{ \Illuminate\Support\Str::limit($s->user_agent ?? 'دستگاه ناشناس', 60) }} — <bdi class="ltr-num">{{ $s->ip_address }}</bdi></span>
                                <span class="shrink-0">{{ $s->id === session()->getId() ? 'همین دستگاه' : jalali(\Carbon\Carbon::createFromTimestamp($s->last_activity), true) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-sm muted">نشستی برای نمایش ثبت نشده است.</p>
                @endif
                <form method="POST" action="{{ route('account.security.revoke') }}" class="mt-4">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">خروج از سایر دستگاه‌ها</button>
                </form>
            </section>
        </div>
    </div>
@endcomponent
