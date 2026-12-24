<?php

namespace App\Http\Controllers;

use App\Models\Banner;
use App\Models\Collection;
use App\Models\HomepageSection;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index()
    {
        $sections = HomepageSection::visible()->get();
        $data = [];
        foreach ($sections as $section) {
            $data[$section->key] = match ($section->type) {
                'products' => $this->productsFor($section),
                default => null,
            };
        }
        $banners = Banner::where('is_active', true)->orderBy('sort_order')->get();
        $reviews = Review::where('status', 'approved')->with('user', 'product')->latest()->limit(6)->get();
        $posts = Post::published()->latest('published_at')->limit(3)->get();
        $about = Page::where('slug', 'about')->where('is_active', true)->first();

        return $this->layout('store.home', compact('sections', 'data', 'banners', 'reviews', 'posts', 'about'), [
            'title' => setting('store_name', 'الی گالری').' | '.setting('store_tagline', ''),
        ]);
    }

    private function productsFor(HomepageSection $section)
    {
        $settings = $section->settings ?? [];
        $limit = (int) ($settings['limit'] ?? 8);
        $q = Product::active()->with(['images', 'category', 'variants'])->latest('id');

        return match ($section->type.'/'.($settings['source'] ?? '')) {
            'products/new', 'products/' => $q->where(fn ($w) => $w->where('show_in_new_arrivals', true)->orWhereNull('show_in_new_arrivals'))->limit($limit)->get(),
            'products/best_sellers' => Product::active()->with(['images', 'category', 'variants'])->orderByDesc('sold_count')->limit($limit)->get(),
            'products/featured' => Product::active()->with(['images', 'category', 'variants'])->where('is_featured', true)->latest('id')->limit($limit)->get(),
            'products/discounted' => Product::active()->with(['images', 'category', 'variants'])->whereNotNull('previous_price')->whereColumn('previous_price', '>', 'price')->limit($limit)->get(),
            'products/trending' => Product::active()->with(['images', 'category', 'variants'])->orderByDesc('views_count')->limit($limit)->get(),
            'products/collection' => Collection::find($settings['collection_id'] ?? 0)?->products()->active()->with(['images', 'category', 'variants'])->limit($limit)->get() ?? collect(),
            default => Product::active()->with(['images', 'category', 'variants'])->latest('id')->limit($limit)->get(),
        };
    }
}
