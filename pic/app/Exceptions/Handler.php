<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    protected function unauthenticated($request, AuthenticationException $exception)
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'status' => false,
                'message' => 'Unauthenticated.',
                'errorCode' => 401,
                'result' => '',
            ], 401);
        }

        return redirect('/login');
    }

    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
        });
    }
}
