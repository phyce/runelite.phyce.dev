<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\ApiDocumentationController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\DeveloperController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MetricsController;
use App\Http\Controllers\PermanentRedirectController;
use App\Http\Controllers\PluginController;
use App\Http\Controllers\PluginInstallsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\TagController;
use App\Http\Middleware\CacheResponse;
use Illuminate\Support\Facades\Route;

Route::get('/og/{name}.png', \App\Http\Controllers\OgImageController::class)
	->withoutMiddleware(CacheResponse::class)
	->name('og.image');
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/plugins', [PluginController::class, 'index'])->name('plugins.index');
Route::get('/random', [PluginController::class, 'random'])->name('plugin.random');
Route::get('/plugin/{name}', [PluginController::class, 'show'])->name('plugin.show');
Route::get('/plugin/{name}/installs/{range}', PluginInstallsController::class)
	->where('range', 'full|\d{4}-\d{2}-\d{2}-to-\d{4}-\d{2}-\d{2}')
	->withoutMiddleware(CacheResponse::class)
	->name('plugin.installs');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/plugins/top', [MetricsController::class, 'top100'])->name('plugins.top');
Route::get('/plugins/top/absolute', [MetricsController::class, 'topAbsolute'])->name('plugins.top.absolute');
Route::get('/plugins/top/relative', [MetricsController::class, 'topRelative'])->name('plugins.top.relative');
Route::get('/top', PermanentRedirectController::class)->defaults('destination', 'plugins.top');
Route::get('/top/absolute', PermanentRedirectController::class)->defaults('destination', 'plugins.top.absolute');
Route::get('/top/relative', PermanentRedirectController::class)->defaults('destination', 'plugins.top.relative');
Route::get('/developers', [DeveloperController::class, 'index'])->name('developers.index');
Route::get('/developers/top', [DeveloperController::class, 'top'])->name('developers.top');
Route::get('/developers/popular', [DeveloperController::class, 'popular'])->name('developers.popular');
Route::get('/developers/growing', [DeveloperController::class, 'growing'])->name('developers.growing');
Route::get('/developers/{username}', [DeveloperController::class, 'show'])->name('developers.show');
Route::get('/tags', [TagController::class, 'index'])->name('tags.index');
Route::get('/tags/cloud', [TagController::class, 'cloud'])->name('tags.cloud');
Route::get('/tags/top', [TagController::class, 'top'])->name('tags.top');
Route::get('/tags/popular', [TagController::class, 'popular'])->name('tags.popular');
Route::get('/tags/growing', [TagController::class, 'growing'])->name('tags.growing');
Route::get('/tag/{slug}', [TagController::class, 'show'])->name('tag.show');
Route::get('/about', [AboutController::class, 'show'])->name('about');
Route::get('/archive', [ArchiveController::class, 'index'])->name('archive');
Route::get('/history', [HistoryController::class, 'index'])->name('history');
Route::get('/api', [ApiDocumentationController::class, 'show'])->name('api.documentation');
Route::get('/api/openapi.json', [ApiDocumentationController::class, 'openApi'])->name('api.openapi');
Route::get('/stats', [StatsController::class, 'show'])->name('stats');
Route::get('/{name}', [PluginController::class, 'redirectLegacy'])->name('plugin.legacy');
