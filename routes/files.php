<?php

use Creator\PictureController;
use Illuminate\Support\Facades\Route;

// /creator-files/<picture>: the pictures of the games. Everybody may see them.
Route::get('/{id}', PictureController::class)->where('id', '[a-f0-9]{40}')->withoutMiddleware('web')->name('picture');
