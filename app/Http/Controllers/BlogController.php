<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Http\Request;

class BlogController extends Controller
{
    public function index(Request $request)
    {
        $query = Post::published()->with('category', 'author')->latest('published_at');
        $category = null;
        if ($request->filled('category')) {
            $category = PostCategory::where('slug', $request->string('category'))->first();
            if ($category) {
                $query->where('post_category_id', $category->id);
            }
        }
        $posts = $query->paginate(9)->withQueryString();
        $categories = PostCategory::withCount(['posts' => fn ($q) => $q->published()])->get();
        $popular = Post::published()->orderByDesc('views_count')->limit(4)->get();

        return $this->layout('store.blog.index', compact('posts', 'categories', 'popular', 'category'), [
            'title' => ($category ? $category->name.' | ' : '').'مجله استایل | '.setting('store_name', 'الی گالری'),
        ]);
    }

    public function show(Post $post)
    {
        abort_unless($post->status === 'published' && (! $post->published_at || $post->published_at->isPast()), 404);
        $post->increment('views_count');
        $related = Post::published()->where('id', '!=', $post->id)
            ->when($post->post_category_id, fn ($q) => $q->where('post_category_id', $post->post_category_id))
            ->latest('published_at')->limit(3)->get();

        return $this->layout('store.blog.show', compact('post', 'related'), [
            'title' => ($post->meta_title ?: $post->title).' | '.setting('store_name', 'الی گالری'),
            'metaDescription' => $post->meta_description ?: $post->excerpt,
            'ogImage' => media_url($post->featured_image ?: 'images/demo/coat.jpg'),
            'ogType' => 'article',
        ]);
    }
}
