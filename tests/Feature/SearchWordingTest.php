<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

uses(TestCase::class);

function searchWordingPlugin(array $overrides = []): array
{
	return $overrides + [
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

function searchWordingRemovedPlugin(array $overrides = []): array
{
	return $overrides + [
		'id' => 7,
		'name' => 'old-helper',
		'display' => 'Old Helper',
		'author' => 'Author Two',
		'description' => 'Helped with old things.',
		'tags' => '',
		'warning' => '',
		'created_on' => '2021-03-01T00:00:00Z',
		'updated_on' => '2023-01-01T00:00:00Z',
		'all_time_high' => 900,
		'current_installs' => 120,
		'removed_on' => '2024-05-06T07:08:09Z',
		'removal_reason' => 'unmaintained',
		'removal_group' => 'unmaintained',
		'removal_group_label' => 'Unmaintained',
	];
}

function searchWordingRankings(): array
{
	return [
		'computed_at' => '2026-12-09T01:00:00Z',
		'rankings' => [[
			'rank' => 1,
			'plugin' => searchWordingPlugin(),
			'score' => 0.9,
			'score_installs' => 0.9,
			'score_growth_30d' => 0.9,
			'score_retention' => 0.9,
			'score_consistency' => 0.9,
			'score_momentum_7d' => 0.9,
		]],
	];
}

function fakeSearchWordingApi(array $plugin, array $overrides = []): void
{
	Http::fake($overrides + [
		"*/plugin/{$plugin['name']}/*" => Http::response(['success' => true, 'data' => []]),
		"*/plugin/{$plugin['name']}" => Http::response(['success' => true, 'data' => $plugin]),
		'*/plugins/top' => Http::response(['success' => true, 'data' => searchWordingRankings()]),
		'*/developers/top' => Http::response(['success' => true, 'data' => [
			'computed_at' => '2026-12-09T01:00:00Z',
			'entries' => [['rank' => 1, 'name' => 'Author One', 'slug' => 'author-one']],
		]]),
		'*/tags/top' => Http::response(['success' => true, 'data' => [
			'computed_at' => '2026-12-09T01:00:00Z',
			'entries' => [['rank' => 1, 'name' => 'quests', 'slug' => 'quests']],
		]]),
		'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
		'*/tags' => Http::response(['success' => true, 'data' => ['computed_at' => 'now', 'count' => 0, 'tags' => []]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function searchWordingHead(TestResponse $response): DOMXPath
{
	$document = new DOMDocument;
	$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR);

	return new DOMXPath($document);
}

function searchWordingTitles(DOMXPath $head): array
{
	return array_map(fn (DOMNode $node): string => $node->textContent, iterator_to_array($head->query('//title')));
}

function searchWordingJsonLd(DOMXPath $head): array
{
	return json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true);
}

function searchWordingSsrServerAnswers(string $ssrUrl): bool
{
	try {
		Http::connectTimeout(1)->timeout(2)->get($ssrUrl.'/health');

		return true;
	} catch (ConnectionException) {
		return false;
	}
}

test('a listed plugin page title is its name as it is with one fixed ending', function (string $name, string $display, string $title): void {
	fakeSearchWordingApi(searchWordingPlugin(['name' => $name, 'display' => $display]));

	$response = $this->get("/plugin/{$name}")
		->assertSuccessful()
		->assertInertia(fn (AssertableInertia $page) => $page
			->component('PluginDetail')
			->where('title', $title));

	$head = searchWordingHead($response);

	expect(array_values(array_unique(searchWordingTitles($head))))->toBe([$title])
		->and($head->evaluate('string(//meta[@property="og:title"]/@content)'))->toBe($title)
		->and($head->evaluate('string(//meta[@name="twitter:title"]/@content)'))->toBe($title);
})->with([
	'neither word' => ['quest-helper', 'Quest Helper', 'Quest Helper | RuneLite Plugin Stats'],
	'plugin only' => ['gear-search', 'Gear Search Plugin', 'Gear Search Plugin | RuneLite Plugin Stats'],
	'plugins in the name' => ['bank-tools', 'Bank Tools Plugins', 'Bank Tools Plugins | RuneLite Plugin Stats'],
	'plugin in any case' => ['gear-plugin', 'gear PLUGIN', 'gear PLUGIN | RuneLite Plugin Stats'],
	'osrs only' => ['osrs-armory', 'OSRS Armory', 'OSRS Armory | RuneLite Plugin Stats'],
	'osrs inside a word in any case' => ['bingo-tracker', 'BingOsrs', 'BingOsrs | RuneLite Plugin Stats'],
	'a plugin name holding best is data' => ['osrs-best-in-slot', 'OSRS Best in Slot', 'OSRS Best in Slot | RuneLite Plugin Stats'],
	'both words' => ['osrs-gear-plugin', 'OSRS Gear Plugin', 'OSRS Gear Plugin | RuneLite Plugin Stats'],
	'both words in any case' => ['osrs-plugin-kit', 'osrs pluginkit', 'osrs pluginkit | RuneLite Plugin Stats'],
	'no display name uses the plugin name' => ['quest-helper', '', 'quest-helper | RuneLite Plugin Stats'],
]);

test('a listed plugin page description says what the plugin is before its summary', function (array $fields, string $description, string $summary): void {
	fakeSearchWordingApi(searchWordingPlugin($fields));

	$head = searchWordingHead($this->get('/plugin/quest-helper')->assertSuccessful());

	expect($head->evaluate('string(//meta[@name="description"]/@content)'))->toBe($description)
		->not->toContain('...')
		->and($head->evaluate('string(//meta[@property="og:description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//meta[@name="twitter:description"]/@content)'))->toBe($description)
		->and(searchWordingJsonLd($head)['description'])->toBe($summary);
})->with([
	'author and date' => [
		[],
		'Quest Helper is a RuneLite plugin by Author One, released 1 January 2020. Quest Helper does things.',
		'Quest Helper does things.',
	],
	'author only' => [
		['created_on' => null],
		'Quest Helper is a RuneLite plugin by Author One. Quest Helper does things.',
		'Quest Helper does things.',
	],
	'date only' => [
		['author' => ''],
		'Quest Helper is a RuneLite plugin, released 1 January 2020. Quest Helper does things.',
		'Quest Helper does things.',
	],
	'neither author nor date' => [
		['author' => '', 'created_on' => null],
		'Quest Helper is a RuneLite plugin. Quest Helper does things.',
		'Quest Helper does things.',
	],
	'no description of its own, with author and date' => [
		['display' => 'Party Pings Extended Toolkit Deluxe', 'description' => ''],
		'Party Pings Extended Toolkit Deluxe is a RuneLite plugin by Author One, released 1 January 2020. Install stats and history.',
		'Install stats and history for the Party Pings Extended Toolkit Deluxe RuneLite plugin.',
	],
	'no description of its own, without author or date' => [
		['display' => 'Party Pings Extended Toolkit Deluxe', 'description' => '', 'author' => '', 'created_on' => null],
		'Party Pings Extended Toolkit Deluxe is a RuneLite plugin. Install stats and history.',
		'Install stats and history for the Party Pings Extended Toolkit Deluxe RuneLite plugin.',
	],
	'the release date is the day in utc' => [
		['created_on' => '2020-01-01T01:30:00+02:00'],
		'Quest Helper is a RuneLite plugin by Author One, released 31 December 2019. Quest Helper does things.',
		'Quest Helper does things.',
	],
]);

test('a long listed plugin description is cut to 160 characters', function (): void {
	fakeSearchWordingApi(searchWordingPlugin(['description' => str_repeat('Long words here. ', 20)]));

	$description = searchWordingHead($this->get('/plugin/quest-helper')->assertSuccessful())
		->evaluate('string(//meta[@name="description"]/@content)');

	expect($description)->toStartWith('Quest Helper is a RuneLite plugin by Author One, released 1 January 2020. Long words here.')
		->toEndWith('...')
		->and(mb_strlen($description))->toBeLessThanOrEqual(163);
});

test('a listed plugin page carries no install count in its title or description', function (): void {
	fakeSearchWordingApi(searchWordingPlugin(['current_installs' => 123456, 'all_time_high' => 234567]));

	$head = searchWordingHead($this->get('/plugin/quest-helper')->assertSuccessful());
	$texts = implode(' ', [
		...searchWordingTitles($head),
		$head->evaluate('string(//meta[@name="description"]/@content)'),
		$head->evaluate('string(//meta[@property="og:title"]/@content)'),
		$head->evaluate('string(//meta[@property="og:description"]/@content)'),
		$head->evaluate('string(//meta[@name="twitter:title"]/@content)'),
		$head->evaluate('string(//meta[@name="twitter:description"]/@content)'),
	]);

	expect($texts)->not->toContain('123')
		->not->toContain('234')
		->not->toContain('install');
});

test('a removed plugin page keeps its title and description', function (string $display, string $description): void {
	$plugin = searchWordingRemovedPlugin(['display' => $display]);
	$title = "{$display} | RuneLite Plugin Stats";

	fakeSearchWordingApi($plugin);

	$response = $this->get('/plugin/old-helper')
		->assertSuccessful()
		->assertInertia(fn (AssertableInertia $page) => $page
			->component('PluginDetail')
			->where('title', $title)
			->where('removal.reason', 'Unmaintained'));

	$head = searchWordingHead($response);

	expect(array_values(array_unique(searchWordingTitles($head))))->toBe([$title])
		->and($head->evaluate('string(//meta[@property="og:title"]/@content)'))->toBe($title)
		->and($head->evaluate('string(//meta[@name="twitter:title"]/@content)'))->toBe($title)
		->and($head->evaluate('string(//meta[@name="description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//meta[@name="twitter:description"]/@content)'))->toBe($description);
})->with([
	'neither word' => ['Old Helper', 'Removed from the Plugin Hub on 6 May 2024. By Author Two, released 1 March 2021. Helped with old things.'],
	'plugin only' => ['Old Helper Plugin', 'Removed from the Plugin Hub on 6 May 2024. By Author Two, released 1 March 2021. Helped with old things.'],
	'osrs only' => ['OSRS Old Helper', 'Removed from the Plugin Hub on 6 May 2024. By Author Two, released 1 March 2021. Helped with old things.'],
]);

test('the top 100 page has one wording that names no plugin', function (array $rankings): void {
	$title = 'Current Top 100 RuneLite Plugins | RuneLite Plugin Stats';
	$description = 'The top 100 RuneLite plugins for OSRS, ranked by popularity, growth, and player retention. Updated daily.';

	fakeSearchWordingApi(searchWordingPlugin(), [
		'*/plugins/top' => Http::response(['success' => true, 'data' => $rankings]),
	]);

	$head = searchWordingHead($this->get('/plugins/top')->assertSuccessful()->assertInertia(fn (AssertableInertia $page) => $page->component('Top100')));
	$jsonLd = searchWordingJsonLd($head);

	expect(array_values(array_unique(searchWordingTitles($head))))->toBe([$title])
		->and($head->evaluate('string(//meta[@property="og:title"]/@content)'))->toBe($title)
		->and($head->evaluate('string(//meta[@name="twitter:title"]/@content)'))->toBe('Top 100 RuneLite Plugins')
		->and($head->evaluate('string(//meta[@name="description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//meta[@property="og:description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//meta[@name="twitter:description"]/@content)'))->toBe($description)
		->and($jsonLd['name'])->toBe('Top 100 RuneLite Plugins')
		->and($jsonLd['description'])->toBe($description)
		->and($description)->not->toContain('Currently')
		->not->toContain('Quest Helper');
})->with([
	'with a plugin in first place' => [searchWordingRankings()],
	'with no rankings yet' => [[]],
]);

test('the top developers page names no developer in its description', function (): void {
	$description = 'The top 100 RuneLite plugin developers ranked by popularity, growth, and player retention. Updated daily.';

	fakeSearchWordingApi(searchWordingPlugin());

	$head = searchWordingHead($this->get('/developers/top')->assertSuccessful());

	expect(array_values(array_unique(searchWordingTitles($head))))->toBe(['Top Developers | RuneLite Plugin Stats'])
		->and($head->evaluate('string(//meta[@property="og:title"]/@content)'))->toBe('Top Developers | RuneLite Plugin Stats')
		->and($head->evaluate('string(//meta[@name="twitter:title"]/@content)'))->toBe('Top 100 RuneLite Plugin Developers')
		->and($head->evaluate('string(//meta[@name="description"]/@content)'))->toBe($description)
		->and($head->evaluate('string(//meta[@name="twitter:description"]/@content)'))->toBe($description)
		->and(searchWordingJsonLd($head)['description'])->toBe($description)
		->and($description)->not->toContain('Currently')
		->not->toContain('Author One');
});

test('the top tags page names no tag in its description', function (): void {
	$description = 'The top 100 RuneLite plugin tags ranked by popularity, growth, and various other metrics. Updated daily.';

	fakeSearchWordingApi(searchWordingPlugin());

	$head = searchWordingHead($this->get('/tags/top')->assertSuccessful());

	expect($head->evaluate('string(//meta[@name="description"]/@content)'))->toBe($description)
		->and(searchWordingJsonLd($head)['description'])->toBe($description)
		->and($description)->not->toContain('Currently')
		->not->toContain('Quests');
});

test('the server html of a listed plugin page carries the same title in both title tags', function (string $display, string $title): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');

	if (! searchWordingSsrServerAnswers($ssrUrl)) {
		$this->markTestSkipped("No SSR server answers at {$ssrUrl}, so there is no server HTML to check.");
	}

	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');
	$plugin = searchWordingPlugin(['display' => $display]);

	config(['inertia.ssr.throw_on_error' => true]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	Http::fake([
		$apiUrl.'/plugin/quest-helper' => Http::response(['success' => true, 'data' => $plugin]),
		$apiUrl.'/plugins' => Http::response(['success' => true, 'data' => [$plugin]]),
		$apiUrl.'/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);

	$head = searchWordingHead($this->get('/plugin/quest-helper')->assertSuccessful());

	expect($head->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe(1)
		->and(searchWordingTitles($head))->toBe([$title, $title])
		->and(array_map(fn (DOMNode $node): string => trim($node->textContent), iterator_to_array($head->query('//h1'))))->toBe([$display]);
})->with([
	'neither word' => ['Quest Helper', 'Quest Helper | RuneLite Plugin Stats'],
	'plugin only' => ['Quest Helper Plugin', 'Quest Helper Plugin | RuneLite Plugin Stats'],
	'osrs only' => ['OSRS Quest Helper', 'OSRS Quest Helper | RuneLite Plugin Stats'],
	'both words' => ['OSRS Quest Helper Plugin', 'OSRS Quest Helper Plugin | RuneLite Plugin Stats'],
]);

test('the server html of the top 100 page holds its one heading and its title in both title tags', function (): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');

	if (! searchWordingSsrServerAnswers($ssrUrl)) {
		$this->markTestSkipped("No SSR server answers at {$ssrUrl}, so there is no server HTML to check.");
	}

	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');
	$title = 'Current Top 100 RuneLite Plugins | RuneLite Plugin Stats';

	config(['inertia.ssr.throw_on_error' => true]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	Http::fake([
		$apiUrl.'/plugins/top' => Http::response(['success' => true, 'data' => searchWordingRankings()]),
		$apiUrl.'/plugins' => Http::response(['success' => true, 'data' => [searchWordingPlugin()]]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);

	$head = searchWordingHead($this->get('/plugins/top')->assertSuccessful());

	expect($head->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe(1)
		->and(array_map(fn (DOMNode $node): string => trim($node->textContent), iterator_to_array($head->query('//h1'))))->toBe(['Current Top 100 RuneLite Plugins'])
		->and($head->query('//main//h1')->length)->toBe(1)
		->and(searchWordingTitles($head))->toBe([$title, $title])
		->and(trim($head->evaluate('string(//div[@id="app"]//*[contains(@class, "top100__card-name--gold")])')))->toBe('Quest Helper');
});
