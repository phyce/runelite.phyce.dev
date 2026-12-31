<?php

use App\Http\Middleware\CacheResponse;
use App\Http\Middleware\HandleInertiaRequests;
use Carbon\CarbonImmutable;
use Illuminate\Cache\Events\RetrievingKey;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class);

const REWIND_SEASON_ADDRESSES = ['/', '/plugin/quest-helper', '/about', '/no/such/address'];

function rewindSeasonIndex(): array
{
	$opened = array_filter(
		range(2024, now()->year),
		fn (int $year): bool => now()->greaterThanOrEqualTo(CarbonImmutable::create(max($year + 1, 2027), 1, 1, 0, 5, 0, 'UTC')),
	);

	return ['years' => array_values(array_map(rewindSeasonYear(...), $opened))];
}

function rewindSeasonYear(int $year): array
{
	return [
		'year' => $year,
		'from' => "{$year}-01-01",
		'to' => "{$year}-12-31",
		'months' => ["{$year}-12"],
	];
}

function rewindSeasonApi(?Closure $index = null): void
{
	Http::preventStrayRequests();
	Http::fake(function (ApiRequest $request, array $options) use ($index) {
		$path = (string) parse_url($request->url(), PHP_URL_PATH);

		if ($path === '/rewind') {
			return $index === null ? Http::response(['success' => true, 'data' => rewindSeasonIndex()]) : $index($options);
		}

		if (preg_match('#^/rewind/(\d{4})$#', $path, $match) === 1) {
			return Http::response(['success' => true, 'data' => [...rewindSeasonYear((int) $match[1]), 'preview' => false, 'months' => [], 'cards' => []]]);
		}

		return Http::response(['success' => true, 'data' => $path !== '/plugin/quest-helper' ? [] : [
			'id' => 1, 'name' => 'quest-helper', 'display' => 'Quest Helper', 'author' => 'Zoinkwiz', 'description' => 'Helps.', 'tags' => 'quests', 'warning' => '',
			'created_on' => '2020-01-01T00:00:00.000Z', 'updated_on' => '2024-06-01T00:00:00.000Z', 'all_time_high' => 300, 'current_installs' => 100,
		]]);
	});
}

function rewindSeasonAt(string $moment): void
{
	test()->travelTo(CarbonImmutable::parse($moment, 'UTC'));
}

function rewindSeasonLinks(int $year): array
{
	return [['label' => "Rewind {$year}", 'href' => "/rewind/{$year}", 'prefix' => '/rewind/', 'button' => 'RewindButton']];
}

function rewindSeasonShown(TestResponse $response): ?array
{
	return $response->inertiaProps()['seasonalLinks'] ?? null;
}

function rewindSeasonRequests(): int
{
	return collect(Http::recorded())
		->filter(fn (array $exchange): bool => parse_url($exchange[0]->url(), PHP_URL_PATH) === '/rewind')
		->count();
}

test('the link shows from the opening to the last second of january, and the year follows by itself', function (string $moment, ?int $year): void {
	rewindSeasonAt($moment);
	rewindSeasonApi();

	foreach (REWIND_SEASON_ADDRESSES as $address) {
		expect(rewindSeasonShown($this->get($address)))->toBe($year === null ? null : rewindSeasonLinks($year));
	}
})->with([
	'the last second before the opening' => ['2027-01-01 00:04:59', null],
	'the opening' => ['2027-01-01 00:05:00', 2026],
	'the last second of january' => ['2027-01-31 23:59:59', 2026],
	'the first second of february' => ['2027-02-01 00:00:00', null],
	'the summer' => ['2027-07-15 12:00:00', null],
	'the last second before the next opening' => ['2028-01-01 00:04:59', null],
	'the next opening' => ['2028-01-01 00:05:00', 2027],
	'the last second of the next january' => ['2028-01-31 23:59:59', 2027],
	'the first second of the next february' => ['2028-02-01 00:00:00', null],
]);

test('a closed year leaves no trace in the html or in the data of a visit', function (string $address): void {
	rewindSeasonAt('2026-12-31 12:00:00');
	rewindSeasonApi();

	$visit = $this->get($address, [
		'X-Inertia' => 'true',
		'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
	]);

	expect($this->get($address)->getContent())->not->toMatch('/rewind|seasonal/i')
		->and($visit->assertHeader('X-Inertia', 'true')->getContent())->not->toMatch('/rewind|seasonal/i');
})->with(REWIND_SEASON_ADDRESSES);

