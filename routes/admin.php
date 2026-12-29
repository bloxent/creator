<?php

use Creator\AdminController;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;

// /api/admin/extensions/creator: administrators only, the panel sees to it. A key for programs may look and no more, as with the panel's own page of extensions.
Route::whereNumber('id')->group(function (): void {
    Route::get('/', [AdminController::class, 'overview']);
    Route::get('/count', [AdminController::class, 'count']);
    Route::get('/nodes/{id}', [AdminController::class, 'real']);
    Route::get('/games', [AdminController::class, 'games']);
    Route::get('/eggs/{id}', [AdminController::class, 'egg']);
    Route::get('/servers', [AdminController::class, 'servers']);
    Route::get('/shares', [AdminController::class, 'shares']);
    Route::get('/people', [AdminController::class, 'people']);
    Route::get('/people/{id}', [AdminController::class, 'person']);
    Route::get('/wishes', [AdminController::class, 'wishes']);
    Route::get('/options', [AdminController::class, 'options']);
    Route::middleware(RequireSessionAuthentication::class)->group(function (): void {
        Route::post('/games', [AdminController::class, 'saveGame']);
        Route::put('/games', [AdminController::class, 'sort']);
        Route::put('/games/{id}', [AdminController::class, 'saveGame']);
        Route::delete('/games/{id}', [AdminController::class, 'dropGame']);
        Route::put('/games/{id}/files', [AdminController::class, 'files']);
        Route::post('/copy', [AdminController::class, 'copy']);
        Route::post('/pictures', [AdminController::class, 'picture']);
        Route::post('/shares', [AdminController::class, 'saveShare']);
        Route::put('/shares/{id}', [AdminController::class, 'saveShare']);
        Route::delete('/shares/{id}', [AdminController::class, 'dropShare']);
        Route::post('/wishes/{id}', [AdminController::class, 'decide']);
        Route::put('/options', [AdminController::class, 'saveOptions']);
    });
});
