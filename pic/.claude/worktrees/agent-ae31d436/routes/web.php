<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\TournamentController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/chiadiem');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::middleware('auth')->group(function () {
    Route::get('/chiadiem', [TournamentController::class, 'index']);
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::middleware('role:admin')->group(function () {
        Route::post('/tournaments/{tournament}/group-matches/{match}', [TournamentController::class, 'updateGroupMatch']);
        Route::post('/tournaments/{tournament}/knockout/lock', [TournamentController::class, 'lockKnockout']);
        Route::post('/tournaments/{tournament}/reset', [TournamentController::class, 'resetTournament']);
        Route::post('/tournaments/{tournament}/knockout-matches/{match}', [TournamentController::class, 'updateKnockoutMatch']);
    });
});

Route::fallback(fn () => redirect('/chiadiem'));
