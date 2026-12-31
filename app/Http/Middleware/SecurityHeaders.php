<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $r, Closure $next)
    {
        $res = $next($r);
        $map = parse_url((string) config('services.maps.style')); $tiles = isset($map['host']) ? "https://{$map['host']}" : '';
        $res->headers->add([
            'X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'geolocation=(self), camera=(), microphone=(), payment=()',
        ]);
        if (app()->isProduction()) {
            $res->headers->set('Strict-Transport-Security', 'max-age=31536000');
            $res->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: $tiles; font-src 'self' data:; connect-src 'self' $tiles; worker-src 'self' blob:; frame-ancestors 'none'; base-uri 'self'; form-action 'self' https://checkout.stripe.com");
        }
        return $res;
    }
}
