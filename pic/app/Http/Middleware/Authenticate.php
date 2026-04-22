<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    protected function redirectTo($request): ?string
    {
        if ($request instanceof Request && ($request->is('api/*') || $request->expectsJson())) {
            return null;
        }

        return route('login');
    }
}
