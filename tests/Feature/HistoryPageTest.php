<?php

use App\Http\Controllers\HistoryController;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class);

function historyMonthCounts(string $month, int $releases = 0, int $restored = 0, int $removals = 0, int $updates = 0): array
{
	return compact('month', 'releases', 'restored', 'removals', 'updates');
}

function historyIndexPayload(array $months, array $overrides = []): array
{
	return $overrides + [
		'months' => $months,
		'first_day' => '2024-04-24',
		'last_day' => '2026-10-05',
		'data_through' => '2026-10-05',
		'notes' => [],
	];
}

function historyRelease(string $name, ?string $display = null): array
{
	return ['name' => $name, 'display' => $display ?? ucwords(str_replace('-', ' ', $name)), 'author' => 'Author '.$name];
}

function historyRemoval(string $name, string $reason = 'true', string $group = 'none', string $groupLabel = 'No reason given'): array
{
	return [
		'name' => $name,
		'display' => ucwords(str_replace('-', ' ', $name)),
		'author' => 'Author '.$name,
		'reason' => $reason,
		'group' => $group,
		'group_label' => $groupLabel,
		'peak' => 1234,
	];
}

function historyUpdate(string $slug): array
{
	return [
		'slug' => $slug,
		'label' => 'Sailing',
		'kind' => 'skill',
		'title' => 'Sailing Is Here',
		'url' => 'https://example.com/news/sailing',
		'summary' => 'Set sail.',
		'impact' => [
			'players' => ['before' => 131200, 'after' => 168900, 'change_pct' => 28.7, 'basis' => 'week'],
			'installs' => ['before' => 20110000, 'after' => 20790000, 'change_pct' => 3.4],
			'typical' => ['change_pct' => 6.4, 'grew_pct' => 98.4, 'plugins' => 955],
			'plugins' => [['name' => 'sailing-helper', 'display' => 'Sailing Helper', 'gain' => 5000, 'gain_pct' => 50.5, 'before' => 10000, 'after' => 15100]],
			'tags' => [['slug' => 'sailing', 'label' => 'sailing', 'gain' => 8000, 'gain_pct' => 12.5]],
			'window_days' => 14,
		],
	];
}

function historyDays(string $month, int $count, string $kind = 'releases'): array
{
	return array_map(function (int $day) use ($month, $kind): array {
		$date = sprintf('%s-%02d', $month, 28 - $day);

		return ['date' => $date, $kind => [$kind === 'removals' ? historyRemoval("gone-{$date}") : historyRelease("plugin-{$date}")]];
	}, range(0, $count - 1));
}

