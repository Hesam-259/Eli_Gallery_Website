<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Page;
use App\Services\SettingsService;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
    }

    public function boot(): void
    {
        if (app()->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        View::composer(['layouts.store', 'store.home'], function ($view) {
            try {
                $view->with('menuCategories', Category::active()->topLevel()->with('children')->get());
                $view->with('footerPages', Page::where('is_active', true)->where('show_in_footer', true)->orderBy('sort_order')->get());
                $view->with('footerCollections', Collection::where('is_active', true)->orderBy('sort_order')->limit(5)->get());
            } catch (\Throwable) {
                $view->with('menuCategories', collect())->with('footerPages', collect())->with('footerCollections', collect());
            }
        });
    }
}
