<?php

use App\Exceptions\RuneliteApiUnavailableException;
use App\Http\Controllers\RewindController;
use App\Http\Controllers\RewindImageController;
use App\Http\Middleware\CacheResponse;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\RewindApi;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class);

const REWIND_TEST_API_TOKEN = 'api-token-for-tests-0123456789abcdef';

function rewindIndex(array $years = [2025, 2024]): array
{
	$entries = [
		2025 => ['year' => 2025, 'from' => '2025-01-01', 'to' => '2025-12-31', 'frozen_at' => '2026-11-15T15:26:07.819Z', 'months' => array_map(fn (int $month): string => sprintf('2025-%02d', $month), range(1, 12))],
		2024 => ['year' => 2024, 'from' => '2024-04-19', 'to' => '2024-12-31', 'frozen_at' => '2026-11-15T15:25:57.995Z', 'months' => array_map(fn (int $month): string => sprintf('2024-%02d', $month), range(4, 12))],
	];

	return ['years' => array_values(array_intersect_key($entries, array_flip($years)))];
}

function rewindPluginCard(string $key, string $title, string $winner, string $display, array $metric, bool $foil = false, array $runnersUp = []): array
{
	return [
		'key' => $key,
		'title' => $title,
		'kind' => 'plugin',
		'foil' => $foil,
		'winner' => ['name' => $winner, 'display' => $display, 'author' => "Author of {$display}", 'released_on' => '2025-02-01'],
		'runners_up' => $runnersUp ?: [
			['name' => "{$key}-second", 'display' => "{$title} Second", 'author' => 'Second Author', 'released_on' => '2024-01-01', 'value' => 200],
			['name' => "{$key}-third", 'display' => "{$title} Third", 'author' => 'Third Author', 'released_on' => '2023-01-01', 'value' => 100],
		],
		'metric' => $metric,
		'series' => [['2025-01-01', 10], ['2025-01-08', 20], ['2025-01-15', 40]],
	];
}

function rewindDeveloperCard(string $key, string $title, string $slug, string $name, array $metric, bool $foil = false): array
{
	return [
		'key' => $key,
		'title' => $title,
		'kind' => 'developer',
		'foil' => $foil,
		'winner' => ['slug' => $slug, 'name' => $name, 'plugins' => 3],
		'runners_up' => [
			['slug' => "{$key}-second", 'name' => "{$title} Second", 'plugins' => 2, 'value' => 20],
			['slug' => "{$key}-third", 'name' => "{$title} Third", 'plugins' => 1, 'value' => 30],
		],
		'metric' => $metric,
		'series' => [['2025-01-01', 1000], ['2025-01-08', 1100], ['2025-01-15', 1300]],
	];
}

function rewindCards(): array
{
	return [
		rewindPluginCard('most-popular-release', 'Most popular release', 'sailing', 'Sailing', ['label' => 'Installs on the last day', 'value' => 313746, 'date' => '2025-12-31', 'released_on' => '2025-11-21'], true),
		rewindPluginCard('fastest-growth', 'Fastest growth', 'port-tasks', 'Port Tasks', ['label' => 'Installs gained in 7 days', 'value' => 248318, 'from' => '2025-11-18', 'to' => '2025-11-25']),
		rewindPluginCard('biggest-comeback', 'Biggest comeback', 'better-teleport-menu', 'Better Teleport Menu', ['label' => 'Installs won back', 'value' => 61928, 'high_month' => ['month' => '2025-01', 'value' => 150504], 'low_month' => ['month' => '2025-02', 'value' => 106386], 'recovery_month' => ['month' => '2025-10', 'value' => 168314]]),
		rewindPluginCard('longest-run', 'Longest run at number one', 'quest-helper', 'Quest Helper', ['label' => 'Weeks in a row at number one', 'value' => 4, 'from' => '2025-07-07', 'to' => '2025-08-03', 'first_week' => '2025-W28', 'last_week' => '2025-W31']),
		rewindPluginCard('most-updated', 'Most updated', 'loot-filters', 'Loot Filters', ['label' => 'Updates published', 'value' => 60, 'installs' => 14087]),
		rewindDeveloperCard('developer-of-the-year', 'Developer of the year', 'llemonduck', 'LlemonDuck', ['label' => 'Rank points, lower is better', 'value' => 8, 'parts' => [
			['key' => 'installs_gained', 'label' => 'Installs gained', 'value' => 367002, 'rank' => 1],
			['key' => 'plugins_released', 'label' => 'Plugins released', 'value' => 2, 'rank' => 5],
			['key' => 'updates_published', 'label' => 'Updates published', 'value' => 55, 'rank' => 2],
		]], true),
		rewindDeveloperCard('most-popular-developer', 'Most popular developer', 'thestonedturtle', 'TheStonedTurtle', ['label' => 'Installs on the last day', 'value' => 856780, 'date' => '2025-12-31'], true),
		rewindDeveloperCard('rising-star', 'Rising star', 'nucleon', 'nucleon', ['label' => 'Installs on the last day', 'value' => 243954, 'date' => '2025-12-31', 'first_release' => '2025-06-30']),
	];
}

function rewindCardsWithShare(mixed $share, string $key = 'biggest-comeback'): array
{
	return array_map(
		fn (array $card): array => $card['key'] === $key ? [...$card, 'metric' => [...$card['metric'], 'share' => $share]] : $card,
		rewindCards(),
	);
}

function rewindCardsWithRunnerUpShares(mixed $second, mixed $third, ?string $key = 'biggest-comeback'): array
{
	return array_map(
		fn (array $card): array => $key === null || $card['key'] === $key ? [...$card, 'runners_up' => array_map(
			fn (array $runnerUp, mixed $share): array => [...$runnerUp, 'share' => $share],
			$card['runners_up'],
			[$second, $third],
		)] : $card,
		rewindCards(),
	);
}

function rewindComeback(TestResponse $response): array
{
	return collect($response->assertSuccessful()->inertiaProps('cards'))->firstWhere('key', 'biggest-comeback');
}

function rewindRemovals(): array
{
	return [
		['name' => 'small-one', 'display' => 'Small One', 'author' => 'A', 'removed_on' => '2025-12-05', 'reason' => 'true', 'group' => 'none', 'group_label' => 'No reason given', 'peak' => 96],
		['name' => 'collection-log', 'display' => 'Collection Log', 'author' => 'evansloan', 'removed_on' => '2025-03-25', 'reason' => 'unmaintained', 'group' => 'unmaintained', 'group_label' => 'Unmaintained', 'peak' => 239402],
		['name' => 'ess-pouch', 'display' => 'Essence Pouch', 'author' => 'B', 'removed_on' => '2025-06-01', 'reason' => 'true', 'group' => 'none', 'group_label' => 'No reason given', 'peak' => 217057],
		['name' => 'toa-puzzle-helper', 'display' => 'ToA Puzzle Helper', 'author' => 'C', 'removed_on' => '2025-05-01', 'reason' => 'owner request', 'group' => 'author', 'group_label' => "Author's request", 'peak' => 101384],
		['name' => 'gpu-experimental', 'display' => 'GPU (experimental)', 'author' => 'Adam', 'removed_on' => '2025-10-01', 'reason' => 'merged', 'group' => 'none', 'group_label' => 'No reason given', 'peak' => 90000],
		['name' => 'zoom', 'display' => 'Zoom', 'author' => 'D', 'removed_on' => '2025-09-01', 'reason' => 'true', 'group' => 'none', 'group_label' => 'No reason given', 'peak' => 80000],
		['name' => 'tiny', 'display' => 'Tiny', 'author' => 'E', 'removed_on' => '2025-08-01', 'reason' => 'true', 'group' => 'none', 'group_label' => 'No reason given', 'peak' => 5],
	];
}

function rewindYearFile(int $year = 2025, array $overrides = []): array
{
	return [
		'year' => $year,
		'from' => "{$year}-01-01",
		'to' => "{$year}-12-31",
		'preview' => false,
		'frozen_at' => '2026-11-15T15:26:07.819Z',
		'algorithm' => 1,
		'numbers' => [
			'plugins_start' => ['date' => "{$year}-01-01", 'value' => 1064],
			'plugins_end' => ['date' => "{$year}-12-31", 'value' => 1326],
			'installs_start' => ['date' => "{$year}-01-01", 'value' => 17609518],
			'installs_end' => ['date' => "{$year}-12-31", 'value' => 23952453],
			'released' => 291,
			'removed' => 52,
			'updates_published' => 2011,
		],
		'cards' => rewindCards(),
		'removals' => rewindRemovals(),
		'updates' => [
			['slug' => 'royal-titans', 'label' => 'Royal Titans', 'kind' => 'boss', 'date' => "{$year}-02-05", 'title' => 'Royal Titans', 'url' => 'https://example.com/royal-titans', 'impact' => ['installs' => ['before' => 1, 'after' => 2, 'change_pct' => 1.0]]],
		],
		'months' => array_map(fn (int $month): array => [
			'month' => sprintf('%d-%02d', $year, $month),
			'released' => 10 + $month,
			'removed' => 2,
			'top_gainer' => ['name' => "gainer-{$month}", 'display' => "Gainer {$month}", 'author' => 'Someone', 'released_on' => '2024-05-17', 'gain' => 3840, 'start' => 33695, 'end' => 37535],
			'updates' => [],
		], range(1, 12)),
		...$overrides,
	];
}

