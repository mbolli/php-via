<?php

declare(strict_types=1);

use App\Http\Controllers\BenchController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BenchController::class, 'page']);
Route::post('/inc', [BenchController::class, 'inc']);
// Polled by every open tab, so it skips the session, cookies and CSRF check of the web group.
Route::get('/live', [BenchController::class, 'live'])->withoutMiddleware('web');
