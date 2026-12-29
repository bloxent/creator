<?php

use Creator\ServerController;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;

// /api/client/servers/{server}/extensions/creator
Route::get('/here', [ServerController::class, 'here']);
Route::get('/room', [ServerController::class, 'room']);
Route::post('/start', [ServerController::class, 'start'])->middleware(RequireSessionAuthentication::class);
Route::get('/size', [ServerController::class, 'size']);
Route::put('/size', [ServerController::class, 'resize'])->middleware(RequireSessionAuthentication::class);
Route::delete('/', [ServerController::class, 'delete'])->middleware(RequireSessionAuthentication::class);