function rewindMonthFile(int $year = 2025, string $month = '03', array $overrides = []): array
{
	return [
		'month' => "{$year}-{$month}",
		'from' => "{$year}-{$month}-01",
		'to' => "{$year}-{$month}-28",
		'year' => $year,
		'preview' => false,
		'numbers' => [
			'plugins_start' => ['date' => "{$year}-{$month}-01", 'value' => 1084],
			'plugins_end' => ['date' => "{$year}-{$month}-28", 'value' => 1101],
			'installs_start' => ['date' => "{$year}-{$month}-01", 'value' => 17377661],
			'installs_end' => ['date' => "{$year}-{$month}-28", 'value' => 18382066],
			'released' => 33,
			'removed' => 1,
			'updates_published' => 5,
		],
		'highlights' => [
			'most_gained' => ['name' => 'gpu-experimental', 'display' => 'GPU (experimental)', 'author' => 'Adam', 'released_on' => '2020-08-17', 'gain' => 38404, 'start' => 6148, 'end' => 44552],
			'fastest_growing' => ['name' => 'wilderness-map-locations', 'display' => 'Wilderness Map Locations', 'author' => 'DapperMickie', 'released_on' => '2025-01-30', 'gain_pct' => 216.6, 'gain' => 2441, 'start' => 1127, 'end' => 3568],
			'biggest_release' => ['name' => 'missed-clues', 'display' => 'Missed Clues', 'author' => 'lalochazia', 'released_on' => "{$year}-{$month}-08", 'installs' => 2859, 'date' => "{$year}-{$month}-28"],
		],
		'releases' => array_map(fn (int $number): array => ['name' => "release-{$number}", 'display' => "Release {$number}", 'author' => 'Releaser', 'date' => "{$year}-{$month}-10"], range(1, 33)),
		'removals' => [
			['name' => 'snowplow', 'display' => 'Snowplow', 'author' => 'Skeldoor,Second , Third', 'date' => "{$year}-{$month}-20", 'reason' => 'prevents mousewheel zoom', 'group' => 'broken', 'group_label' => 'Broken', 'peak' => 103],
		],
		'updates' => [],
		...$overrides,
	];
}

function fakeRewindApi(array $routes = []): void
{
	Http::preventStrayRequests();

	$routes += [
		'rewind' => rewindIndex(),
		'rewind/2025' => rewindYearFile(2025),
		'rewind/2024' => rewindYearFile(2024),
		'rewind/2025/03' => rewindMonthFile(2025, '03'),
		'rewind/2025/01' => rewindMonthFile(2025, '01'),
		'rewind/2025/12' => rewindMonthFile(2025, '12'),
		'developers' => ['developers' => [
			['slug' => 'llemonduck', 'name' => 'LlemonDuck'],
			['slug' => 'thestonedturtle', 'name' => 'TheStonedTurtle'],
		]],
	];

	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	Http::fake(function (ApiRequest $request) use ($routes, $apiUrl) {
		$path = ltrim((string) parse_url($request->url(), PHP_URL_PATH), '/');

		if (! str_starts_with($request->url(), $apiUrl.'/')) {
			return Http::response('not the api', 500);
		}

		if (array_key_exists($path, $routes)) {
			$route = $routes[$path];

			return $route instanceof Closure ? $route($request) : Http::response(['success' => true, 'data' => $route]);
		}

		if (str_starts_with($path, 'rewind')) {
			return Http::response(['success' => false, 'data' => 'No such year in Rewind'], 404);
		}

		return Http::response(['success' => true, 'data' => []]);
	});
}

function rewindHead(TestResponse $response): DOMXPath
{
	$document = new DOMDocument;
	$document->loadHTML($response->getContent(), LIBXML_NOERROR);

	return new DOMXPath($document);
}

function rewindTitles(DOMXPath $head): array
{
	return array_values(array_unique(array_map(
		fn (DOMNode $node): string => $node->textContent,
		iterator_to_array($head->query('//title')),
	)));
}

function rewindMeta(DOMXPath $head, string $attribute, string $name): string
{
	return $head->evaluate("string(//meta[@{$attribute}=\"{$name}\"]/@content)");
}

function rewindJsonLd(DOMXPath $head): array
{
	return json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true) ?? [];
}

function rewindApiRequests(string $path): array
{
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	return collect(Http::recorded())
		->map(fn (array $exchange): ApiRequest => $exchange[0])
		->filter(fn (ApiRequest $request): bool => strtok($request->url(), '?') === "{$apiUrl}/{$path}")
		->values()
		->all();
}

function rewindAuthorized(array $data): Closure
{
	return function (ApiRequest $request) use ($data) {
		parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

		return ($query['authorization'] ?? null) === REWIND_TEST_API_TOKEN
			? Http::response(['success' => true, 'data' => $data])
			: Http::response(['success' => false, 'data' => 'No such year in Rewind'], 404);
	};
}

function rewindNewRulesYear(int $year, array $overrides = []): array
{
	$file = rewindYearFile($year);

	return rewindYearFile($year, [
		'algorithm' => 2,
		'numbers' => [...$file['numbers'], 'developers_end' => ['date' => "{$year}-12-31", 'value' => 925], 'new_developers' => 213],
		...$overrides,
	]);
}

function rewindNewRulesMonth(int $year, string $month, array $overrides = []): array
{
	$file = rewindMonthFile($year, $month);

	return rewindMonthFile($year, $month, [
		'numbers' => [...$file['numbers'], 'new_developers' => 16],
		...$overrides,
	]);
}

function rewindQuery(ApiRequest $request): array
{
	parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

	return $query;
}

function rewindAuthorizedRequests(): array
{
	return collect(Http::recorded())
		->map(fn (array $exchange): ApiRequest => $exchange[0])
		->filter(fn (ApiRequest $request): bool => array_key_exists('authorization', rewindQuery($request)))
		->values()
		->all();
}

function rewindMentions(mixed $value, string $needle): bool
{
	if ($value instanceof Throwable) {
		return str_contains($value->getMessage(), $needle) || rewindMentions($value->getPrevious(), $needle);
	}

	if (is_string($value) || $value instanceof Stringable) {
		return str_contains((string) $value, $needle);
	}

	foreach (is_array($value) ? $value : [] as $item) {
		if (rewindMentions($item, $needle)) {
			return true;
		}
	}

	return false;
}

function rewindCarriesToken(TestResponse $response, string $token = REWIND_TEST_API_TOKEN): bool
{
	$cookies = [];

	foreach ($response->headers->getCookies() as $cookie) {
		$cookies[] = $cookie->getName().'='.$cookie->getValue();

		try {
			$cookies[] = (string) $response->getCookie($cookie->getName())?->getValue();
		} catch (Throwable) {
			continue;
		}
	}

	return str_contains((string) $response->getContent(), $token)
		|| rewindMentions($response->headers->all(), $token)
		|| rewindMentions($cookies, $token);
}

function rewindHomeLink(int $year): array
{
	return ['label' => "Rewind {$year}", 'href' => "/rewind/{$year}"];
}

function rewindInertiaHeaders(): array
{
	return [
		'X-Inertia' => 'true',
		'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
	];
}

function rewindUnlock(?string $token = REWIND_TEST_API_TOKEN): void
{
	config([
		'rewind.unlocked' => true,
		'services.runelite_api.token' => $token,
	]);
}

function fakeClosedRewindApi(array $routes = []): void
{
	fakeRewindApi($routes + [
		'rewind' => ['years' => []],
		'rewind/2024' => rewindAuthorized(rewindNewRulesYear(2024)),
		'rewind/2025' => rewindAuthorized(rewindNewRulesYear(2025)),
		'rewind/2025/01' => rewindAuthorized(rewindNewRulesMonth(2025, '01')),
		'rewind/2025/03' => rewindAuthorized(rewindNewRulesMonth(2025, '03')),
		'rewind/2025/12' => rewindAuthorized(rewindNewRulesMonth(2025, '12')),
		'rewind/2026' => rewindAuthorized(rewindNewRulesYear(2026, [
			'preview' => true,
			'frozen_at' => null,
			'months' => array_slice(rewindYearFile(2026)['months'], 0, 11),
		])),
		'rewind/2026/04' => rewindAuthorized(rewindNewRulesMonth(2026, '04', ['preview' => true])),
	]);
}

beforeEach(function (): void {
	$this->storiesPath = sys_get_temp_dir().'/rewind-stories-'.uniqid();
	File::ensureDirectoryExists($this->storiesPath);
	config(['stories.path' => $this->storiesPath]);
});

afterEach(function (): void {
	File::deleteDirectory($this->storiesPath);
});

test('/rewind redirects to the latest published year', function (): void {
	fakeRewindApi();

	$this->get('/rewind')->assertStatus(302)->assertRedirect(route('rewind.year', ['year' => 2025]));
});

test('/rewind is a 404 when nothing is published', function (): void {
	fakeRewindApi(['rewind' => ['years' => []]]);

	$this->get('/rewind')->assertNotFound();
});

test('before the opening every address is a 404, the homepage has no link and the opening shows within a minute', function (): void {
	$open = false;

	Log::spy();
	fakeRewindApi(['rewind' => function () use (&$open) {
		return $open
			? Http::response(['success' => true, 'data' => rewindIndex()])
			: Http::response(['success' => false, 'data' => 'Not found'], 404);
	}]);

	foreach (['/rewind', '/rewind/2025', '/rewind/2025/03'] as $path) {
		$this->get($path)->assertNotFound();
	}

	expect($this->get('/')->assertSuccessful()->inertiaProps('moreLinks'))->toBe([])
		->and(rewindApiRequests('rewind'))->toHaveCount(1);

	Log::shouldNotHaveReceived('warning', fn (string $message): bool => str_starts_with($message, 'RuneLite API /'));

	$open = true;
	$this->travel(61)->seconds();

	$this->get('/rewind/2025')->assertSuccessful();
	expect($this->get('/')->assertSuccessful()->inertiaProps('moreLinks'))->toBe([rewindHomeLink(2025)]);
});

