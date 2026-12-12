<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

uses(TestCase::class);

function errorPagesPlugin(): array
{
	return [
		'id' => 1,
		'name' => 'quest-helper',
		'display' => 'Quest Helper',
		'author' => 'Author One',
		'description' => 'Quest Helper does things.',
		'tags' => 'quests',
		'warning' => '',
		'created_on' => '2020-01-01T00:00:00.000Z',
		'updated_on' => '2024-06-01T00:00:00.000Z',
		'all_time_high' => 300,
		'current_installs' => 100,
	];
}

function fakeErrorPagesApi(array $overrides = []): void
{
	Http::fake($overrides + [
		'*/plugins' => Http::response(['success' => true, 'data' => [errorPagesPlugin()]]),
		'*/plugin/quest-helper/*' => Http::response(['success' => true, 'data' => []]),
		'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => errorPagesPlugin()]),
		'*/plugin/not-a-plugin' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
		'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function errorPagesInertiaHeaders(array $headers = []): array
{
	return $headers + [
		'X-Inertia' => 'true',
		'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
	];
}

function errorPagesHead(TestResponse $response): DOMXPath
{
	$document = new DOMDocument;
	$document->loadHTML($response->getContent(), LIBXML_NOERROR);

	return new DOMXPath($document);
}

function errorPagesSsrServerAnswers(string $ssrUrl): bool
{
	try {
		Http::connectTimeout(1)->timeout(2)->get($ssrUrl.'/health');

		return true;
	} catch (ConnectionException) {
		return false;
	}
}

function errorPagesTestRoutes(): void
{
	Route::middleware('web')->get('/error-pages-test/abort/{status}', fn (int $status) => abort($status, '', $status === 429 ? ['Retry-After' => '30'] : []));
	Route::middleware('web')->get('/error-pages-test/crash', fn () => throw new RuntimeException('crash'));
}

test('an address with nothing behind it is a 404 error page on a full load', function (string $address): void {
	fakeErrorPagesApi();

	$this->get($address)
		->assertNotFound()
		->assertInertia(fn (AssertableInertia $page) => $page
			->component('Error')
			->where('status', 404)
			->where('heading', 'Page not found')
			->has('name')
			->has('appUrl')
			->missing('plugins'));
})->with([
	'missing plugin' => '/plugin/not-a-plugin',
	'missing legacy plugin address' => '/not-a-plugin',
	'address no route matches' => '/zz/not/a/route',
]);

test('an address with nothing behind it is a 404 error page on an inertia visit', function (string $address): void {
	fakeErrorPagesApi();

	$response = $this->withHeaders(errorPagesInertiaHeaders())->get($address);

	$response->assertNotFound()->assertHeader('X-Inertia', 'true');

	expect($response->json('component'))->toBe('Error')
		->and($response->json('url'))->toBe($address)
		->and($response->json('props.status'))->toBe(404)
		->and($response->json('props.heading'))->toBe('Page not found')
		->and($response->json('props'))->not->toHaveKey('plugins');
})->with([
	'missing plugin' => '/plugin/not-a-plugin',
	'address no route matches' => '/zz/not/a/route',
]);

test('an error page carries only its title in the head', function (): void {
	fakeErrorPagesApi();

	$head = errorPagesHead($this->get('/plugin/not-a-plugin')->assertNotFound());

	expect($head->query('//title')->length)->toBe(1)
		->and($head->evaluate('string(//title)'))->toBe('Page not found | RuneLite Plugin Stats')
		->and($head->query('//meta[@name="description"]')->length)->toBe(0)
		->and($head->query('//link[@rel="canonical"]')->length)->toBe(0)
		->and($head->query('//meta[starts-with(@property, "og:")]')->length)->toBe(0)
		->and($head->query('//meta[starts-with(@name, "twitter:")]')->length)->toBe(0)
		->and(json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true))->toBe(['@context' => 'https://schema.org']);
});

test('the server html of a 404 holds the heading and the home link', function (): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');

	if (! errorPagesSsrServerAnswers($ssrUrl)) {
		$this->markTestSkipped("No SSR server answers at {$ssrUrl}, so there is no server HTML to check.");
	}

	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	config(['inertia.ssr.throw_on_error' => true]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	Http::fake([
		$apiUrl.'/plugin/not-a-plugin' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);

	$head = errorPagesHead($this->get('/plugin/not-a-plugin')->assertNotFound());

	expect($head->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe(1)
		->and(trim($head->evaluate('string(//div[@id="app"]//h1)')))->toBe('Page not found')
		->and(trim($head->evaluate('string(//div[@id="app"]//*[contains(@class, "error-page__status")])')))->toBe('404')
		->and($head->evaluate('string(//div[@id="app"]//a[normalize-space()="Home"]/@href)'))->toBe('/')
		->and($head->query('//div[@id="app"]//header')->length)->toBeGreaterThan(0)
		->and(array_map(fn (DOMNode $node): string => $node->textContent, iterator_to_array($head->query('//title'))))
		->toBe(['Page not found | RuneLite Plugin Stats', 'Page not found | RuneLite Plugin Stats']);
});

test('an api outage is a 503 error page that keeps Retry-After', function (): void {
	fakeErrorPagesApi(['*/plugin/quest-helper' => Http::failedConnection()]);

	$this->get('/plugin/quest-helper')
		->assertServiceUnavailable()
		->assertHeader('Retry-After', '60')
		->assertInertia(fn (AssertableInertia $page) => $page
			->component('Error')
			->where('status', 503)
			->where('heading', 'Back soon'));

	$inertia = $this->withHeaders(errorPagesInertiaHeaders())->get('/plugin/quest-helper');

	$inertia->assertServiceUnavailable()->assertHeader('Retry-After', '60')->assertHeader('X-Inertia', 'true');

	expect($inertia->json('component'))->toBe('Error')
		->and($inertia->json('props.heading'))->toBe('Back soon');
});

test('an unreachable api on the plugin list is a 503 error page, not a 500 and not a loop', function (): void {
	Http::fake(['*' => Http::failedConnection()]);

	$this->get('/plugins')
		->assertServiceUnavailable()
		->assertHeader('Retry-After', '60')
		->assertInertia(fn (AssertableInertia $page) => $page
			->component('Error')
			->where('status', 503)
			->where('heading', 'Back soon')
			->missing('plugins'));

	$reload = $this->withHeaders(errorPagesInertiaHeaders([
		'X-Inertia-Partial-Component' => 'Error',
		'X-Inertia-Partial-Data' => 'plugins',
	]))->get('/plugins');

	$reload->assertServiceUnavailable()->assertHeader('X-Inertia', 'true');

	expect($reload->json('component'))->toBe('Error')
		->and($reload->json('props'))->not->toHaveKey('plugins');
});

test('an error page does not carry the plugin list, not even on a partial reload asking for it', function (): void {
	fakeErrorPagesApi();

	$reload = $this->withHeaders(errorPagesInertiaHeaders([
		'X-Inertia-Partial-Component' => 'Error',
		'X-Inertia-Partial-Data' => 'plugins',
	]))->get('/zz/not/a/route');

	$reload->assertNotFound();

	expect($reload->json('component'))->toBe('Error')
		->and($reload->json('props'))->not->toHaveKey('plugins')
		->and($reload->json('sharedProps') ?? [])->not->toContain('plugins');

	Http::assertNotSent(fn (ApiRequest $request): bool => parse_url($request->url(), PHP_URL_PATH) === '/plugins');
});

test('every listed status has its own heading and keeps its headers', function (int $status, string $heading): void {
	fakeErrorPagesApi();
	errorPagesTestRoutes();

	$response = $this->get("/error-pages-test/abort/{$status}");

	$response->assertStatus($status)->assertInertia(fn (AssertableInertia $page) => $page
		->component('Error')
		->where('status', $status)
		->where('heading', $heading));

	expect(errorPagesHead($response)->evaluate('string(//title)'))->toBe("{$heading} | RuneLite Plugin Stats");

	if ($status === 429) {
		$response->assertHeader('Retry-After', '30');
	}
})->with([
	[403, 'Not allowed'],
	[404, 'Page not found'],
	[419, 'Page expired'],
	[429, 'Too many requests'],
	[500, 'Something went wrong'],
	[503, 'Back soon'],
]);

test('an uncaught exception is a 500 error page with debug off', function (): void {
	config(['app.debug' => false]);
	fakeErrorPagesApi();
	errorPagesTestRoutes();

	$this->get('/error-pages-test/crash')
		->assertInternalServerError()
		->assertInertia(fn (AssertableInertia $page) => $page
			->component('Error')
			->where('status', 500)
			->where('heading', 'Something went wrong'));
});

test('with debug on a server error keeps laravel\'s own page', function (string $address, int $status, string $text): void {
	config(['app.debug' => true]);
	fakeErrorPagesApi(['*/plugin/quest-helper' => Http::failedConnection()]);
	errorPagesTestRoutes();

	$response = $this->get($address)->assertStatus($status);

	expect($response->headers->get('X-Inertia'))->toBeNull()
		->and($response->getContent())->not->toContain('<script data-page="app"')
		->and($response->getContent())->toContain($text);
})->with([
	'uncaught exception' => ['/error-pages-test/crash', 500, 'crash'],
	'api outage' => ['/plugin/quest-helper', 503, 'Service Unavailable'],
]);

test('with debug on a 404 is still the error page', function (): void {
	config(['app.debug' => true]);
	fakeErrorPagesApi();

	$this->get('/zz/not/a/route')
		->assertNotFound()
		->assertInertia(fn (AssertableInertia $page) => $page->component('Error'));
});

test('a status without a heading keeps laravel\'s own page', function (): void {
	fakeErrorPagesApi();

	$response = $this->post('/about')->assertMethodNotAllowed();

	expect($response->getContent())->not->toContain('<script data-page="app"');
});

test('a json client keeps laravel\'s json error', function (): void {
	fakeErrorPagesApi();

	$this->getJson('/plugin/not-a-plugin')
		->assertNotFound()
		->assertJsonStructure(['message']);
});

test('an error response is never stored by the response cache', function (): void {
	fakeErrorPagesApi(['*/plugin/quest-helper' => Http::sequence()
		->pushFailedConnection()
		->push(['success' => true, 'data' => errorPagesPlugin()])]);

	$this->get('/plugin/quest-helper')
		->assertServiceUnavailable()
		->assertInertia(fn (AssertableInertia $page) => $page->component('Error'));

	$this->get('/plugin/quest-helper')
		->assertSuccessful()
		->assertHeader('X-Cache', 'MISS')
		->assertInertia(fn (AssertableInertia $page) => $page
			->component('PluginDetail')
			->where('plugin.name', 'quest-helper'));
});

test('a failed server render writes one warning with the component and the kind of failure only', function (): void {
	config([
		'inertia.ssr.enabled' => true,
		'inertia.ssr.ensure_bundle_exists' => false,
		'inertia.ssr.url' => 'http://ssr.test',
	]);
	Log::spy();
	Http::fake([
		rtrim((string) config('inertia.ssr.url'), '/').'/*' => Http::failedConnection('ssr is down'),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);

	$this->get('/about?secret=query-value')->assertSuccessful();

	Log::shouldHaveReceived('warning')->once()->with('Inertia SSR render failed', ['component' => 'About', 'type' => 'connection']);
});
