<?php

use App\Http\Controllers\ApiDocumentationController;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class);

function apiDocumentationParameter(string $name, string $in, bool $required, array $extra = []): array
{
	return ['name' => $name, 'in' => $in, 'required' => $required, 'description' => "The {$name} parameter."] + $extra;
}

function apiDocumentationEndpoint(string $id, string $path, array $parameters = [], ?string $example = null, string $updates = 'Hourly'): array
{
	return [
		'id' => $id,
		'method' => 'GET',
		'path' => $path,
		'summary' => "Summary of {$id}",
		'description' => "Description of {$id}.",
		'updates' => $updates,
		'params' => $parameters,
		'example' => $example ?? $path,
	];
}

function apiDocumentationGroups(): array
{
	return [
		[
			'key' => 'plugins',
			'label' => 'Plugins',
			'endpoints' => [
				apiDocumentationEndpoint('plugins', '/plugins'),
				apiDocumentationEndpoint('plugins-top-absolute', '/plugins/top/absolute', [
					apiDocumentationParameter('period', 'query', true, ['values' => ['24h', '7d', '30d'], 'example' => '7d']),
				], '/plugins/top/absolute?period=7d', 'Daily'),
				apiDocumentationEndpoint('plugin-history', '/plugin/{name}/history', [
					apiDocumentationParameter('name', 'path', true, ['example' => 'quest-helper']),
					apiDocumentationParameter('range', 'query', false, ['values' => ['day', 'week'], 'example' => 'week']),
					apiDocumentationParameter('fromdate', 'query', false),
				], '/plugin/quest-helper/history?range=week'),
			],
		],
		[
			'key' => 'status',
			'label' => 'Status',
			'endpoints' => [
				apiDocumentationEndpoint('endpoints', '/endpoints', updates: 'When the API is deployed'),
			],
		],
	];
}

function apiDocumentationPayload(?array $groups = null): array
{
	return [
		'rate_limit' => ['per_minute' => 120, 'burst' => 60],
		'response' => 'Every response is JSON wrapped as {"success": true, "data": ...}.',
		'groups' => $groups ?? apiDocumentationGroups(),
	];
}