test('the year page renders with its exact title, description, canonical, share tags and json-ld', function (): void {
	fakeRewindApi();

	$response = $this->get('/rewind/2025')->assertSuccessful();
	$head = rewindHead($response);
	$url = route('rewind.year', ['year' => 2025]);
	$title = 'RuneLite Plugin Hub Rewind 2025 | RuneLite Plugin Stats';
	$description = 'The standout RuneLite plugins and developers of 2025: the most popular release, the fastest growth, the biggest comeback, the developer of the year and more, with the year in numbers.';
	$image = route('og.rewind.year', ['year' => 2025]);

	expect($response->viewData('page')['component'])->toBe('Rewind/Year')
		->and(rewindTitles($head))->toBe([$title])
		->and(rewindMeta($head, 'name', 'description'))->toBe($description)
		->and($head->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe($url)
		->and(rewindMeta($head, 'name', 'robots'))->toBe('index, follow')
		->and(rewindMeta($head, 'property', 'og:url'))->toBe($url)
		->and(rewindMeta($head, 'property', 'og:title'))->toBe($title)
		->and(rewindMeta($head, 'property', 'og:description'))->toBe($description)
		->and(rewindMeta($head, 'property', 'og:image'))->toBe($image)
		->and(rewindMeta($head, 'name', 'twitter:title'))->toBe($title)
		->and(rewindMeta($head, 'name', 'twitter:image'))->toBe($image)
		->and(rewindMeta($head, 'name', 'twitter:card'))->toBe('summary_large_image');

	$jsonLd = rewindJsonLd($head);

	expect($jsonLd['@type'])->toBe('CollectionPage')
		->and($jsonLd['name'])->toBe('RuneLite Plugin Hub Rewind 2025')
		->and($jsonLd['url'])->toBe($url)
		->and($jsonLd['mainEntity']['numberOfItems'])->toBe(8)
		->and($jsonLd['mainEntity']['itemListElement'][0])->toBe([
			'@type' => 'ListItem',
			'position' => 1,
			'name' => 'Most popular release: Sailing',
			'url' => route('plugin.show', ['name' => 'sailing']),
		]);
});

test('the year page keeps the API card order with winners and two runners-up each', function (): void {
	fakeRewindApi();

	$response = $this->get('/rewind/2025')->assertSuccessful();
	$cards = $response->inertiaProps('cards');

	expect(array_column($cards, 'key'))->toBe(array_column(rewindCards(), 'key'))
		->and($cards[0]['winner'])->toBe(['name' => 'sailing', 'display' => 'Sailing', 'author' => 'Author of Sailing', 'released_on' => '2025-02-01', 'removed_on' => null])
		->and(array_column($cards[1]['runners_up'], 'name'))->toBe(['fastest-growth-second', 'fastest-growth-third'])
		->and(array_column($cards[1]['runners_up'], 'value'))->toBe([200, 100])
		->and($cards[5]['winner'])->toBe(['slug' => 'llemonduck', 'name' => 'LlemonDuck', 'plugins' => 3, 'profile' => true])
		->and($response->inertiaProps('year'))->toBe(2025)
		->and($response->inertiaProps('from'))->toBe('2025-01-01')
		->and($response->inertiaProps())->not->toHaveKey('preview')
		->and($response->inertiaProps('marked'))->toBeNull()
		->and($response->inertiaProps('otherYears'))->toBe([2024])
		->and(array_column($response->inertiaProps('months'), 'month'))->toHaveCount(12)
		->and($response->inertiaProps('numbers.released'))->toBe(291)
		->and($response->inertiaProps('numbers.plugins_end'))->toBe(['date' => '2025-12-31', 'value' => 1326])
		->and($response->inertiaProps('numbers'))->not->toHaveKey('installs_start')
		->and($response->inertiaProps('numbers'))->not->toHaveKey('installs_end');
});

test('a developer without a profile is plain text in the props and in the json-ld', function (): void {
	fakeRewindApi();

	$response = $this->get('/rewind/2025')->assertSuccessful();
	$risingStar = collect($response->inertiaProps('cards'))->firstWhere('key', 'rising-star');
	$item = rewindJsonLd(rewindHead($response))['mainEntity']['itemListElement'][7];

	expect($risingStar['winner']['profile'])->toBeFalse()
		->and($risingStar['runners_up'][0]['profile'])->toBeFalse()
		->and($item)->toBe(['@type' => 'ListItem', 'position' => 8, 'name' => 'Rising star: nucleon'])
		->and(rewindJsonLd(rewindHead($response))['mainEntity']['itemListElement'][5]['url'])->toBe(route('developers.show', ['username' => 'llemonduck']));
});

test('developers are plain text when the developer list is down', function (): void {
	fakeRewindApi(['developers' => fn () => Http::response(['success' => false, 'data' => 'down'], 503)]);

	$cards = $this->get('/rewind/2025')->assertSuccessful()->inertiaProps('cards');

	expect(collect($cards)->where('kind', 'developer')->pluck('winner.profile')->unique()->values()->all())->toBe([false]);
});

test('the cards ranked on the last day share one label, whatever the file calls it', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => [
		...rewindCards(),
		rewindPluginCard('instant-classic', 'Instant classic', 'fast-plugin', 'Fast Plugin', ['label' => 'Another label', 'value' => 5000]),
	]])]);

	$labels = collect($this->get('/rewind/2025')->assertSuccessful()->inertiaProps('cards'))->pluck('metric.label', 'key');
	$yearEnd = $labels->only(['most-popular-release', 'instant-classic', 'most-popular-developer', 'rising-star']);

	expect($yearEnd)->toHaveCount(4)
		->and($yearEnd->unique())->toHaveCount(1)
		->and($yearEnd->first())->not->toBe('Another label')
		->and($labels->except($yearEnd->keys()->all()))->not->toContain($yearEnd->first());
});

test('a year with nine cards shows all nine', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => [
		...rewindCards(),
		rewindPluginCard('instant-classic', 'Instant classic', 'fast-plugin', 'Fast Plugin', ['label' => 'Installs on the last day', 'value' => 5000, 'reached_on' => '2025-03-01']),
	]])]);

	$response = $this->get('/rewind/2025')->assertSuccessful();

	expect($response->inertiaProps('cards'))->toHaveCount(9)
		->and($response->inertiaProps('cards.8.key'))->toBe('instant-classic')
		->and($response->inertiaProps('cards.8.metric.reached_on'))->toBe('2025-03-01')
		->and(rewindJsonLd(rewindHead($response))['mainEntity']['numberOfItems'])->toBe(9);
});

test('the comeback card passes its share through when the file has one', function (int|float $share): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithShare($share)])]);

	$metric = rewindComeback($this->get('/rewind/2025'))['metric'];

	expect($metric['share'])->toBe($share)
		->and($metric['value'])->toBe(61928)
		->and($metric['low_month'])->toBe(['month' => '2025-02', 'value' => 106386])
		->and($metric['recovery_month'])->toBe(['month' => '2025-10', 'value' => 168314]);
})->with([
	'a whole number' => [28],
	'one decimal' => [6.3],
	'zero' => [0],
	'a hundred' => [100],
]);

test('the comeback card has no share when the file has none', function (): void {
	fakeRewindApi();

	$metric = rewindComeback($this->get('/rewind/2025'))['metric'];

	expect($metric)->not->toHaveKey('share')
		->and($metric['value'])->toBe(61928)
		->and($metric['high_month'])->toBe(['month' => '2025-01', 'value' => 150504]);
});

test('a share that is not a number from 0 to 100 is dropped', function (mixed $share): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithShare($share)])]);

	$metric = rewindComeback($this->get('/rewind/2025'))['metric'];

	expect($metric)->not->toHaveKey('share')
		->and($metric['value'])->toBe(61928);
})->with([
	'a string' => ['28'],
	'just above 100' => [100.1],
	'far above 100' => [250],
	'below 0' => [-1],
]);

test('no other card gains a share', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithShare(28, 'fastest-growth')])]);

	$cards = collect($this->get('/rewind/2025')->assertSuccessful()->inertiaProps('cards'));

	expect($cards->firstWhere('key', 'fastest-growth')['metric'])->not->toHaveKey('share')
		->and($cards->filter(fn (array $card): bool => array_key_exists('share', $card['metric'])))->toBeEmpty();
});

test('the comeback runners-up pass their own share through when the file has one', function (int|float $second, int|float $third): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithRunnerUpShares($second, $third)])]);

	$comeback = rewindComeback($this->get('/rewind/2025'));

	expect($comeback['runners_up'])->toBe([
		['name' => 'biggest-comeback-second', 'display' => 'Biggest comeback Second', 'author' => 'Second Author', 'released_on' => '2024-01-01', 'removed_on' => null, 'value' => 200, 'share' => $second],
		['name' => 'biggest-comeback-third', 'display' => 'Biggest comeback Third', 'author' => 'Third Author', 'released_on' => '2023-01-01', 'removed_on' => null, 'value' => 100, 'share' => $third],
	])
		->and($comeback['metric'])->not->toHaveKey('share');
})->with([
	'one decimal each' => [16.4, 9.9],
	'whole numbers' => [18, 28],
	'zero and a hundred' => [0, 100],
]);

test('the comeback runners-up have no share when the file has none', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithShare(28)])]);

	$comeback = rewindComeback($this->get('/rewind/2025'));

	expect($comeback['runners_up'])->toHaveCount(2)
		->and($comeback['runners_up'][0])->not->toHaveKey('share')
		->and($comeback['runners_up'][1])->not->toHaveKey('share')
		->and($comeback['runners_up'][0]['value'])->toBe(200)
		->and($comeback['metric']['share'])->toBe(28);
});

test('a runner-up share that is not a number from 0 to 100 is dropped and the runner-up kept', function (mixed $share): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithRunnerUpShares($share, 9.9)])]);

	$runnersUp = rewindComeback($this->get('/rewind/2025'))['runners_up'];

	expect($runnersUp)->toHaveCount(2)
		->and($runnersUp[0])->not->toHaveKey('share')
		->and($runnersUp[0]['value'])->toBe(200)
		->and($runnersUp[1]['share'])->toBe(9.9);
})->with([
	'a string' => ['16.4'],
	'null' => [null],
	'just above 100' => [100.1],
	'below 0' => [-1],
	'a list' => [[16.4]],
]);

