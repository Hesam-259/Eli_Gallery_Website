<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;

class SeoController extends Controller
{
    public function sitemap()
    {
        $products = Product::active()->latest('id')->limit(5000)->get(['slug', 'updated_at']);
        $categories = Category::active()->get(['slug', 'updated_at']);
        $posts = Post::published()->latest('published_at')->limit(1000)->get(['slug', 'updated_at', 'published_at']);
        $pages = Page::where('is_active', true)->get(['slug', 'updated_at']);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $add = function (string $loc, ?string $lastmod = null, string $priority = '0.6') use (&$xml) {
            $xml .= '<url><loc>'.htmlspecialchars($loc, ENT_XML1).'</loc>';
            if ($lastmod) {
                $xml .= '<lastmod>'.date('Y-m-d', strtotime($lastmod)).'</lastmod>';
            }
            $xml .= '<priority>'.$priority.'</priority></url>';
        };
        $add(route('home'), null, '1.0');
        $add(route('products.index'), null, '0.9');
        $add(route('blog.index'), null, '0.7');
        foreach ($categories as $c) {
            $add(route('category.show', $c->slug), optional($c->updated_at)->toAtomString(), '0.8');
        }
        foreach ($products as $p) {
            $add(route('product.show', $p->slug), optional($p->updated_at)->toAtomString(), '0.9');
        }
        foreach ($posts as $p) {
            $add(route('blog.show', $p->slug), optional($p->updated_at)->toAtomString(), '0.6');
        }
        foreach ($pages as $p) {
            $add(route('page.show', $p->slug), optional($p->updated_at)->toAtomString(), '0.4');
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
