<?php

use App\Http\Controllers\RewindController;
use App\Http\Controllers\RewindImageController;
use App\Http\Middleware\CacheResponse;
use Illuminate\Support\Facades\Route;

Route::get('/og/rewind/{year}.png', [RewindImageController::class, 'year'])
	->where('year', '[0-9]{4}')
	->withoutMiddleware(CacheResponse::class)
	->name('og.rewind.year');
Route::get('/og/rewind/{year}/{card}.png', [RewindImageController::class, 'card'])
	->where(['year' => '[0-9]{4}', 'card' => '[a-z0-9-]+'])
	->withoutMiddleware(CacheResponse::class)
	->name('og.rewind.card');
Route::get('/rewind', [RewindController::class, 'index'])->name('rewind.index');
Route::get('/rewind/{year}', [RewindController::class, 'year'])->where('year', '[0-9]{4}')->name('rewind.year');
Route::get('/rewind/{year}/{month}', [RewindController::class, 'month'])->where(['year' => '[0-9]{4}', 'month' => '0[1-9]|1[0-2]'])->name('rewind.month');
