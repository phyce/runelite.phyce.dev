<?php

use App\Actions\BuildHomeSections;
use App\Http\Controllers\HomeController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\RuneliteApiService;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

uses(TestCase::class);

function homePagePlugin(string $name, array $extra = []): array
{
	return [
		'name' => $name,
		'display' => ucwords(str_replace('-', ' ', $name)),
		'author' => 'Author '.$name,
		'current_installs' => 1000,
		'created_on' => '2026-09-20T10:00:00.000Z',
		'updated_on' => '2026-10-04T18:30:00.000Z',
		'gain' => 250,
		...$extra,
	];
}

function homePagePlugins(string $prefix, int $count): array
{
	return array_map(fn (int $number): array => homePagePlugin("{$prefix}-{$number}"), range(1, $count));
}

function homePageDeveloper(string $slug): array
{
	return [
		'rank' => 1,
		'slug' => $slug,
		'name' => ucfirst($slug),
		'plugin_count' => 3,
		'total_installs' => 5000,
		'absolute_growth' => 400,
		'pct_growth' => 8.7,
	];
}

function homePageDevelopers(int $count): array
{
	return array_map(fn (int $number): array => homePageDeveloper("developer-{$number}"), range(1, $count));
}

function homePageNameRange(string $prefix, int $from, int $to): array
{
	return array_map(fn (int $number): string => "{$prefix}-{$number}", range($from, $to));
}

function homePageFeed(array $overrides = []): array
{
	return [
		'generated_at' => '2026-10-05T01:05:00.000Z',
		'data_through' => '2026-10-05T01:00:00.000Z',
		'trending' => homePagePlugins('trending', 30),
		'top_month' => homePagePlugins('month', 30),
		'new_releases' => homePagePlugins('new', 30),
		'popular_recent' => homePagePlugins('recent', 30),
		'recently_updated' => homePagePlugins('updated', 30),
		'popular_developers' => homePageDevelopers(10),
		...$overrides,
	];
}