test('a running site switches the link on, off and to the next year without a cleared cache', function (): void {
	$this->withoutMiddleware(CacheResponse::class);
	rewindSeasonApi();

	foreach ([
		['2027-01-01 00:04:30', null],
		['2027-01-01 00:06:30', 2026],
		['2027-01-31 23:59:59', 2026],
		['2027-02-01 00:00:00', null],
		['2027-12-31 23:59:00', null],
		['2028-01-01 01:00:00', 2027],
	] as [$moment, $year]) {
		rewindSeasonAt($moment);

		expect(rewindSeasonShown($this->get('/about')))->toBe($year === null ? null : rewindSeasonLinks($year));
	}
});

test('the link on the homepage stays after january', function (): void {
	rewindSeasonAt('2027-02-01 00:00:00');
	rewindSeasonApi();

	expect($this->get('/')->assertSuccessful()->inertiaProps('moreLinks'))->toBe([['label' => 'Rewind 2026', 'href' => '/rewind/2026']]);
});

test('with the setting on the link shows in december', function (): void {
	rewindSeasonAt('2026-12-30 12:00:00');
	rewindSeasonApi();
	config(['rewind.unlocked' => true, 'services.runelite_api.token' => 'token-for-tests']);

	expect(rewindSeasonShown($this->get('/about')->assertSuccessful()))->toBe(rewindSeasonLinks(2026));

	config(['rewind.unlocked' => false]);

	expect(rewindSeasonShown($this->get('/stats')))->toBeNull();
});

test('a page view costs one read of the cache and no request to the api', function (): void {
	$this->withoutMiddleware(CacheResponse::class);
	rewindSeasonAt('2027-01-10 12:00:00');
	rewindSeasonApi();
	$this->get('/about')->assertSuccessful();

	$reads = [];
	Event::listen(function (RetrievingKey $event) use (&$reads): void {
		if (str_starts_with($event->key, 'rewind:')) {
			$reads[] = $event->key;
		}
	});

	foreach (REWIND_SEASON_ADDRESSES as $address) {
		$this->app->forgetScopedInstances();
		$reads = [];

		expect(rewindSeasonShown($this->get($address)))->toBe(rewindSeasonLinks(2026))
			->and($reads)->toHaveCount(1);
	}

	expect(rewindSeasonRequests())->toBe(1);
});

test('an api that fails is asked once a minute, for two seconds at most, and pages come without the link', function (Closure $failure): void {
	$this->withoutMiddleware(CacheResponse::class);
	rewindSeasonAt('2027-01-10 12:00:00');
	$waits = [];
	rewindSeasonApi(function (array $options) use ($failure, &$waits) {
		$waits[] = max($options['timeout'], $options['connect_timeout']);

		return $failure();
	});

	foreach ([0, 20, 39] as $seconds) {
		$this->travel($seconds)->seconds();

		foreach (['/plugin/quest-helper', '/about', '/'] as $address) {
			expect(rewindSeasonShown($this->get($address)->assertSuccessful()))->toBeNull();
		}
	}

	expect($waits)->toBe([2]);

	$this->travel(1)->seconds();
	$this->get('/about')->assertSuccessful();
	$this->get('/')->assertSuccessful();

	expect($waits)->toBe([2, 2]);
})->with([
	'unreachable' => [fn () => Http::failedConnection()],
	'an error' => [fn () => Http::response(['success' => false, 'data' => 'down'], 503)],
	'an answer that is not a list' => [fn () => Http::response(['success' => true, 'data' => 'soon'])],
]);

test('a known year outlives an outage and still ends with january', function (): void {
	$this->withoutMiddleware(CacheResponse::class);
	rewindSeasonAt('2027-01-31 20:00:00');
	$down = false;
	rewindSeasonApi(function () use (&$down) {
		return $down ? Http::failedConnection() : Http::response(['success' => true, 'data' => rewindSeasonIndex()]);
	});
	$this->get('/about')->assertSuccessful();
	$down = true;

	foreach (['2027-01-31 21:30:00', '2027-01-31 21:30:59', '2027-01-31 23:59:59'] as $moment) {
		rewindSeasonAt($moment);

		expect(rewindSeasonShown($this->get('/about')->assertSuccessful()))->toBe(rewindSeasonLinks(2026));
	}

	expect(rewindSeasonRequests())->toBe(3);

	rewindSeasonAt('2027-02-01 00:00:00');

	expect(rewindSeasonShown($this->get('/about')->assertSuccessful()))->toBeNull();
});
