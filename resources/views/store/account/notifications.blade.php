@component('layouts.store', ['title' => 'اعلان‌ها | '.setting('store_name', 'الی گالری')])
    <div class="container-eli py-10">
        <div class="flex items-center justify-between gap-4 mb-6">
            <h1 class="section-title">اعلان‌ها</h1>
            <form method="POST" action="{{ route('account.notifications.read') }}">@csrf<button type="submit" class="btn btn-soft btn-sm">خواندن همه</button></form>
        </div>
        @include('store.account._nav')

        @if ($notifications->isEmpty())
            <div class="panel text-center py-14"><p class="muted">اعلانی ندارید.</p></div>
        @else
            <div class="space-y-3">
                @foreach ($notifications as $n)
                    <div class="panel flex items-start gap-3 {{ $n->read_at ? '' : 'border-2' }}" style="{{ $n->read_at ? '' : 'border-color: var(--accent)' }}">
                        <span class="w-10 h-10 rounded-full grid place-items-center shrink-0" style="background: var(--surface-2)"><x-icon :name="$n->channel === 'sms' ? 'phone' : 'mail'" class="w-4 h-4 text-accent" /></span>
                        <div class="flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-semibold text-sm">{{ $n->title }}</h2>
                                @if ($n->channel === 'sms')<span class="badge">پیامک — {{ $n->status === 'sent' ? 'ارسال شد' : 'ارسال نشد' }}</span>@endif
                                @unless ($n->read_at)<span class="badge badge-accent">جدید</span>@endunless
                            </div>
                            <p class="text-sm muted leading-8 mt-1">{{ $n->body }}</p>
                            <div class="flex items-center gap-3 mt-2 text-xs muted">
                                <span>{{ jalali($n->created_at, true) }}</span>
                                @if ($n->link)<a href="{{ $n->link }}" class="text-accent">مشاهده</a>@endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-6">{{ $notifications->onEachSide(2)->links('components.pagination-links') }}</div>
        @endif
    </div>
@endcomponent