test('no other card\'s runners-up gain a share', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithRunnerUpShares(12.5, 7, null)])]);

	$cards = collect($this->get('/rewind/2025')->assertSuccessful()->inertiaProps('cards'));
	$others = $cards->reject(fn (array $card): bool => $card['key'] === 'biggest-comeback');

	expect($cards->firstWhere('key', 'biggest-comeback')['runners_up'])->sequence(
		fn ($runnerUp) => $runnerUp->share->toBe(12.5),
		fn ($runnerUp) => $runnerUp->share->toBe(7),
	)
		->and($others)->toHaveCount(7)
		->and($others->every(fn (array $card): bool => count($card['runners_up']) === 2))->toBeTrue()
		->and($others->flatMap(fn (array $card): array => $card['runners_up'])->filter(fn (array $runnerUp): bool => array_key_exists('share', $runnerUp)))->toBeEmpty();
});

function rewindStatisticNumbers(int $year, array $values): array
{
	$numbers = [
		'plugins_start' => ['date' => "{$year}-01-01", 'value' => 1000],
		'players_avg_start' => ['date' => "{$year}-01-01", 'value' => 100000],
	];

	foreach ($values as $key => $value) {
		$numbers[$key] = in_array($key, ['plugins_end', 'developers_end', 'players_peak', 'players_avg_end'], true)
			? ['date' => "{$year}-12-31", 'value' => $value]
			: $value;
	}

	return $numbers;
}

function fakeRewindChangeYears(array $previous, array $current, array $routes = []): void
{
	fakeRewindApi($routes + [
		'rewind/2024' => rewindYearFile(2024, ['numbers' => rewindStatisticNumbers(2024, $previous)]),
		'rewind/2025' => rewindYearFile(2025, ['numbers' => rewindStatisticNumbers(2025, $current)]),
	]);
}

function rewindStatisticValues2024(): array
{
	return ['plugins_end' => 1060, 'released' => 147, 'removed' => 29, 'updates_published' => 908, 'developers_end' => 734, 'new_developers' => 98, 'players_peak' => 231719, 'players_avg_end' => 107716];
}

function rewindStatisticValues2025(): array
{
	return ['plugins_end' => 1322, 'released' => 291, 'removed' => 32, 'updates_published' => 2011, 'developers_end' => 925, 'new_developers' => 213, 'players_peak' => 257491, 'players_avg_end' => 174084];
}

function rewindVisitChanges(TestResponse $visit): mixed
{
	return json_decode((string) $visit->assertSuccessful()->assertHeader('X-Inertia', 'true')->getContent())->props->changes;
}

function rewindDeveloperParts(): array
{
	return [
		['key' => 'installs_gained', 'label' => 'Installs gained', 'value' => 369255, 'rank' => 1, 'weight' => 2],
		['key' => 'plugins_released', 'label' => 'Plugins released', 'value' => 2, 'rank' => 5, 'weight' => 1],
		['key' => 'updates_published', 'label' => 'Updates published', 'value' => 55, 'rank' => 2, 'weight' => 1],
	];
}

function rewindCardsWithDeveloperParts(array $parts): array
{
	return array_map(
		fn (array $card): array => $card['key'] === 'developer-of-the-year' ? [...$card, 'metric' => ['label' => 'Rank points, lower is better', 'value' => 9, 'parts' => $parts]] : $card,
		rewindCards(),
	);
}

function rewindCardsWithComebackMetric(array $metric): array
{
	return array_map(
		fn (array $card): array => $card['key'] === 'biggest-comeback' ? [...$card, 'metric' => $metric] : $card,
		rewindCards(),
	);
}

function rewindComebackMonths(): array
{
	return [
		'label' => 'Installs won back',
		'value' => 1322,
		'high_month' => ['month' => '2025-08', 'value' => 6334],
		'low_month' => ['month' => '2025-10', 'value' => 5012],
		'recovery_month' => ['month' => '2025-12', 'value' => 7330],
		'share' => 20.9,
	];
}

test('the year page gives the change on the year before for each of the eight numbers', function (): void {
	fakeRewindChangeYears(
		[...rewindStatisticValues2024(), 'released' => 8, 'removed' => 8, 'players_avg_end' => 174084],
		[...rewindStatisticValues2025(), 'released' => 9, 'removed' => 7, 'players_avg_end' => 113040],
	);

	$expected = [
		'plugins_end' => ['by' => 262, 'percent' => 25],
		'released' => ['by' => 1, 'percent' => 13],
		'removed' => ['by' => -1, 'percent' => -13],
		'updates_published' => ['by' => 1103, 'percent' => 121],
		'developers_end' => ['by' => 191, 'percent' => 26],
		'new_developers' => ['by' => 115, 'percent' => 117],
		'players_peak' => ['by' => 25772, 'percent' => 11],
		'players_avg_end' => ['by' => -61044, 'percent' => -35],
	];

	$response = $this->get('/rewind/2025')->assertSuccessful();

	expect($response->inertiaProps('changes'))->toBe($expected)
		->and((array) rewindVisitChanges($this->get('/rewind/2025', rewindInertiaHeaders())))->toHaveCount(8)
		->and($response->inertiaProps('numbers.plugins_end'))->toBe(['date' => '2025-12-31', 'value' => 1322])
		->and($response->inertiaProps('numbers.released'))->toBe(9);
});

test('a change is left out when the number stayed the same or one year lacks it, and has no percentage after a 0', function (): void {
	$previous = rewindStatisticValues2024();
	$current = rewindStatisticValues2025();
	unset($previous['developers_end'], $current['players_peak']);

	fakeRewindChangeYears(
		[...$previous, 'new_developers' => 0, 'removed' => 32],
		[...$current, 'released' => '291'],
	);

	expect($this->get('/rewind/2025')->assertSuccessful()->inertiaProps('changes'))->toBe([
		'plugins_end' => ['by' => 262, 'percent' => 25],
		'updates_published' => ['by' => 1103, 'percent' => 121],
		'new_developers' => ['by' => 213, 'percent' => null],
		'players_avg_end' => ['by' => 66368, 'percent' => 62],
	]);
});

test('the changes are an empty object when there is no year before to compare with', function (string $path, array $routes): void {
	fakeRewindChangeYears(rewindStatisticValues2024(), rewindStatisticValues2025(), $routes);

	$response = $this->get($path)->assertSuccessful();

	expect($response->inertiaProps('changes'))->toBe([])
		->and(rewindVisitChanges($this->get($path, rewindInertiaHeaders())))->toEqual(new stdClass)
		->and($response->inertiaProps('numbers.plugins_end.value'))->toBeInt()
		->and($response->inertiaProps('cards'))->toHaveCount(8);
})->with([
	'the first year' => ['/rewind/2024', []],
	'the year before is not in the index' => ['/rewind/2025', ['rewind' => rewindIndex([2025])]],
	'the file of the year before is a 404' => ['/rewind/2025', ['rewind/2024' => fn () => Http::response(['success' => false, 'data' => 'No such year in Rewind'], 404)]],
	'the api fails for the year before' => ['/rewind/2025', ['rewind/2024' => fn () => Http::response(['success' => false, 'data' => 'down'], 503)]],
	'the api cannot be reached for the year before' => ['/rewind/2025', ['rewind/2024' => fn () => Http::failedConnection()]],
]);

test('the developer of the year shows the installs gained and no rank points', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithDeveloperParts(rewindDeveloperParts())])]);

	$response = $this->get('/rewind/2025')->assertSuccessful();
	$visit = $this->get('/rewind/2025', rewindInertiaHeaders())->assertSuccessful();
	$cards = collect($response->inertiaProps('cards'));
	$card = $cards->firstWhere('key', 'developer-of-the-year');

	expect($card['metric'])->toBe([
		'label' => 'Installs gained',
		'value' => 369255,
		'parts' => [
			['key' => 'installs_gained', 'label' => 'Installs gained', 'value' => 369255, 'rank' => 1],
			['key' => 'plugins_released', 'label' => 'Plugins released', 'value' => 2, 'rank' => 5],
			['key' => 'updates_published', 'label' => 'Updates published', 'value' => 55, 'rank' => 2],
		],
	])
		->and($card['runners_up'])->toBe([
			['slug' => 'developer-of-the-year-second', 'name' => 'Developer of the year Second', 'plugins' => 2, 'profile' => false],
			['slug' => 'developer-of-the-year-third', 'name' => 'Developer of the year Third', 'plugins' => 1, 'profile' => false],
		])
		->and(array_column($cards->firstWhere('key', 'most-popular-developer')['runners_up'], 'value'))->toBe([20, 30])
		->and($response->getContent())->not->toContain('Rank points')
		->and($response->getContent())->not->toContain('lowest total')
		->and($visit->getContent())->not->toContain('Rank points')
		->and($visit->getContent())->not->toContain('lowest total');
});

test('the share tags of the developer of the year give the installs gained', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithDeveloperParts(rewindDeveloperParts())])]);

	$response = $this->get('/rewind/2025?card=developer-of-the-year')->assertSuccessful();
	$head = rewindHead($response);
	$description = 'Developer of the year in the RuneLite Plugin Hub Rewind 2025: LlemonDuck, 369,255 installs gained.';

	expect($response->inertiaProps('marked'))->toBe('developer-of-the-year')
		->and(rewindMeta($head, 'property', 'og:title'))->toBe('Developer of the year: LlemonDuck | RuneLite Plugin Hub Rewind 2025')
		->and(rewindMeta($head, 'property', 'og:description'))->toBe($description)
		->and(rewindMeta($head, 'name', 'twitter:description'))->toBe($description)
		->and(rewindMeta($head, 'property', 'og:image'))->toBe(route('og.rewind.card', ['year' => 2025, 'card' => 'developer-of-the-year']))
		->and($response->getContent())->not->toContain('Rank points');
});

