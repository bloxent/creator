<?php

use Creator\ClientController;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;

// /api/client/extensions/creator: everybody who is signed in, for themselves. A server is made by a person at the panel: a key for programs may look and no more.
Route::get('/', [ClientController::class, 'page']);
Route::get('/states', [ClientController::class, 'states']);
Route::get('/near', [ClientController::class, 'near']);
Route::get('/games/{id}', [ClientController::class, 'more'])->whereNumber('id');
Route::post('/', [ClientController::class, 'order'])->middleware([RequireSessionAuthentication::class, 'throttle:30,1,creator']);
Route::delete('/wishes/{id}', [ClientController::class, 'drop'])->whereNumber('id')->middleware(RequireSessionAuthentication::class);
