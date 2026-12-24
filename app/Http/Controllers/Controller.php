<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Render a storefront view inside the shared store layout.
     */
    protected function layout(string $view, array $data = [], array $layout = []): \Illuminate\View\View
    {
        $slot = view($view, $data)->render();

        return view('layouts.store', array_merge($layout, ['slot' => $slot]));
    }
}