test('a developer of the year without its installs gained is left out', function (array $parts): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithDeveloperParts($parts)])]);

	$response = $this->get('/rewind/2025?card=developer-of-the-year')->assertSuccessful();

	expect(array_column($response->inertiaProps('cards'), 'key'))->not->toContain('developer-of-the-year')
		->and($response->inertiaProps('cards'))->toHaveCount(7)
		->and($response->inertiaProps('deck'))->not->toContain('developer-of-the-year')
		->and($response->inertiaProps('marked'))->toBeNull()
		->and(rewindMeta(rewindHead($response), 'property', 'og:image'))->toBe(route('og.rewind.year', ['year' => 2025]))
		->and(rewindJsonLd(rewindHead($response))['mainEntity']['numberOfItems'])->toBe(7);
})->with([
	'no installs part' => [array_slice(rewindDeveloperParts(), 1)],
	'an installs part without a whole number' => [[[...rewindDeveloperParts()[0], 'value' => '369255'], ...array_slice(rewindDeveloperParts(), 1)]],
	'an installs part without its key' => [[array_diff_key(rewindDeveloperParts()[0], ['key' => true]), ...array_slice(rewindDeveloperParts(), 1)]],
	'no parts' => [[]],
]);

function rewindPluginOfTheYear(array $metric = [], string $winner = 'loot-filters', string $display = 'Loot Filters'): array
{
	return rewindPluginCard('plugin-of-the-year', 'Plugin of the year', $winner, $display, ['label' => 'Score', 'value' => 143176, 'installs' => 99540, 'gained' => 99539, 'updates' => 8, 'kept' => 86.3, ...$metric], true);
}

function rewindCardsWithPluginOfTheYear(array $pluginOfTheYear): array
{
	$cards = rewindCards();
	array_splice($cards, 5, 0, [$pluginOfTheYear]);

	return $cards;
}

test('the plugin of the year shows the installs gained and no score', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithPluginOfTheYear(rewindPluginOfTheYear())])]);

	$response = $this->get('/rewind/2025')->assertSuccessful();
	$visit = $this->get('/rewind/2025', rewindInertiaHeaders())->assertSuccessful();
	$cards = collect($response->inertiaProps('cards'));
	$card = $cards->firstWhere('key', 'plugin-of-the-year');

	expect($card['metric'])->toBe(['label' => 'Installs gained', 'value' => 99539, 'installs' => 99540, 'updates' => 8, 'kept' => 86.3])
		->and($card['foil'])->toBeTrue()
		->and($card['winner']['name'])->toBe('loot-filters')
		->and($card['runners_up'])->toBe([
			['name' => 'plugin-of-the-year-second', 'display' => 'Plugin of the year Second', 'author' => 'Second Author', 'released_on' => '2024-01-01', 'removed_on' => null],
			['name' => 'plugin-of-the-year-third', 'display' => 'Plugin of the year Third', 'author' => 'Third Author', 'released_on' => '2023-01-01', 'removed_on' => null],
		])
		->and($response->getContent())->not->toContain('143176')
		->and($visit->getContent())->not->toContain('143176');
});

test('the plugin of the year keeps its place before the developer of the year in a deck of twelve', function (): void {
	$cards = [
		...rewindCardsWithPluginOfTheYear(rewindPluginOfTheYear()),
		rewindPluginCard('instant-classic', 'Instant classic', 'fast-plugin', 'Fast Plugin', ['label' => 'Installs on the last day', 'value' => 5000]),
	];

	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => $cards])]);

	$response = $this->get('/rewind/2025')->assertSuccessful();

	expect($response->inertiaProps('deck'))->toBe([
		'most-popular-release',
		'year-in-numbers',
		'fastest-growth',
		'biggest-comeback',
		'longest-run',
		'most-updated',
		'plugin-of-the-year',
		'developer-of-the-year',
		'most-popular-developer',
		'rising-star',
		'instant-classic',
		'notable-removals',
	]);
});

test('a malformed number of updates or share kept is dropped and the plugin of the year kept', function (array $metric, array $shown): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithPluginOfTheYear(rewindPluginOfTheYear($metric))])]);

	$card = collect($this->get('/rewind/2025')->assertSuccessful()->inertiaProps('cards'))->firstWhere('key', 'plugin-of-the-year');

	expect($card['metric'])->toBe(['label' => 'Installs gained', 'value' => 99539, 'installs' => 99540, ...$shown]);
})->with([
	'updates as text' => [['updates' => '8'], ['kept' => 86.3]],
	'updates below zero' => [['updates' => -1], ['kept' => 86.3]],
	'updates with a decimal' => [['updates' => 1.5], ['kept' => 86.3]],
	'no updates' => [['updates' => 0], ['updates' => 0, 'kept' => 86.3]],
	'everything kept' => [['kept' => 100], ['updates' => 8, 'kept' => 100]],
	'more than everything kept' => [['kept' => 100.1], ['updates' => 8]],
	'less than nothing kept' => [['kept' => -1], ['updates' => 8]],
	'share kept missing' => [['kept' => null], ['updates' => 8]],
]);

test('no other card gains updates or a share kept', function (): void {
	$cards = array_map(
		fn (array $card): array => [...$card, 'metric' => [...$card['metric'], 'gained' => 7, 'updates' => 8, 'kept' => 86.3]],
		rewindCards(),
	);

	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => $cards])]);

	$metrics = array_column($this->get('/rewind/2025')->assertSuccessful()->inertiaProps('cards'), 'metric');

	expect($metrics)->toHaveCount(8)
		->and(array_intersect(array_keys(array_merge(...$metrics)), ['gained', 'updates', 'kept']))->toBe([]);
});

test('?card=plugin-of-the-year marks it and its share tags give the installs gained', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithPluginOfTheYear(rewindPluginOfTheYear())])]);

	$response = $this->get('/rewind/2025?card=plugin-of-the-year')->assertSuccessful();
	$head = rewindHead($response);
	$description = 'Plugin of the year in the RuneLite Plugin Hub Rewind 2025: Loot Filters, 99,539 installs gained.';

	expect($response->inertiaProps('marked'))->toBe('plugin-of-the-year')
		->and(rewindMeta($head, 'property', 'og:title'))->toBe('Plugin of the year: Loot Filters | RuneLite Plugin Hub Rewind 2025')
		->and(rewindMeta($head, 'property', 'og:description'))->toBe($description)
		->and(rewindMeta($head, 'name', 'twitter:description'))->toBe($description)
		->and(rewindMeta($head, 'property', 'og:image'))->toBe(route('og.rewind.card', ['year' => 2025, 'card' => 'plugin-of-the-year']))
		->and($response->getContent())->not->toContain('143,176');
});

test('a plugin of the year without a whole number of installs gained is left out', function (mixed $gained): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithPluginOfTheYear(rewindPluginOfTheYear(['gained' => $gained]))])]);

	$response = $this->get('/rewind/2025?card=plugin-of-the-year')->assertSuccessful();

	expect(array_column($response->inertiaProps('cards'), 'key'))->toBe(array_column(rewindCards(), 'key'))
		->and($response->inertiaProps('deck'))->not->toContain('plugin-of-the-year')
		->and($response->inertiaProps('marked'))->toBeNull()
		->and(rewindMeta(rewindHead($response), 'property', 'og:image'))->toBe(route('og.rewind.year', ['year' => 2025]))
		->and(rewindJsonLd(rewindHead($response))['mainEntity']['numberOfItems'])->toBe(8);
})->with(['missing' => [null], 'text' => ['99539'], 'a decimal' => [99539.5]]);

test('one plugin and one developer can win several cards and each card is shown', function (): void {
	$repeated = ['name' => 'sailing', 'display' => 'Sailing', 'author' => 'Author of Sailing', 'released_on' => '2025-02-01', 'value' => 60000];
	$cards = array_map(fn (array $card): array => match ($card['key']) {
		'fastest-growth' => [...$card, 'winner' => $repeated],
		'biggest-comeback' => [...$card, 'runners_up' => [$repeated, $card['runners_up'][1]]],
		'most-popular-developer' => [...$card, 'winner' => ['slug' => 'llemonduck', 'name' => 'LlemonDuck', 'plugins' => 3]],
		default => $card,
	}, rewindCardsWithPluginOfTheYear(rewindPluginOfTheYear([], 'sailing', 'Sailing')));

	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => $cards])]);

	$response = $this->get('/rewind/2025')->assertSuccessful();
	$shown = collect($response->inertiaProps('cards'));
	$items = collect(rewindJsonLd(rewindHead($response))['mainEntity']['itemListElement']);

	expect($shown->pluck('key')->all())->toBe(array_column($cards, 'key'))
		->and($shown->where('winner.name', 'sailing')->pluck('key')->all())->toBe(['most-popular-release', 'fastest-growth', 'plugin-of-the-year'])
		->and($shown->where('winner.slug', 'llemonduck')->pluck('key')->all())->toBe(['developer-of-the-year', 'most-popular-developer'])
		->and($shown->firstWhere('key', 'biggest-comeback')['runners_up'][0]['name'])->toBe('sailing')
		->and($response->inertiaProps('deck'))->toHaveCount(11)
		->and($items->pluck('position')->all())->toBe(range(1, 9))
		->and($items->where('url', route('plugin.show', ['name' => 'sailing']))->pluck('name')->all())->toBe(['Most popular release: Sailing', 'Fastest growth: Sailing', 'Plugin of the year: Sailing']);
});

test('the comeback card passes its three months and its share through and drops the old points', function (): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithComebackMetric([
		...rewindComebackMonths(),
		'high' => ['date' => '2025-08-01', 'value' => 6334],
		'low' => ['date' => '2025-10-04', 'value' => 5012],
		'recovery' => ['date' => '2025-12-20', 'value' => 7330],
	])])]);

	expect(Arr::except(rewindComeback($this->get('/rewind/2025'))['metric'], 'label'))->toBe(Arr::except(rewindComebackMonths(), 'label'));
});

