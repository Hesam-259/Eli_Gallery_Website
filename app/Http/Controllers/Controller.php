<?php

namespace App\Http\Controllers;

use Illuminate\Support\HtmlString;
use Illuminate\View\View;

abstract class Controller
{
    /**
     * Render a storefront view inside the shared store layout.
     */
    protected function layout(string $view, array $data = [], array $layout = []): View
    {
        $slot = new HtmlString(view($view, $data)->render());

        return view('layouts.store', array_merge($layout, ['slot' => $slot]));
    }
}
