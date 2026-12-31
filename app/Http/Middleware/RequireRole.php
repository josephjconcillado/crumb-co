<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireRole
{
    public function handle(Request $r, Closure $next, string $role)
    {
        $u = $r->user();
        abort_unless($u && $u->is_active, 401, 'Log in to continue.');
        abort_unless($u->is($role), 403, 'Your account cannot open this.');
        return $next($r);
    }
}