test('a malformed comeback month is dropped and the rest of the card kept', function (string $field, mixed $month): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => rewindCardsWithComebackMetric([...rewindComebackMonths(), $field => $month])])]);

	$metric = rewindComeback($this->get('/rewind/2025'))['metric'];

	expect($metric)->not->toHaveKey($field)
		->and(array_keys($metric))->toBe(array_values(array_diff(array_keys(rewindComebackMonths()), [$field])))
		->and($metric['value'])->toBe(1322)
		->and($metric['share'])->toBe(20.9);
})->with([
	'a thirteenth month' => ['low_month', ['month' => '2025-13', 'value' => 5012]],
	'a month without its leading zero' => ['high_month', ['month' => '2025-8', 'value' => 6334]],
	'a day instead of a month' => ['recovery_month', ['month' => '2025-12-01', 'value' => 7330]],
	'a month that is not a string' => ['low_month', ['month' => 202510, 'value' => 5012]],
	'a value with a fraction' => ['high_month', ['month' => '2025-08', 'value' => 6334.5]],
	'a value as a string' => ['recovery_month', ['month' => '2025-12', 'value' => '7330']],
	'no value' => ['low_month', ['month' => '2025-10']],
	'not an object' => ['high_month', '2025-08'],
]);

test('?card marks a known card and gives it its own share tags while the title and canonical stay the year\'s', function (): void {
	fakeRewindApi();

	$response = $this->get('/rewind/2025?card=fastest-growth')->assertSuccessful();
	$head = rewindHead($response);
	$shareTitle = 'Fastest growth: Port Tasks | RuneLite Plugin Hub Rewind 2025';
	$shareDescription = 'Fastest growth in the RuneLite Plugin Hub Rewind 2025: Port Tasks, 248,318 installs gained in 7 days.';
	$image = route('og.rewind.card', ['year' => 2025, 'card' => 'fastest-growth']);

	expect($response->inertiaProps('marked'))->toBe('fastest-growth')
		->and(rewindTitles($head))->toBe(['RuneLite Plugin Hub Rewind 2025 | RuneLite Plugin Stats'])
		->and($head->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe(route('rewind.year', ['year' => 2025]))
		->and(rewindMeta($head, 'property', 'og:title'))->toBe($shareTitle)
		->and(rewindMeta($head, 'name', 'twitter:title'))->toBe($shareTitle)
		->and(rewindMeta($head, 'property', 'og:description'))->toBe($shareDescription)
		->and(rewindMeta($head, 'name', 'twitter:description'))->toBe($shareDescription)
		->and(rewindMeta($head, 'property', 'og:image'))->toBe($image)
		->and(rewindMeta($head, 'name', 'twitter:image'))->toBe($image)
		->and(rewindMeta($head, 'property', 'og:url'))->toBe(route('rewind.year', ['year' => 2025, 'card' => 'fastest-growth']));
});

test('an unknown ?card is ignored', function (): void {
	fakeRewindApi();

	$response = $this->get('/rewind/2025?card=not-a-card')->assertSuccessful();
	$head = rewindHead($response);

	expect($response->inertiaProps('marked'))->toBeNull()
		->and(rewindMeta($head, 'property', 'og:title'))->toBe('RuneLite Plugin Hub Rewind 2025 | RuneLite Plugin Stats')
		->and(rewindMeta($head, 'property', 'og:image'))->toBe(route('og.rewind.year', ['year' => 2025]));
});

test('?card can mark the numbers and removals sections without changing the share tags', function (string $key): void {
	fakeRewindApi();

	$response = $this->get("/rewind/2025?card={$key}")->assertSuccessful();

	expect($response->inertiaProps('marked'))->toBe($key)
		->and(rewindMeta(rewindHead($response), 'property', 'og:image'))->toBe(route('og.rewind.year', ['year' => 2025]));
})->with(['year-in-numbers', 'notable-removals']);

test('the deck is the most popular release, the year in numbers, the other cards in order and the notable removals', function (): void {
	$cards = [...array_slice(rewindCards(), 1), rewindCards()[0]];

	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => $cards])]);

	$response = $this->get('/rewind/2025')->assertSuccessful();

	expect($response->inertiaProps('deck'))->toBe(['most-popular-release', 'year-in-numbers', ...array_column(array_slice(rewindCards(), 1), 'key'), 'notable-removals'])
		->and($response->inertiaProps('deck'))->toHaveCount(10);
});

test('a year without a most popular release starts its deck with the year in numbers', function (): void {
	$cards = array_slice(rewindCards(), 1);

	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, ['cards' => $cards])]);

	$deck = $this->get('/rewind/2025')->assertSuccessful()->inertiaProps('deck');

	expect($deck)->toBe(['year-in-numbers', ...array_column($cards, 'key'), 'notable-removals']);
});

test('a year without stats or removals deals only its cards and cannot mark the missing sections', function (string $key): void {
	fakeRewindApi(['rewind/2025' => rewindYearFile(2025, [
		'numbers' => [
			'plugins_start' => ['date' => '2025-01-01', 'value' => 1064],
			'installs_start' => ['date' => '2025-01-01', 'value' => 17609518],
			'installs_end' => ['date' => '2025-12-31', 'value' => 23952453],
		],
		'removals' => [],
	])]);

	$response = $this->get("/rewind/2025?card={$key}")->assertSuccessful();

	expect($response->inertiaProps('deck'))->toBe(array_column(rewindCards(), 'key'))
		->and($response->inertiaProps('marked'))->toBeNull();
})->with(['year-in-numbers', 'notable-removals']);

test('malformed and unpublished years are 404', function (string $path): void {
	fakeRewindApi();

	$this->get($path)->assertNotFound();
})->with(['/rewind/25', '/rewind/abcd', '/rewind/20255', '/rewind/2023', '/rewind/2026', '/rewind/2025/13', '/rewind/2025/3', '/rewind/2025/00', '/rewind/2024/03']);

test('a published year whose file is missing or marked as a preview is a 404', function (array $routes): void {
	fakeRewindApi($routes);

	$this->get('/rewind/2025')->assertNotFound();
})->with([
	'missing file' => [['rewind/2025' => fn () => Http::response(['success' => false, 'data' => 'No such year in Rewind'], 404)]],
	'preview file' => [['rewind/2025' => rewindYearFile(2025, ['preview' => true])]],
	'another year' => [['rewind/2025' => rewindYearFile(2024)]],
]);

