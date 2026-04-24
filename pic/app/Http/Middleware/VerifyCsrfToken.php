<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    protected $except = [
        'api/v1/auth/login',
        'api/v1/auth/register',
        'api/v1/auth/logout',
        'api/v1/tournaments',
        'api/v1/tournaments/*',
    ];
}
