<?php

use App\Http\Controllers\Admin\{CatalogAdminController, DispatchController, OrderAdminController, PeopleController, ShopSettingsController};
use Illuminate\Support\Facades\Route;

Route::controller(OrderAdminController::class)->group(function () {
    Route::get('/dashboard', 'dashboard'); Route::get('/orders', 'index'); Route::get('/orders/{order}', 'show'); Route::post('/orders/{order}/step', 'step'); Route::post('/orders/{order}/cancel', 'cancel'); Route::post('/orders/{order}/refund', 'refund');
});
Route::controller(DispatchController::class)->group(function () {
    Route::get('/dispatch', 'board'); Route::get('/deliveries/{delivery}/suggestions', 'suggestions'); Route::post('/deliveries/{delivery}/assign', 'assign'); Route::post('/deliveries/{delivery}/unassign', 'unassign'); Route::post('/deliveries/{delivery}/status', 'status'); Route::post('/deliveries/{delivery}/resolve', 'resolve'); Route::get('/deliveries', 'history');
});
Route::controller(CatalogAdminController::class)->group(function () {
    Route::get('/products', 'index'); Route::post('/products', 'save'); Route::put('/products/{id}', 'save')->whereNumber('id'); Route::delete('/products/{product}', 'destroy'); Route::post('/products/{product}/images', 'upload'); Route::delete('/images/{image}', 'removeImage'); Route::post('/images/{image}/first', 'firstImage');
    Route::get('/reviews', 'reviews'); Route::post('/reviews/{review}', 'moderate');
});
Route::controller(PeopleController::class)->group(function () {
    Route::get('/customers', 'customers'); Route::get('/customers/{user}', 'customer'); Route::put('/customers/{user}', 'updateCustomer'); Route::post('/customers/{user}/points', 'points');
    Route::get('/drivers', 'drivers'); Route::post('/drivers', 'saveDriver'); Route::put('/drivers/{id}', 'saveDriver')->whereNumber('id');
});
Route::controller(ShopSettingsController::class)->group(function () {
    Route::get('/settings', 'show'); Route::put('/settings', 'update'); Route::post('/settings/logo', 'logo'); Route::get('/audit', 'audit');
    Route::get('/lists/{type}', 'list'); Route::post('/lists/{type}', 'save'); Route::put('/lists/{type}/{id}', 'save')->whereNumber('id'); Route::delete('/lists/{type}/{id}', 'destroy')->whereNumber('id');
});