test('the month page renders its title, highlights, lists and neighbours', function (): void {
	fakeRewindApi();

	$response = $this->get('/rewind/2025/03')->assertSuccessful();
	$head = rewindHead($response);
	$url = route('rewind.month', ['year' => 2025, 'month' => '03']);
	$title = 'March 2025 on the RuneLite Plugin Hub | RuneLite Plugin Stats';
	$description = "What happened on the RuneLite Plugin Hub in March 2025: the plugins that gained the most installs, the biggest new release, every release and removal, and the month's Old School RuneScape updates.";

	expect($response->viewData('page')['component'])->toBe('Rewind/Month')
		->and(rewindTitles($head))->toBe([$title])
		->and(rewindMeta($head, 'name', 'description'))->toBe($description)
		->and($head->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe($url)
		->and(rewindMeta($head, 'name', 'robots'))->toBe('index, follow')
		->and(rewindMeta($head, 'property', 'og:image'))->toBe(route('og.rewind.year', ['year' => 2025]))
		->and(rewindJsonLd($head)['@type'])->toBe('CollectionPage')
		->and(rewindJsonLd($head)['name'])->toBe('March 2025 on the RuneLite Plugin Hub')
		->and($response->inertiaProps('month'))->toBe('2025-03')
		->and($response->inertiaProps('highlights.most_gained.name'))->toBe('gpu-experimental')
		->and($response->inertiaProps('highlights.most_gained.gain'))->toBe(38404)
		->and($response->inertiaProps('highlights.fastest_growing.gain_pct'))->toBe(216.6)
		->and($response->inertiaProps('highlights.biggest_release.installs'))->toBe(2859)
		->and($response->inertiaProps('releases'))->toHaveCount(33)
		->and($response->inertiaProps('removals.0'))->toBe(['name' => 'snowplow', 'display' => 'Snowplow', 'author' => 'Skeldoor, Second, Third', 'date' => '2025-03-20', 'reason' => 'Prevents mousewheel zoom', 'peak' => 103])
		->and($response->inertiaProps('previous'))->toBe('2025-02')
		->and($response->inertiaProps('next'))->toBe('2025-04')
		->and($response->inertiaProps('numbers'))->not->toHaveKey('updates_published');
});

test('a month update keeps the typical plugin of its impact', function (): void {
	$impact = [
		'players' => ['before' => 141338, 'after' => 161969, 'change_pct' => 14.6, 'basis' => 'samples'],
		'installs' => ['before' => 25131665, 'after' => 27049987, 'change_pct' => 7.6],
		'typical' => ['change_pct' => 6.4, 'grew_pct' => 98.4, 'plugins' => 955],
	];

	fakeRewindApi(['rewind/2025/03' => rewindMonthFile(2025, '03', [
		'updates' => [['slug' => 'sailing', 'label' => 'Sailing', 'kind' => 'skill', 'date' => '2025-03-19', 'title' => 'Sailing Is Here', 'url' => 'https://example.com/sailing', 'impact' => $impact]],
	])]);

	$response = $this->get('/rewind/2025/03')->assertSuccessful();

	expect($response->inertiaProps('updates.0.impact'))->toBe($impact)
		->and($response->inertiaProps('updates.0.impact.typical'))->toBe(['change_pct' => 6.4, 'grew_pct' => 98.4, 'plugins' => 955]);
});

test('month neighbours cross years and stop at the ends', function (): void {
	fakeRewindApi();

	expect($this->get('/rewind/2025/01')->assertSuccessful()->inertiaProps('previous'))->toBe('2024-12')
		->and($this->get('/rewind/2025/12')->assertSuccessful()->inertiaProps('next'))->toBeNull();
});

test('notable removals are the five biggest by peak when no removed plugin has a story', function (): void {
	fakeRewindApi();

	$removals = $this->get('/rewind/2025')->assertSuccessful()->inertiaProps('removals');

	expect($removals['count'])->toBe(7)
		->and($removals['by'])->toBe('peak')
		->and(array_column($removals['entries'], 'name'))->toBe(['collection-log', 'ess-pouch', 'toa-puzzle-helper', 'gpu-experimental', 'zoom'])
		->and($removals['entries'][0]['peak'])->toBe(239402)
		->and($removals['entries'][0]['removed_on'])->toBe('2025-03-25');
});

test('notable removals are the removed plugins with a story when there are any', function (): void {
	File::put("{$this->storiesPath}/tiny.md", implode("\n", [
		'---',
		'title: Why Tiny was removed',
		'summary: Tiny broke the client.',
		'source: Plugin Hub pull request | https://github.com/runelite/plugin-hub/pull/1',
		'---',
		'Body.',
		'',
	]));
	Cache::flush();
	fakeRewindApi();

	$removals = $this->get('/rewind/2025')->assertSuccessful()->inertiaProps('removals');

	expect($removals)->toBe([
		'count' => 7,
		'by' => 'story',
		'entries' => [[
			'name' => 'tiny',
			'display' => 'Tiny',
			'removed_on' => '2025-08-01',
			'story' => ['title' => 'Why Tiny was removed', 'summary' => 'Tiny broke the client.'],
		]],
	]);
});

test('new developers reach the year and month props when the files have them', function (): void {
	rewindUnlock();
	fakeClosedRewindApi();

	$year = $this->get('/rewind/2025')->assertSuccessful();
	$month = $this->get('/rewind/2025/03')->assertSuccessful();

	expect($year->inertiaProps('numbers.new_developers'))->toBe(213)
		->and($year->inertiaProps('numbers.developers_end'))->toBe(['date' => '2025-12-31', 'value' => 925])
		->and($month->inertiaProps('numbers.new_developers'))->toBe(16);
});

test('new developers are left out when the files have none', function (): void {
	fakeRewindApi();

	expect($this->get('/rewind/2025')->assertSuccessful()->inertiaProps('numbers'))->not->toHaveKey('new_developers')
		->and($this->get('/rewind/2025/03')->assertSuccessful()->inertiaProps('numbers'))->not->toHaveKey('new_developers');
});

test('new developers on the public pages pass through the presenter', function (): void {
	fakeRewindApi([
		'rewind/2025' => rewindNewRulesYear(2025),
		'rewind/2025/03' => rewindNewRulesMonth(2025, '03'),
	]);

	$month = $this->get('/rewind/2025/03')->assertSuccessful();

	expect($this->get('/rewind/2025')->assertSuccessful()->inertiaProps('numbers.new_developers'))->toBe(213)
		->and($month->inertiaProps('numbers.new_developers'))->toBe(16)
		->and($month->inertiaProps())->not->toHaveKey('preview');
});

test('the rewind routes are registered ahead of the catch-alls', function (string $path, string $name): void {
	expect(Route::getRoutes()->match(Request::create($path))->getName())->toBe($name);
})->with([
	['/rewind', 'rewind.index'],
	['/rewind/2025', 'rewind.year'],
	['/rewind/2025/03', 'rewind.month'],
	['/og/rewind/2025.png', 'og.rewind.year'],
	['/og/rewind/2025/fastest-growth.png', 'og.rewind.card'],
]);

test('the sitemap lists every published year and month', function (): void {
	fakeRewindApi(['plugins' => [[
		'id' => 1, 'name' => 'quest-helper', 'display' => 'Quest Helper', 'author' => 'Z', 'description' => 'd', 'tags' => 'quests', 'warning' => '',
		'updated_on' => '2024-06-01T00:00:00.000Z', 'all_time_high' => 300, 'current_installs' => 100,
	]]]);

	$xml = simplexml_load_string($this->get('/sitemap.xml')->assertSuccessful()->getContent());
	$entries = [];

	foreach ($xml->url as $url) {
		$entries[(string) $url->loc] = [(string) $url->changefreq, (string) $url->priority];
	}

	expect($entries[route('rewind.year', ['year' => 2025])])->toBe(['yearly', '0.7'])
		->and($entries[route('rewind.year', ['year' => 2024])])->toBe(['yearly', '0.7'])
		->and($entries[route('rewind.month', ['year' => 2025, 'month' => '03'])])->toBe(['yearly', '0.4'])
		->and($entries[route('rewind.month', ['year' => 2024, 'month' => '04'])])->toBe(['yearly', '0.4'])
		->and(collect(array_keys($entries))->filter(fn (string $loc): bool => str_contains($loc, '/rewind/'))->count())->toBe(2 + 12 + 9)
		->and(collect(array_keys($entries))->filter(fn (string $loc): bool => str_contains($loc, 'preview') || str_contains($loc, '/rewind/2024/03')))->toBeEmpty();
});

test('the sitemap still renders when the rewind index is down', function (): void {
	fakeRewindApi([
		'plugins' => [['id' => 1, 'name' => 'quest-helper', 'display' => 'Quest Helper', 'updated_on' => '2024-06-01T00:00:00.000Z']],
		'rewind' => fn () => Http::response(['success' => false, 'data' => 'down'], 503),
	]);

	$content = $this->get('/sitemap.xml')->assertSuccessful()->getContent();

	expect($content)->toContain(route('plugin.show', ['name' => 'quest-helper']))
		->and($content)->not->toContain('/rewind/');
});

test('the homepage links to the latest year', function (): void {
	fakeRewindApi();

	expect($this->get('/')->assertSuccessful()->inertiaProps('moreLinks'))->toBe([rewindHomeLink(2025)]);
});

test('the homepage reads only its own feed and the rewind index and carries the rewind link', function (): void {
	fakeRewindApi();

	$page = $this->get('/')->assertSuccessful()->viewData('page');
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');
	$paths = collect(Http::recorded())
		->filter(fn (array $exchange): bool => str_starts_with($exchange[0]->url(), $apiUrl.'/'))
		->map(fn (array $exchange): string => (string) parse_url($exchange[0]->url(), PHP_URL_PATH))
		->values()
		->all();

	expect($page['props'])->not->toHaveKey('plugins')
		->and($page)->not->toHaveKey('deferredProps')
		->and($page['props']['moreLinks'])->toBe([rewindHomeLink(2025)])
		->and($paths)->toBe(['/home', '/rewind']);
});

test('the rewind addresses are answered by the rewind routes in the web group, ahead of the catch-all', function (string $path, string $name, string $action): void {
	$route = Route::getRoutes()->match(Request::create($path));

	expect($route->getName())->toBe($name)
		->and($route->getActionName())->toBe($action)
		->and($route->middleware())->toBe(['web']);
})->with([
	['/rewind', 'rewind.index', RewindController::class.'@index'],
	['/rewind/2026', 'rewind.year', RewindController::class.'@year'],
	['/rewind/2026/03', 'rewind.month', RewindController::class.'@month'],
	['/og/rewind/2026.png', 'og.rewind.year', RewindImageController::class.'@year'],
	['/og/rewind/2026/most-installed.png', 'og.rewind.card', RewindImageController::class.'@card'],
]);

test('the homepage has no rewind link when nothing is published or the index is down', function (mixed $index): void {
	fakeRewindApi(['rewind' => $index]);

	expect($this->get('/')->assertSuccessful()->inertiaProps('moreLinks'))->toBe([]);
})->with([
	'nothing published' => [['years' => []]],
	'index down' => [fn () => fn () => Http::response(['success' => false, 'data' => 'down'], 503)],
]);

test('an unavailable rewind api is a 503 that is not cached', function (string $path, string $endpoint): void {
	$down = true;

	fakeRewindApi([$endpoint => function () use (&$down, $endpoint) {
		if ($down) {
			return Http::response(['success' => false, 'data' => 'Rewind not ready'], 503);
		}

		return Http::response(['success' => true, 'data' => match ($endpoint) {
			'rewind' => rewindIndex(),
			'rewind/2025' => rewindYearFile(2025),
			'rewind/2025/03' => rewindMonthFile(2025, '03'),
		}]);
	}]);

	$this->get($path)->assertServiceUnavailable();

	$down = false;

	$this->get($path)->assertSuccessful()->assertHeader('X-Cache', 'MISS');
})->with([
	'year, index down' => ['/rewind/2025', 'rewind'],
	'year, file down' => ['/rewind/2025', 'rewind/2025'],
	'month, index down' => ['/rewind/2025/03', 'rewind'],
	'month, file down' => ['/rewind/2025/03', 'rewind/2025/03'],
]);

test('an unreachable api is a 503 on the year page', function (): void {
	fakeRewindApi(['rewind' => fn () => Http::failedConnection()]);

	$this->get('/rewind/2025')->assertServiceUnavailable();
});

test('with the setting off the preview addresses are gone and the api is never asked with a token', function (string $path): void {
	config(['services.runelite_api.token' => REWIND_TEST_API_TOKEN]);
	fakeClosedRewindApi();

	$this->get($path)->assertNotFound();
	$this->get('/rewind/2025')->assertNotFound();
	$this->get('/rewind/2026')->assertNotFound();
	$this->get('/og/rewind/2026.png')->assertNotFound();

	expect(config('rewind.unlocked'))->toBeFalse()
		->and($this->get('/')->assertSuccessful()->inertiaProps('moreLinks'))->toBe([])
		->and(rewindApiRequests('rewind'))->not->toBe([])
		->and(rewindApiRequests('rewind/2025'))->toBe([])
		->and(rewindApiRequests('rewind/2026'))->toBe([])
		->and(rewindAuthorizedRequests())->toBe([]);
})->with([
	'/rewind/preview/2026',
	'/rewind/preview/2026/04',
	'/rewind/preview/2026?token=x',
	'/rewind/preview/2026/04?token=x',
]);

test('with the setting on and a token every year and month opens at its normal address', function (): void {
	$this->travelTo(CarbonImmutable::parse('2026-11-25 12:00:00', 'UTC'));
	$storage = sys_get_temp_dir().'/rewind-unlocked-storage-'.uniqid();
	File::ensureDirectoryExists($storage);
	$this->app->useStoragePath($storage);
	rewindUnlock();
	fakeClosedRewindApi(['plugins' => [[
		'id' => 1, 'name' => 'quest-helper', 'display' => 'Quest Helper', 'author' => 'Z', 'description' => 'd', 'tags' => 'quests', 'warning' => '',
		'updated_on' => '2024-06-01T00:00:00.000Z', 'all_time_high' => 300, 'current_installs' => 100,
	]]]);

	try {
		$this->get('/rewind')->assertRedirect(route('rewind.year', ['year' => 2026]));

		$latest = $this->get('/rewind/2026')->assertSuccessful();
		$middle = $this->get('/rewind/2025')->assertSuccessful();
		$first = $this->get('/rewind/2024')->assertSuccessful();
		$march = $this->get('/rewind/2025/03')->assertSuccessful();
		$december = $this->get('/rewind/2025/12')->assertSuccessful();
		$image = $this->get('/og/rewind/2025.png')->assertSuccessful()->assertHeader('Content-Type', 'image/png');
		$sitemap = $this->get('/sitemap.xml')->assertSuccessful()->getContent();

		expect($latest->viewData('page')['component'])->toBe('Rewind/Year')
			->and($latest->inertiaProps('year'))->toBe(2026)
			->and($latest->inertiaProps('otherYears'))->toBe([2025, 2024])
			->and($latest->inertiaProps('months'))->toHaveCount(11)
			->and($middle->inertiaProps('year'))->toBe(2025)
			->and($middle->inertiaProps('otherYears'))->toBe([2026, 2024])
			->and($first->inertiaProps('year'))->toBe(2024)
			->and($march->viewData('page')['component'])->toBe('Rewind/Month')
			->and($march->inertiaProps('month'))->toBe('2025-03')
			->and($march->inertiaProps('previous'))->toBe('2025-02')
			->and($march->inertiaProps('next'))->toBe('2025-04')
			->and($december->inertiaProps('next'))->toBe('2026-01')
			->and((string) $image->getContent())->toStartWith("\x89PNG\r\n\x1a\n")
			->and($this->get('/')->assertSuccessful()->inertiaProps('moreLinks'))->toBe([rewindHomeLink(2026)])
			->and($sitemap)->toContain('<loc>'.route('rewind.year', ['year' => 2026]).'</loc>')
			->and($sitemap)->toContain('<loc>'.route('rewind.month', ['year' => 2025, 'month' => '03']).'</loc>')
			->and(rewindApiRequests('rewind'))->toBe([]);

		foreach (['rewind/2024', 'rewind/2025', 'rewind/2026', 'rewind/2025/03', 'rewind/2025/12'] as $path) {
			foreach (rewindApiRequests($path) as $request) {
				expect(rewindQuery($request))->toBe(['authorization' => REWIND_TEST_API_TOKEN]);
			}
		}
	} finally {
		File::deleteDirectory($storage);
	}
});

test('with the setting on no page carries a preview prop or the token', function (): void {
	$this->travelTo(CarbonImmutable::parse('2026-11-25 12:00:00', 'UTC'));
	rewindUnlock();
	fakeClosedRewindApi();

	foreach (['/rewind/2026', '/rewind/2025', '/rewind/2024', '/rewind/2025/03', '/rewind/2026/04'] as $path) {
		expect($this->get($path)->assertSuccessful()->inertiaProps())->not->toHaveKey('preview');
	}

	foreach (['/rewind/2026', '/rewind/2025/03', '/'] as $path) {
		$page = $this->get($path)->assertSuccessful();
		$visit = $this->get($path, rewindInertiaHeaders())->assertSuccessful()->assertHeader('X-Inertia', 'true');

		expect(rewindCarriesToken($page))->toBeFalse()
			->and(rewindCarriesToken($visit))->toBeFalse()
			->and($page->headers->getCookies())->not->toBe([])
			->and($page->getContent())->not->toContain('Preview, not published');
	}

	expect(rewindAuthorizedRequests())->not->toBe([]);
});

test('with the setting on but no token the index stays the api\'s own and no request carries a token', function (?string $token): void {
	$this->travelTo(CarbonImmutable::parse('2026-11-25 12:00:00', 'UTC'));
	rewindUnlock($token);
	fakeClosedRewindApi([
		'rewind' => rewindIndex([2025]),
		'rewind/2025' => rewindNewRulesYear(2025),
	]);

	$this->get('/rewind')->assertRedirect(route('rewind.year', ['year' => 2025]));
	$this->get('/rewind/2025')->assertSuccessful();
	$this->get('/rewind/2026')->assertNotFound();
	$this->get('/rewind/2024')->assertNotFound();

	expect($this->get('/')->assertSuccessful()->inertiaProps('moreLinks'))->toBe([rewindHomeLink(2025)])
		->and(rewindApiRequests('rewind'))->not->toBe([])
		->and(rewindApiRequests('rewind/2026'))->toBe([])
		->and(rewindAuthorizedRequests())->toBe([]);
})->with([
	'an empty token' => [''],
	'no token' => [null],
]);

test('with the setting on a failed year request is a 503 that never shows or logs the token', function (Closure $failure): void {
	$this->travelTo(CarbonImmutable::parse('2026-11-25 12:00:00', 'UTC'));
	Log::spy();
	rewindUnlock();
	fakeClosedRewindApi(['rewind/2026' => $failure]);

	$response = $this->get('/rewind/2026')->assertServiceUnavailable();

	expect(rewindCarriesToken($response))->toBeFalse()
		->and(rewindAuthorizedRequests())->not->toBe([]);

	foreach ([fn () => app(RewindApi::class)->year(2026), fn () => app(RewindApi::class)->index()] as $call) {
		$thrown = null;

		try {
			$call();
		} catch (RuneliteApiUnavailableException $exception) {
			$thrown = $exception;
		}

		expect($thrown)->toBeInstanceOf(RuneliteApiUnavailableException::class)
			->and($thrown->getMessage())->toStartWith('RuneLite API /rewind/2026 unavailable: ')
			->and($thrown->getMessage())->not->toContain(REWIND_TEST_API_TOKEN)
			->and($thrown->getPrevious())->toBeNull();
	}

	Log::shouldHaveReceived('warning', fn (string $message): bool => str_starts_with($message, 'RuneLite API /rewind/2026 unavailable: '));

	foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
		Log::shouldNotHaveReceived($level, fn (mixed ...$arguments): bool => rewindMentions($arguments, REWIND_TEST_API_TOKEN));
	}
})->with([
	'the api answers 500' => [fn () => fn () => Http::response(['success' => false, 'data' => 'down'], 500)],
	'a connection error whose message holds the token' => [fn () => fn (ApiRequest $request) => throw new ConnectionException('cURL error 7: Failed to connect to '.$request->url().' authorization='.REWIND_TEST_API_TOKEN)],
]);

