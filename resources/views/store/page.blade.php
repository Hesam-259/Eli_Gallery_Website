<div>
    <div class="container-eli py-10">
        <nav class="text-xs muted flex items-center gap-2 mb-6" aria-label="مسیر صفحه">
            <a href="{{ route('home') }}" class="hover:text-accent">خانه</a><span>/</span><span style="color: var(--ink)">{{ $page->title }}</span>
        </nav>
        <div class="max-w-3xl mx-auto panel">
            <h1 class="section-title mb-6">{{ $page->title }}</h1>
            <div class="leading-9 space-y-4 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:mt-6 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:mt-5 [&_ul]:list-disc [&_ul]:ps-6 [&_ul]:space-y-1 [&_li]:leading-8" style="color: var(--ink-soft)">
                {!! \App\Support\HtmlSanitizer::clean($page->body) !!}
            </div>
            @if ($page->slug === 'contact')
                <div class="mt-8 flex flex-wrap gap-3">
                    @auth<a href="{{ route('account.support') }}" class="btn btn-primary">گفتگو با پشتیبانی</a>@else<a href="{{ route('login') }}" class="btn btn-primary">ورود و گفتگو با پشتیبانی</a>@endauth
                    <a href="{{ route('track') }}" class="btn btn-outline">پیگیری سفارش</a>
                </div>
            @endif
        </div>
    </div>
</div>
