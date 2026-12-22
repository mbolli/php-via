<?php

declare(strict_types=1);

use App\Http\Controllers\BenchController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BenchController::class, 'page']);
Route::post('/inc', [BenchController::class, 'inc']);
Route::get('/board', [BenchController::class, 'board']);
Route::post('/paint', [BenchController::class, 'paint']);
Route::post('/slow', [BenchController::class, 'slow']);
// Polled by every open tab, so it skips the session, cookies and CSRF check of the web group.
Route::get('/live', [BenchController::class, 'live'])->withoutMiddleware('web');
Route::get('/board/live', [BenchController::class, 'boardLive'])->withoutMiddleware('web');
