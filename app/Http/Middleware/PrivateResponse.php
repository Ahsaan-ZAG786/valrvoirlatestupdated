<?php

namespace App\Http\Middleware;

class PrivateResponse
{
    public function handle($request, $next)
    {
        $response = $next($request);
        if ($request->is('admin', 'admin/*', 'api/admin/*', 'api/store/checkout', 'login', 'logout', 'checkout', 'order-received')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');
        }

        return $response;
    }
}
