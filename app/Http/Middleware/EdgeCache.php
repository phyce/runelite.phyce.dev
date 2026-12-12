<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

class EdgeCache
{
	public const HEADER = 'Cloudflare-CDN-Cache-Control';

	public const API_UNAVAILABLE = 'edge_cache.api_unavailable';

	private const STORED_PARAMETERS_COOKIE = 'getParams';

	private const API_UNAVAILABLE_SECONDS = 120;

	private const ROOT_ELEMENT_ID = 'app';

	public function handle(Request $request, Closure $next): Response
	{
		$carriedStoredParametersCookie = $request->cookies->has(self::STORED_PARAMETERS_COOKIE);

		$response = $next($request);

		if (config('edge_cache.enabled')) {
			$response->headers->set(self::HEADER, $this->cacheDirective($request, $response, $carriedStoredParametersCookie));
		}

		if (config('edge_cache.drop_empty_cookies')
			&& $request->isMethod('GET')
			&& $response->getStatusCode() < 500
			&& ! $this->hasStoredParameters($request)) {
			$response->headers->remove('Set-Cookie');

			if ($carriedStoredParametersCookie) {
				$response->headers->setCookie(cookie()->forget(self::STORED_PARAMETERS_COOKIE, '/'));
			}
		}

		return $response;
	}

	private function cacheDirective(Request $request, Response $response, bool $carriedStoredParametersCookie): string
	{
		if ($request->attributes->get(self::API_UNAVAILABLE) === true) {
			Cache::put($this->apiUnavailableKey($request), true, self::API_UNAVAILABLE_SECONDS);

			return 'no-store';
		}

		$routeName = $this->routeName($request);

		if (! $this->isKeepable($request, $response, $carriedStoredParametersCookie, $routeName)
			|| Cache::has($this->apiUnavailableKey($request))) {
			return 'no-store';
		}

		return sprintf(
			'public, max-age=%d, stale-while-revalidate=%d, stale-if-error=%d',
			$this->routeMaxAges()[$routeName] ?? config('edge_cache.max_age.default'),
			config('edge_cache.stale_while_revalidate'),
			config('edge_cache.stale_if_error'),
		);
	}

	private function isKeepable(Request $request, Response $response, bool $carriedStoredParametersCookie, ?string $routeName): bool
	{
		if (! $request->isMethod('GET')
			|| $request->query->count() > 0
			|| $request->headers->has(Header::INERTIA)
			|| $carriedStoredParametersCookie
			|| $response->getStatusCode() !== 200
			|| $routeName === null) {
			return false;
		}

		if ($this->isHtml($response)) {
			return $this->wasRenderedOnServer($response);
		}

		return array_key_exists($routeName, $this->routeMaxAges());
	}

	private function routeName(Request $request): ?string
	{
		$route = $request->route();

		return $route instanceof Route ? $route->getName() : null;
	}

	private function routeMaxAges(): array
	{
		return (array) config('edge_cache.max_age.routes', []);
	}

	private function apiUnavailableKey(Request $request): string
	{
		return 'edge-cache:api-unavailable:'.sha1($request->getPathInfo());
	}

	private function hasStoredParameters(Request $request): bool
	{
		$query = $request->query->all();

		foreach (HandleGetParams::PERSISTED_PARAMS as $name) {
			if (is_string($query[$name] ?? null)) {
				return true;
			}
		}

		return false;
	}

	private function isHtml(Response $response): bool
	{
		return str_starts_with(strtolower((string) $response->headers->get('Content-Type')), 'text/html');
	}

	private function wasRenderedOnServer(Response $response): bool
	{
		$body = (string) $response->getContent();
		$pageData = strpos($body, '<script data-page="'.self::ROOT_ELEMENT_ID.'"');
		$pageDataEnd = $pageData === false ? false : strpos($body, '</script>', $pageData);

		if ($pageDataEnd === false
			|| preg_match('/\G\s*<div\b([^>]*)>/', $body, $rootElement, 0, $pageDataEnd + strlen('</script>')) !== 1) {
			return false;
		}

		return preg_match('/(?:^|\s)id="'.self::ROOT_ELEMENT_ID.'"(?:\s|$)/', $rootElement[1]) === 1
			&& preg_match('/(?:^|\s)data-server-rendered="true"(?:\s|$)/', $rootElement[1]) === 1;
	}
}