function fakeHistoryApi(mixed $index, array $months = [], array $overrides = []): void
{
	$routes = [];

	foreach ($months as $month => $response) {
		$routes["*/hub/history/{$month}"] = is_array($response)
			? Http::response(['success' => true, 'data' => ['month' => $month, 'days' => $response]])
			: $response;
	}

	Http::fake($overrides + $routes + [
		'*/hub/history/*' => Http::response(['success' => false, 'data' => 'No such month in the history feed'], 404),
		'*/hub/history' => $index instanceof Closure || ! is_array($index) ? $index : Http::response(['success' => true, 'data' => $index]),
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
}

function historyApiPaths(): array
{
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	return collect(Http::recorded())
		->filter(fn (array $exchange): bool => str_starts_with($exchange[0]->url(), $apiUrl.'/'))
		->map(fn (array $exchange): string => (string) parse_url($exchange[0]->url(), PHP_URL_PATH))
		->values()
		->all();
}

function historyHead(TestResponse $response): DOMXPath
{
	$document = new DOMDocument;
	$document->loadHTML($response->getContent(), LIBXML_NOERROR);

	return new DOMXPath($document);
}

function historyFeedMonths(TestResponse $response): array
{
	return array_column($response->inertiaProps('feed'), 'month');
}

test('the history page renders with its exact title, description, canonical and collection json-ld', function (): void {
	fakeHistoryApi(historyIndexPayload([historyMonthCounts('2026-10', releases: 1)]), ['2026-10' => historyDays('2026-10', 1)]);

	$url = route('history');
	$title = 'Plugin Hub History | RuneLite Plugin Stats';
	$description = 'A timeline of the RuneLite Plugin Hub since December 2019: plugins released and removed, major Old School RuneScape updates and player counts.';

	expect($url)->toMatch('#^https?://[^/]+/history$#')
		->and($description)->not->toContain('installs');

	$response = $this->get('/history')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('History'));

	$head = historyHead($response);
	$jsonLd = json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true);
	$titles = array_values(array_unique(array_map(fn (DOMNode $node): string => $node->textContent, iterator_to_array($head->query('//title')))));

	expect($titles)->toBe([$title])
		->and($head->evaluate('string(//meta[@name="description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe($url)
		->and($head->evaluate('string(//meta[@property="og:url"]/@content)'))->toBe($url)
		->and($head->evaluate('string(//meta[@property="og:title"]/@content)'))->toBe($title)
		->and($head->evaluate('string(//meta[@name="twitter:card"]/@content)'))->toBe('summary_large_image')
		->and($head->evaluate('string(//meta[@name="robots"]/@content)'))->toBe('index, follow')
		->and($jsonLd['@type'])->toBe('CollectionPage')
		->and($jsonLd['url'])->toBe($url)
		->and($title.$description)->not->toContain('—');
});

test('a filter in the query string is ignored and gives the normal page', function (mixed $filter): void {
	fakeHistoryApi(historyIndexPayload([
		historyMonthCounts('2026-10', releases: 1, removals: 1, updates: 1),
		historyMonthCounts('2026-09', releases: 2),
	]), [
		'2026-10' => [[
			'date' => '2026-10-04',
			'releases' => [historyRelease('fresh-one')],
			'removals' => [historyRemoval('gone-one')],
			'updates' => [historyUpdate('sailing')],
		]],
		'2026-09' => historyDays('2026-09', 2),
	]);

	$plain = $this->get('/history')->assertSuccessful();
	$filtered = $this->get('/history?'.http_build_query(['filter' => $filter]))->assertSuccessful();

	expect($filtered->inertiaProps())->toBe($plain->inertiaProps())
		->and(array_keys($filtered->inertiaProps()))->not->toContain('filter')
		->and($filtered->inertiaProps('feed.0.days.0'))->toHaveKeys(['releases', 'removals', 'updates'])
		->and(historyHead($filtered)->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe(route('history'));
})->with([
	'removals' => ['removals'],
	'updates' => ['updates'],
	'releases' => ['releases'],
	'nonsense' => ['nonsense'],
	'an array' => [['removals']],
]);

test('/history is not swallowed by the plugin catch-all', function (): void {
	fakeHistoryApi(historyIndexPayload([]));

	expect(Route::getRoutes()->match(request()->create('/history'))->getActionName())->toBe(HistoryController::class.'@index');

	$this->get('/history')->assertSuccessful()->assertInertia(fn ($page) => $page->component('History'));

	Http::assertNotSent(fn (ApiRequest $request): bool => str_contains($request->url(), '/plugin/history'));
});

test('the sitemap lists /history as a daily page at priority 0.8', function (): void {
	fakeHistoryApi(historyIndexPayload([]));

	$xml = simplexml_load_string($this->get('/sitemap.xml')->assertSuccessful()->getContent());
	$entries = [];

	foreach ($xml->url as $url) {
		$entries[(string) $url->loc] = ['changefreq' => (string) $url->changefreq, 'priority' => (string) $url->priority];
	}

	expect($entries[route('history')] ?? null)->toBe(['changefreq' => 'daily', 'priority' => '0.8']);
});

test('the first chunk stops once at least 20 days are collected', function (): void {
	fakeHistoryApi(historyIndexPayload([
		historyMonthCounts('2026-10', releases: 12),
		historyMonthCounts('2026-09', releases: 10),
		historyMonthCounts('2026-08', releases: 5),
	]), [
		'2026-10' => historyDays('2026-10', 12),
		'2026-09' => historyDays('2026-09', 10),
		'2026-08' => historyDays('2026-08', 5),
	]);

	$response = $this->get('/history')->assertSuccessful();

	expect(historyFeedMonths($response))->toBe(['2026-10', '2026-09'])
		->and(historyApiPaths())->not->toContain('/hub/history/2026-08');
});

test('the first chunk never takes more than four months', function (): void {
	$months = ['2026-10', '2026-09', '2026-08', '2026-07', '2026-06'];

	fakeHistoryApi(
		historyIndexPayload(array_map(fn (string $month): array => historyMonthCounts($month, releases: 2), $months)),
		array_combine($months, array_map(fn (string $month): array => historyDays($month, 2), $months)),
	);

	$response = $this->get('/history')->assertSuccessful();

	expect(historyFeedMonths($response))->toBe(['2026-10', '2026-09', '2026-08', '2026-07'])
		->and(historyApiPaths())->not->toContain('/hub/history/2026-06');
});

test('the first chunk skips months the index says have nothing, without requesting them', function (): void {
	fakeHistoryApi(historyIndexPayload([
		historyMonthCounts('2026-10', releases: 2),
		historyMonthCounts('2026-09'),
		historyMonthCounts('2026-08', updates: 1),
	]), [
		'2026-10' => historyDays('2026-10', 2),
		'2026-09' => historyDays('2026-09', 3),
		'2026-08' => [['date' => '2026-08-20', 'updates' => [historyUpdate('sailing')]]],
	]);

	$response = $this->get('/history')->assertSuccessful();

	expect(historyFeedMonths($response))->toBe(['2026-10', '2026-08'])
		->and(historyApiPaths())->not->toContain('/hub/history/2026-09')
		->and($response->inertiaProps('feed.1.days.0.updates.0'))->toBe(historyUpdate('sailing'));
});

test('the feed carries every kind of change, with only the fields the page shows', function (): void {
	fakeHistoryApi(historyIndexPayload([historyMonthCounts('2026-10', releases: 1, restored: 1, removals: 1, updates: 1)]), [
		'2026-10' => [
			[
				'date' => '2026-10-04',
				'releases' => [historyRelease('fresh-one')],
				'restored' => [historyRelease('back-again')],
				'removals' => [historyRemoval('gone-one', 'unmaintained', 'unmaintained', 'Unmaintained')],
				'updates' => [historyUpdate('sailing')],
				'internal' => 'not for the page',
			],
			['date' => '2026-09-30', 'releases' => [historyRelease('wrong-month')]],
			['date' => 'not a date', 'releases' => [historyRelease('broken-date')]],
			['date' => '2026-10-02', 'releases' => [['display' => 'No Name']]],
		],
	]);

	$response = $this->get('/history')->assertSuccessful();

	expect($response->inertiaProps('feed'))->toBe([['month' => '2026-10', 'days' => [[
		'date' => '2026-10-04',
		'updates' => [historyUpdate('sailing')],
		'releases' => [['name' => 'fresh-one', 'display' => 'Fresh One', 'author' => 'Author fresh-one']],
		'restored' => [['name' => 'back-again', 'display' => 'Back Again', 'author' => 'Author back-again']],
		'removals' => [['name' => 'gone-one', 'display' => 'Gone One', 'author' => 'Author gone-one']],
	]]]])
		->and($response->inertiaProps('months'))->toBe([historyMonthCounts('2026-10', releases: 1, restored: 1, removals: 1, updates: 1)]);
});

test('the page receives only the timeline props', function (): void {
	fakeHistoryApi(historyIndexPayload([historyMonthCounts('2026-10', releases: 1)]), ['2026-10' => historyDays('2026-10', 1)]);

	$props = array_keys($this->get('/history')->assertSuccessful()->inertiaProps());

	expect($props)->toContain('months', 'feed', 'firstDay', 'lastDay')
		->and($props)->not->toContain('notes')
		->and($props)->not->toContain('filter')
		->and($props)->not->toContain('stories')
		->and($props)->not->toContain('undatedRemovals')
		->and($props)->not->toContain('moreLinks')
		->and($props)->not->toContain('plugins')
		->and($props)->not->toContain('dataThrough');
});

test('the month list is newest first with malformed entries dropped', function (): void {
	fakeHistoryApi(historyIndexPayload([
		historyMonthCounts('2026-08', releases: 1),
		historyMonthCounts('2026-10', releases: 1),
		['month' => '2026-13', 'releases' => 4],
		['month' => 'October', 'releases' => 4],
		['month' => '2026-09', 'releases' => -2, 'removals' => '3', 'updates' => 1],
	]), [
		'2026-10' => historyDays('2026-10', 1),
		'2026-09' => [],
		'2026-08' => historyDays('2026-08', 1),
	]);

	$response = $this->get('/history')->assertSuccessful();

	expect(array_column($response->inertiaProps('months'), 'month'))->toBe(['2026-10', '2026-09', '2026-08'])
		->and($response->inertiaProps('months.1'))->toBe(historyMonthCounts('2026-09', updates: 1));
});

test('the first and last day come from the history index', function (): void {
	fakeHistoryApi(historyIndexPayload([historyMonthCounts('2026-10', releases: 1)], overrides: [
		'first_day' => '2024-04-24',
		'last_day' => '2026-11-18',
	]), ['2026-10' => historyDays('2026-10', 1)]);

	$this->get('/history')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->where('firstDay', '2024-04-24')->where('lastDay', '2026-11-18'));
});

test('an index of 85 months from December 2019 gives the whole span, and only the newest months reach the feed and the api', function (): void {
	withoutSeasonalLinks();
	$months = array_map(
		fn (int $offset): string => CarbonImmutable::parse('2026-12-01', 'UTC')->subMonthsNoOverflow($offset)->format('Y-m'),
		range(0, 84),
	);

	fakeHistoryApi(
		historyIndexPayload(
			array_map(fn (string $month): array => historyMonthCounts($month, releases: 3), $months),
			overrides: ['first_day' => '2019-12-13', 'last_day' => '2026-12-12', 'data_through' => '2026-12-12'],
		),
		array_combine($months, array_map(fn (string $month): array => historyDays($month, 3), $months)),
	);

	$response = $this->get('/history')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('History')->where('firstDay', '2019-12-13')->where('lastDay', '2026-12-12')->has('months', 85));

	expect(array_column($response->inertiaProps('months'), 'month'))->toBe($months)
		->and($months[84])->toBe('2019-12')
		->and(historyFeedMonths($response))->toBe(['2026-12', '2026-11', '2026-10', '2026-09'])
		->and(historyApiPaths())->toBe(['/hub/history', '/hub/history/2026-12', '/hub/history/2026-11', '/hub/history/2026-10', '/hub/history/2026-09']);
});

test('a malformed first or last day falls back to the oldest and newest month', function (mixed $firstDay, mixed $lastDay, string $expectedFirst, string $expectedLast): void {
	$this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC'));

	fakeHistoryApi(historyIndexPayload([
		historyMonthCounts('2026-09', releases: 1),
		historyMonthCounts('2024-04', releases: 1),
	], overrides: ['first_day' => $firstDay, 'last_day' => $lastDay]), [
		'2026-09' => historyDays('2026-09', 1),
		'2024-04' => historyDays('2024-04', 1),
	]);

	$this->get('/history')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->where('firstDay', $expectedFirst)->where('lastDay', $expectedLast));
})->with([
	'both missing' => [null, null, '2024-04-01', '2026-09-30'],
	'not strings' => [20240424, ['2026-09-20'], '2024-04-01', '2026-09-30'],
	'no such month' => ['2024-13-01', '2026-09-20', '2024-04-01', '2026-09-20'],
	'no such day' => ['2024-04-24', '2026-02-30', '2024-04-24', '2026-09-30'],
	'another format' => ['24-04-2024', '2026-09-20T00:00:00Z', '2024-04-01', '2026-09-30'],
	'first after last' => ['2026-10-01', '2024-05-01', '2024-04-01', '2026-09-30'],
	'first after the fallback last day' => ['2026-10-12', null, '2024-04-01', '2026-09-30'],
]);

