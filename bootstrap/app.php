<?php

use App\Http\Controllers\StripeWebhookController;
use App\Http\Middleware\{RequireRole, SecurityHeaders};
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\{Exceptions, Middleware};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up',
        // Stripe calls this without a browser session, so it sits outside the web middleware.
        then: fn () => Route::post('/webhooks/stripe', StripeWebhookController::class)->middleware('throttle:300,1'))
    ->withMiddleware(function (Middleware $m): void {
        $m->web(append: [SecurityHeaders::class]);
        $m->alias(['role' => RequireRole::class]);
        // Check the role before looking anything up, so outsiders cannot probe which records exist.
        $m->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, RequireRole::class);
        $m->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $e): void {
        $e->shouldRenderJsonWhen(fn (Request $r) => $r->is('api/*', 'webhooks/*') || $r->expectsJson());
    })->create();