function fakeHomePageApi(mixed $home = null, array $overrides = []): void
{
	$listed = homePagePlugin('listed-plugin', [
		'id' => 1,
		'description' => 'A listed plugin.',
		'tags' => 'example',
		'warning' => '',
		'all_time_high' => 1200,
	]);

	Http::fake($overrides + [
		'*/home' => $home ?? Http::response(['success' => true, 'data' => homePageFeed()]),
		'*/plugins' => Http::response(['success' => true, 'data' => [$listed]]),
		'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
		'*/tags' => Http::response(['success' => true, 'data' => ['computed_at' => 'now', 'count' => 0, 'tags' => []]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function homePageSections(TestResponse $response): array
{
	return collect($response->viewData('page')['props']['sections'])
		->mapWithKeys(fn (array $section): array => [$section['key'] => $section['entries']])
		->all();
}

function homePageNames(array $entries): array
{
	return array_column($entries, 'name');
}

function homePageHead(TestResponse $response): DOMXPath
{
	$document = new DOMDocument;
	$document->loadHTML($response->getContent(), LIBXML_NOERROR);

	return new DOMXPath($document);
}

function homePageTitles(DOMXPath $head): array
{
	return array_values(array_unique(array_map(
		fn (DOMNode $node): string => $node->textContent,
		iterator_to_array($head->query('//title')),
	)));
}

function homePageApiPaths(): array
{
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	return collect(Http::recorded())
		->filter(fn (array $exchange): bool => str_starts_with($exchange[0]->url(), $apiUrl.'/'))
		->map(fn (array $exchange): string => (string) parse_url($exchange[0]->url(), PHP_URL_PATH))
		->values()
		->all();
}

function homePageInertiaVersion(): string
{
	return (string) app(HandleInertiaRequests::class)->version(request());
}

test('the homepage renders the dashboard with its title, description, canonical and website json-ld', function (): void {
	fakeHomePageApi();

	$url = route('home');

	expect($url)->toMatch('#^https?://[^/]+/?$#');

	$response = $this->get('/')
		->assertSuccessful()
		->assertInertia(fn (AssertableInertia $page) => $page
			->component('Home')
			->where('dataThrough', '2026-10-05T01:00:00.000Z'));

	$head = homePageHead($response);
	$jsonLd = json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true);
	$description = 'What is happening on the RuneLite Plugin Hub: trending and newly released plugins, recent updates, top developers, and install counts for every plugin.';

	expect(homePageTitles($head))->toBe(['RuneLite Plugin Stats'])
		->and($head->evaluate('string(//meta[@name="description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe($url)
		->and($head->evaluate('string(//meta[@property="og:url"]/@content)'))->toBe($url)
		->and($head->evaluate('string(//meta[@name="robots"]/@content)'))->toBe('index, follow')
		->and($jsonLd['@type'])->toBe('WebSite')
		->and($jsonLd['name'])->toBe('RuneLite Plugin Stats')
		->and($jsonLd['description'])->toBe($description)
		->and($jsonLd['url'])->toBe($url);
});

test('each plugin appears once, in the first section it qualifies for, at the sizes the page shows', function (): void {
	fakeHomePageApi(Http::response(['success' => true, 'data' => homePageFeed([
		'top_month' => [homePagePlugin('trending-2'), homePagePlugin('trending-20'), ...homePagePlugins('month', 28)],
		'new_releases' => [homePagePlugin('month-1'), homePagePlugin('trending-1'), homePagePlugin('month-15'), ...homePagePlugins('new', 27)],
		'popular_recent' => [homePagePlugin('new-11'), homePagePlugin('new-12'), ...homePagePlugins('recent', 28)],
		'recently_updated' => [homePagePlugin('recent-1'), homePagePlugin('trending-25'), ...homePagePlugins('updated', 28)],
		'popular_developers' => homePageDevelopers(12),
	])]));

	$sections = homePageSections($this->get('/')->assertSuccessful());

	expect(array_keys($sections))->toBe(['trending', 'top_month', 'new_releases', 'popular_recent', 'recently_updated', 'popular_developers'])
		->and(array_map(count(...), $sections))->toBe([
			'trending' => 12,
			'top_month' => 12,
			'new_releases' => 12,
			'popular_recent' => 12,
			'recently_updated' => 12,
			'popular_developers' => 10,
		])
		->and(homePageNames($sections['trending']))->toBe(homePageNameRange('trending', 1, 12))
		->and(homePageNames($sections['top_month']))->toBe(['trending-20', ...homePageNameRange('month', 1, 11)])
		->and(homePageNames($sections['new_releases']))->toBe(['month-15', ...homePageNameRange('new', 1, 11)])
		->and(homePageNames($sections['popular_recent']))->toBe(['new-12', ...homePageNameRange('recent', 1, 11)])
		->and(homePageNames($sections['recently_updated']))->toBe(['trending-25', ...homePageNameRange('updated', 1, 11)])
		->and(array_column($sections['popular_developers'], 'slug'))->toBe(homePageNameRange('developer', 1, 10));

	$shown = collect($sections)->except('popular_developers')->flatMap(fn (array $entries): array => homePageNames($entries));

	expect($shown)->toHaveCount(60)
		->and($shown->duplicates()->all())->toBe([]);
});

test('a short list yields a short section and an empty one is left out', function (): void {
	fakeHomePageApi(Http::response(['success' => true, 'data' => homePageFeed([
		'trending' => homePagePlugins('trending', 6),
		'top_month' => [...homePagePlugins('trending', 6), homePagePlugin('month-1'), homePagePlugin('month-2')],
		'new_releases' => [],
		'popular_recent' => [homePagePlugin('trending-3'), homePagePlugin('month-2')],
		'popular_developers' => [],
	])]));

	$sections = homePageSections($this->get('/')->assertSuccessful());

	expect(array_keys($sections))->toBe(['trending', 'top_month', 'recently_updated'])
		->and(homePageNames($sections['top_month']))->toBe(['month-1', 'month-2']);
});

test('a missing or malformed list is left out rather than breaking the page', function (): void {
	$feed = homePageFeed(['top_month' => 'not a list', 'new_releases' => [null, ['display' => 'No Name'], homePagePlugin('new-1')]]);
	unset($feed['popular_recent'], $feed['popular_developers']);

	fakeHomePageApi(Http::response(['success' => true, 'data' => $feed]));

	$sections = homePageSections($this->get('/')->assertSuccessful());

	expect(array_keys($sections))->toBe(['trending', 'new_releases', 'recently_updated'])
		->and(homePageNames($sections['new_releases']))->toBe(['new-1']);
});

test('entries carry only what the cards show and a zero percentage is never sent', function (): void {
	fakeHomePageApi(Http::response(['success' => true, 'data' => homePageFeed([
		'trending' => [],
		'top_month' => [
			homePagePlugin('brand-new', ['gain' => 3245, 'pct' => 0, 'previous_names' => ['old-name'], 'tags' => 'secret']),
			homePagePlugin('growing', ['gain' => 3629.4, 'pct' => 48.7321]),
		],
	])]));

	$sections = homePageSections($this->get('/')->assertSuccessful());

	expect($sections['top_month'])->toBe([
		[
			'name' => 'brand-new',
			'display' => 'Brand New',
			'author' => 'Author brand-new',
			'current_installs' => 1000,
			'created_on' => '2026-09-20T10:00:00.000Z',
			'updated_on' => '2026-10-04T18:30:00.000Z',
			'gain' => 3245,
			'percent' => null,
		],
		[
			'name' => 'growing',
			'display' => 'Growing',
			'author' => 'Author growing',
			'current_installs' => 1000,
			'created_on' => '2026-09-20T10:00:00.000Z',
			'updated_on' => '2026-10-04T18:30:00.000Z',
			'gain' => 3629,
			'percent' => 48.73,
		],
	]);
});

test('the latest section is left out until the api sends items for it', function (array $overrides): void {
	fakeHomePageApi(Http::response(['success' => true, 'data' => homePageFeed($overrides)]));

	expect(homePageSections($this->get('/')->assertSuccessful()))->not->toHaveKey('latest');
})->with([
	'key absent' => [[]],
	'empty list' => [['latest' => []]],
	'only unknown kinds' => [['latest' => [['type' => 'mystery', 'date' => '2026-10-04']]]],
]);

test('latest items are passed through newest first, at most eight, with unknown kinds dropped', function (): void {
	$latest = [
		['type' => 'releases', 'date' => '2026-10-04', 'count' => 6, 'plugins' => [
			['name' => 'fake-one', 'display' => 'Fake One'],
			['name' => 'fake-two', 'display' => 'Fake Two'],
			['name' => 'fake-three', 'display' => 'Fake Three'],
		], 'internal' => 'not for the page'],
		['type' => 'update', 'date' => '2026-10-01', 'label' => 'Sailing', 'title' => 'Sailing Is Here', 'url' => 'https://example.com/news/sailing'],
		['type' => 'mystery', 'date' => '2026-09-30'],
		['type' => 'removals', 'date' => '2026-09-29', 'count' => 1, 'plugins' => [['name' => 'fake-gone', 'display' => 'Fake Gone']], 'reason' => 'true'],
		['type' => 'removals', 'date' => '2026-09-28', 'count' => 1, 'plugins' => [['name' => 'fake-broken', 'display' => 'Fake Broken']], 'reason' => 'broken by a game update'],
		['type' => 'restored', 'date' => '2026-09-27', 'count' => 1, 'plugins' => [['name' => 'fake-back']]],
		['type' => 'releases', 'date' => '2026-09-26'],
		['type' => 'releases', 'date' => '2026-09-25', 'count' => 1, 'plugins' => [['name' => 'fake-four', 'display' => 'Fake Four']]],
		['type' => 'update', 'date' => '2026-09-24', 'title' => 'A Smaller Update'],
		['type' => 'releases', 'date' => '2026-09-23', 'count' => 2, 'plugins' => [['name' => 'fake-five', 'display' => 'Fake Five']]],
	];

	fakeHomePageApi(Http::response(['success' => true, 'data' => homePageFeed(['latest' => $latest])]));

	$sections = homePageSections($this->get('/')->assertSuccessful());

	expect(array_key_last($sections))->toBe('latest')
		->and($sections['latest'])->toHaveCount(8)
		->and(array_column($sections['latest'], 'date'))->toBe([
			'2026-10-04', '2026-10-01', '2026-09-29', '2026-09-28', '2026-09-27', '2026-09-26', '2026-09-25', '2026-09-24',
		])
		->and($sections['latest'][0])->toBe([
			'type' => 'releases',
			'date' => '2026-10-04',
			'count' => 6,
			'plugins' => [
				['name' => 'fake-one', 'display' => 'Fake One'],
				['name' => 'fake-two', 'display' => 'Fake Two'],
				['name' => 'fake-three', 'display' => 'Fake Three'],
			],
		])
		->and($sections['latest'][1])->toBe($latest[1])
		->and($sections['latest'][2]['reason'])->toBe('No reason given')
		->and($sections['latest'][3]['reason'])->toBe('Broken by a game update')
		->and($sections['latest'][5])->toBe(['type' => 'releases', 'date' => '2026-09-26']);
});

test('the plugin table renders at /plugins with its title and canonical and ships the full list', function (): void {
	fakeHomePageApi();

	$url = route('plugins.index');

	expect($url)->toMatch('#^https?://[^/]+/plugins$#');

	$response = $this->get('/plugins')
		->assertSuccessful()
		->assertInertia(fn (AssertableInertia $page) => $page
			->component('Index')
			->has('plugins', 1)
			->where('plugins.0.name', 'listed-plugin'));

	$head = homePageHead($response);

	expect(homePageTitles($head))->toBe(['All Plugins | RuneLite Plugin Stats'])
		->and($head->evaluate('string(//meta[@name="description"]/@content)'))
		->toBe('Browse install counts, all-time highs, and growth trends for every RuneLite plugin.')
		->and($head->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe($url)
		->and($head->evaluate('string(//meta[@property="og:url"]/@content)'))->toBe($url);
});

test('the homepage neither carries nor fetches the plugin list and with no link source reads only its own feed', function (): void {
	fakeHomePageApi();
	$this->app->instance(HomeController::class, new HomeController(
		$this->app->make(RuneliteApiService::class),
		$this->app->make(BuildHomeSections::class),
		[],
	));
	withoutSeasonalLinks();

	$page = $this->get('/')->assertSuccessful()->viewData('page');

	expect($page['props'])->not->toHaveKey('plugins')
		->and($page['props']['moreLinks'])->toBe([])
		->and($page['props'])->not->toHaveKey('seasonalLinks')
		->and($page)->not->toHaveKey('deferredProps')
		->and(homePageApiPaths())->toBe(['/home']);
});

test('a partial reload asking for the plugin list on the homepage gets nothing', function (): void {
	fakeHomePageApi();

	$response = $this->withHeaders([
		'X-Inertia' => 'true',
		'X-Inertia-Version' => homePageInertiaVersion(),
		'X-Inertia-Partial-Component' => 'Home',
		'X-Inertia-Partial-Data' => 'plugins',
	])->get('/')->assertSuccessful();

	expect($response->json('props'))->not->toHaveKey('plugins')
		->and($response->json('props'))->not->toHaveKey('sections')
		->and(homePageApiPaths())->not->toContain('/plugins');
});

test('/plugins is not swallowed by the catch-all even when a plugin is called plugins', function (): void {
	fakeHomePageApi(overrides: [
		'*/plugin/plugins' => Http::response(['success' => true, 'data' => homePagePlugin('plugins')]),
	]);

	$this->get('/plugins')
		->assertSuccessful()
		->assertHeaderMissing('Location')
		->assertInertia(fn (AssertableInertia $page) => $page->component('Index'));

	Http::assertNotSent(fn (ApiRequest $request): bool => str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/plugin/plugins'));
});

test('the sitemap lists the homepage and the plugin table', function (): void {
	fakeHomePageApi();

	$xml = simplexml_load_string($this->get('/sitemap.xml')->assertSuccessful()->getContent());
	$entries = [];

	foreach ($xml->url as $url) {
		$entries[(string) $url->loc] = [(string) $url->priority, (string) $url->changefreq];
	}

	expect($entries[route('home')])->toBe(['1.0', 'daily'])
		->and($entries[route('plugins.index')])->toBe(['0.9', 'daily']);
});

test('an unavailable homepage feed is a 503', function (Closure $failure): void {
	fakeHomePageApi($failure());

	$this->get('/')->assertServiceUnavailable();
})->with([
	'server error' => [fn () => Http::response(['success' => false, 'data' => 'Home cache not yet available'], 503)],
	'unreachable' => [fn () => Http::failedConnection()],
	'not found' => [fn () => Http::response(['success' => false, 'data' => 'Not found'], 404)],
	'unsuccessful' => [fn () => Http::response(['success' => false, 'data' => 'Home cache not yet available'])],
]);

test('a failed homepage feed is not cached, so the next request renders the sections', function (): void {
	fakeHomePageApi(Http::sequence()
		->push(['success' => false, 'data' => 'Home cache not yet available'], 503)
		->push(['success' => true, 'data' => homePageFeed()]));

	$this->get('/')->assertServiceUnavailable();

	$sections = homePageSections($this->get('/')->assertSuccessful()->assertHeader('X-Cache', 'MISS'));

	expect($sections)->toHaveKey('trending')
		->and($sections['trending'])->toHaveCount(12);
});

test('the homepage survives an outage of everything that is not its own feed', function (): void {
	$down = Http::response(['success' => false, 'data' => 'Cache not yet available'], 503);

	fakeHomePageApi(overrides: [
		'*/plugins' => $down,
		'*/plugins/removed' => $down,
		'*/developers' => $down,
		'*/tags' => $down,
	]);

	$sections = homePageSections($this->get('/')->assertSuccessful());

	expect($sections)->toHaveKey('trending');
});
