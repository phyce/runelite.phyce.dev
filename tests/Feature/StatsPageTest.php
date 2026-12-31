<?php

use App\Http\Controllers\StatsController;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class);

const STATS_METRIC_KEYS = ['plugins', 'installs', 'median', 'average', 'over-1k', 'over-10k', 'over-100k', 'releases', 'removals', 'plugin-updates', 'developers'];

const STATS_METRIC_LABELS = [
	'Plugins listed',
	'Total installs',
	'Median installs per plugin',
	'Average installs per plugin',
	'Plugins with 1,000+ installs',
	'Plugins with 10,000+ installs',
	'Plugins with 100,000+ installs',
	'Releases past week',
	'Removals past week',
	'Plugin updates past week',
	'Developers',
];

const STATS_PULL_REQUEST_KEYS = ['prs-merged'];

const STATS_PULL_REQUEST_LABELS = ['Pull requests merged'];

function statsColumns(): array
{
	return ['date', 'plugins', 'installs', 'median', 'average', 'over_1k', 'over_10k', 'over_100k', 'releases', 'restored', 'removals', 'plugin_updates', 'developers'];
}

function statsPullRequestColumns(): array
{
	return [...statsColumns(), 'prs_merged', 'prs_rejected'];
}

function statsPullRequestDays(string $from, int $count, Closure $pullRequests, ?Closure $values = null): array
{
	$rows = statsDays($from, $count, $values);

	foreach ($rows as $index => $row) {
		$rows[$index] = [...$row, ...$pullRequests($index, $row[0])];
	}

	return $rows;
}

function statsRemovalAgeColumns(): array
{
	return [...statsPullRequestColumns(), 'median_days_before_removal'];
}

function statsRemovalAgeDays(string $from, int $count, Closure $daysBeforeRemoval): array
{
	return array_map(
		fn (array $row, int $index): array => [...$row, $daysBeforeRemoval($index)],
		statsPullRequestDays($from, $count, fn (int $index): array => [17000 + $index, 2800]),
		range(0, $count - 1),
	);
}

function statsSubmissionColumns(): array
{
	return [...statsRemovalAgeColumns(), 'prs_submitted'];
}

function statsSubmissionDays(string $from, int $count, Closure $submitted): array
{
	return array_map(
		fn (array $row, int $index): array => [...$row, $submitted($index, $row[0])],
		statsRemovalAgeDays($from, $count, fn (int $index): int => 600 + $index),
		range(0, $count - 1),
	);
}

function statsJsonLd(TestResponse $response): array
{
	return json_decode(statsHead($response)->evaluate('string(//script[@type="application/ld+json"])'), true);
}

function statsRow(string $date, array $values = []): array
{
	return array_values(array_replace([
		'date' => $date,
		'plugins' => 1000,
		'installs' => 2000000,
		'median' => 900,
		'average' => 2000,
		'over_1k' => 450,
		'over_10k' => 120,
		'over_100k' => 9,
		'releases' => 2,
		'restored' => 0,
		'removals' => 1,
		'plugin_updates' => 12,
		'developers' => 700,
	], $values));
}

function statsDays(string $from, int $count, ?Closure $values = null, array $skip = []): array
{
	$rows = [];
	$start = new DateTimeImmutable($from, new DateTimeZone('UTC'));

	for ($index = 0; $index < $count; $index++) {
		$date = $start->modify("+{$index} days")->format('Y-m-d');

		if (! in_array($date, $skip, true)) {
			$rows[] = statsRow($date, $values ? $values($index, $date) : []);
		}
	}

	return $rows;
}

function statsWithoutInstalls(): array
{
	return ['installs' => null, 'median' => null, 'average' => null, 'over_1k' => null, 'over_10k' => null, 'over_100k' => null];
}

function statsWholeLife(): array
{
	return statsPullRequestDays(
		'2019-12-13',
		2533,
		fn (int $index): array => [100 + $index, 7],
		function (int $index, string $date): array {
			$values = ['plugins' => 10 + $index, 'developers' => 5 + $index];

			return $date < '2024-04-19' || in_array($date, ['2026-08-02', '2026-08-03', '2026-08-04'], true)
				? [...$values, ...statsWithoutInstalls()]
				: $values;
		},
	);
}

function statsWholeLifePayload(): array
{
	return statsPayload(statsWholeLife(), ['columns' => statsPullRequestColumns(), 'installs_first_day' => '2024-04-19']);
}

function statsPayload(array $rows, array $overrides = []): array
{
	return $overrides + [
		'generated_at' => '2026-10-05T02:30:00Z',
		'data_through' => '2026-10-05T01:00:15.037Z',
		'day_start_hour_utc' => 0,
		'first_day' => $rows[0][0] ?? null,
		'last_day' => $rows === [] ? null : $rows[count($rows) - 1][0],
		'columns' => statsColumns(),
		'rows' => $rows,
		'undated_removed' => 0,
	];
}

