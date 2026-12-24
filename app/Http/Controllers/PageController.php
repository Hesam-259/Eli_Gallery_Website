<?php

namespace App\Http\Controllers;

use App\Models\Page;

class PageController extends Controller
{
    public function show(Page $page)
    {
        abort_unless($page->is_active, 404);

        return $this->layout('store.page', compact('page'), [
            'title' => ($page->meta_title ?: $page->title).' | '.setting('store_name', 'الی گالری'),
            'metaDescription' => $page->meta_description ?: null,
        ]);
    }
}
