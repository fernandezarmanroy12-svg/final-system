<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; script-src 'self' 'unsafe-inline' https://unpkg.com https://cdn.jsdelivr.net; "
                ."style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://unpkg.com; "
                ."font-src 'self' https://fonts.gstatic.com data:; "
                ."img-src 'self' data: blob: https://server.arcgisonline.com https://*.tile.openstreetmap.org https://api.qrserver.com; "
                ."connect-src 'self' https://nominatim.openstreetmap.org; frame-ancestors 'self';"
        );
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(self), camera=(), microphone=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