test('a fallback last day is never later than today', function (): void {
	$this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', 'UTC'));

	fakeHistoryApi(historyIndexPayload([historyMonthCounts('2026-11', releases: 1)], overrides: ['last_day' => 'soon']), [
		'2026-11' => historyDays('2026-11', 1),
	]);

	$this->get('/history')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->where('firstDay', '2024-04-24')->where('lastDay', '2026-11-20'));
});

test('without months or valid days the page gets no span', function (): void {
	fakeHistoryApi(historyIndexPayload([], overrides: ['first_day' => 'never', 'last_day' => null]));

	$this->get('/history')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->where('firstDay', null)->where('lastDay', null)->where('feed', []));
});

test('notes sent by the history index never reach the page', function (): void {
	fakeHistoryApi(historyIndexPayload([historyMonthCounts('2026-10', releases: 1)], overrides: ['notes' => [
		['from' => '2026-04-28', 'to' => '2026-05-05', 'text' => 'Install counts from 28 April to 5 May 2026 are probably inflated by a counting glitch at the source.'],
	]]), ['2026-10' => historyDays('2026-10', 1)]);

	$response = $this->get('/history')->assertSuccessful();

	expect(array_keys($response->inertiaProps()))->not->toContain('notes')
		->and($response->getContent())->not->toContain('counting glitch');
});

