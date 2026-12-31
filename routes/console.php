<?php

use App\Models\{Delivery, DriverLocation, Order, User};
use App\Services\{Loyalty, OrderFlow, Payments, Settings};
use Illuminate\Support\Facades\{Artisan, Cache, Schedule};

/*
 | One Hostinger cron entry runs `php artisan schedule:run` every minute.
 | Tasks are closures on purpose: shared hosting blocks proc_open, which Schedule::command() needs.
 */
Schedule::call(fn () => Artisan::call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3]))->everyMinute()->name('queue')->withoutOverlapping(5);

Schedule::call(function () {
    foreach (Order::with('payment')->where('status', 'pending_payment')->where('created_at', '<', now()->subMinutes(35))->limit(50)->get() as $o) app(Payments::class)->abandon($o, 'Payment was not completed');
})->everyFiveMinutes()->name('expire-unpaid')->withoutOverlapping(10);

Schedule::call(function () {
    $late = Order::whereNotIn('status', ['delivered', 'cancelled', 'pending_payment'])->where('window_end', '<', now())->where('window_end', '>', now()->subDay())->get();
    foreach ($late as $o) if (Cache::add("late:{$o->id}", 1, now()->addDay())) app(OrderFlow::class)->alertAdmins('delivery_delayed', "{$o->number} is running late", 'The delivery window has passed.', '/admin/orders/'.$o->id);
})->everyFiveMinutes()->name('late-orders');

Schedule::call(fn () => DriverLocation::where('recorded_at', '<', now()->subHours((int) app(Settings::class)->get('gps_retention_hours')))->delete())->hourly()->name('purge-gps');
Schedule::call(fn () => app(Loyalty::class)->birthdays())->dailyAt('08:05')->name('birthdays');
Schedule::call(function () {
    \App\Models\Cart::whereNull('user_id')->where('updated_at', '<', now()->subDays(60))->delete();
    \Illuminate\Support\Facades\DB::table('sessions')->where('last_activity', '<', now()->subDays(8)->timestamp)->delete();
})->dailyAt('04:10')->name('tidy');
