<?php

namespace App\Livewire\Store;

use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Models\SearchHistory;
use App\Support\Persian;
use Livewire\Component;

class SearchBox extends Component
{
    public string $term = '';

    public function updatedTerm(): void
    {
        $this->term = mb_substr(trim($this->term), 0, 80);
    }

    public function submit(): void
    {
        $term = trim($this->term);
        if (mb_strlen($term) < 2) {
            $this->addError('term', 'حداقل دو حرف وارد کنید.');

            return;
        }
        try {
            SearchHistory::create(['session_key' => session()->getId(), 'user_id' => auth()->id(), 'term' => $term, 'created_at' => now()]);
        } catch (\Throwable) {
        }

        $this->redirectRoute('search', ['q' => $term], navigate: false);
    }

    public function searchFor(string $term): void
    {
        $this->term = $term;
        $this->submit();
    }

    public function render()
    {
        $term = trim($this->term);
        $normalized = Persian::normalize($term);
        $products = collect();
        $categories = collect();
        $posts = collect();
        if (mb_strlen($normalized) >= 2) {
            $products = Product::active()->search($term)->with('images')->limit(5)->get();
            $categories = Category::active()->where('name', 'like', '%'.$normalized.'%')->limit(4)->get();
            $posts = Post::published()->where('title', 'like', '%'.$normalized.'%')->limit(3)->get();
        }
        $recent = SearchHistory::where('session_key', session()->getId())->latest('id')->limit(6)->pluck('term')->unique()->values();

        return view('livewire.store.search-box', compact('products', 'categories', 'posts', 'recent', 'term'));
    }
}
