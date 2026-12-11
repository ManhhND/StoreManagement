<?php

use App\Http\Controllers\Auth\SessionController;
use Illuminate\Support\Facades\Route;

/*
| Session endpoints for the SPA (Sanctum). Fetch /sanctum/csrf-cookie first.
| Only the main thread edits this file.
*/
Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login');
Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth');

/*
| Every other GET serves the Vue SPA (history mode). Vue Router handles
| /login, /sale, /products, ... and the 404 page.
*/
Route::view('/{any?}', 'app')
    ->where('any', '^(?!api/|sanctum/|up$).*$')
    ->name('spa');
