<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
	Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);

	Route::middleware('web')->get('/_test/query-params', fn (Request $request) => response()->json($request->query()));
});

test('a period from one visitor cookie is not cached for visitors without it', function (): void {
	$browserCookie = $this->get('/_test/query-params?period=7d')->getCookie('getParams', false)->getValue();

	$this->call('GET', '/_test/query-params', cookies: ['getParams' => $browserCookie])
		->assertHeader('X-Cache', 'MISS')
		->assertExactJson(['period' => '7d']);

	$this->get('/_test/query-params')
		->assertHeader('X-Cache', 'MISS')
		->assertExactJson([]);

	$this->get('/_test/query-params')
		->assertHeader('X-Cache', 'HIT')
		->assertExactJson([]);

	$this->call('GET', '/_test/query-params', cookies: ['getParams' => $browserCookie])
		->assertHeader('X-Cache', 'HIT')
		->assertExactJson(['period' => '7d']);
});

test('a period from one visitor cookie does not poison the cached top page', function (): void {
	$browserCookie = $this->get('/plugins/top/absolute?period=7d')->getCookie('getParams', false)->getValue();

	$this->call('GET', '/plugins/top/absolute', cookies: ['getParams' => $browserCookie])
		->assertHeader('X-Cache', 'MISS')
		->assertInertia(fn (AssertableInertia $page) => $page->where('period', '7d'));

	$this->get('/plugins/top/absolute')
		->assertHeader('X-Cache', 'MISS')
		->assertInertia(fn (AssertableInertia $page) => $page->where('period', '30d'));
});

test('a period from one visitor cookie does not poison cached inertia visits', function (): void {
	$inertiaVisit = [
		'HTTP_X_INERTIA' => 'true',
		'HTTP_X_INERTIA_VERSION' => app(HandleInertiaRequests::class)->version(request()),
	];
	$browserCookie = $this->get('/plugins/top/absolute?period=7d')->getCookie('getParams', false)->getValue();

	$this->call('GET', '/plugins/top/absolute', cookies: ['getParams' => $browserCookie], server: $inertiaVisit)
		->assertHeader('X-Cache', 'MISS')
		->assertJsonPath('props.period', '7d');

	$this->call('GET', '/plugins/top/absolute', server: $inertiaVisit)
		->assertHeader('X-Cache', 'MISS')
		->assertJsonPath('props.period', '30d');
});

test('a cookie supplied period still reaches the controller and the api', function (): void {
	$this->withCookie('getParams', json_encode(['period' => '7d']))
		->get('/plugins/top/absolute')
		->assertSuccessful()
		->assertInertia(fn (AssertableInertia $page) => $page->where('period', '7d'));

	Http::assertSent(fn (ApiRequest $request): bool => str_contains($request->url(), '/plugins/top/absolute') && $request['period'] === '7d');
});

test('other query params work from the url but are never persisted', function (): void {
	$response = $this->get('/_test/query-params?period=7d&range=week&utm_source=newsletter&fbclid=abc&sort=name');

	$response->assertExactJson([
		'period' => '7d',
		'range' => 'week',
		'utm_source' => 'newsletter',
		'fbclid' => 'abc',
		'sort' => 'name',
	]);

	expect(json_decode($response->getCookie('getParams')->getValue(), true))
		->toEqual(['period' => '7d', 'range' => 'week']);

	$this->call('GET', '/_test/query-params', cookies: ['getParams' => $response->getCookie('getParams', false)->getValue()])
		->assertExactJson(['period' => '7d', 'range' => 'week']);
});

test('an old cookie holding other keys has them ignored and is rewritten without them', function (): void {
	$response = $this->withCookie('getParams', json_encode([
		'utm_source' => 'newsletter',
		'period' => '7d',
		'fbclid' => 'abc',
		'range' => 'week',
		'sort' => 'name',
	]))->get('/_test/query-params');

	$response->assertExactJson(['period' => '7d', 'range' => 'week']);

	expect(json_decode($response->getCookie('getParams')->getValue(), true))
		->toEqual(['period' => '7d', 'range' => 'week']);
});

test('url params take precedence over the cookie and replace it', function (): void {
	$response = $this->withCookie('getParams', json_encode(['period' => '7d', 'range' => 'week']))
		->get('/_test/query-params?period=1y');

	$response->assertExactJson(['period' => '1y', 'range' => 'week']);

	expect(json_decode($response->getCookie('getParams')->getValue(), true))
		->toEqual(['period' => '1y', 'range' => 'week']);
});

test('the cookie lasts 30 days across the whole site', function (): void {
	$this->freezeTime();

	$cookie = $this->get('/_test/query-params?period=7d')->getCookie('getParams');

	expect($cookie->getPath())->toBe('/')
		->and($cookie->getExpiresTime())->toBe(now()->addDays(30)->getTimestamp());
});