test('an unavailable history index is a 503 and is not cached', function (): void {
	$down = true;

	fakeHistoryApi(function () use (&$down) {
		return $down
			? Http::response(['success' => false, 'data' => 'History not ready'], 503)
			: Http::response(['success' => true, 'data' => historyIndexPayload([historyMonthCounts('2026-10', releases: 1)])]);
	}, [
		'2026-10' => historyDays('2026-10', 1),
	]);

	$this->get('/history')->assertServiceUnavailable();

	$down = false;

	$this->get('/history')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('History')->has('feed', 1));
});

test('an unreachable api is a 503', function (): void {
	fakeHistoryApi(Http::failedConnection());

	$this->get('/history')->assertServiceUnavailable();
});

test('a month that fails while the index works renders the months loaded before it', function (): void {
	fakeHistoryApi(historyIndexPayload([
		historyMonthCounts('2026-10', releases: 2),
		historyMonthCounts('2026-09', releases: 2),
		historyMonthCounts('2026-08', releases: 2),
	]), [
		'2026-10' => historyDays('2026-10', 2),
		'2026-09' => Http::response(['success' => false, 'data' => 'Upstream error'], 500),
		'2026-08' => historyDays('2026-08', 2),
	]);

	$response = $this->get('/history')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('History')->has('months', 3));

	expect(historyFeedMonths($response))->toBe(['2026-10'])
		->and(historyApiPaths())->not->toContain('/hub/history/2026-08');
});

