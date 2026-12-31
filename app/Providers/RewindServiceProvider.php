<?php

namespace App\Providers;

use App\Actions\GenerateSitemap;
use App\Actions\RewindHomeLink;
use App\Actions\RewindSeasonalLink;
use App\Actions\RewindSitemapUrls;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\RewindImageController;
use App\Services\SeasonalLinks;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class RewindServiceProvider extends ServiceProvider
{
	public function register(): void
	{
		$this->app->tag(RewindSitemapUrls::class, GenerateSitemap::URL_SOURCES);
		$this->app->tag(RewindHomeLink::class, HomeController::MORE_LINK_SOURCES);
		$this->app->tag(RewindSeasonalLink::class, SeasonalLinks::SOURCES);

		config(['edge_cache.max_age.routes' => [
			...config('edge_cache.max_age.routes', []),
			'og.rewind.year' => RewindImageController::CACHE_LIFETIME_SECONDS,
			'og.rewind.card' => RewindImageController::CACHE_LIFETIME_SECONDS,
		]]);
	}

	public function boot(): void
	{
		if ($this->app->routesAreCached()) {
			return;
		}

		Route::middleware('web')->group(base_path('routes/rewind.php'));
	}
}