test('with the setting on a year is asked for once and the open copy is never served once the setting is off', function (): void {
	$this->travelTo(CarbonImmutable::parse('2026-11-25 12:00:00', 'UTC'));
	$this->withoutMiddleware(CacheResponse::class);
	rewindUnlock();
	fakeClosedRewindApi(['rewind' => ['years' => [
		...rewindIndex([2025])['years'],
		['year' => 2026, 'from' => '2026-01-01', 'to' => '2026-11-24', 'frozen_at' => null, 'months' => ['2026-01']],
	]]]);

	$this->get('/rewind/2026')->assertSuccessful();
	$this->get('/rewind/2026')->assertSuccessful();
	$this->get('/rewind/2025')->assertSuccessful();
	$this->get('/rewind/2025')->assertSuccessful();

	expect(rewindApiRequests('rewind/2026'))->toHaveCount(1)
		->and(rewindApiRequests('rewind/2025'))->toHaveCount(1)
		->and(rewindApiRequests('rewind'))->toBe([]);

	config(['rewind.unlocked' => false]);

	$this->get('/rewind/2026')->assertNotFound();
	$this->get('/rewind/2025')->assertNotFound();

	$year2026 = rewindApiRequests('rewind/2026');
	$year2025 = rewindApiRequests('rewind/2025');

	expect($year2026)->toHaveCount(2)
		->and(rewindQuery($year2026[1]))->toBe([])
		->and($year2025)->toHaveCount(2)
		->and(rewindQuery($year2025[1]))->toBe([])
		->and(rewindApiRequests('rewind'))->toHaveCount(1);
});

test('the setting is off under test although the environment turns it on', function (): void {
	$saved = ['putenv' => getenv('REWIND_UNLOCKED'), 'env' => $_ENV['REWIND_UNLOCKED'] ?? null, 'server' => $_SERVER['REWIND_UNLOCKED'] ?? null, 'app' => $_SERVER['APP_ENV'] ?? null];

	putenv('REWIND_UNLOCKED=true');
	$_ENV['REWIND_UNLOCKED'] = 'true';
	$_SERVER['REWIND_UNLOCKED'] = 'true';

	try {
		$environment = env('REWIND_UNLOCKED');
		$appEnvironment = env('APP_ENV');
		$underTest = (require config_path('rewind.php'))['unlocked'];
		$_SERVER['APP_ENV'] = 'local';
		$outsideTests = (require config_path('rewind.php'))['unlocked'];
	} finally {
		if ($saved['app'] === null) {
			unset($_SERVER['APP_ENV']);
		} else {
			$_SERVER['APP_ENV'] = $saved['app'];
		}

		if ($saved['putenv'] === false) {
			putenv('REWIND_UNLOCKED');
		} else {
			putenv("REWIND_UNLOCKED={$saved['putenv']}");
		}

		if ($saved['env'] === null) {
			unset($_ENV['REWIND_UNLOCKED']);
		} else {
			$_ENV['REWIND_UNLOCKED'] = $saved['env'];
		}

		if ($saved['server'] === null) {
			unset($_SERVER['REWIND_UNLOCKED']);
		} else {
			$_SERVER['REWIND_UNLOCKED'] = $saved['server'];
		}
	}

	expect($environment)->toBeTrue()
		->and($appEnvironment)->toBe('testing')
		->and($underTest)->toBeFalse()
		->and($outsideTests)->toBeTrue()
		->and(env('APP_ENV'))->toBe('testing')
		->and(config('rewind.unlocked'))->toBeFalse()
		->and((require config_path('rewind.php'))['first_year'])->toBe(2024);
});