test('a month the api does not know is an empty month, and the chunk moves on', function (): void {
	fakeHistoryApi(historyIndexPayload([
		historyMonthCounts('2026-10', releases: 2),
		historyMonthCounts('2026-09', releases: 2),
	]), [
		'2026-10' => historyDays('2026-10', 2),
		'2026-09' => Http::response(['success' => false, 'data' => 'No such month in the history feed'], 404),
	]);

	$response = $this->get('/history')->assertSuccessful();

	expect($response->inertiaProps('feed.1'))->toBe(['month' => '2026-09', 'days' => []]);
});

test('the page calls only the history endpoints', function (): void {
	withoutSeasonalLinks();
	fakeHistoryApi(historyIndexPayload([historyMonthCounts('2026-10', releases: 1)]), ['2026-10' => historyDays('2026-10', 1)]);

	$this->get('/history')->assertSuccessful();

	expect(historyApiPaths())->toBe(['/hub/history', '/hub/history/2026-10']);
});

test('the homepage latest section renders with real items and the timeline lives at /history', function (): void {
	$latest = [
		['type' => 'releases', 'date' => '2026-10-04', 'count' => 1, 'plugins' => [['name' => 'fresh-one', 'display' => 'Fresh One']]],
		['type' => 'update', 'date' => '2026-10-01', 'label' => 'Sailing', 'title' => 'Sailing Is Here', 'url' => 'https://example.com/news/sailing'],
	];

	Http::fake([
		'*/home' => Http::response(['success' => true, 'data' => [
			'generated_at' => '2026-10-05T01:05:00.000Z',
			'data_through' => '2026-10-05T01:00:00.000Z',
			'latest' => $latest,
		]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);

	$sections = collect($this->get('/')->assertSuccessful()->inertiaProps('sections'))->keyBy('key');

	expect($sections->get('latest')['entries'] ?? null)->toBe($latest)
		->and(route('history', absolute: false))->toBe('/history');
});