function fakeApiDocumentationApi(mixed $endpoints): void
{
	Http::fake([
		'*/endpoints' => $endpoints instanceof Closure || ! is_array($endpoints) ? $endpoints : Http::response(['success' => true, 'data' => $endpoints]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function apiDocumentationHead(TestResponse $response): DOMXPath
{
	$document = new DOMDocument;
	$document->loadHTML($response->getContent(), LIBXML_NOERROR);

	return new DOMXPath($document);
}

function apiDocumentationApiPaths(): array
{
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	return collect(Http::recorded())
		->map(fn (array $exchange): string => $exchange[0]->url())
		->filter(fn (string $url): bool => str_starts_with($url, $apiUrl.'/'))
		->map(fn (string $url): string => (string) parse_url($url, PHP_URL_PATH))
		->values()
		->all();
}

function apiDocumentationEndpointIds(TestResponse $response): array
{
	return collect($response->inertiaProps('groups'))
		->flatMap(fn (array $group): array => array_column($group['endpoints'], 'id'))
		->all();
}

test('the api page renders with its exact title, description, canonical, robots and web api json-ld', function (): void {
	fakeApiDocumentationApi(apiDocumentationPayload());

	$url = route('api.documentation');
	$title = 'API | RuneLite Plugin Stats';
	$description = 'JSON API for RuneLite Plugin Hub statistics: install counts and history for every plugin, developers, tags, removed plugins, hub totals and Old School RuneScape player counts. Try every endpoint in the browser.';

	expect($url)->toMatch('#^https?://[^/]+/api$#');

	$response = $this->get('/api')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('ApiDocumentation'));

	$head = apiDocumentationHead($response);
	$jsonLd = json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true);
	$titles = array_values(array_unique(array_map(fn (DOMNode $node): string => $node->textContent, iterator_to_array($head->query('//title')))));

	expect($titles)->toBe([$title])
		->and($head->evaluate('string(//meta[@name="description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe($url)
		->and($head->evaluate('string(//meta[@property="og:url"]/@content)'))->toBe($url)
		->and($head->evaluate('string(//meta[@property="og:title"]/@content)'))->toBe($title)
		->and($head->evaluate('string(//meta[@property="og:description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//meta[@name="twitter:card"]/@content)'))->toBe('summary_large_image')
		->and($head->evaluate('string(//meta[@name="twitter:title"]/@content)'))->toBe($title)
		->and($head->evaluate('string(//meta[@name="robots"]/@content)'))->toBe('index, follow')
		->and($jsonLd['@type'])->toBe('WebAPI')
		->and($jsonLd['name'])->toBe('RuneLite Plugin Stats API')
		->and($jsonLd['description'])->toBe($description)
		->and($jsonLd['documentation'])->toBe($url)
		->and($jsonLd['provider'])->toBe(['@type' => 'Person', 'name' => 'Phyce', 'url' => 'https://phyce.dev'])
		->and($title.$description)->not->toContain('—');
});

test('the groups are passed through from the api, and the rate limit, the response text and the burst are not', function (): void {
	$payload = apiDocumentationPayload();

	fakeApiDocumentationApi($payload);

	$response = $this->get('/api')->assertSuccessful();

	expect(array_keys($response->inertiaProps()))->not->toContain('rateLimit')
		->and(array_keys($response->inertiaProps()))->not->toContain('responseFormat')
		->and($response->getContent())->not->toContain('per_minute')
		->and($response->getContent())->not->toContain('burst')
		->and($response->getContent())->not->toContain('Every response is JSON wrapped')
		->and(array_column($response->inertiaProps('groups'), 'key'))->toBe(['plugins', 'status'])
		->and(array_column($response->inertiaProps('groups'), 'label'))->toBe(['Plugins', 'Status'])
		->and(apiDocumentationEndpointIds($response))->toBe(['plugins', 'plugins-top-absolute', 'plugin-history', 'endpoints'])
		->and($response->inertiaProps('groups.0.endpoints.2'))->toBe([
			'id' => 'plugin-history',
			'method' => 'GET',
			'path' => '/plugin/{name}/history',
			'summary' => 'Summary of plugin-history',
			'updates' => 'Hourly',
			'parameters' => [
				['name' => 'name', 'in' => 'path', 'required' => true, 'description' => 'The name parameter.', 'values' => null, 'example' => 'quest-helper'],
				['name' => 'range', 'in' => 'query', 'required' => false, 'description' => 'The range parameter.', 'values' => ['day', 'week'], 'example' => 'week'],
				['name' => 'fromdate', 'in' => 'query', 'required' => false, 'description' => 'The fromdate parameter.', 'values' => null, 'example' => null],
			],
			'example' => '/plugin/quest-helper/history?range=week',
		])
		->and($response->inertiaProps('groups.1.endpoints.0.updates'))->toBe('When the API is deployed')
		->and($response->inertiaProps('groups.1.endpoints.0.parameters'))->toBe([]);
});

function apiDocumentationSsrServerAnswers(string $ssrUrl): bool
{
	try {
		Http::connectTimeout(1)->timeout(2)->get($ssrUrl.'/health');

		return true;
	} catch (ConnectionException) {
		return false;
	}
}

function apiDocumentationTextOf(DOMXPath $html, string $class): array
{
	return array_map(
		fn (DOMNode $node): string => trim($node->textContent),
		iterator_to_array($html->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]")),
	);
}

test('the page carries no long endpoint description in its props or its html, and every endpoint keeps its route and short description', function (): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');
	$serverRenders = apiDocumentationSsrServerAnswers($ssrUrl);
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	config(['inertia.ssr.throw_on_error' => $serverRenders]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	Http::fake([
		$apiUrl.'/endpoints' => Http::response(['success' => true, 'data' => apiDocumentationPayload()]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);

	$response = $this->get('/api')->assertSuccessful();
	$endpoints = collect($response->inertiaProps('groups'))->flatMap(fn (array $group): array => $group['endpoints']);
	$html = apiDocumentationHead($response);
	$paths = ['/plugins', '/plugins/top/absolute', '/plugin/{name}/history', '/endpoints'];
	$summaries = ['Summary of plugins', 'Summary of plugins-top-absolute', 'Summary of plugin-history', 'Summary of endpoints'];

	expect($endpoints->pluck('id')->all())->toBe(['plugins', 'plugins-top-absolute', 'plugin-history', 'endpoints'])
		->and($endpoints->filter(fn (array $endpoint): bool => array_key_exists('description', $endpoint))->all())->toBe([])
		->and($endpoints->pluck('path')->all())->toBe($paths)
		->and($endpoints->pluck('summary')->all())->toBe($summaries)
		->and($response->getContent())->not->toContain('api-endpoint__about')
		->and($response->getContent())->not->toContain('Show more')
		->and($response->getContent())->not->toContain('Description of ')
		->and($html->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe($serverRenders ? 1 : 0)
		->and(apiDocumentationTextOf($html, 'api-endpoint__path'))->toBe($serverRenders ? $paths : [])
		->and(apiDocumentationTextOf($html, 'api-endpoint__summary'))->toBe($serverRenders ? $summaries : []);
});

test('the page has no rate limit whatever the api sends, and the openapi file states only a usable one', function (mixed $rateLimit, ?string $openApiDescription): void {
	$payload = apiDocumentationPayload();
	$payload['rate_limit'] = $rateLimit;

	fakeApiDocumentationApi($payload);

	$response = $this->get('/api')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->missing('rateLimit'));
	$information = apiDocumentationOpenApi($this->get('/api/openapi.json')->assertSuccessful())['info'];

	expect($response->getContent())->not->toMatch('/rate[ _-]?limit/i')
		->and($response->getContent())->not->toContain('a minute')
		->and($information['description'] ?? null)->toBe($openApiDescription);
})->with([
	'usable' => [['per_minute' => 120, 'burst' => 60], 'Rate limit: 120 requests a minute.'],
	'missing' => [null, null],
	'not a number' => [['per_minute' => '120'], null],
	'zero' => [['per_minute' => 0, 'burst' => 60], null],
	'only a burst' => [['burst' => 60], null],
]);

test('the server rendered api page shows no rate limit', function (): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');
	$serverRenders = apiDocumentationSsrServerAnswers($ssrUrl);
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	config(['inertia.ssr.throw_on_error' => $serverRenders]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	Http::fake([
		$apiUrl.'/endpoints' => Http::response(['success' => true, 'data' => apiDocumentationPayload()]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);

	$response = $this->get('/api')->assertSuccessful();
	$html = apiDocumentationHead($response);

	expect($html->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe($serverRenders ? 1 : 0)
		->and(apiDocumentationTextOf($html, 'api-documentation__title'))->toBe($serverRenders ? ['RuneLite Plugin Stats API'] : [])
		->and(apiDocumentationTextOf($html, 'api-documentation__base-url'))->toBe($serverRenders ? [rtrim((string) config('services.runelite_api.client_url'), '/')] : [])
		->and($response->getContent())->not->toMatch('/rate[ _-]?limit/i')
		->and($response->getContent())->not->toContain('requests a minute');
});

test('an endpoint the api adds shows up with no change to the site', function (): void {
	$groups = apiDocumentationGroups();
	$groups[] = [
		'key' => 'widgets',
		'label' => 'Widgets',
		'endpoints' => [
			apiDocumentationEndpoint('widgets-spin', '/widgets/{widget}/spin', [
				apiDocumentationParameter('widget', 'path', true, ['example' => 'cog']),
				apiDocumentationParameter('speed', 'query', false, ['values' => ['slow', 'fast']]),
			], '/widgets/cog/spin', 'Every few seconds'),
		],
	];

	fakeApiDocumentationApi(apiDocumentationPayload($groups));

	$response = $this->get('/api')->assertSuccessful();

	expect(apiDocumentationEndpointIds($response))->toContain('widgets-spin')
		->and($response->inertiaProps('groups.2.label'))->toBe('Widgets')
		->and($response->inertiaProps('groups.2.endpoints.0.path'))->toBe('/widgets/{widget}/spin')
		->and($response->inertiaProps('groups.2.endpoints.0.summary'))->toBe('Summary of widgets-spin')
		->and($response->inertiaProps('groups.2.endpoints.0.updates'))->toBe('Every few seconds')
		->and($response->inertiaProps('groups.2.endpoints.0.parameters.1'))->toBe([
			'name' => 'speed',
			'in' => 'query',
			'required' => false,
			'description' => 'The speed parameter.',
			'values' => ['slow', 'fast'],
			'example' => null,
		]);
});

test('/api is the web route, not the plugin catch-all, and is served from the response cache', function (): void {
	withoutSeasonalLinks();
	fakeApiDocumentationApi(apiDocumentationPayload());

	expect(Route::getRoutes()->match(request()->create('/api'))->getActionName())->toBe(ApiDocumentationController::class.'@show');

	$this->get('/api')
		->assertSuccessful()
		->assertHeader('X-Cache', 'MISS')
		->assertHeaderMissing('Location')
		->assertInertia(fn ($page) => $page->component('ApiDocumentation'));

	$this->get('/api')
		->assertSuccessful()
		->assertHeader('X-Cache', 'HIT');

	expect(apiDocumentationApiPaths())->toBe(['/endpoints']);

	Http::assertNotSent(fn (ApiRequest $request): bool => str_contains($request->url(), '/plugin/api'));
});

test('a path under /api is still a 404', function (): void {
	fakeApiDocumentationApi(apiDocumentationPayload());

	$this->get('/api/anything')->assertNotFound();
	$this->get('/api/plugins')->assertNotFound();
});

test('the sitemap lists /api as a weekly page at priority 0.6', function (): void {
	Http::fake([
		'*/endpoints' => Http::response(['success' => true, 'data' => apiDocumentationPayload()]),
		'*/plugins' => Http::response(['success' => true, 'data' => [[
			'id' => 1,
			'name' => 'listed-plugin',
			'display' => 'Listed Plugin',
			'author' => 'Author One',
			'description' => 'Still listed.',
			'tags' => 'quests',
			'warning' => '',
			'created_on' => '2024-01-01T00:00:00Z',
			'updated_on' => '2024-06-01T00:00:00Z',
			'all_time_high' => 200,
			'current_installs' => 100,
		]]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);

	$xml = simplexml_load_string($this->get('/sitemap.xml')->assertSuccessful()->getContent());
	$entries = [];

	foreach ($xml->url as $url) {
		$entries[(string) $url->loc] = ['changefreq' => (string) $url->changefreq, 'priority' => (string) $url->priority];
	}

	expect($entries[route('api.documentation')] ?? null)->toBe(['changefreq' => 'weekly', 'priority' => '0.6']);
});

test('an unavailable endpoint list is a 503 and is not cached', function (): void {
	$down = true;

	fakeApiDocumentationApi(function () use (&$down) {
		return $down
			? Http::response(['success' => false, 'data' => 'Upstream error'], 500)
			: Http::response(['success' => true, 'data' => apiDocumentationPayload()]);
	});

	$this->get('/api')->assertServiceUnavailable();

	$down = false;

	$response = $this->get('/api')
		->assertSuccessful()
		->assertHeader('X-Cache', 'MISS');

	expect(apiDocumentationEndpointIds($response))->toHaveCount(4);
});

test('an unreachable api is a 503', function (): void {
	fakeApiDocumentationApi(Http::failedConnection());

	$this->get('/api')->assertServiceUnavailable();
});

test('an api without the endpoint list, or with an empty one, is a 503', function (mixed $answer): void {
	fakeApiDocumentationApi($answer);

	$this->get('/api')->assertServiceUnavailable();
})->with([
	'not found' => fn () => Http::response(['success' => false, 'data' => 'Not found'], 404),
	'no groups' => fn () => Http::response(['success' => true, 'data' => ['rate_limit' => ['per_minute' => 120, 'burst' => 60], 'response' => 'x', 'groups' => []]]),
	'only unusable entries' => fn () => Http::response(['success' => true, 'data' => apiDocumentationPayload([
		['key' => 'broken', 'label' => 'Broken', 'endpoints' => [['id' => 'no-path'], ['path' => '/no-id']]],
	])]),
]);

test('admin routes and malformed entries never reach the page', function (): void {
	$groups = apiDocumentationGroups();
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('cache-data', '/admin/cache-data', [apiDocumentationParameter('authorization', 'query', true)], '/admin/cache-data?authorization=x');
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('sneaky', '/plugins/sneaky', example: '/admin/cache-data');
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('plugins', '/plugins/duplicate');
	$groups[0]['endpoints'][] = ['id' => 'Not An Id', 'path' => '/bad-id'];
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('relative-path', 'plugins/relative');
	$groups[0]['endpoints'][] = apiDocumentationEndpoint("trailing-newline\n", '/trailing-newline');
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('admin-newline', "/admin\n");
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('spaced-path', '/spaced path');
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('header-param', '/header-param', [
		apiDocumentationParameter('X-Thing', 'header', true),
		apiDocumentationParameter('limit', 'query', false, ['example' => 5, 'values' => [1, 5, 'five', null]]),
	]);
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('newline-example', '/newline-example', example: "/admin\n");

	fakeApiDocumentationApi(apiDocumentationPayload($groups));

	$response = $this->get('/api')->assertSuccessful();

	expect(apiDocumentationEndpointIds($response))->toBe(['plugins', 'plugins-top-absolute', 'plugin-history', 'header-param', 'newline-example', 'endpoints'])
		->and($response->inertiaProps('groups.0.endpoints.0.path'))->toBe('/plugins')
		->and($response->inertiaProps('groups.0.endpoints.3.parameters'))->toBe([
			['name' => 'limit', 'in' => 'query', 'required' => false, 'description' => 'The limit parameter.', 'values' => ['1', '5', 'five'], 'example' => '5'],
		])
		->and($response->inertiaProps('groups.0.endpoints.4.example'))->toBeNull()
		->and($response->getContent())->not->toContain('trailing-newline')
		->and($response->getContent())->not->toContain('admin')
		->and($response->getContent())->not->toContain('authorization');
});

test('the console base url is the public api address, never the internal one', function (): void {
	config([
		'services.runelite_api.url' => 'http://internal-api.test:8080',
		'services.runelite_api.client_url' => 'https://public-api.test/',
	]);

	fakeApiDocumentationApi(apiDocumentationPayload());

	$response = $this->get('/api')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->where('apiUrl', 'https://public-api.test'));

	expect($response->getContent())->not->toContain('internal-api.test');
});

test('the page asks the api for the endpoint list only', function (): void {
	withoutSeasonalLinks();
	fakeApiDocumentationApi(apiDocumentationPayload());

	$this->get('/api')->assertSuccessful()->assertInertia(fn ($page) => $page->missing('plugins'));

	expect(apiDocumentationApiPaths())->toBe(['/endpoints']);
});

function apiDocumentationOpenApi(TestResponse $response): array
{
	$document = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);

	expect($document)->toBeArray();

	return $document;
}

function apiDocumentationOperations(array $document): array
{
	$operations = [];

	foreach ($document['paths'] as $path => $methods) {
		foreach ($methods as $method => $operation) {
			$operations["{$method} {$path}"] = $operation['operationId'];
		}
	}

	return $operations;
}

test('the openapi file is a 3.0.3 json download listing every public endpoint as an operation', function (): void {
	config([
		'services.runelite_api.url' => 'http://internal-api.test:8080',
		'services.runelite_api.client_url' => 'https://public-api.test/',
	]);

	$groups = apiDocumentationGroups();
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('cache-data', '/admin/cache-data', [apiDocumentationParameter('authorization', 'query', true)], '/admin/cache-data?authorization=x');
	$groups[0]['endpoints'][] = apiDocumentationEndpoint('sneaky', '/plugins/sneaky', example: '/admin/cache-data');

	fakeApiDocumentationApi(apiDocumentationPayload($groups));

	expect(route('api.openapi'))->toMatch('#^https?://[^/]+/api/openapi\.json$#');

	$response = $this->get('/api/openapi.json')
		->assertSuccessful()
		->assertHeader('Content-Type', 'application/json')
		->assertHeader('Content-Disposition', 'attachment; filename="runelite-plugin-stats-openapi.json"');

	$document = apiDocumentationOpenApi($response);

	expect($document['openapi'])->toBe('3.0.3')
		->and($document['info'])->toBe([
			'title' => 'RuneLite Plugin Stats API',
			'description' => 'Rate limit: 120 requests a minute.',
			'version' => '1.0.0',
		])
		->and($document['servers'])->toBe([['url' => 'https://public-api.test']])
		->and($document['tags'])->toBe([['name' => 'Plugins'], ['name' => 'Status']])
		->and(apiDocumentationOperations($document))->toBe([
			'get /plugins' => 'plugins',
			'get /plugins/top/absolute' => 'plugins-top-absolute',
			'get /plugin/{name}/history' => 'plugin-history',
			'get /endpoints' => 'endpoints',
		])
		->and(array_filter(array_keys($document['paths']), fn (string $path): bool => str_starts_with($path, '/admin')))->toBe([])
		->and($response->getContent())->not->toContain('admin')
		->and($response->getContent())->not->toContain('authorization')
		->and($response->getContent())->not->toContain('internal-api.test')
		->and($response->getContent())->toContain('"url": "https://public-api.test"');
});

test('each openapi operation carries its summary, description with updates, tag and both responses', function (): void {
	fakeApiDocumentationApi(apiDocumentationPayload());

	$document = apiDocumentationOpenApi($this->get('/api/openapi.json')->assertSuccessful());
	$endpoints = $document['paths']['/endpoints']['get'];

	expect($endpoints)->toBe([
		'tags' => ['Status'],
		'summary' => 'Summary of endpoints',
		'description' => 'Description of endpoints. Updates: When the API is deployed.',
		'operationId' => 'endpoints',
		'responses' => [
			'200' => [
				'description' => 'OK',
				'content' => [
					'application/json' => [
						'schema' => [
							'type' => 'object',
							'properties' => ['success' => ['type' => 'boolean'], 'data' => []],
						],
					],
				],
			],
			'429' => ['description' => 'Too many requests'],
		],
	]);

	expect($this->get('/api/openapi.json')->getContent())->toContain('"data": {}');

	foreach ($document['paths'] as $methods) {
		foreach ($methods as $operation) {
			expect(array_keys($operation['responses']))->toBe([200, 429]);
		}
	}
});

test('openapi parameters come from the list, and an undescribed path placeholder still gets one', function (): void {
	$groups = apiDocumentationGroups();
	$groups[] = [
		'key' => 'widgets',
		'label' => 'Widgets',
		'endpoints' => [
			apiDocumentationEndpoint('widgets-spin', '/widgets/{widget}/spin/{speed}', [
				apiDocumentationParameter('speed', 'path', true, ['example' => 'fast']),
			], '/widgets/cog/spin/fast'),
		],
	];

	fakeApiDocumentationApi(apiDocumentationPayload($groups));

	$document = apiDocumentationOpenApi($this->get('/api/openapi.json')->assertSuccessful());

	expect($document['paths']['/plugin/{name}/history']['get']['parameters'])->toBe([
		['name' => 'name', 'in' => 'path', 'required' => true, 'description' => 'The name parameter.', 'schema' => ['type' => 'string'], 'example' => 'quest-helper'],
		['name' => 'range', 'in' => 'query', 'required' => false, 'description' => 'The range parameter.', 'schema' => ['type' => 'string', 'enum' => ['day', 'week']], 'example' => 'week'],
		['name' => 'fromdate', 'in' => 'query', 'required' => false, 'description' => 'The fromdate parameter.', 'schema' => ['type' => 'string']],
	])
		->and($document['paths']['/plugins/top/absolute']['get']['parameters'])->toBe([
			['name' => 'period', 'in' => 'query', 'required' => true, 'description' => 'The period parameter.', 'schema' => ['type' => 'string', 'enum' => ['24h', '7d', '30d']], 'example' => '7d'],
		])
		->and($document['paths']['/widgets/{widget}/spin/{speed}']['get']['parameters'])->toBe([
			['name' => 'widget', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
			['name' => 'speed', 'in' => 'path', 'required' => true, 'description' => 'The speed parameter.', 'schema' => ['type' => 'string'], 'example' => 'fast'],
		])
		->and($document['paths']['/widgets/{widget}/spin/{speed}']['get']['tags'])->toBe(['Widgets'])
		->and($document['paths']['/plugins']['get'])->not->toHaveKey('parameters')
		->and(array_column($document['tags'], 'name'))->toBe(['Plugins', 'Status', 'Widgets']);
});

test('the openapi file and the api page list the same endpoints', function (): void {
	fakeApiDocumentationApi(apiDocumentationPayload());

	$page = $this->get('/api')->assertSuccessful();
	$document = apiDocumentationOpenApi($this->get('/api/openapi.json')->assertSuccessful());

	expect(array_values(apiDocumentationOperations($document)))->toBe(apiDocumentationEndpointIds($page));
});

test('without a rate limit the openapi info has no description', function (): void {
	$payload = apiDocumentationPayload();
	$payload['rate_limit'] = null;

	fakeApiDocumentationApi($payload);

	expect(apiDocumentationOpenApi($this->get('/api/openapi.json')->assertSuccessful())['info'])->toBe([
		'title' => 'RuneLite Plugin Stats API',
		'version' => '1.0.0',
	]);
});

test('an unavailable endpoint list never gives an openapi file', function (mixed $answer): void {
	fakeApiDocumentationApi($answer);

	$this->get('/api/openapi.json')->assertServiceUnavailable();
	$this->getJson('/api/openapi.json')->assertServiceUnavailable()->assertJsonMissingPath('openapi');
})->with([
	'server error' => fn () => Http::response(['success' => false, 'data' => 'Upstream error'], 500),
	'unreachable' => fn () => Http::failedConnection(),
	'not found' => fn () => Http::response(['success' => false, 'data' => 'Not found'], 404),
	'no groups' => fn () => Http::response(['success' => true, 'data' => ['rate_limit' => ['per_minute' => 120, 'burst' => 60], 'response' => 'x', 'groups' => []]]),
	'only admin entries' => fn () => Http::response(['success' => true, 'data' => apiDocumentationPayload([
		['key' => 'admin', 'label' => 'Admin', 'endpoints' => [apiDocumentationEndpoint('cache-data', '/admin/cache-data')]],
	])]),
]);

test('the openapi file is served the same twice in a row and stays out of the sitemap', function (): void {
	Http::fake([
		'*/endpoints' => Http::response(['success' => true, 'data' => apiDocumentationPayload()]),
		'*/plugins' => Http::response(['success' => true, 'data' => [[
			'id' => 1,
			'name' => 'listed-plugin',
			'display' => 'Listed Plugin',
			'author' => 'Author One',
			'description' => 'Still listed.',
			'tags' => 'quests',
			'warning' => '',
			'created_on' => '2024-01-01T00:00:00Z',
			'updated_on' => '2024-06-01T00:00:00Z',
			'all_time_high' => 200,
			'current_installs' => 100,
		]]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);

	expect(Route::getRoutes()->match(request()->create('/api/openapi.json'))->getActionName())->toBe(ApiDocumentationController::class.'@openApi');

	$first = $this->get('/api/openapi.json')->assertSuccessful();
	$second = $this->get('/api/openapi.json')->assertSuccessful()->assertHeader('Content-Disposition', 'attachment; filename="runelite-plugin-stats-openapi.json"');

	expect($second->getContent())->toBe($first->getContent())
		->and($this->get('/sitemap.xml')->assertSuccessful()->getContent())->not->toContain('openapi');
});
