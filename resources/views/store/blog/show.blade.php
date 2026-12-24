@php
    $schema = [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => $post->title,
        'description' => $post->excerpt,
        'image' => [media_url($post->featured_image ?: 'images/demo/coat.jpg')],
        'datePublished' => optional($post->published_at)->toAtomString(),
        'dateModified' => optional($post->updated_at)->toAtomString(),
        'author' => ['@type' => 'Organization', 'name' => setting('store_name', 'الی گالری')],
        'publisher' => ['@type' => 'Organization', 'name' => setting('store_name', 'الی گالری'), 'logo' => ['@type' => 'ImageObject', 'url' => asset('icons/icon-512.png')]],
    ];
@endphp
<div class="container-eli py-10">
    <nav class="text-xs muted flex items-center gap-2 flex-wrap mb-6" aria-label="مسیر صفحه">
        <a href="{{ route('home') }}" class="hover:text-accent">خانه</a><span>/</span>
        <a href="{{ route('blog.index') }}" class="hover:text-accent">مجله استایل</a><span>/</span>
        <span style="color: var(--ink)">{{ $post->title }}</span>
    </nav>

    <article class="max-w-3xl mx-auto">
        <span class="eyebrow">{{ $post->category?->name ?? 'مجله استایل' }}</span>
        <h1 class="text-2xl md:text-4xl font-bold mt-3 leading-[1.6]">{{ $post->title }}</h1>
        <div class="flex items-center gap-3 text-xs muted mt-4">
            <span>{{ jalali($post->published_at) }}</span>
            <span>·</span>
            <span>{{ $post->author?->name ?: setting('store_name', 'الی گالری') }}</span>
            <span>·</span>
            <span>{{ \App\Support\Persian::digits($post->views_count) }} بازدید</span>
        </div>
        <div class="editorial-frame mt-7" style="aspect-ratio: 16/9">
            <img src="{{ media_url($post->featured_image ?: 'images/demo/coat.jpg') }}" alt="{{ $post->title }}" width="1392" height="752">
        </div>
        @if ($post->excerpt)
            <p class="text-lg leading-9 mt-7" style="color: var(--ink-soft)">{{ $post->excerpt }}</p>
        @endif
        <div class="leading-10 mt-4 space-y-4 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:mt-8 [&_h3]:text-lg [&_h3]:font-semibold [&_ul]:list-disc [&_ul]:ps-6 [&_li]:leading-9" style="color: var(--ink-soft)">
            {!! \App\Support\HtmlSanitizer::clean($post->body) !!}
        </div>
        <div class="mt-10 panel flex flex-wrap items-center justify-between gap-4" style="background: var(--surface-2)">
            <span class="text-sm">محصولات کالکشن‌های الی گالری را ببینید.</span>
            <a href="{{ route('products.index') }}" class="btn btn-primary btn-sm">مشاهده محصولات</a>
        </div>
    </article>

    @if ($related->isNotEmpty())
        <section class="mt-14 max-w-5xl mx-auto">
            <h2 class="section-title mb-6">مقالات مرتبط</h2>
            <div class="grid gap-6 md:grid-cols-3">
                @foreach ($related as $item)
                    <a href="{{ route('blog.show', $item->slug) }}" class="editorial-link">
                        <div class="editorial-frame" style="aspect-ratio: 16/10">
                            <img src="{{ media_url($item->featured_image ?: 'images/demo/coat.jpg') }}" alt="{{ $item->title }}" loading="lazy" width="880" height="1184">
                        </div>
                        <h3 class="font-semibold mt-3 leading-8">{{ $item->title }}</h3>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>
