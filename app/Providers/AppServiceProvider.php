<?php

namespace App\Providers;

use App\Actions\RemoveExpiredCacheFiles;
use App\Services\ScriptSafeJsonLd;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\OpenGraph;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\TwitterCard;
use Artesaos\SEOTools\OpenGraph as OpenGraphTags;
use Artesaos\SEOTools\TwitterCards as TwitterCardTags;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Inertia\Ssr\SsrRenderFailed;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AppServiceProvider extends ServiceProvider
{
	private const ERROR_HEADINGS = [
		403 => 'Not allowed',
		404 => 'Page not found',
		419 => 'Page expired',
		429 => 'Too many requests',
		500 => 'Something went wrong',
		503 => 'Back soon',
	];

	/**
	 * Register any application services.
	 */
	public function register(): void
	{
		//
	}

	/**
	 * Bootstrap any application services.
	 */
	public function boot(): void
	{
		$this->configureDefaults();
		$this->configureStructuredData();
		$this->configureErrorPages();
		$this->logSsrFailures();
		$this->removeExpiredCacheFilesAfterResponses();
	}

	/**
	 * Configure default behaviors for production-ready applications.
	 */
	protected function configureDefaults(): void
	{
		Date::use(CarbonImmutable::class);

		Http::globalOptions(['expect' => false]);

		DB::prohibitDestructiveCommands(
			app()->isProduction(),
		);

		Password::defaults(fn (): ?Password => app()->isProduction()
			? Password::min(12)
				->mixedCase()
				->letters()
				->numbers()
				->symbols()
				->uncompromised()
			: null,
		);
	}

	protected function configureStructuredData(): void
	{
		$this->app->extend('seotools.json-ld', fn (): ScriptSafeJsonLd => new ScriptSafeJsonLd(config('seotools.json-ld.defaults', [])));
	}

	protected function configureErrorPages(): void
	{
		Inertia::handleExceptionsUsing(function (ExceptionResponse $response): ?Response {
			$status = $response->statusCode();
			$heading = self::ERROR_HEADINGS[$status] ?? null;

			if ($heading === null || ($status >= 500 && config('app.debug'))) {
				return null;
			}

			if ($response->request->expectsJson() && ! $response->request->inertia()) {
				return null;
			}

			$this->replaceSeoTagsWithTitle("{$heading} | RuneLite Plugin Stats");

			$page = $response
				->render('Error', [
					'status' => $status,
					'heading' => $heading,
				])
				->withSharedData()
				->toResponse($response->request);

			if ($response->exception instanceof HttpExceptionInterface) {
				$page->headers->add($response->exception->getHeaders());
			}

			return $page;
		});
	}

	protected function logSsrFailures(): void
	{
		Event::listen(function (SsrRenderFailed $event): void {
			Log::warning('Inertia SSR render failed', [
				'component' => $event->component(),
				'type' => $event->type->value,
			]);
		});
	}

	protected function removeExpiredCacheFilesAfterResponses(): void
	{
		if ($this->app->runningInConsole()) {
			return;
		}

		$this->app->terminating(function (RemoveExpiredCacheFiles $removeExpiredCacheFiles): void {
			$removeExpiredCacheFiles->handleIfDue();
		});
	}

	private function replaceSeoTagsWithTitle(string $title): void
	{
		SEOMeta::reset();
		SEOMeta::setDescription(false);
		SEOMeta::setTitle($title);
		OpenGraph::swap(new OpenGraphTags);
		TwitterCard::swap(new TwitterCardTags);
		JsonLd::swap(new ScriptSafeJsonLd);
	}
}
