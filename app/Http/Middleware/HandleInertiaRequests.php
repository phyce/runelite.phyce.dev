<?php

namespace App\Http\Middleware;

use App\Services\SeasonalLinks;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\OpenGraph;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\TwitterCard;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
	/**
	 * The root template that's loaded on the first page visit.
	 *
	 * @see https://inertiajs.com/server-side-setup#root-template
	 *
	 * @var string
	 */
	protected $rootView = 'app';

	public function __construct(private SeasonalLinks $seasonalLinks) {}

	/**
	 * Determines the current asset version.
	 *
	 * @see https://inertiajs.com/asset-versioning
	 */
	public function version(Request $request): ?string
	{
		return parent::version($request);
	}

	/**
	 * Define the props that are shared by default.
	 *
	 * @see https://inertiajs.com/shared-data
	 *
	 * @return array<string, mixed>
	 */
	public function share(Request $request): array
	{
		return [
			...parent::share($request),
			'name' => config('app.name'),
			'apiUrl' => rtrim(config('services.runelite_api.client_url'), '/'),
			'appUrl' => config('app.url'),
			'serverTime' => fn (): string => now()->toIso8601ZuluString(),
			'title' => fn (): string => (string) SEOMeta::getTitle(),
			$this->seasonalLinks,
			...($request->inertia() ? ['seoTags' => fn (): string => $this->seoTags()] : []),
		];
	}

	private function seoTags(): string
	{
		return implode(PHP_EOL, [
			(clone SEOMeta::getFacadeRoot())->generate(),
			(clone OpenGraph::getFacadeRoot())->generate(),
			(clone TwitterCard::getFacadeRoot())->generate(),
			(clone JsonLd::getFacadeRoot())->generate(),
		]);
	}
}
