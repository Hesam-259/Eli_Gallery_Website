<?php

namespace App\Providers;

use App\Http\Middleware\EnforceSessionSecurity;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureStoreOpen;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Page;
use App\Services\SettingsService;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
    }

    public function boot(): void
    {
        // Livewire update requests do not re-run route middleware by default.
        // Persist auth/admin/permission middleware so revoking a role or
        // permission takes effect immediately on the next component request.
        Livewire::addPersistentMiddleware([
            EnsureAdmin::class,
            EnsurePermission::class,
            EnforceSessionSecurity::class,
            EnsureStoreOpen::class,
        ]);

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
