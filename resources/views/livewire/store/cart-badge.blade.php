<span class="contents">
    @if ($count > 0)
        <span class="absolute -top-0.5 -end-0.5 min-w-[18px] h-[18px] rounded-full bg-accent text-[10px] font-bold flex items-center justify-center px-1 leading-none" style="color: var(--accent-ink)" aria-label="{{ $count }} قلم در سبد خرید">{{ \App\Support\Persian::digits($count) }}</span>
    @endif
</span>
