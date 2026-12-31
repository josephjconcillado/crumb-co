<?php

use App\Http\Controllers\{AccountController, AuthController, CartController, CatalogController, DriverController, TrackController};
use App\Models\Product;
use Illuminate\Support\Facades\Route;

Route::get('/verify-email/{id}/{hash}', [AuthController::class, 'verify'])->middleware('signed')->name('verify');

Route::prefix('api')->middleware('throttle:api')->group(function () {
    Route::controller(CatalogController::class)->group(function () {
        Route::get('/boot', 'boot'); Route::get('/home', 'home'); Route::get('/products', 'products'); Route::get('/products/{slug}', 'product'); Route::get('/boxes', 'boxes');
        Route::post('/newsletter', 'subscribe')->middleware('throttle:sensitive');
        Route::post('/products/{product}/favorite', 'favorite')->middleware('auth'); Route::post('/products/{product}/reviews', 'writeReview')->middleware('auth');
    });
    Route::controller(CartController::class)->group(function () {
        Route::get('/cart', 'show'); Route::post('/cart/items', 'add'); Route::post('/cart/boxes', 'addBox'); Route::patch('/cart/items/{item}', 'update')->whereNumber('item');
        Route::post('/cart/code', 'code')->middleware('throttle:sensitive'); Route::post('/checkout/quote', 'quote')->middleware('throttle:quote'); Route::post('/checkout', 'checkout')->middleware('throttle:sensitive');
    });
    Route::controller(TrackController::class)->group(function () {
        Route::get('/track/{number}', 'show'); Route::get('/track/{number}/live', 'live'); Route::post('/track/resend', 'resend')->middleware('throttle:sensitive');
    });
    Route::controller(AuthController::class)->prefix('auth')->group(function () {
        Route::middleware('throttle:sensitive')->group(function () { Route::post('/register', 'register'); Route::post('/login', 'login')->middleware('throttle:login'); Route::post('/forgot', 'forgot'); Route::post('/reset', 'reset'); Route::post('/verify', 'resendVerification')->middleware('auth'); });
        Route::post('/logout', 'logout')->middleware('auth');
    });
    Route::controller(AccountController::class)->middleware('auth')->prefix('account')->group(function () {
        Route::get('/', 'overview'); Route::put('/profile', 'profile'); Route::put('/password', 'password')->middleware('throttle:sensitive'); Route::post('/addresses', 'saveAddress'); Route::put('/addresses/{id}', 'saveAddress')->whereNumber('id'); Route::delete('/addresses/{id}', 'deleteAddress')->whereNumber('id');
        Route::post('/orders/{number}/reorder', 'reorder'); Route::get('/notifications', 'notifications'); Route::post('/notifications/read', 'readNotifications');
    });
    Route::controller(DriverController::class)->middleware(['auth', 'role:driver'])->prefix('driver')->group(function () {
        Route::get('/', 'state'); Route::post('/online', 'online'); Route::post('/profile', 'profile');
        Route::post('/deliveries/{id}/accept', 'accept'); Route::post('/deliveries/{id}/decline', 'decline'); Route::post('/deliveries/{id}/step', 'step'); Route::post('/deliveries/{id}/location', 'location'); Route::post('/deliveries/{id}/problem', 'problem');
    });
    Route::middleware(['auth', 'role:admin'])->prefix('admin')->group(base_path('routes/admin.php'));
    Route::any('/{any}', fn () => abort(404))->where('any', '.*');
});

Route::get('/sitemap.xml', fn () => response(view('sitemap', ['products' => Product::where('is_active', true)->get()]), 200, ['Content-Type' => 'application/xml']));

/** The React app. Titles and descriptions are filled in here so links preview well. */
Route::get('/{path?}', function (?string $path = '') {
    $m = ['title' => 'CRUMB & CO. | Baked with love. Delivered with delight.', 'description' => 'Small-batch cookies, packed by hand and delivered warm.', 'image' => url('/img/cookies/brown-butter-classic.webp')];
    if (preg_match('#^shop/([a-z0-9-]+)$#', $path, $x) && ($p = Product::with('images')->where('is_active', true)->where('slug', $x[1])->first())) $m = ['title' => "{$p->name} | CRUMB & CO.", 'description' => $p->tagline, 'image' => url($p->images->first()?->path ?? $m['image'])];
    return response()->view('app', ['meta' => $m, 'private' => (bool) preg_match('#^(admin|driver|account|track|checkout|cart|reset)#', $path)]);
})->where('path', '^(?!img/|uploads/|build/|\.).*');
