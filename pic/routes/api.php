<?php

use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\TournamentManagementApiController;
use App\Http\Controllers\Api\TournamentMatchApiController;
use App\Http\Controllers\Api\TournamentGroupApiController;
use App\Http\Controllers\Api\TournamentMutationApiController;
use App\Http\Controllers\Api\TournamentPlayerApiController;
use App\Http\Controllers\Api\TournamentStateApiController;
use App\Http\Controllers\Api\TournamentTeamApiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:api'])->prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthApiController::class, 'login']);
    Route::post('/auth/register', [AuthApiController::class, 'register']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthApiController::class, 'me']);
        Route::post('/auth/logout', [AuthApiController::class, 'logout']);

        Route::get('/tournaments/current', [TournamentStateApiController::class, 'show']);
        Route::get('/tournaments/{tournament}/state', [TournamentStateApiController::class, 'showByTournament']);
        Route::get('/tournaments', [TournamentManagementApiController::class, 'index']);
        Route::get('/tournaments/{tournament}', [TournamentManagementApiController::class, 'show']);

        Route::middleware('role:admin')->group(function () {
            Route::post('/tournaments', [TournamentManagementApiController::class, 'store']);

            Route::get('/tournaments/{tournament}/groups', [TournamentGroupApiController::class, 'index']);
            Route::post('/tournaments/{tournament}/groups', [TournamentGroupApiController::class, 'store']);
            Route::get('/tournaments/{tournament}/groups/{group}', [TournamentGroupApiController::class, 'show']);
            Route::patch('/tournaments/{tournament}/groups/{group}', [TournamentGroupApiController::class, 'update']);
            Route::delete('/tournaments/{tournament}/groups/{group}', [TournamentGroupApiController::class, 'destroy']);

            Route::get('/tournaments/{tournament}/teams', [TournamentTeamApiController::class, 'index']);
            Route::post('/tournaments/{tournament}/teams', [TournamentTeamApiController::class, 'store']);
            Route::get('/tournaments/{tournament}/teams/{team}', [TournamentTeamApiController::class, 'show']);
            Route::patch('/tournaments/{tournament}/teams/{team}', [TournamentTeamApiController::class, 'update']);
            Route::delete('/tournaments/{tournament}/teams/{team}', [TournamentTeamApiController::class, 'destroy']);

            Route::get('/tournaments/{tournament}/teams/{team}/players', [TournamentPlayerApiController::class, 'index']);
            Route::post('/tournaments/{tournament}/teams/{team}/players', [TournamentPlayerApiController::class, 'store']);
            Route::get('/tournaments/{tournament}/teams/{team}/players/{player}', [TournamentPlayerApiController::class, 'show']);
            Route::patch('/tournaments/{tournament}/teams/{team}/players/{player}', [TournamentPlayerApiController::class, 'update']);
            Route::delete('/tournaments/{tournament}/teams/{team}/players/{player}', [TournamentPlayerApiController::class, 'destroy']);

            Route::get('/tournaments/{tournament}/matches', [TournamentMatchApiController::class, 'index']);
            Route::post('/tournaments/{tournament}/matches', [TournamentMatchApiController::class, 'store']);
            Route::get('/tournaments/{tournament}/matches/{match}', [TournamentMatchApiController::class, 'show']);
            Route::patch('/tournaments/{tournament}/matches/{match}', [TournamentMatchApiController::class, 'update']);
            Route::delete('/tournaments/{tournament}/matches/{match}', [TournamentMatchApiController::class, 'destroy']);

            Route::post('/tournaments/{tournament}/knockout/lock', [TournamentMutationApiController::class, 'lockKnockout']);
            Route::post('/tournaments/{tournament}/reset', [TournamentMutationApiController::class, 'resetTournament']);
            Route::post('/tournaments/{tournament}/matches/{match}/score', [TournamentMutationApiController::class, 'score']);
            Route::post('/tournaments/{tournament}/matches/{match}/reset', [TournamentMutationApiController::class, 'resetMatch']);
            Route::post('/tournaments/{tournament}/matches/{match}/undo', [TournamentMutationApiController::class, 'undoMatch']);
            Route::patch('/tournaments/{tournament}/matches/{match}/status', [TournamentMutationApiController::class, 'updateStatus']);
        });
    });

    Route::get('/tournaments/current/public', [TournamentStateApiController::class, 'showPublic']);
    Route::get('/tournaments/{tournament}/state/public', [TournamentStateApiController::class, 'showPublicByTournament']);
});
