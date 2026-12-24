<div>
    <div class="container-eli pt-6">
        <nav class="text-xs muted flex items-center gap-2 flex-wrap" aria-label="مسیر صفحه">
            <a href="{{ route('home') }}" class="hover:text-accent">خانه</a>
            <span>/</span>
            @if ($categoryName)
                <a href="{{ route('products.index') }}" class="hover:text-accent">فروشگاه</a>
                <span>/</span>
                <span style="color: var(--ink)">{{ $categoryName }}</span>
            @elseif ($collectionName)
                <span style="color: var(--ink)">{{ $collectionName }}</span>
            @else
                <span style="color: var(--ink)">{{ $q !== '' ? 'جستجو' : 'همه محصولات' }}</span>
            @endif
        </nav>
        <div class="flex flex-wrap items-end justify-between gap-4 mt-5 mb-8">
            <div>
                <h1 class="section-title">{{ $title }}</h1>
                <p class="muted text-sm mt-1">{{ \App\Support\Persian::digits($products->total()) }} محصول</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" class="btn btn-soft btn-sm lg:hidden" wire:click="$toggle('showFilters')" aria-expanded="{{ $showFilters ? 'true' : 'false' }}">
                    <x-icon name="filter" class="w-4 h-4" /> فیلترها
                </button>
                <label for="sort" class="sr-only">مرتب‌سازی</label>
                <select id="sort" class="select !min-h-[42px] !w-auto text-sm" wire:model.live="sort">
                    <option value="newest">جدیدترین</option>
                    <option value="popular">پرفروش‌ترین</option>
                    <option value="price_asc">ارزان‌ترین</option>
                    <option value="price_desc">گران‌ترین</option>
                    <option value="rating">بهترین امتیاز</option>
                    <option value="discount">بیشترین تخفیف</option>
                </select>
            </div>
        </div>
    </div>

    <div class="container-eli pb-16 grid gap-8 lg:grid-cols-[270px_1fr]">
        {{-- Filters --}}
        <aside class="{{ $showFilters ? 'block' : 'hidden' }} lg:block">
            <div class="panel space-y-6 lg:sticky lg:top-24">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold">فیلترها</h2>
                    @if (count($activeFilters))
                        <button type="button" class="text-xs text-accent" wire:click="clearFilters">حذف همه</button>
                    @endif
                </div>

                <div>
                    <h3 class="label">دسته‌بندی</h3>
                    <div class="space-y-1 text-sm">
                        <button type="button" class="block w-full text-start py-1 {{ $categoryId === null ? 'text-accent font-semibold' : 'muted' }}" wire:click="selectCategory(null)">همه دسته‌ها</button>
                        @foreach ($categories as $cat)
                            <button type="button" class="block w-full text-start py-1 {{ $categoryId === $cat->id ? 'text-accent font-semibold' : 'muted' }}" wire:click="selectCategory({{ $cat->id }})">{{ $cat->name }}</button>
                            @foreach ($cat->children as $child)
                                <button type="button" class="block w-full text-start py-1 ps-4 {{ $categoryId === $child->id ? 'text-accent font-semibold' : 'muted' }}" wire:click="selectCategory({{ $child->id }})">{{ $child->name }}</button>
                            @endforeach
                        @endforeach
                    </div>
                </div>

                <div>
                    <h3 class="label">رنگ</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($colors as $c)
                            <button type="button" class="chip {{ in_array($c->color, $color, true) ? 'chip-active' : '' }}" wire:click="toggleColor(@js($c->color))">
                                <span class="w-3 h-3 rounded-full inline-block border" style="background: {{ $c->color_hex ?: '#ccc' }}; border-color: var(--line)"></span>
                                {{ $c->color }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div>
                    <h3 class="label">سایز</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($sizes as $s)
                            <button type="button" class="chip {{ in_array($s, $size, true) ? 'chip-active' : '' }}" wire:click="toggleSize(@js($s))">{{ $s }}</button>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="filter-gender" class="label">جنسیت</label>
                        <select id="filter-gender" class="select !min-h-[42px] text-sm" wire:model.live="gender">
                            <option value="">همه</option>
                            @foreach ($genders as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filter-brand" class="label">برند</label>
                        <select id="filter-brand" class="select !min-h-[42px] text-sm" wire:model.live="brand">
                            <option value="">همه</option>
                            @foreach ($brands as $b)
                                <option value="{{ $b->slug }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <h3 class="label">محدوده قیمت (تومان)</h3>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" inputmode="numeric" class="input !min-h-[42px] text-sm ltr-num" placeholder="از" aria-label="حداقل قیمت" wire:model.blur="minPrice">
                        <input type="text" inputmode="numeric" class="input !min-h-[42px] text-sm ltr-num" placeholder="تا" aria-label="حداکثر قیمت" wire:model.blur="maxPrice">
                    </div>
                </div>

                <div class="space-y-2 text-sm">
                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" class="checkbox" wire:model.live="inStock"> فقط کالاهای موجود</label>
                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" class="checkbox" wire:model.live="discounted"> فقط تخفیف‌دار</label>
                </div>
            </div>
        </aside>

        {{-- Results --}}
        <div>
            @if (count($activeFilters))
                <div class="flex flex-wrap gap-2 mb-5">
                    @foreach ($activeFilters as $f)
                        <button type="button" class="chip chip-active" wire:click="removeFilter('{{ $f['key'] }}')" aria-label="حذف فیلتر {{ $f['label'] }}">
                            {{ $f['label'] }} <x-icon name="close" class="w-3 h-3" />
                        </button>
                    @endforeach
                </div>
            @endif

            <div wire:loading.class="opacity-50" class="transition-opacity">
                @if ($products->isEmpty())
                    <div class="panel text-center py-16">
                        <span class="w-16 h-16 rounded-full grid place-items-center mx-auto mb-4" style="background: var(--surface-2)"><x-icon name="search" class="w-7 h-7 text-accent" /></span>
                        <h2 class="font-semibold text-lg">محصولی پیدا نشد</h2>
                        <p class="muted text-sm mt-2 leading-8">فیلترها را تغییر دهید یا همه فیلترها را حذف کنید.</p>
                        <button type="button" class="btn btn-primary mt-5" wire:click="clearFilters">حذف فیلترها</button>
                    </div>
                @else
                    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4 md:gap-6">
                        @foreach ($products as $product)
                            <x-product-card :product="$product" :priority="$loop->first" wire:key="p-{{ $product->id }}" />
                        @endforeach
                    </div>
                    {{ $products->onEachSide(2)->links('components.pagination') }}
                @endif
            </div>
        </div>
    </div>
</div>
