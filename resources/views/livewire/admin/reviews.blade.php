<div class="space-y-5">
    <div class="flex flex-wrap gap-2 items-center">
        @foreach (['pending' => 'در انتظار تایید', 'approved' => 'تاییدشده', 'rejected' => 'ردشده', 'all' => 'همه'] as $k => $v)
            <button type="button" class="chip {{ $status === $k && ! $reportedOnly ? 'chip-active' : '' }}" wire:click="$set('status', '{{ $k }}'); $set('reportedOnly', false)">{{ $v }} @if(isset($counts[$k]))({{ \App\Support\Persian::digits($counts[$k]) }})@endif</button>
        @endforeach
        <button type="button" class="chip {{ $reportedOnly ? 'chip-active' : '' }}" wire:click="$set('reportedOnly', true); $set('status', 'all')">گزارش‌شده ({{ \App\Support\Persian::digits($counts['reported']) }})</button>
    </div>

    <section class="panel">
        <input type="search" class="input !min-h-[42px] max-w-xs mb-4" placeholder="جستجو در نظرات..." wire:model.live.debounce.400ms="search" aria-label="جستجوی نظر">
        <div class="space-y-3">
            @forelse ($reviews as $review)
                <article class="p-4 rounded-2xl" style="background: var(--surface-2)" wire:key="rev-{{ $review->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium text-sm">{{ $review->user?->displayName() }}</span>
                            <span class="text-xs muted">برای</span>
                            <a href="{{ route('product.show', $review->product?->slug) }}" target="_blank" class="text-xs text-accent">{{ $review->product?->name }}</a>
                            @if ($review->is_verified_purchase)<span class="badge badge-success">خرید تاییدشده</span>@endif
                            @if ($review->is_reported)<span class="badge badge-danger">گزارش‌شده</span>@endif
                            <span class="badge {{ $review->status === 'approved' ? 'badge-success' : ($review->status === 'rejected' ? 'badge-danger' : 'badge-warning') }}">{{ ['pending' => 'در انتظار', 'approved' => 'تاییدشده', 'rejected' => 'ردشده'][$review->status] ?? $review->status }}</span>
                        </div>
                        <span class="flex items-center gap-0.5">
                            @for ($i = 1; $i <= 5; $i++)<x-icon name="star" class="w-3.5 h-3.5" style="color: var(--accent-2); {{ $i <= $review->rating ? 'fill: currentColor' : '' }}" />@endfor
                        </span>
                    </div>
                    @if ($review->title)<h3 class="font-semibold text-sm">{{ $review->title }}</h3>@endif
                    <p class="text-sm leading-8 muted mt-1">{{ $review->body }}</p>
                    <div class="flex flex-wrap items-center justify-between gap-2 mt-3 text-xs muted">
                        <span>{{ jalali($review->created_at, true) }}</span>
                        <div class="flex gap-1">
                            @if ($review->status !== 'approved')<button type="button" class="btn btn-sm btn-primary" wire:click="moderate({{ $review->id }}, 'approved')">تایید</button>@endif
                            @if ($review->status !== 'rejected')<button type="button" class="btn btn-sm btn-soft" wire:click="moderate({{ $review->id }}, 'rejected')">رد</button>@endif
                            <button type="button" class="btn btn-sm btn-ghost text-danger" wire:click="delete({{ $review->id }})" wire:confirm="این نظر حذف شود؟">حذف</button>
                        </div>
                    </div>
                </article>
            @empty
                <p class="text-center muted py-8">نظری با این فیلتر یافت نشد.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $reviews->onEachSide(2)->links('components.pagination') }}</div>
    </section>
</div>
