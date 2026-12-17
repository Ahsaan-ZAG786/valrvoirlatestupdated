<?php

namespace App\Http\Middleware;

class RequireManager
{
    public function handle($request, $next)
    {
        $actor = $request->user('admin');
        abort_unless($actor?->active && $actor->canManageMoney(), 403);

        return $next($request);
    }
}
