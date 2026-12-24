<div>
    <form wire:submit="submit" class="flex gap-2" role="search">
        <label for="eli-search" class="sr-only">جستجو</label>
        <input id="eli-search" type="search" class="input" placeholder="نام محصول، دسته‌بندی یا برند..." wire:model.live.debounce.350ms="term" autocomplete="off">
        <button type="submit" class="btn btn-primary">جستجو</button>
    </form>
    @error('term') <p class="error-text">{{ $message }}</p> @enderror

    @if ($term !== '')
        <div class="mt-4 space-y-4">
            @if ($products->isNotEmpty())
                <div>
                    <h3 class="text-xs font-semibold muted mb-2">محصولات</h3>
                    <ul class="space-y-2">
                        @foreach ($products as $product)
                            <li>
                                <a href="{{ route('product.show', $product->slug) }}" class="flex items-center gap-3 p-2 rounded-xl hover:bg-surface-2" style="text-decoration: none; color: inherit">
                                    <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" class="w-11 h-14 object-cover rounded-lg" loading="lazy">
                                    <span class="flex-1 min-w-0">
                                        <span class="block text-sm font-medium truncate">{{ $product->name }}</span>
                                        <span class="block text-xs muted">{{ toman($product->price) }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($categories->isNotEmpty())
                <div>
                    <h3 class="text-xs font-semibold muted mb-2">دسته‌بندی‌ها</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($categories as $category)
                            <a href="{{ route('category.show', $category->slug) }}" class="chip">{{ $category->name }}</a>
                        @endforeach
                    </div>
                </div>
            @endif
            @if ($posts->isNotEmpty())
                <div>
                    <h3 class="text-xs font-semibold muted mb-2">مقالات</h3>
                    <ul class="space-y-1 text-sm">
                        @foreach ($posts as $post)
                            <li><a href="{{ route('blog.show', $post->slug) }}" class="text-accent">{{ $post->title }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($products->isEmpty() && $categories->isEmpty() && $posts->isEmpty())
                <p class="text-sm muted py-3">نتیجه‌ای یافت نشد. املای عبارت را بررسی کنید یا عبارت کوتاه‌تری بنویسید.</p>
            @endif
        </div>
    @endif

    @if ($recent->isNotEmpty())
        <div class="mt-4 pt-3 border-t" style="border-color: var(--line)">
            <h3 class="text-xs font-semibold muted mb-2">جستجوهای اخیر شما</h3>
            <div class="flex flex-wrap gap-2">
                @foreach ($recent as $item)
                    <button type="button" class="chip" wire:click="searchFor(@js($item))">{{ $item }}</button>
                @endforeach
            </div>
        </div>
    @endif
</div>
