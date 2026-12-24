<div>
    <div class="container-eli py-10">
        <div class="max-w-2xl mb-10">
            <span class="eyebrow">مجله استایل</span>
            <h1 class="section-title mt-3">{{ $category ? 'مقالات '.$category->name : 'مجله استایل الی گالری' }}</h1>
            <p class="muted mt-2 leading-8">راهنماها، ترندها و نکته‌هایی برای استایلی که ماندگار است.</p>
        </div>

        <div class="flex flex-wrap gap-2 mb-8">
            <a href="{{ route('blog.index') }}" class="chip {{ ! $category ? 'chip-active' : '' }}">همه</a>
            @foreach ($categories as $cat)
                <a href="{{ route('blog.index', ['category' => $cat->slug]) }}" class="chip {{ $category && $category->id === $cat->id ? 'chip-active' : '' }}">{{ $cat->name }} ({{ \App\Support\Persian::digits($cat->posts_count) }})</a>
            @endforeach
        </div>

        @if ($posts->isEmpty())
            <div class="panel text-center py-16"><p class="muted">مقاله‌ای در این دسته‌بندی منتشر نشده است.</p></div>
        @else
            <div class="grid gap-7 md:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)
                    <article class="reveal in">
                        <a href="{{ route('blog.show', $post->slug) }}" class="editorial-link">
                            <div class="editorial-frame" style="aspect-ratio: 16/10">
                                <img src="{{ media_url($post->featured_image ?: 'images/demo/coat.jpg') }}" alt="{{ $post->title }}" loading="lazy" width="880" height="1184">
                            </div>
                            <div class="editorial-caption mt-4">
                                <span class="text-xs muted">{{ $post->category?->name }} · {{ jalali($post->published_at) }}</span>
                                <h2 class="font-semibold text-lg mt-1 leading-8">{{ $post->title }}</h2>
                                <p class="muted text-sm mt-1 leading-8">{{ \Illuminate\Support\Str::limit($post->excerpt, 120) }}</p>
                            </div>
                        </a>
                    </article>
                @endforeach
            </div>
            <div class="mt-10">{{ $posts->onEachSide(2)->links('components.pagination-links') }}</div>
        @endif
    </div>
</div>
