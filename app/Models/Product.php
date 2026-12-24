<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'category_id', 'brand_id', 'name', 'slug', 'short_description', 'description', 'price', 'previous_price',
        'gender', 'material', 'fabric_details', 'care_instructions', 'size_guide', 'video_url', 'badge', 'search_text',
        'is_active', 'is_featured', 'show_in_new_arrivals', 'show_in_best_sellers', 'meta_title', 'meta_description',
        'views_count', 'sold_count', 'rating_avg', 'rating_count', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer', 'previous_price' => 'integer', 'is_active' => 'boolean', 'is_featured' => 'boolean',
            'show_in_new_arrivals' => 'boolean', 'show_in_best_sellers' => 'boolean', 'published_at' => 'datetime',
            'rating_avg' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            $product->search_text = \App\Support\Persian::normalize(implode(' ', array_filter([
                $product->name, $product->short_description, $product->material, $product->color_names ?? null,
            ])));
        });
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function variants()
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function activeVariants()
    {
        return $this->hasMany(ProductVariant::class)->where('is_active', true);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function approvedReviews()
    {
        return $this->hasMany(Review::class)->where('status', 'approved')->latest();
    }

    public function collections()
    {
        return $this->belongsToMany(Collection::class);
    }

    public function tags()
    {
        return $this->belongsToMany(ProductTag::class);
    }

    public function attributeValues()
    {
        return $this->belongsToMany(AttributeValue::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeSearch(Builder $q, string $term): Builder
    {
        $n = \App\Support\Persian::normalize($term);
        if ($n === '') {
            return $q;
        }
        $tokens = array_filter(explode(' ', $n));

        return $q->where(function (Builder $sub) use ($tokens) {
            foreach ($tokens as $token) {
                $t = '%'.str_replace(['%', '_'], ['\%', '\_'], $token).'%';
                $sub->where(function (Builder $w) use ($t) {
                    $w->where('name', 'like', $t)
                        ->orWhere('search_text', 'like', $t)
                        ->orWhere('short_description', 'like', $t)
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', $t));
                });
            }
        });
    }

    public function primaryImage(): ?ProductImage
    {
        if ($this->relationLoaded('images')) {
            return $this->images->firstWhere('is_primary', true) ?? $this->images->first();
        }

        return $this->images()->orderByDesc('is_primary')->orderBy('sort_order')->first();
    }

    public function imageUrl(): string
    {
        $img = $this->primaryImage();

        return $img ? media_url($img->path) : asset('images/placeholder.svg');
    }

    public function effectivePrice(): int
    {
        return (int) $this->price;
    }

    public function discountPercent(): ?int
    {
        if ($this->previous_price && $this->previous_price > $this->price) {
            return (int) round((($this->previous_price - $this->price) / $this->previous_price) * 100);
        }

        return null;
    }

    public function totalAvailable(): int
    {
        $variants = $this->relationLoaded('variants') ? $this->variants : $this->variants()->get();

        return $variants->where('is_active', true)->sum(fn ($v) => $v->availableQuantity());
    }

    public function isInStock(): bool
    {
        return $this->totalAvailable() > 0;
    }

    public function colors(): array
    {
        $variants = $this->relationLoaded('variants') ? $this->variants : $this->variants()->get();

        return $variants->where('is_active', true)->whereNotNull('color')->unique('color')
            ->map(fn ($v) => ['color' => $v->color, 'hex' => $v->color_hex])->values()->all();
    }

    public function sizes(): array
    {
        $variants = $this->relationLoaded('variants') ? $this->variants : $this->variants()->get();

        return $variants->where('is_active', true)->whereNotNull('size')->unique('size')->pluck('size')->values()->all();
    }
}
