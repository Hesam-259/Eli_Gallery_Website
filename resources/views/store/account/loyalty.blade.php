@component('layouts.store', ['title' => 'باشگاه مشتریان | '.setting('store_name', 'الی گالری')])
    <div class="container-eli py-10">
        <h1 class="section-title mb-6">باشگاه مشتریان</h1>
        @include('store.account._nav')

        <div class="grid gap-4 sm:grid-cols-3 mb-8">
            <div class="stat-card"><span class="muted text-xs">امتیاز قابل استفاده</span><div class="stat-value">{{ \App\Support\Persian::digits($balance) }}</div></div>
            <div class="stat-card"><span class="muted text-xs">مجموع امتیاز کسب‌شده</span><div class="stat-value">{{ \App\Support\Persian::digits($account->lifetime_points) }}</div></div>
            <div class="stat-card"><span class="muted text-xs">سطح فعلی</span><div class="stat-value">{{ $tier?->name ?? 'استاندارد' }}</div><span class="text-xs muted">هر امتیاز = {{ toman(setting('loyalty_point_value_toman', 500)) }}</span></div>
        </div>

        @if ($debt > 0)
            <div class="panel mb-6" role="status" style="border-color: var(--accent-2)">
                <p class="text-sm leading-8">به دلیل بازگشت وجه سفارش، <b>{{ \App\Support\Persian::digits($debt) }}</b> امتیاز بدهی دارید. امتیازهای کسب‌شده بعدی ابتدا این بدهی را پرداخت می‌کنند و تا تسویه کامل، موجودی قابل استفاده شما صفر است.</p>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-[1fr_360px]">
            <section class="panel">
                <h2 class="font-semibold mb-4">تاریخچه امتیازها</h2>
                <p class="text-xs muted mb-4">امتیازهای تراکنش‌های آزمایشی با برچسب «آزمایشی» نمایش داده می‌شوند و قابل استفاده نیستند.</p>
                @if ($transactions->isEmpty())
                    <p class="muted text-sm">هنوز تراکنش امتیازی ثبت نشده است.</p>
                @else
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>تاریخ</th><th>شرح</th><th>نوع</th><th>امتیاز</th></tr></thead>
                            <tbody>
                                @foreach ($transactions as $txn)
                                    <tr>
                                        <td>{{ jalali($txn->created_at) }}</td>
                                        <td>{{ $txn->reason }} @if($txn->is_test)<span class="badge badge-warning">آزمایشی</span>@endif</td>
                                        <td>{{ ['earn' => 'کسب', 'redeem' => 'استفاده', 'adjust' => 'تعدیل', 'expire' => 'انقضا', 'referral' => 'معرفی', 'birthday' => 'تولد', 'reversal' => 'برگشت'][$txn->type] ?? $txn->type }}</td>
                                        <td class="ltr-num {{ $txn->points >= 0 ? 'text-success' : 'text-danger' }}" dir="ltr">{{ $txn->points >= 0 ? '+' : '' }}{{ \App\Support\Persian::digits($txn->points) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <aside class="space-y-4">
                <div class="panel">
                    <h2 class="font-semibold mb-3">سطح‌های باشگاه</h2>
                    <ul class="space-y-3 text-sm">
                        @foreach ($tiers as $t)
                            <li class="flex items-start justify-between gap-2 pb-2 border-b" style="border-color: var(--line)">
                                <span>
                                    <span class="font-medium">{{ $t->name }}</span>
                                    <span class="block text-xs muted mt-0.5">{{ $t->perks }}</span>
                                </span>
                                <span class="badge {{ $account->tier_slug === $t->slug ? 'badge-accent' : '' }}">{{ \App\Support\Persian::digits($t->min_points) }}+</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="panel">
                    <h2 class="font-semibold mb-2">معرفی دوستان</h2>
                    @php $profile = auth()->user()->ensureProfile(); @endphp
                    <p class="text-sm muted leading-8 mb-3">کد معرف شما: <bdi class="ltr-num font-semibold" style="color: var(--ink)">{{ $profile->referral_code }}</bdi></p>
                    <p class="text-sm muted leading-8 mb-3">لینک دعوت: <bdi class="text-xs ltr-num" style="word-break: break-all">{{ route('login') }}?ref={{ $profile->referral_code }}</bdi></p>
                    <p class="text-xs muted leading-7">با اولین خرید دوست شما، {{ \App\Support\Persian::digits(setting('referral_reward_points', 150)) }} امتیاز هدیه می‌گیرید و او {{ \App\Support\Persian::digits(setting('referral_referee_points', 50)) }} امتیاز دریافت می‌کند.</p>
                    @if ($referrals->isNotEmpty())
                        <ul class="mt-3 space-y-1 text-xs muted">
                            @foreach ($referrals as $ref)
                                <li class="flex justify-between"><span>{{ $ref->referee?->displayName() }}</span><span class="badge {{ $ref->status === 'rewarded' ? 'badge-success' : '' }}">{{ $ref->status === 'rewarded' ? 'پاداش داده شد' : 'در انتظار خرید' }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </aside>
        </div>
    </div>
@endcomponent
