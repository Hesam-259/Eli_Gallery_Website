<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SupportAttachmentController;
use App\Http\Controllers\TrackController;
use App\Livewire\Admin\Appearance;
use App\Livewire\Admin\Categories;
use App\Livewire\Admin\Content;
use App\Livewire\Admin\Customers;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Inventory;
use App\Livewire\Admin\Logs;
use App\Livewire\Admin\Marketing;
use App\Livewire\Admin\Orders;
use App\Livewire\Admin\Products;
use App\Livewire\Admin\Reports;
use App\Livewire\Admin\Reviews;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\Staff;
use App\Livewire\Admin\Support;
use App\Livewire\Store\AccountAddresses;
use App\Livewire\Store\AccountProfile;
use App\Livewire\Store\CartPage;
use App\Livewire\Store\Catalog;
use App\Livewire\Store\Checkout;
use App\Livewire\Store\Login;
use App\Livewire\Store\ProductPage;
use App\Livewire\Store\SupportChat;
use App\Livewire\Store\Wishlist;
use Illuminate\Support\Facades\Route;

// ---------- Storefront ----------
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/products', Catalog::class)->name('products.index');
Route::get('/category/{category:slug}', Catalog::class)->name('category.show');
Route::get('/collection/{collection:slug}', Catalog::class)->name('collection.show');
Route::get('/search', Catalog::class)->name('search');
Route::get('/product/{product:slug}', ProductPage::class)->name('product.show');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{post:slug}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/pages/{page:slug}', [PageController::class, 'show'])->name('page.show');
Route::get('/cart', CartPage::class)->name('cart.show');
Route::get('/track', [TrackController::class, 'index'])->name('track');
Route::post('/track', [TrackController::class, 'lookup'])->name('track.lookup')->middleware('throttle:20,1');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/media/{path}', [MediaController::class, 'show'])->where('path', '.*')->name('media.show');
Route::get('/newsletter/confirm/{token}', [NewsletterController::class, 'confirmForm'])->where('token', '[A-Za-z0-9]+')->name('newsletter.confirm');
Route::post('/newsletter/confirm/{token}', [NewsletterController::class, 'confirm'])->where('token', '[A-Za-z0-9]+')->middleware('throttle:30,1')->name('newsletter.confirm.post');
Route::get('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'unsubscribe'])->where('token', '[A-Za-z0-9]+')->name('newsletter.unsubscribe');
Route::post('/newsletter/unsubscribe/{token}', [NewsletterController::class, 'confirmUnsubscribe'])->where('token', '[A-Za-z0-9]+')->middleware('throttle:30,1')->name('newsletter.unsubscribe.post');

// Customer authentication (mobile OTP)
Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});
Route::post('/logout', [AccountController::class, 'logout'])->middleware('auth')->name('logout');

// Checkout, payment and account
Route::middleware('auth')->group(function () {
    Route::get('/checkout', Checkout::class)->name('checkout');
    Route::get('/payment/test/{attempt:reference}', [PaymentController::class, 'show'])->name('payment.test');
    Route::post('/payment/test/{attempt:reference}', [PaymentController::class, 'callback'])->name('payment.callback');
    Route::get('/payment/result/{order}', [PaymentController::class, 'result'])->name('payment.result');

    Route::prefix('account')->name('account.')->group(function () {
        Route::get('/', [AccountController::class, 'dashboard'])->name('dashboard');
        Route::get('/orders', [AccountController::class, 'orders'])->name('orders.index');
        Route::get('/orders/{order}', [AccountController::class, 'orderShow'])->name('orders.show');
        Route::post('/orders/{order}/return', [AccountController::class, 'returnStore'])->name('orders.return');
        Route::get('/wishlist', Wishlist::class)->name('wishlist');
        Route::get('/profile', AccountProfile::class)->name('profile');
        Route::get('/addresses', AccountAddresses::class)->name('addresses');
        Route::get('/notifications', [AccountController::class, 'notifications'])->name('notifications');
        Route::post('/notifications/read', [AccountController::class, 'notificationsRead'])->name('notifications.read');
        Route::get('/support', SupportChat::class)->name('support');
        Route::get('/support/attachments/{message}', [SupportAttachmentController::class, 'download'])->name('support.attachment');
        Route::get('/security', [AccountController::class, 'security'])->name('security');
        Route::post('/security/revoke-others', [AccountController::class, 'revokeOtherSessions'])->name('security.revoke');
    });
});

// ---------- Installation (one-time, protected by INSTALL_KEY and lock file) ----------
Route::get('/install', [InstallController::class, 'index'])->name('install.index');
Route::post('/install', [InstallController::class, 'store'])->name('install.store')->middleware('throttle:10,1');

// ---------- Admin ----------
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [AdminAuthController::class, 'login'])->name('login.submit')->middleware('throttle:8,1');
    });
    Route::post('/logout', [AdminAuthController::class, 'logout'])->middleware('auth')->name('logout');

    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/', Dashboard::class)->middleware('permission:dashboard.view')->name('dashboard');

        Route::get('/products', Products::class)->middleware('permission:products.view')->name('products');
        Route::get('/categories', Categories::class)->middleware('permission:categories.manage')->name('categories');
        Route::get('/inventory', Inventory::class)->middleware('permission:inventory.view')->name('inventory');

        Route::get('/orders', Orders::class)->middleware('permission:orders.view')->name('orders');
        Route::get('/orders/{order}/invoice', [AdminController::class, 'invoice'])->middleware('permission:orders.view')->name('orders.invoice');

        Route::get('/customers', Customers::class)->middleware('permission:customers.view')->name('customers');
        Route::get('/marketing', Marketing::class)->middleware('permission:marketing.view')->name('marketing');
        Route::get('/support', Support::class)->middleware('permission:support.view')->name('support');
        Route::get('/reviews', Reviews::class)->middleware('permission:reviews.manage')->name('reviews');
        Route::get('/content', Content::class)->middleware('permission:content.manage')->name('content');
        Route::get('/appearance', Appearance::class)->middleware('permission:appearance.manage')->name('appearance');

        Route::get('/staff', Staff::class)->middleware('permission:staff.manage')->name('staff');
        Route::get('/reports', Reports::class)->middleware('permission:reports.view')->name('reports');
        Route::get('/logs', Logs::class)->middleware('permission:logs.view')->name('logs');
        Route::get('/settings', Settings::class)->middleware('permission:settings.view')->name('settings');
    });
});