function fakeStatsApi(mixed $stats): void
{
	Http::fake([
		'*/hub/stats' => $stats instanceof Closure || ! is_array($stats) ? $stats : Http::response(['success' => true, 'data' => $stats]),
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

function statsHead(TestResponse $response): DOMXPath
{
	$document = new DOMDocument;
	$document->loadHTML($response->getContent(), LIBXML_NOERROR);

	return new DOMXPath($document);
}

function statsMetric(TestResponse $response, string $key): array
{
	return collect($response->inertiaProps('metrics'))->firstWhere('key', $key);
}

function statsApiPaths(): array
{
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	return collect(Http::recorded())
		->map(fn (array $exchange): string => $exchange[0]->url())
		->filter(fn (string $url): bool => str_starts_with($url, $apiUrl.'/'))
		->map(fn (string $url): string => (string) parse_url($url, PHP_URL_PATH))
		->values()
		->all();
}

function statsSsrServerAnswers(string $ssrUrl): bool
{
	try {
		Http::connectTimeout(1)->timeout(2)->get($ssrUrl.'/health');

		return true;
	} catch (ConnectionException) {
		return false;
	}
}

function statsTextOf(DOMXPath $html, string $class): array
{
	return array_map(
		fn (DOMNode $node): string => trim($node->textContent),
		iterator_to_array($html->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]")),
	);
}

function statsSourceLinks(DOMXPath $html): array
{
	return array_map(
		fn (DOMElement $link): array => [$link->getAttribute('href'), trim($link->textContent), $link->getAttribute('target'), $link->getAttribute('rel')],
		iterator_to_array($html->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' stats__sources ')]//a")),
	);
}

function statsLinksInside(DOMXPath $html, string $class): array
{
	return array_map(
		fn (DOMElement $link): array => [trim($link->textContent), $link->getAttribute('href')],
		iterator_to_array($html->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]//a")),
	);
}

test('the stats page renders with its exact title, description, canonical, robots and dataset json-ld', function (): void {
	fakeStatsApi(statsPayload(statsDays('2026-09-01', 35)));

	$url = route('stats');
	$title = 'The Plugin Hub in Numbers | RuneLite Plugin Stats';
	$description = 'How the RuneLite Plugin Hub has changed since December 2019: plugins listed, releases, removals and active developers, plus total and median installs since April 2024.';

	expect($url)->toMatch('#^https?://[^/]+/stats$#');

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats'));

	$head = statsHead($response);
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
		->and($jsonLd['@type'])->toBe('Dataset')
		->and($jsonLd['name'])->toBe('The RuneLite Plugin Hub in Numbers')
		->and($jsonLd['description'])->toBe($description)
		->and($jsonLd['url'])->toBe($url)
		->and($jsonLd['temporalCoverage'])->toBe('2026-09-01/2026-10-05')
		->and($jsonLd['variableMeasured'])->toBe(STATS_METRIC_LABELS)
		->and($jsonLd['creator'])->toBe(['@type' => 'Person', 'name' => 'Phyce', 'url' => 'https://phyce.dev'])
		->and($title.$description)->not->toContain('—');
});

test('the canonical url stays bare whatever the query string', function (): void {
	fakeStatsApi(statsPayload(statsDays('2026-09-01', 35)));

	$head = statsHead($this->get('/stats?metric=median')->assertSuccessful());

	expect($head->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe(route('stats'))
		->and($head->evaluate('string(//meta[@property="og:url"]/@content)'))->toBe(route('stats'));
});

test('/stats is the web route, not the plugin catch-all, and is served from the response cache', function (): void {
	withoutSeasonalLinks();
	fakeStatsApi(statsPayload(statsDays('2026-09-01', 35)));

	expect(Route::getRoutes()->match(request()->create('/stats'))->getActionName())->toBe(StatsController::class.'@show');

	$this->get('/stats')
		->assertSuccessful()
		->assertHeader('X-Cache', 'MISS')
		->assertHeaderMissing('Location')
		->assertInertia(fn ($page) => $page->component('Stats'));

	$this->get('/stats')
		->assertSuccessful()
		->assertHeader('X-Cache', 'HIT');

	expect(statsApiPaths())->toBe(['/hub/stats']);

	Http::assertNotSent(fn (ApiRequest $request): bool => str_contains($request->url(), '/plugin/stats'));
});

test('the sitemap lists /stats as a daily page at priority 0.7', function (): void {
	fakeStatsApi(statsPayload(statsDays('2026-09-01', 35)));

	$xml = simplexml_load_string($this->get('/sitemap.xml')->assertSuccessful()->getContent());
	$entries = [];

	foreach ($xml->url as $url) {
		$entries[(string) $url->loc] = ['changefreq' => (string) $url->changefreq, 'priority' => (string) $url->priority];
	}

	expect($entries[route('stats')] ?? null)->toBe(['changefreq' => 'daily', 'priority' => '0.7']);
});

test('every metric is passed in order with its label, sentence, latest value and nothing for restored', function (): void {
	$rows = statsDays('2026-09-01', 35);
	$rows[] = statsRow('2026-10-06', ['plugins' => 1234, 'installs' => 29840746, 'median' => 760, 'average' => 11101, 'over_1k' => 1253, 'over_10k' => 483, 'over_100k' => 67, 'developers' => 1869]);

	fakeStatsApi(statsPayload($rows));

	$response = $this->get('/stats')->assertSuccessful();
	$metrics = $response->inertiaProps('metrics');

	expect(array_column($metrics, 'key'))->toBe(STATS_METRIC_KEYS)
		->and(array_column($metrics, 'label'))->toBe(STATS_METRIC_LABELS)
		->and(array_column($metrics, 'weekly'))->toBe([false, false, false, false, false, false, false, true, true, true, false])
		->and(collect($metrics)->pluck('description')->every(fn (string $text): bool => $text !== '' && str_ends_with($text, '.')))->toBeTrue()
		->and(array_column($metrics, 'column'))->not->toContain('restored')
		->and(collect($metrics)->pluck('latest.value', 'key')->only(['plugins', 'installs', 'median', 'average', 'over-1k', 'over-10k', 'over-100k', 'developers'])->all())->toBe([
			'plugins' => 1234,
			'installs' => 29840746,
			'median' => 760,
			'average' => 11101,
			'over-1k' => 1253,
			'over-10k' => 483,
			'over-100k' => 67,
			'developers' => 1869,
		])
		->and(statsMetric($response, 'median'))->toMatchArray([
			'key' => 'median',
			'column' => 'median',
			'label' => 'Median installs per plugin',
			'unit' => 'installs',
			'unitOne' => 'install',
			'weekly' => false,
			'latest' => ['value' => 760, 'from' => '2026-10-06', 'to' => '2026-10-06'],
		])
		->and(statsMetric($response, 'plugin-updates')['label'])->toBe('Plugin updates past week')
		->and(statsMetric($response, 'plugin-updates')['unitOne'])->toBe('plugin update a week')
		->and(statsJsonLd($response)['temporalCoverage'])->toBe('2026-09-01/2026-10-06')
		->and($response->inertiaProps())->not->toHaveKey('lastDay');
});

test('weekly metrics carry the plain nouns for a total over a span, and daily metrics carry none', function (): void {
	fakeStatsApi(statsPayload(statsDays('2026-09-01', 35)));

	$response = $this->get('/stats')->assertSuccessful();
	$metrics = collect($response->inertiaProps('metrics'));
	$none = array_fill_keys(STATS_METRIC_KEYS, null);

	expect($metrics->pluck('noun', 'key')->all())->toBe(array_replace($none, [
		'releases' => 'releases',
		'removals' => 'removals',
		'plugin-updates' => 'plugin updates',
	]))
		->and($metrics->pluck('nounOne', 'key')->all())->toBe(array_replace($none, [
			'releases' => 'release',
			'removals' => 'removal',
			'plugin-updates' => 'plugin update',
		]))
		->and(statsMetric($response, 'releases'))->toMatchArray([
			'unit' => 'releases a week',
			'unitOne' => 'release a week',
			'noun' => 'releases',
			'nounOne' => 'release',
			'weekly' => true,
		])
		->and(statsMetric($response, 'median'))->toMatchArray([
			'unit' => 'installs',
			'unitOne' => 'install',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		]);
});

test('the small lines are thinned to 60 points taken at even steps from the rows', function (): void {
	$count = 897;
	$rows = statsDays('2024-04-19', $count, fn (int $index): array => ['plugins' => 1000 + $index]);

	fakeStatsApi(statsPayload($rows));

	$response = $this->get('/stats')->assertSuccessful();
	$sparkline = statsMetric($response, 'plugins')['sparkline'];
	$expected = array_map(fn (int $step): int => 1000 + (int) round($step * ($count - 1) / 59), range(0, 59));

	expect($sparkline)->toHaveCount(60)
		->and(array_column($sparkline, 1))->toBe($expected)
		->and($sparkline[0])->toBe(['2024-04-19', 1000])
		->and($sparkline[59])->toBe([$rows[$count - 1][0], 1000 + $count - 1])
		->and(collect($response->inertiaProps('metrics'))->every(fn (array $metric): bool => count($metric['sparkline']) <= 60))->toBeTrue();
});

test('a gap in the rows survives thinning as a gap', function (array $missing): void {
	$rows = statsDays('2024-04-19', 897, fn (int $index): array => ['plugins' => 1000 + $index], $missing);

	fakeStatsApi(statsPayload($rows));

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->missing('gaps'));
	$sparkline = statsMetric($response, 'installs')['sparkline'];
	$breaks = array_keys(array_filter($sparkline, fn (array $point): bool => $point[1] === null));
	$gap = [['from' => $missing[0], 'to' => end($missing)]];

	expect($breaks)->toHaveCount(1)
		->and(count($sparkline))->toBeLessThanOrEqual(61)
		->and($sparkline[$breaks[0]][0])->toBeGreaterThanOrEqual($missing[0])
		->and($sparkline[$breaks[0]][0])->toBeLessThanOrEqual(end($missing))
		->and($sparkline[$breaks[0] - 1][0])->toBeLessThan($missing[0])
		->and($sparkline[$breaks[0] + 1][0])->toBeGreaterThan(end($missing))
		->and(collect($response->inertiaProps('metrics'))->map(fn (array $metric): array => [$metric['firstDay'], $metric['gaps']])->unique()->values()->all())
		->toBe([['2024-04-19', $gap]]);
})->with([
	'three days, as in August 2026' => [['2026-08-02', '2026-08-03', '2026-08-04']],
	'a month' => [array_map(fn (int $day): string => sprintf('2025-06-%02d', $day), range(1, 30))],
]);

test('weekly metrics are summed per iso week from the days each week has, leaving out the unfinished week', function (): void {
	$rows = statsDays(
		'2026-09-04',
		32,
		fn (int $index, string $date): array => ['releases' => (int) substr($date, 8, 2), 'removals' => $index % 7 === 0 ? 3 : 0, 'plugin_updates' => 10],
		['2026-09-15', '2026-09-16'],
	);

	fakeStatsApi(statsPayload($rows));

	$response = $this->get('/stats')->assertSuccessful();
	$releases = statsMetric($response, 'releases');
	$updates = statsMetric($response, 'plugin-updates');

	expect($rows[count($rows) - 1][0])->toBe('2026-10-05')
		->and($releases['sparkline'])->toBe([
			['2026-09-05', 4 + 5 + 6],
			['2026-09-10', 7 + 8 + 9 + 10 + 11 + 12 + 13],
			['2026-09-17', 14 + 17 + 18 + 19 + 20],
			['2026-09-24', 21 + 22 + 23 + 24 + 25 + 26 + 27],
			['2026-10-01', 28 + 29 + 30 + 1 + 2 + 3 + 4],
		])
		->and(array_column($updates['sparkline'], 1))->toBe([30, 70, 50, 70, 70]);
});

test('the weekly cards show the total over the seven days that end on the newest day, not the last calendar week', function (): void {
	$rows = statsDays(
		'2026-09-01',
		35,
		fn (int $index): array => ['releases' => $index + 1, 'removals' => 1, 'plugin_updates' => $index >= 31 ? null : 10],
		['2026-10-01', '2026-10-02'],
	);

	fakeStatsApi(statsPayload($rows));

	$response = $this->get('/stats')->assertSuccessful();
	$metrics = collect($response->inertiaProps('metrics'))->keyBy('key');
	$releases = $metrics['releases'];

	expect($rows[count($rows) - 1][0])->toBe('2026-10-05')
		->and($metrics->only(['releases', 'removals', 'plugin-updates'])->pluck('label')->all())->toBe(['Releases past week', 'Removals past week', 'Plugin updates past week'])
		->and($releases['latest'])->toBe(['value' => 29 + 30 + 33 + 34 + 35, 'from' => '2026-09-29', 'to' => '2026-10-05'])
		->and($releases['sparkline'][count($releases['sparkline']) - 1])->toBe(['2026-10-01', 28 + 29 + 30 + 33 + 34])
		->and($metrics['removals']['latest'])->toBe(['value' => 5, 'from' => '2026-09-29', 'to' => '2026-10-05'])
		->and($metrics['plugin-updates']['latest'])->toBe(['value' => 20, 'from' => '2026-09-29', 'to' => '2026-10-05']);
});

test('a weekly card counts only the days the file has when the file is shorter than a week', function (): void {
	fakeStatsApi(statsPayload(statsDays('2026-10-03', 3, fn (int $index): array => ['releases' => 4 + $index])));

	expect(statsMetric($this->get('/stats')->assertSuccessful(), 'releases')['latest'])
		->toBe(['value' => 4 + 5 + 6, 'from' => '2026-10-03', 'to' => '2026-10-05']);
});

test('a weekly card shows no number when none of the last seven days holds one', function (): void {
	fakeStatsApi(statsPayload(statsDays('2026-09-01', 35, fn (int $index): array => ['removals' => $index < 28 ? 2 : null])));

	$removals = statsMetric($this->get('/stats')->assertSuccessful(), 'removals');

	expect($removals['latest'])->toBeNull()
		->and($removals['sparkline'])->not->toBe([]);
});

test('a top10_share column the api still sends is ignored', function (): void {
	$columns = [...array_slice(statsColumns(), 0, 5), 'top10_share', ...array_slice(statsColumns(), 5)];
	$rows = array_map(fn (array $row): array => [...array_slice($row, 0, 5), 15.2, ...array_slice($row, 5)], statsDays('2026-09-01', 35));

	fakeStatsApi(statsPayload($rows, ['columns' => $columns]));

	$response = $this->get('/stats')->assertSuccessful();
	$metrics = $response->inertiaProps('metrics');

	expect($rows[0][array_search('top10_share', $columns, true)])->toBe(15.2)
		->and(array_column($metrics, 'key'))->toBe(STATS_METRIC_KEYS)
		->and(array_column($metrics, 'label'))->toBe(STATS_METRIC_LABELS)
		->and(statsMetric($response, 'average')['latest']['value'])->toBe(2000)
		->and(statsMetric($response, 'over-1k')['latest']['value'])->toBe(450)
		->and(json_encode($response->inertiaProps()))->not->toContain('top10');
});

test('columns are read by name and a malformed value or row is dropped without breaking the page', function (): void {
	$columns = array_reverse(statsColumns());
	$rows = array_map(fn (array $row): array => array_reverse($row), statsDays('2026-09-01', 10));
	$rows[4][array_search('median', $columns, true)] = 'lots';
	$rows[] = ['not a row'];
	$rows[] = array_reverse(statsRow('2026-02-30'));
	$rows[] = 'nope';

	fakeStatsApi(statsPayload($rows, ['columns' => $columns]));

	$response = $this->get('/stats')->assertSuccessful();
	$median = statsMetric($response, 'median');

	expect(array_column($response->inertiaProps('metrics'), 'key'))->toBe(STATS_METRIC_KEYS)
		->and(statsJsonLd($response)['temporalCoverage'])->toEndWith('/2026-09-10')
		->and($median['latest']['value'])->toBe(900)
		->and(array_column($median['sparkline'], 1))->toContain(null)
		->and(count(statsMetric($response, 'plugins')['sparkline']))->toBe(10);
});

test('a metric whose column the file lacks is left out', function (): void {
	$columns = array_values(array_diff(statsColumns(), ['developers']));
	$rows = array_map(fn (array $row): array => array_slice($row, 0, -1), statsDays('2026-09-01', 10));

	fakeStatsApi(statsPayload($rows, ['columns' => $columns]));

	$response = $this->get('/stats')->assertSuccessful();

	expect(array_column($response->inertiaProps('metrics'), 'key'))->toBe(array_slice(STATS_METRIC_KEYS, 0, -1));
});

test('pull requests merged comes after developers when its column has numbers, and the closed-unmerged column the api also sends is not used', function (): void {
	$rows = statsPullRequestDays('2026-09-01', 35, fn (int $index): array => [17000 + $index * 3, 2800 + $index]);

	fakeStatsApi(statsPayload($rows, ['columns' => statsPullRequestColumns()]));

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats')->has('metrics', 12));
	$metrics = $response->inertiaProps('metrics');
	$merged = statsMetric($response, 'prs-merged');

	expect($rows[34])->toBe([...statsRow('2026-10-05'), 17102, 2834])
		->and(array_column($metrics, 'key'))->toBe([...STATS_METRIC_KEYS, ...STATS_PULL_REQUEST_KEYS])
		->and(array_column($metrics, 'label'))->toBe([...STATS_METRIC_LABELS, ...STATS_PULL_REQUEST_LABELS])
		->and(statsJsonLd($response)['variableMeasured'])->toBe([...STATS_METRIC_LABELS, ...STATS_PULL_REQUEST_LABELS])
		->and($merged)->toMatchArray([
			'key' => 'prs-merged',
			'column' => 'prs_merged',
			'label' => 'Pull requests merged',
			'description' => 'Pull requests merged into the plugin hub repo since December 2019.',
			'unit' => 'pull requests',
			'unitOne' => 'pull request',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
			'latest' => ['value' => 17102, 'from' => '2026-10-05', 'to' => '2026-10-05'],
		])
		->and($merged['sparkline'])->toHaveCount(35)
		->and($merged['sparkline'][0])->toBe(['2026-09-01', 17000])
		->and($merged['sparkline'][34])->toBe(['2026-10-05', 17102])
		->and(array_column($metrics, 'column'))->not->toContain('prs_rejected')
		->and(strtolower(json_encode($response->inertiaProps())))->not->toContain('rejected')->not->toContain('2834')
		->and(strtolower($response->getContent()))->not->toContain('rejected')
		->and(statsMetric($response, 'developers')['latest']['value'])->toBe(700);
});

test('the pull request measures are left out when their columns hold no number on any row', function (array $pullRequests): void {
	$rows = statsPullRequestDays('2026-09-01', 35, fn (): array => $pullRequests);

	fakeStatsApi(statsPayload($rows, ['columns' => statsPullRequestColumns()]));

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats')->has('metrics', 11));
	$metrics = $response->inertiaProps('metrics');
	$measured = statsJsonLd($response)['variableMeasured'];

	expect(array_column($metrics, 'key'))->toBe(STATS_METRIC_KEYS)
		->and(array_column($metrics, 'key'))->not->toContain('prs-merged')
		->and(array_column($metrics, 'column'))->not->toContain('prs_merged')
		->and($measured)->toBe(STATS_METRIC_LABELS)
		->and($measured)->not->toContain('Pull requests merged')
		->and(json_encode($response->inertiaProps()))->not->toContain('Pull request')
		->and(statsMetric($response, 'developers')['latest']['value'])->toBe(700);
})->with([
	'null on every row' => [[null, null]],
	'nothing numeric on any row' => [['many', '2,900']],
]);

test('pull requests merged is judged on its own column, and numbers in the other pull request column never add a measure', function (array $pullRequests, array $shown): void {
	$rows = statsPullRequestDays(
		'2026-09-01',
		35,
		fn (int $index): array => array_map(fn (?int $start): ?int => $start === null ? null : $start + $index, $pullRequests),
	);

	fakeStatsApi(statsPayload($rows, ['columns' => statsPullRequestColumns()]));

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats')->has('metrics', 11 + count($shown)));

	expect(array_column($response->inertiaProps('metrics'), 'key'))->toBe([...STATS_METRIC_KEYS, ...$shown])
		->and(statsJsonLd($response)['variableMeasured'])->toBe([...STATS_METRIC_LABELS, ...($shown === [] ? [] : STATS_PULL_REQUEST_LABELS)])
		->and(strtolower(json_encode($response->inertiaProps())))->not->toContain('rejected');

	if ($shown !== []) {
		expect(statsMetric($response, 'prs-merged')['latest'])->toBe(['value' => 17034, 'from' => '2026-10-05', 'to' => '2026-10-05']);
	}
})->with([
	'merged has numbers, the other column has none' => [[17000, null], ['prs-merged']],
	'the other column has numbers, merged has none' => [[null, 2800], []],
]);

test('a pull request column that starts with nulls is shown from its first number and thinned like the others', function (): void {
	$count = 897;
	$rows = statsPullRequestDays('2024-04-19', $count, fn (int $index): array => [
		$index < 300 ? null : 10000 + $index,
		$index < 890 ? null : 2000 + $index,
	]);

	fakeStatsApi(statsPayload($rows, ['columns' => statsPullRequestColumns()]));

	$response = $this->get('/stats')->assertSuccessful();
	$merged = statsMetric($response, 'prs-merged');
	$expected = array_map(fn (int $step): int => 10300 + (int) round($step * 596 / 59), range(0, 59));
	$lastDay = $rows[$count - 1][0];

	expect(array_column($response->inertiaProps('metrics'), 'key'))->toBe([...STATS_METRIC_KEYS, ...STATS_PULL_REQUEST_KEYS])
		->and(statsJsonLd($response)['temporalCoverage'])->toBe('2024-04-19/'.$lastDay)
		->and($merged['firstDay'])->toBe($rows[300][0])
		->and($merged['gaps'])->toBe([])
		->and($merged['latest'])->toBe(['value' => 10000 + $count - 1, 'from' => $lastDay, 'to' => $lastDay])
		->and($merged['sparkline'])->toHaveCount(60)
		->and($merged['sparkline'][0])->toBe([$rows[300][0], 10300])
		->and($merged['sparkline'][59])->toBe([$lastDay, 10000 + $count - 1])
		->and(array_column($merged['sparkline'], 1))->toBe($expected);
});

test('the pull request columns are read by name wherever they sit in the file', function (array $columns): void {
	$names = statsPullRequestColumns();
	$rows = array_map(
		fn (array $row): array => array_map(fn (string $name): mixed => $row[array_search($name, $names, true)], $columns),
		statsPullRequestDays('2026-09-01', 10, fn (int $index): array => [17000 + $index, 2800 + $index]),
	);

	fakeStatsApi(statsPayload($rows, ['columns' => $columns]));

	$response = $this->get('/stats')->assertSuccessful();

	expect(array_column($response->inertiaProps('metrics'), 'key'))->toBe([...STATS_METRIC_KEYS, ...STATS_PULL_REQUEST_KEYS])
		->and(statsMetric($response, 'prs-merged')['latest']['value'])->toBe(17009)
		->and(statsMetric($response, 'developers')['latest']['value'])->toBe(700)
		->and(statsMetric($response, 'plugins')['latest']['value'])->toBe(1000);
})->with([
	'every column reversed' => [array_reverse(statsPullRequestColumns())],
	'right after the date, the other pull request column first' => [['date', 'prs_rejected', 'prs_merged', ...array_slice(statsColumns(), 1)]],
	'between the other columns' => [['date', 'plugins', 'prs_merged', 'installs', 'median', 'average', 'over_1k', 'over_10k', 'prs_rejected', 'over_100k', 'releases', 'restored', 'removals', 'plugin_updates', 'developers']],
]);

test('a malformed value in a pull request column is dropped like any other', function (): void {
	$columns = statsPullRequestColumns();
	$rows = statsPullRequestDays('2026-09-01', 10, fn (int $index): array => [17000 + $index, 2800 + $index]);
	$rows[4][array_search('prs_merged', $columns, true)] = 'lots';
	$rows[9][array_search('prs_rejected', $columns, true)] = '2809';

	fakeStatsApi(statsPayload($rows, ['columns' => $columns]));

	$response = $this->get('/stats')->assertSuccessful();
	$merged = statsMetric($response, 'prs-merged');

	expect(array_column($response->inertiaProps('metrics'), 'key'))->toBe([...STATS_METRIC_KEYS, ...STATS_PULL_REQUEST_KEYS])
		->and(statsJsonLd($response)['temporalCoverage'])->toEndWith('/2026-09-10')
		->and($merged['latest']['value'])->toBe(17009)
		->and($merged['sparkline'][4])->toBe(['2026-09-05', null])
		->and(array_column($merged['sparkline'], 1))->toBe([17000, 17001, 17002, 17003, null, 17005, 17006, 17007, 17008, 17009]);
});

test('the time before removal comes right after removals with its daily values when its column has numbers', function (): void {
	$rows = statsRemovalAgeDays('2026-09-01', 35, fn (int $index): int => 600 + $index);

	fakeStatsApi(statsPayload($rows, ['columns' => statsRemovalAgeColumns()]));

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats')->has('metrics', 13));
	$keys = array_column($response->inertiaProps('metrics'), 'key');
	$removalAge = statsMetric($response, 'removal-age');

	expect($keys)->toBe(['plugins', 'installs', 'median', 'average', 'over-1k', 'over-10k', 'over-100k', 'releases', 'removals', 'removal-age', 'plugin-updates', 'developers', 'prs-merged'])
		->and($removalAge)->toMatchArray([
			'column' => 'median_days_before_removal',
			'unit' => 'days',
			'unitOne' => 'day',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
			'firstDay' => '2026-09-01',
			'gaps' => [],
			'latest' => ['value' => 634, 'from' => '2026-10-05', 'to' => '2026-10-05'],
		])
		->and($removalAge['sparkline'])->toHaveCount(35)
		->and($removalAge['sparkline'][0])->toBe(['2026-09-01', 600])
		->and($removalAge['sparkline'][34])->toBe(['2026-10-05', 634])
		->and(statsMetric($response, 'removals')['latest']['value'])->toBe(7);
});

test('the time before removal is left out without an error when the file has no such column or no number in it', function (array $columns, ?int $daysBeforeRemoval): void {
	$rows = statsRemovalAgeDays('2026-09-01', 35, fn (): ?int => $daysBeforeRemoval);

	if (! in_array('median_days_before_removal', $columns, true)) {
		$rows = array_map(fn (array $row): array => array_slice($row, 0, -1), $rows);
	}

	fakeStatsApi(statsPayload($rows, ['columns' => $columns]));

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats')->has('metrics', 12));

	expect(array_column($response->inertiaProps('metrics'), 'key'))->toBe([...STATS_METRIC_KEYS, ...STATS_PULL_REQUEST_KEYS])
		->and(array_column($response->inertiaProps('metrics'), 'column'))->not->toContain('median_days_before_removal')
		->and(statsJsonLd($response)['variableMeasured'])->toBe([...STATS_METRIC_LABELS, ...STATS_PULL_REQUEST_LABELS])
		->and(statsMetric($response, 'removals')['latest']['value'])->toBe(7);
})->with([
	'the column is missing' => [statsPullRequestColumns(), null],
	'the column is null on every row' => [statsRemovalAgeColumns(), null],
]);

test('a time before removal column that starts with nulls is shown from its first number and thinned like the pull request column', function (): void {
	$count = 897;
	$rows = statsRemovalAgeDays('2024-04-19', $count, fn (int $index): ?int => $index < 300 ? null : 20 + $index);

	fakeStatsApi(statsPayload($rows, ['columns' => statsRemovalAgeColumns()]));

	$response = $this->get('/stats')->assertSuccessful();
	$removalAge = statsMetric($response, 'removal-age');
	$expected = array_map(fn (int $step): int => 320 + (int) round($step * 596 / 59), range(0, 59));
	$lastDay = $rows[$count - 1][0];

	expect($removalAge['firstDay'])->toBe($rows[300][0])
		->and($removalAge['gaps'])->toBe([])
		->and($removalAge['latest'])->toBe(['value' => 20 + $count - 1, 'from' => $lastDay, 'to' => $lastDay])
		->and($removalAge['sparkline'])->toHaveCount(60)
		->and($removalAge['sparkline'][0])->toBe([$rows[300][0], 320])
		->and($removalAge['sparkline'][59])->toBe([$lastDay, 20 + $count - 1])
		->and(array_column($removalAge['sparkline'], 1))->toBe($expected)
		->and(array_column($removalAge['sparkline'], 1))->not->toContain(null)
		->and(statsJsonLd($response)['temporalCoverage'])->toBe('2024-04-19/'.$lastDay);
});

test('pull requests submitted per day comes right before pull requests merged and its card shows the last complete day', function (): void {
	$rows = statsSubmissionDays('2026-09-01', 35, fn (int $index, string $date): ?int => $date === '2026-10-05' ? null : 40 + $index);

	fakeStatsApi(statsPayload($rows, ['columns' => statsSubmissionColumns()]));

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats')->has('metrics', 14));
	$submitted = statsMetric($response, 'prs-submitted');

	expect(array_slice(array_column($response->inertiaProps('metrics'), 'key'), -3))->toBe(['developers', 'prs-submitted', 'prs-merged'])
		->and(array_slice(statsJsonLd($response)['variableMeasured'], -2))->toBe([$submitted['label'], 'Pull requests merged'])
		->and($submitted)->toMatchArray([
			'column' => 'prs_submitted',
			'unit' => 'pull requests',
			'unitOne' => 'pull request',
			'weekly' => false,
			'firstDay' => '2026-09-01',
			'gaps' => [],
			'latest' => ['value' => 73, 'from' => '2026-10-04', 'to' => '2026-10-04'],
		])
		->and(statsMetric($response, 'prs-merged')['latest'])->toBe(['value' => 17034, 'from' => '2026-10-05', 'to' => '2026-10-05']);
});

test('the small line of pull requests submitted per day is drawn from the sums of the weeks known in full', function (int $count, ?string $firstUnknown, array $latest, array $lastWeeks): void {
	$rows = statsSubmissionDays(
		'2026-09-01',
		$count,
		fn (int $index, string $date): ?int => $firstUnknown !== null && $date >= $firstUnknown ? null : $index + 1,
	);

	fakeStatsApi(statsPayload($rows, ['columns' => statsSubmissionColumns()]));

	$submitted = statsMetric($this->get('/stats')->assertSuccessful(), 'prs-submitted');

	expect($submitted['latest'])->toBe($latest)
		->and($submitted['sparkline'])->toBe([
			['2026-09-03', array_sum(range(1, 6))],
			['2026-09-10', array_sum(range(7, 13))],
			['2026-09-17', array_sum(range(14, 20))],
			['2026-09-24', array_sum(range(21, 27))],
			...$lastWeeks,
		]);
})->with([
	'the running day, a Monday, is not known yet' => [35, '2026-10-05', ['value' => 34, 'from' => '2026-10-04', 'to' => '2026-10-04'], [['2026-10-01', array_sum(range(28, 34))]]],
	'the file ends on a Sunday known in full' => [34, null, ['value' => 34, 'from' => '2026-10-04', 'to' => '2026-10-04'], [['2026-10-01', array_sum(range(28, 34))]]],
	'nothing is known since a Thursday' => [35, '2026-10-01', ['value' => 30, 'from' => '2026-09-30', 'to' => '2026-09-30'], []],
]);

test('the small line of pull requests submitted per day is thinned to 60 weeks over a long file', function (): void {
	$rows = statsSubmissionDays('2024-04-19', 897, fn (): int => 5);

	fakeStatsApi(statsPayload($rows, ['columns' => statsSubmissionColumns()]));

	$sparkline = statsMetric($this->get('/stats')->assertSuccessful(), 'prs-submitted')['sparkline'];

	expect($sparkline)->toHaveCount(60)
		->and($sparkline[0])->toBe(['2024-04-20', 3 * 5])
		->and(array_values(array_unique(array_column(array_slice($sparkline, 1), 1))))->toBe([7 * 5]);
});

test('pull requests submitted per day is left out while its column holds no number', function (): void {
	$rows = statsSubmissionDays('2026-09-01', 35, fn (): ?int => null);

	fakeStatsApi(statsPayload($rows, ['columns' => statsSubmissionColumns()]));

	$response = $this->get('/stats')->assertSuccessful();

	expect(array_column($response->inertiaProps('metrics'), 'key'))->not->toContain('prs-submitted')->toContain('prs-merged');
});

test('the other measures keep their card when their column is there but holds no number', function (): void {
	$rows = statsPullRequestDays('2026-09-01', 35, fn (): array => [null, null], fn (): array => ['developers' => null, 'over_100k' => 'n/a']);

	fakeStatsApi(statsPayload($rows, ['columns' => statsPullRequestColumns()]));

	$response = $this->get('/stats')->assertSuccessful();

	expect(array_column($response->inertiaProps('metrics'), 'key'))->toBe(STATS_METRIC_KEYS)
		->and(statsJsonLd($response)['variableMeasured'])->toBe(STATS_METRIC_LABELS)
		->and(statsMetric($response, 'developers')['latest'])->toBeNull()
		->and(statsMetric($response, 'developers')['sparkline'])->toBe([])
		->and(statsMetric($response, 'over-100k')['latest'])->toBeNull()
		->and(statsMetric($response, 'over-100k')['sparkline'])->toBe([]);
});

test('a file with a single row renders', function (): void {
	fakeStatsApi(statsPayload([statsRow('2026-10-05', ['plugins' => 2688])]));

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats')->has('metrics', 11));

	expect(statsMetric($response, 'plugins')['latest'])->toBe(['value' => 2688, 'from' => '2026-10-05', 'to' => '2026-10-05'])
		->and(statsMetric($response, 'plugins')['sparkline'])->toBe([['2026-10-05', 2688]])
		->and(statsMetric($response, 'releases')['latest'])->toBe(['value' => 2, 'from' => '2026-10-05', 'to' => '2026-10-05'])
		->and(statsMetric($response, 'releases')['sparkline'])->toBe([])
		->and(collect($response->inertiaProps('metrics'))->map(fn (array $metric): array => [$metric['firstDay'], $metric['gaps']])->unique()->values()->all())
		->toBe([['2026-10-05', []]]);
});

test('on a file with a row for every day since the hub opened, every measure runs over its own days', function (): void {
	$rows = statsWholeLife();

	fakeStatsApi(statsWholeLifePayload());

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats')->has('metrics', 12)->missing('gaps'));
	$metrics = collect($response->inertiaProps('metrics'))->keyBy('key');
	$everyDay = ['plugins', 'releases', 'removals', 'plugin-updates', 'developers', 'prs-merged'];
	$installDays = ['installs', 'median', 'average', 'over-1k', 'over-10k', 'over-100k'];
	$span = fn (array $metric): array => [$metric['firstDay'], $metric['gaps']];
	$breaks = fn (string $key): int => count(array_filter($metrics[$key]['sparkline'], fn (array $point): bool => $point[1] === null));

	expect($rows[count($rows) - 1][0])->toBe('2026-11-18')
		->and($response->inertiaProps())->not->toHaveKey('firstDay')
		->and($response->inertiaProps())->not->toHaveKey('lastDay')
		->and(statsJsonLd($response)['temporalCoverage'])->toEndWith('/2026-11-18')
		->and($metrics->only($everyDay)->map($span)->all())->toBe(array_fill_keys($everyDay, ['2019-12-13', []]))
		->and($metrics->only($installDays)->map($span)->all())->toBe(array_fill_keys($installDays, ['2024-04-19', [['from' => '2026-08-02', 'to' => '2026-08-04']]]))
		->and($metrics['plugins']['sparkline'][0])->toBe(['2019-12-13', 10])
		->and($metrics['developers']['sparkline'][0])->toBe(['2019-12-13', 5])
		->and($metrics['prs-merged']['sparkline'][0])->toBe(['2019-12-13', 100])
		->and($metrics['installs']['sparkline'][0])->toBe(['2024-04-19', 2000000])
		->and($metrics['median']['sparkline'][0])->toBe(['2024-04-19', 900])
		->and(array_map($breaks, $everyDay))->toBe(array_fill(0, 6, 0))
		->and(array_map($breaks, $installDays))->toBe(array_fill(0, 6, 1))
		->and($metrics['plugins']['latest'])->toBe(['value' => 10 + 2532, 'from' => '2026-11-18', 'to' => '2026-11-18'])
		->and($metrics['installs']['latest'])->toBe(['value' => 2000000, 'from' => '2026-11-18', 'to' => '2026-11-18'])
		->and($metrics['prs-merged']['latest'])->toBe(['value' => 100 + 2532, 'from' => '2026-11-18', 'to' => '2026-11-18'])
		->and($metrics['releases']['latest'])->toBe(['value' => 14, 'from' => '2026-11-12', 'to' => '2026-11-18'])
		->and(statsJsonLd($response)['temporalCoverage'])->toBe('2019-12-13/2026-11-18');
});

test('the first weekly sum is the partial week the hub opened in, from its Friday to the Sunday', function (): void {
	fakeStatsApi(statsWholeLifePayload());

	$metrics = collect($this->get('/stats')->assertSuccessful()->inertiaProps('metrics'))->keyBy('key');

	expect(gmdate('l', (int) strtotime('2019-12-13 00:00:00 UTC')))->toBe('Friday')
		->and($metrics['releases']['sparkline'][0])->toBe(['2019-12-14', 3 * 2])
		->and($metrics['removals']['sparkline'][0])->toBe(['2019-12-14', 3 * 1])
		->and($metrics['plugin-updates']['sparkline'][0])->toBe(['2019-12-14', 3 * 12]);
});

test('weekly sums and past week cards count the events of a day that has no install numbers', function (bool $nulls, array $week, array $pastWeek, array $releaseGaps): void {
	$quiet = ['2026-08-02', '2026-08-03', '2026-08-04'];
	$rows = statsDays(
		'2026-07-20',
		17,
		fn (int $index, string $date): array => ['releases' => $date === '2026-08-02' ? 5 : 1, 'plugin_updates' => 2]
			+ ($nulls && in_array($date, $quiet, true) ? statsWithoutInstalls() : []),
		$nulls ? [] : $quiet,
	);

	fakeStatsApi(statsPayload($rows));

	$metrics = collect($this->get('/stats')->assertSuccessful()->inertiaProps('metrics'))->keyBy('key');

	expect($metrics['releases']['sparkline'])->toBe([['2026-07-23', 7], $week])
		->and($metrics['releases']['latest'])->toBe($pastWeek)
		->and($metrics['releases']['gaps'])->toBe($releaseGaps)
		->and($metrics['installs']['gaps'])->toBe([['from' => '2026-08-02', 'to' => '2026-08-04']])
		->and($metrics['installs']['latest'])->toBe(['value' => 2000000, 'from' => '2026-08-05', 'to' => '2026-08-05']);
})->with([
	'every day has a row, install numbers null on three' => [true, ['2026-07-30', 6 + 5], ['value' => 6 + 5, 'from' => '2026-07-30', 'to' => '2026-08-05'], []],
	'the old shape, with no rows for those days' => [false, ['2026-07-30', 6], ['value' => 4, 'from' => '2026-07-30', 'to' => '2026-08-05'], [['from' => '2026-08-02', 'to' => '2026-08-04']]],
]);

test('the description says the hub numbers go back to December 2019 and install numbers to April 2024', function (): void {
	fakeStatsApi(statsWholeLifePayload());

	$response = $this->get('/stats')->assertSuccessful();
	$head = statsHead($response);
	$description = 'How the RuneLite Plugin Hub has changed since December 2019: plugins listed, releases, removals and active developers, plus total and median installs since April 2024.';

	expect($head->evaluate('string(//meta[@name="description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//meta[@property="og:description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//meta[@name="twitter:description"]/@content)'))->toBe($description)
		->and(statsJsonLd($response)['description'])->toBe($description)
		->and($description)->not->toContain('—');
});

test('the page props carry no growth sentence and no count of plugins removed without a date, whatever the file holds', function (): void {
	$rows = [
		statsRow('2025-12-31', ['plugins' => 1326, 'median' => 3622, 'installs' => 23952453]),
		statsRow('2026-10-05', ['plugins' => 2688, 'median' => 760, 'installs' => 29840746]),
	];

	fakeStatsApi(statsPayload($rows, ['undated_removed' => 41]));

	$response = $this->get('/stats')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('Stats')->missing('growth')->missing('undatedRemoved'));

	expect($response->inertiaProps())->not->toHaveKey('growth')
		->and($response->inertiaProps())->not->toHaveKey('undatedRemoved')
		->and(json_encode($response->inertiaProps()))->not->toContain('more than half')
		->and(json_encode($response->inertiaProps()))->not->toContain('median plugin fell');
});

test('the server rendered stats page has the one intro line and the sources paragraph with its three links, and no methods section', function (): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');
	$serverRenders = statsSsrServerAnswers($ssrUrl);
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');
	$rows = [
		statsRow('2025-12-31', ['plugins' => 1326, 'median' => 3622, 'installs' => 23952453]),
		statsRow('2026-10-05', ['plugins' => 2688, 'median' => 760, 'installs' => 29840746]),
	];

	config(['inertia.ssr.throw_on_error' => $serverRenders]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	Http::fake([
		$apiUrl.'/hub/stats' => Http::response(['success' => true, 'data' => statsPayload($rows, ['undated_removed' => 41])]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);

	$response = $this->get('/stats')->assertSuccessful();
	$html = statsHead($response);
	$sources = 'This data is gathered from the RuneLite Plugin Hub repository and RuneLite\'s install counts. '
		.'Old School RuneScape player counts come from osrsplayercount.com and the official Old School RuneScape website.';
	$links = [
		['https://github.com/runelite/plugin-hub', 'RuneLite Plugin Hub repository', '_blank', 'noopener noreferrer'],
		['https://osrsplayercount.com', 'osrsplayercount.com', '_blank', 'noopener noreferrer'],
		['https://oldschool.runescape.com', 'official Old School RuneScape website', '_blank', 'noopener noreferrer'],
	];

	expect($html->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe($serverRenders ? 1 : 0)
		->and(statsTextOf($html, 'stats__lead'))->toBe($serverRenders ? ['Take a look into RuneLite Plugin Hub statistics.'] : [])
		->and(statsTextOf($html, 'stats__sources'))->toBe($serverRenders ? [$sources] : [])
		->and(statsSourceLinks($html))->toBe($serverRenders ? $links : [])
		->and($response->getContent())->not->toContain('How these numbers are made')
		->and($response->getContent())->not->toContain('Take a peek')
		->and($response->getContent())->not->toContain('median plugin fell')
		->and($response->getContent())->not->toContain('more than half');
});

test('the server rendered stats page ends the link bar with about, api and stats, marks stats active, and leaves the footer with no site links', function (): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');
	$serverRenders = statsSsrServerAnswers($ssrUrl);
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	config(['inertia.ssr.throw_on_error' => $serverRenders]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	Http::fake([
		$apiUrl.'/hub/stats' => Http::response(['success' => true, 'data' => statsPayload(statsDays('2026-09-01', 35))]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);

	$html = statsHead($this->get('/stats')->assertSuccessful());
	$endLinks = [['About', '/about'], ['API', '/api'], ['Stats', '/stats']];

	expect($html->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe($serverRenders ? 1 : 0)
		->and(array_slice(statsLinksInside($html, 'app-navigation'), -4))->toBe($serverRenders ? [['Archive', '/archive'], ...$endLinks] : [])
		->and(statsLinksInside($html, 'app-navigation__group--end'))->toBe($serverRenders ? $endLinks : [])
		->and(statsTextOf($html, 'app-navigation__link--active'))->toBe($serverRenders ? ['Stats'] : [])
		->and(array_column(statsLinksInside($html, 'app-footer'), 1))->toBe($serverRenders ? ['https://phyce.dev', 'https://x.com/phyce_'] : []);
});

test('an unavailable stats file is a 503 and is not cached', function (): void {
	$down = true;

	fakeStatsApi(function () use (&$down) {
		return $down
			? Http::response(['success' => false, 'data' => 'Hub stats cache not yet available'], 503)
			: Http::response(['success' => true, 'data' => statsPayload(statsDays('2026-09-01', 35))]);
	});

	$this->get('/stats')->assertServiceUnavailable();

	$down = false;

	$this->get('/stats')
		->assertSuccessful()
		->assertHeader('X-Cache', 'MISS')
		->assertInertia(fn ($page) => $page->component('Stats')->has('metrics', 11));
});

test('an unreachable api is a 503', function (): void {
	fakeStatsApi(Http::failedConnection());

	$this->get('/stats')->assertServiceUnavailable();
});

test('a file the page cannot use is a 503', function (mixed $answer): void {
	fakeStatsApi($answer);

	$this->get('/stats')->assertServiceUnavailable();
})->with([
	'not found' => fn () => Http::response(['success' => false, 'data' => 'Not found'], 404),
	'no rows' => fn () => Http::response(['success' => true, 'data' => statsPayload([])]),
	'no date column' => fn () => Http::response(['success' => true, 'data' => statsPayload(statsDays('2026-09-01', 5), ['columns' => array_slice(statsColumns(), 1)])]),
	'only malformed rows' => fn () => Http::response(['success' => true, 'data' => statsPayload([['yesterday', 1], 'nope'])]),
	'no column the page knows' => fn () => Http::response(['success' => true, 'data' => statsPayload([['2026-10-05', 1]], ['columns' => ['date', 'something_else']])]),
]);

test('the page asks the api for the stats file only and does not carry the plugin list', function (): void {
	withoutSeasonalLinks();
	fakeStatsApi(statsPayload(statsDays('2026-09-01', 35)));

	$this->get('/stats')->assertSuccessful()->assertInertia(fn ($page) => $page->missing('plugins')->missing('dataThrough'));

	expect(statsApiPaths())->toBe(['/hub/stats']);
});
