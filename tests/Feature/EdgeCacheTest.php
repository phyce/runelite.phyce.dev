<?php

use App\Http\Middleware\EdgeCache;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Ssr\Gateway;
use Inertia\Ssr\Response as ServerRender;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
	$this->storagePath = sys_get_temp_dir().'/edge-cache-storage-'.uniqid();
	File::ensureDirectoryExists($this->storagePath);
	$this->app->useStoragePath($this->storagePath);

	config([
		'edge_cache.enabled' => true,
		'edge_cache.drop_empty_cookies' => false,
	]);

	edgeCacheServerRender(true);

	$this->relatedPluginsFail = false;
	$this->removedPluginsFail = false;
	$this->homeFails = false;

	Http::fake([
		'*/home' => fn () => $this->homeFails
			? Http::response(['success' => false, 'data' => 'boom'], 500)
			: Http::response(['success' => true, 'data' => []]),
		'*/plugin/quest-helper/related*' => fn () => $this->relatedPluginsFail
			? Http::response(['success' => false, 'data' => 'boom'], 500)
			: Http::response(['success' => true, 'data' => []]),
		'*/plugins/removed' => fn () => $this->removedPluginsFail
			? Http::response(['success' => false, 'data' => 'boom'], 500)
			: Http::response(['success' => true, 'data' => []]),
		'*/plugin/quest-helper/history*' => Http::response(['success' => true, 'data' => [
			['count' => 100, 'date' => '2024-01-01T00:00:00Z'],
			['count' => 150, 'date' => '2024-02-01T00:00:00Z'],
			['count' => 120, 'date' => '2024-03-01T00:00:00Z'],
		]]),
		'*/plugin/quest-helper/*' => Http::response(['success' => true, 'data' => []]),
		'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => edgeCachePlugin()]),
		'*/plugin/quest-helper?*' => Http::response(['success' => true, 'data' => edgeCachePlugin()]),
		'*/plugin/*' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
		'*/plugins/random' => Http::response(['success' => true, 'data' => edgeCachePlugin()]),
		'*/plugins' => Http::response(['success' => true, 'data' => [edgeCachePlugin()]]),
		'*/endpoints' => Http::response(['success' => true, 'data' => [
			'rate_limit' => ['per_minute' => 120, 'burst' => 60],
			'response' => 'Every response is JSON wrapped as {"success": true, "data": ...}.',
			'groups' => [[
				'key' => 'plugins',
				'label' => 'Plugins',
				'endpoints' => [[
					'id' => 'plugins',
					'method' => 'GET',
					'path' => '/plugins',
					'summary' => 'Summary of plugins',
					'description' => 'Description of plugins.',
					'updates' => 'Hourly',
					'params' => [],
					'example' => '/plugins',
				]],
			]],
		]]),
		'*/tags/pvm' => Http::response(['success' => true, 'data' => edgeCacheTag()]),
		'*/developers/mr-sableye' => Http::response(['success' => true, 'data' => edgeCacheDeveloper()]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
});

afterEach(function (): void {
	File::deleteDirectory($this->storagePath);
});

function edgeCacheServerRender(bool $renders): void
{
	app()->instance(Gateway::class, new class($renders) implements Gateway
	{
		public function __construct(private bool $renders) {}

		public function dispatch(array $page): ?ServerRender
		{
			if (! $this->renders) {
				return null;
			}

			return new ServerRender(
				'<title inertia>Server render</title>',
				'<script data-page="app" type="application/json">'.json_encode($page, JSON_HEX_TAG).'</script><div data-server-rendered="true" id="app"><main><h1>Server render</h1></main></div>',
			);
		}
	});
}

function edgeCachePlugin(): array
{
	return [
		'id' => crc32('quest-helper'),
		'name' => 'quest-helper',
		'display' => 'Quest Helper',
		'author' => 'Author One',
		'description' => 'Quest Helper does things.',
		'tags' => 'pvm',
		'warning' => '',
		'created_on' => '2020-01-01T00:00:00.000Z',
		'updated_on' => '2024-06-01T00:00:00.000Z',
		'all_time_high' => 300,
		'current_installs' => 100,
	];
}

function edgeCacheTag(): array
{
	return [
		'slug' => 'pvm', 'name' => 'pvm', 'aliases' => null,
		'plugin_count' => 1, 'first_used' => '2020-01-03T19:14:40Z', 'days_used' => 2413,
		'last_updated' => '2026-07-29T15:14:23Z', 'days_since_update' => 15,
		'total_installs' => 100, 'peak_installs' => 300,
		'ranks' => ['installs' => 2],
		'plugins' => [['plugin' => edgeCachePlugin(), 'other_tags' => []]],
	];
}

function edgeCacheDeveloper(): array
{
	return [
		'slug' => 'mr-sableye',
		'name' => 'Mr. Sableye',
		'aliases' => null,
		'plugin_count' => 1,
		'contributing_since' => '2021-03-01T00:00:00Z',
		'days_contributing' => 1000,
		'last_updated' => '2026-10-01T00:00:00Z',
		'days_since_update' => 50,
		'total_installs' => 100,
		'peak_installs' => 300,
		'ranks' => ['installs' => 12],
		'plugins' => [['plugin' => edgeCachePlugin(), 'coauthors' => null, 'contributing_since' => '2021-03-01T00:00:00Z']],
		'inactive_plugins' => [],
	];
}

function edgeCacheInertiaHeaders(): array
{
	return [
		'HTTP_X_INERTIA' => 'true',
		'HTTP_X_INERTIA_VERSION' => app(HandleInertiaRequests::class)->version(request()),
	];
}

function edgeCacheHeaderValues(TestResponse $response): array
{
	return $response->headers->all(strtolower(EdgeCache::HEADER));
}

function edgeCacheCookieNames(TestResponse $response): array
{
	return collect($response->headers->getCookies())
		->map(fn (Cookie $cookie): string => $cookie->getName())
		->sort()
		->values()
		->all();
}

function edgeCacheKeepHeader(int $maxAge): string
{
	return "public, max-age={$maxAge}, stale-while-revalidate=86400, stale-if-error=604800";
}

test('a plugin page may be kept for a day with the exact header', function (): void {
	$response = $this->get('/plugin/quest-helper')->assertSuccessful();

	expect(edgeCacheHeaderValues($response))
		->toBe(['public, max-age=86400, stale-while-revalidate=86400, stale-if-error=604800']);
});

test('plain pages may be kept at the edge for their route time', function (string $address, int $maxAge): void {
	$response = $this->get($address)->assertSuccessful();

	expect(edgeCacheHeaderValues($response))->toBe([edgeCacheKeepHeader($maxAge)]);
})->with([
	'the home page' => ['/', 3600],
	'the plugin list' => ['/plugins', 3600],
	'a period page without a period' => ['/plugins/top/absolute', 3600],
	'the sitemap' => ['/sitemap.xml', 3600],
	'a plugin page' => ['/plugin/quest-helper', 86400],
	'a tag page' => ['/tag/pvm', 86400],
	'a developer page' => ['/developers/mr-sableye', 86400],
	'a preview image' => ['/og/quest-helper.png', 86400],
]);

test('the keep header never switches stale serving off or keeps the answer private', function (string $address): void {
	$value = edgeCacheHeaderValues($this->get($address)->assertSuccessful())[0];

	expect($value)->toStartWith('public, max-age=');

	foreach (['s-maxage', 'must-revalidate', 'proxy-revalidate', 'no-cache', 'private', 'no-store'] as $directive) {
		expect($value)->not->toContain($directive);
	}
})->with([
	'/',
	'/plugins',
	'/sitemap.xml',
	'/plugin/quest-helper',
	'/tag/pvm',
	'/developers/mr-sableye',
	'/og/quest-helper.png',
]);

test('the browser cache header stays what the site already sends', function (string $address): void {
	$kept = $this->get($address)->headers->get('Cache-Control');

	$this->withoutMiddleware(EdgeCache::class);

	expect($this->get($address)->headers->get('Cache-Control'))->toBe($kept);
})->with([
	'/',
	'/plugin/quest-helper',
	'/og/quest-helper.png',
	'/random',
]);

test('answers that must not be kept say no-store exactly once', function (string $address, int $status): void {
	$response = $this->get($address)->assertStatus($status);

	expect(edgeCacheHeaderValues($response))->toBe(['no-store']);
})->with([
	'a period in the address' => ['/plugins/top/absolute?period=7d', 200],
	'a tracking query' => ['/plugins?utm_source=x', 200],
	'an unknown plugin' => ['/plugin/no-such-plugin', 404],
	'the random redirect' => ['/random', 302],
	'an old plugin address' => ['/quest-helper', 301],
	'the openapi document' => ['/api/openapi.json', 200],
]);

test('a request carrying a stored period is never kept', function (): void {
	$response = $this->withCookie('getParams', json_encode(['period' => '7d']))
		->get('/plugins/top/absolute')
		->assertSuccessful();

	expect(edgeCacheHeaderValues($response))->toBe(['no-store']);
});

test('a request carrying an empty stored params cookie is never kept', function (): void {
	$response = $this->withCookie('getParams', '[]')
		->get('/')
		->assertSuccessful();

	expect(edgeCacheHeaderValues($response))->toBe(['no-store']);
});

test('an inertia visit is never kept', function (): void {
	$response = $this->call('GET', '/', server: edgeCacheInertiaHeaders())
		->assertSuccessful()
		->assertHeader('X-Inertia', 'true');

	expect(edgeCacheHeaderValues($response))->toBe(['no-store']);
});

test('answers outside the web group get no edge header', function (string $address): void {
	$this->get($address)->assertHeaderMissing(EdgeCache::HEADER);
})->with([
	'the health check' => ['/up'],
	'an address no route matches' => ['/no/such/address'],
]);

test('with the switch off no answer carries the edge header', function (string $address): void {
	config(['edge_cache.enabled' => false]);

	$this->get($address)->assertHeaderMissing(EdgeCache::HEADER);
})->with([
	'/',
	'/plugin/quest-helper',
	'/og/quest-helper.png',
	'/plugins/top/absolute?period=7d',
	'/random',
	'/plugin/no-such-plugin',
	'/api/openapi.json',
]);

test('with the switch off an inertia visit carries no edge header', function (): void {
	config(['edge_cache.enabled' => false]);

	$this->call('GET', '/', server: edgeCacheInertiaHeaders())
		->assertSuccessful()
		->assertHeaderMissing(EdgeCache::HEADER);
});

test('by default every answer sets the same cookies as without the middleware', function (string $address, bool $isInertiaVisit): void {
	$server = $isInertiaVisit ? edgeCacheInertiaHeaders() : [];
	$withMiddleware = edgeCacheCookieNames($this->call('GET', $address, server: $server)->assertSuccessful());

	$this->withoutMiddleware(EdgeCache::class);
	$withoutMiddleware = edgeCacheCookieNames($this->call('GET', $address, server: $server)->assertSuccessful());

	expect($withMiddleware)->toBe($withoutMiddleware)
		->and($withMiddleware)->toBe(collect(['getParams', 'XSRF-TOKEN', config('session.cookie')])->sort()->values()->all());
})->with([
	'the home page' => ['/', false],
	'a period in the address' => ['/plugins/top/absolute?period=7d', false],
	'an inertia visit' => ['/', true],
]);

test('with empty cookies dropped a plain answer sets no cookie', function (string $address, bool $isInertiaVisit): void {
	config(['edge_cache.drop_empty_cookies' => true]);

	$response = $this->call('GET', $address, server: $isInertiaVisit ? edgeCacheInertiaHeaders() : [])
		->assertSuccessful();

	expect($response->headers->getCookies())->toBe([])
		->and($response->headers->has('Set-Cookie'))->toBeFalse();
})->with([
	'the home page' => ['/', false],
	'an inertia visit' => ['/', true],
	'a preview image' => ['/og/quest-helper.png', false],
]);

test('with empty cookies dropped an old empty stored params cookie is expired', function (): void {
	config(['edge_cache.drop_empty_cookies' => true]);

	$response = $this->withCookie('getParams', '[]')->get('/')->assertSuccessful();

	$cookies = $response->headers->getCookies();

	expect($cookies)->toHaveCount(1)
		->and($response->headers->all('set-cookie'))->toHaveCount(1)
		->and($cookies[0]->getName())->toBe('getParams')
		->and($cookies[0]->getPath())->toBe('/')
		->and($cookies[0]->isCleared())->toBeTrue()
		->and(edgeCacheHeaderValues($response))->toBe(['no-store']);
});

test('with empty cookies dropped a stored period keeps every cookie', function (?string $cookie, string $address): void {
	config(['edge_cache.drop_empty_cookies' => true]);
	$this->freezeTime();

	if ($cookie !== null) {
		$this->withCookie('getParams', $cookie);
	}

	$response = $this->get($address)->assertSuccessful();
	$storedParameters = $response->getCookie('getParams');

	expect(edgeCacheCookieNames($response))->toBe(collect(['getParams', 'XSRF-TOKEN', config('session.cookie')])->sort()->values()->all())
		->and(json_decode($storedParameters->getValue(), true))->toBe(['period' => '7d'])
		->and($storedParameters->getExpiresTime())->toBe(now()->addDays(30)->getTimestamp());
})->with([
	'a period in the address' => [null, '/plugins/top/absolute?period=7d'],
	'a period in the cookie' => [json_encode(['period' => '7d']), '/plugins/top/absolute'],
]);

test('with empty cookies dropped a tracking query sets no cookie and is not kept', function (): void {
	config(['edge_cache.drop_empty_cookies' => true]);

	$response = $this->get('/plugins?utm_source=x')->assertSuccessful();

	expect($response->headers->getCookies())->toBe([])
		->and(edgeCacheHeaderValues($response))->toBe(['no-store']);
});

test('a page the ssr server did not render is never kept, also when it is replayed', function (string $address): void {
	edgeCacheServerRender(false);

	$first = $this->get($address)->assertSuccessful()->assertHeader('X-Cache', 'MISS');

	expect(edgeCacheHeaderValues($first))->toBe(['no-store'])
		->and($first->getContent())->toContain('</script><div id="app"></div>')
		->and($first->getContent())->not->toContain('data-server-rendered');

	$replay = $this->get($address)->assertSuccessful()->assertHeader('X-Cache', 'HIT');

	expect(edgeCacheHeaderValues($replay))->toBe(['no-store']);
})->with([
	'the home page' => ['/'],
	'a plugin page' => ['/plugin/quest-helper'],
]);

test('a page the ssr server rendered is kept, also when it is replayed', function (): void {
	$first = $this->get('/plugin/quest-helper')->assertSuccessful()->assertHeader('X-Cache', 'MISS');

	expect($first->getContent())->toContain('</script><div data-server-rendered="true" id="app">')
		->and(edgeCacheHeaderValues($first))->toBe([edgeCacheKeepHeader(86400)]);

	$replay = $this->get('/plugin/quest-helper')->assertSuccessful()->assertHeader('X-Cache', 'HIT');

	expect(edgeCacheHeaderValues($replay))->toBe([edgeCacheKeepHeader(86400)]);
});

test('the server render mark only counts on the root element', function (): void {
	app()->instance(Gateway::class, new class implements Gateway
	{
		public function dispatch(array $page): ?ServerRender
		{
			return new ServerRender(
				'<meta name="note" content="data-server-rendered=&quot;true&quot;">',
				'<script data-page="app" type="application/json">'.json_encode($page + ['note' => '<div data-server-rendered="true" id="app">'], JSON_HEX_TAG).'</script><div id="app"><p data-server-rendered="true">data-server-rendered="true"</p></div>',
			);
		}
	});

	$response = $this->get('/plugin/quest-helper')->assertSuccessful();

	expect(substr_count($response->getContent(), 'data-server-rendered'))->toBeGreaterThanOrEqual(3)
		->and(edgeCacheHeaderValues($response))->toBe(['no-store']);
});

test('answers that are not html keep their route time without a server render', function (string $address, int $maxAge): void {
	edgeCacheServerRender(false);

	expect(edgeCacheHeaderValues($this->get($address)->assertSuccessful()))->toBe([edgeCacheKeepHeader($maxAge)]);
})->with([
	'the sitemap' => ['/sitemap.xml', 3600],
	'a preview image' => ['/og/quest-helper.png', 86400],
]);

test('a page built while the api was unavailable is not kept until the memory runs out', function (): void {
	$this->relatedPluginsFail = true;

	$degraded = $this->get('/plugin/quest-helper')->assertSuccessful()->assertHeader('X-Cache', 'MISS');

	expect(edgeCacheHeaderValues($degraded))->toBe(['no-store']);

	$this->relatedPluginsFail = false;

	$replay = $this->get('/plugin/quest-helper')->assertSuccessful()->assertHeader('X-Cache', 'HIT');

	expect(edgeCacheHeaderValues($replay))->toBe(['no-store']);

	$this->travel(100)->seconds();

	expect(edgeCacheHeaderValues($this->get('/plugin/quest-helper')->assertSuccessful()->assertHeader('X-Cache', 'MISS')))->toBe(['no-store']);

	$this->travel(21)->seconds();

	$healthy = $this->get('/plugin/quest-helper')->assertSuccessful();

	expect(edgeCacheHeaderValues($healthy))->toBe([edgeCacheKeepHeader(86400)]);
});

test('a healthy replayed page keeps its header', function (): void {
	$this->get('/plugins')->assertSuccessful()->assertHeader('X-Cache', 'MISS');

	$replay = $this->get('/plugins')->assertSuccessful()->assertHeader('X-Cache', 'HIT');

	expect(edgeCacheHeaderValues($replay))->toBe([edgeCacheKeepHeader(3600)]);
});

test('a sitemap built while the removed plugins were unavailable is not kept', function (): void {
	$this->removedPluginsFail = true;

	$response = $this->get('/sitemap.xml')->assertSuccessful();

	expect(edgeCacheHeaderValues($response))->toBe(['no-store']);
});

test('an api failure that ends the request is not kept and is remembered', function (): void {
	$this->homeFails = true;

	$failed = $this->get('/')->assertServiceUnavailable();

	expect(edgeCacheHeaderValues($failed))->toBe(['no-store']);

	$this->homeFails = false;

	expect(edgeCacheHeaderValues($this->get('/')->assertSuccessful()))->toBe(['no-store']);

	$this->travel(121)->seconds();

	expect(edgeCacheHeaderValues($this->get('/')->assertSuccessful()))->toBe([edgeCacheKeepHeader(3600)]);
});

test('with empty cookies dropped a request that fails before the merge keeps its cookies', function (): void {
	config(['edge_cache.drop_empty_cookies' => true]);
	app()->instance(AddLinkHeadersForPreloadedAssets::class, new class
	{
		public function handle(Request $request, Closure $next): Response
		{
			throw new RuntimeException('failed before the stored params were merged');
		}
	});

	$response = $this->withCookie('getParams', json_encode(['period' => '7d']))->get('/plugins/top/absolute');

	$response->assertInternalServerError();

	expect(collect($response->headers->getCookies())->filter(fn (Cookie $cookie): bool => $cookie->getName() === 'getParams')->all())->toBe([])
		->and(edgeCacheCookieNames($response))->toBe(collect(['XSRF-TOKEN', config('session.cookie')])->sort()->values()->all())
		->and(edgeCacheHeaderValues($response))->toBe(['no-store']);
});
