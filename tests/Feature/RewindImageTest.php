<?php

use App\Http\Middleware\EdgeCache;
use App\Services\OgImageDrawing;
use App\Services\PluginPreviewImage;
use App\Services\RewindPresenter;
use App\Services\RewindPreviewImage;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function rewindImageYear(array $overrides = []): array
{
	return [
		'year' => 2025,
		'from' => '2025-01-01',
		'to' => '2025-12-31',
		'preview' => false,
		'numbers' => [
			'plugins_end' => ['date' => '2025-12-31', 'value' => 1326],
			'installs_end' => ['date' => '2025-12-31', 'value' => 23952453],
			'released' => 291,
		],
		'cards' => [
			[
				'key' => 'fastest-growth',
				'title' => 'Fastest growth',
				'kind' => 'plugin',
				'foil' => false,
				'winner' => ['name' => 'port-tasks', 'display' => 'Port Tasks', 'author' => 'nucleon', 'released_on' => '2025-06-30'],
				'runners_up' => [],
				'metric' => ['label' => 'Installs gained in 7 days', 'value' => 248318],
				'series' => [['2025-07-02', 20], ['2025-11-19', 60440], ['2025-11-26', 248000], ['2025-12-03', 250000]],
			],
			[
				'key' => 'rising-star',
				'title' => 'Rising star',
				'kind' => 'developer',
				'foil' => false,
				'winner' => ['slug' => 'someone', 'name' => str_repeat('A very long developer name ', 8), 'plugins' => 1],
				'runners_up' => [],
				'metric' => ['label' => 'Installs on the last day', 'value' => 243954],
				'series' => [],
			],
		],
		...$overrides,
	];
}

function fakeRewindImageApi(array $routes = []): void
{
	Http::preventStrayRequests();

	$routes += [
		'rewind' => ['years' => [['year' => 2025, 'from' => '2025-01-01', 'to' => '2025-12-31', 'months' => ['2025-01']]]],
		'rewind/2025' => rewindImageYear(),
		'plugin/listed-plugin' => [
			'id' => 1,
			'name' => 'listed-plugin',
			'display' => 'Listed Plugin',
			'author' => 'Author One',
			'description' => 'Does things.',
			'tags' => 'quests',
			'warning' => '',
			'created_on' => '2021-03-01T00:00:00Z',
			'updated_on' => '2024-01-01T00:00:00Z',
			'all_time_high' => 900,
			'current_installs' => 120,
		],
		'plugin/listed-plugin/history' => [
			['count' => 100, 'date' => '2024-01-01T00:00:00Z'],
			['count' => 150, 'date' => '2024-02-01T00:00:00Z'],
			['count' => 120, 'date' => '2024-03-01T00:00:00Z'],
		],
	];

	Http::fake(function (ApiRequest $request) use ($routes) {
		$path = ltrim((string) parse_url($request->url(), PHP_URL_PATH), '/');

		if (array_key_exists($path, $routes)) {
			return Http::response(['success' => true, 'data' => $routes[$path]]);
		}

		if (str_starts_with($path, 'rewind') || str_starts_with($path, 'plugin/')) {
			return Http::response(['success' => false, 'data' => 'Not found'], 404);
		}

		return Http::response(['success' => true, 'data' => []]);
	});
}

function rewindStoredImage(string $file): string
{
	return storage_path('app/og/rewind/'.RewindPreviewImage::VERSION."/{$file}.png");
}

function rewindCardLayout(array $overrides): array
{
	$card = app(RewindPresenter::class)->cards([[...rewindImageYear()['cards'][0], ...$overrides]])[0];

	return app(RewindPreviewImage::class)->cardLayout(2025, $card);
}

beforeEach(function (): void {
	$this->rewindStoragePath = sys_get_temp_dir().'/rewind-og-storage-'.uniqid();
	File::ensureDirectoryExists($this->rewindStoragePath);
	$this->app->useStoragePath($this->rewindStoragePath);
});

afterEach(function (): void {
	File::deleteDirectory($this->rewindStoragePath);
});

test('a published year and each of its cards have a cached 1200x630 png', function (string $path, string $file): void {
	fakeRewindImageApi();

	$response = $this->get($path)
		->assertSuccessful()
		->assertHeader('Content-Type', 'image/png');
	$content = (string) $response->getContent();

	expect($content)->toStartWith("\x89PNG\r\n\x1a\n")
		->and(getimagesizefromstring($content)[0] ?? null)->toBe(1200)
		->and(getimagesizefromstring($content)[1] ?? null)->toBe(630)
		->and(File::get(rewindStoredImage($file)))->toBe($content);
})->with([
	'year' => ['/og/rewind/2025.png', '2025'],
	'plugin card' => ['/og/rewind/2025/fastest-growth.png', '2025/fastest-growth'],
	'developer card with a long name and no series' => ['/og/rewind/2025/rising-star.png', '2025/rising-star'],
]);

test('an image stored before the new look is never served', function (string $path, string $file): void {
	fakeRewindImageApi();
	File::ensureDirectoryExists("{$this->rewindStoragePath}/app/og/rewind/2025");
	File::put("{$this->rewindStoragePath}/app/og/rewind/{$file}.png", 'old look');

	$content = (string) $this->get($path)->assertSuccessful()->getContent();

	expect(getimagesizefromstring($content)[0] ?? null)->toBe(1200);
})->with([
	'year' => ['/og/rewind/2025.png', '2025'],
	'card' => ['/og/rewind/2025/fastest-growth.png', '2025/fastest-growth'],
]);

test('a stale image is served once and then replaced', function (string $path, string $file): void {
	fakeRewindImageApi();
	File::ensureDirectoryExists(dirname(rewindStoredImage($file)));
	File::put(rewindStoredImage($file), 'stale image');
	touch(rewindStoredImage($file), time() - 25 * 3600);

	expect($this->get($path)->assertSuccessful()->getContent())->toBe('stale image');

	clearstatcache();

	expect(getimagesize(rewindStoredImage($file))[0] ?? null)->toBe(1200)
		->and(getimagesizefromstring((string) $this->get($path)->getContent())[0] ?? null)->toBe(1200);
})->with([
	'year' => ['/og/rewind/2025.png', '2025'],
	'card' => ['/og/rewind/2025/fastest-growth.png', '2025/fastest-growth'],
]);

test('the images are kept as long as a plugin image, in the browser and at the edge', function (string $path): void {
	fakeRewindImageApi();

	$plugin = $this->get('/og/listed-plugin.png')->assertSuccessful()->headers;
	$response = $this->get($path)->assertSuccessful();
	$again = $this->get($path)->assertSuccessful();

	expect($plugin->get('Cache-Control'))->toContain('max-age=86400')
		->and($plugin->get(EdgeCache::HEADER))->toContain('max-age=86400')
		->and($response->headers->get('Cache-Control'))->toBe($plugin->get('Cache-Control'))
		->and($response->headers->get(EdgeCache::HEADER))->toBe($plugin->get(EdgeCache::HEADER))
		->and($again->headers->get('Cache-Control'))->toBe($plugin->get('Cache-Control'))
		->and($again->headers->has('X-Cache'))->toBeFalse();
})->with([
	'year' => ['/og/rewind/2025.png'],
	'card' => ['/og/rewind/2025/fastest-growth.png'],
]);

test('the developer of the year image draws the installs gained in place of rank points', function (): void {
	$texts = array_column(rewindCardLayout([
		'key' => 'developer-of-the-year',
		'title' => 'Developer of the year',
		'kind' => 'developer',
		'winner' => ['slug' => 'llemonduck', 'name' => 'LlemonDuck', 'plugins' => 11],
		'metric' => ['label' => 'Rank points, lower is better', 'value' => 9, 'parts' => [
			['key' => 'installs_gained', 'label' => 'Installs gained', 'value' => 369255, 'rank' => 1, 'weight' => 2],
			['key' => 'plugins_released', 'label' => 'Plugins released', 'value' => 2, 'rank' => 5, 'weight' => 1],
		]],
	])['texts'], 'text');

	expect($texts)->toHaveCount(5)->toContain('LlemonDuck', '369,255')->not->toContain('9');
});

function rewindImagePluginOfTheYear(array $metric = []): array
{
	return [
		...rewindImageYear()['cards'][0],
		'key' => 'plugin-of-the-year',
		'title' => 'Plugin of the year',
		'foil' => true,
		'metric' => ['label' => 'Score', 'value' => 143176, 'installs' => 99539, 'gained' => 99539, 'updates' => 8, 'kept' => 86.3, ...$metric],
	];
}

test('the plugin of the year image draws the installs gained in place of the score', function (): void {
	$texts = array_column(rewindCardLayout(rewindImagePluginOfTheYear())['texts'], 'text');

	expect($texts)->toHaveCount(6)
		->toContain('Plugin of the year 2025', 'Port Tasks', '99,539', 'installs gained')
		->not->toContain('143,176')
		->not->toContain('score');
});

test('a plugin that wins several cards has an image of its own for each', function (): void {
	fakeRewindImageApi(['rewind/2025' => rewindImageYear(['cards' => [...rewindImageYear()['cards'], rewindImagePluginOfTheYear()]])]);

	$growth = $this->get('/og/rewind/2025/fastest-growth.png')->assertSuccessful()->getContent();
	$plugin = $this->get('/og/rewind/2025/plugin-of-the-year.png')->assertSuccessful()->getContent();

	expect(getimagesizefromstring((string) $plugin)[0] ?? null)->toBe(1200)
		->and($plugin)->not->toBe($growth)
		->and(File::get(rewindStoredImage('2025/fastest-growth')))->toBe($growth)
		->and(File::get(rewindStoredImage('2025/plugin-of-the-year')))->toBe($plugin);
});

test('a plugin of the year without its installs gained has no image', function (): void {
	fakeRewindImageApi(['rewind/2025' => rewindImageYear(['cards' => [rewindImagePluginOfTheYear(['gained' => null])]])]);

	$this->get('/og/rewind/2025/plugin-of-the-year.png')->assertNotFound();
});

test('text never meets the line and never leaves the image', function (array $winner, array $counts): void {
	$layout = rewindCardLayout([
		'winner' => $winner,
		'series' => array_map(fn (int $count, int $index): array => [date('Y-m-d', 1735689600 + $index * 604800), $count], $counts, array_keys($counts)),
	]);
	[$top, $bottom] = $layout['band'];
	$reach = $layout['lineWidth'] / 2;
	$heights = array_column($layout['line'], 1);

	expect($bottom - $top)->toBeGreaterThan(60)
		->and(min($heights))->toBeGreaterThanOrEqual($top)
		->and(max($heights))->toBeLessThanOrEqual($bottom)
		->and($layout['logo']['y'])->toBeGreaterThan($bottom + $reach);

	foreach ($layout['texts'] as $text) {
		[$left, $upper, $right, $lower] = $text['box'];

		expect($lower < $top - $reach || $upper > $bottom + $reach)->toBeTrue()
			->and($left)->toBeGreaterThanOrEqual(0)
			->and($upper)->toBeGreaterThanOrEqual(0)
			->and($right)->toBeLessThanOrEqual(1200)
			->and($lower)->toBeLessThanOrEqual(630);
	}
})->with([
	'one word' => [['name' => 'sailing', 'display' => 'Sailing', 'author' => 'LlemonDuck']],
	'no author' => [['name' => 'sailing', 'display' => 'Sailing']],
	'70 characters' => [['name' => 'long', 'display' => 'Public Chat And NPC Overhead Chat Remover With More Quest Helper Tiles', 'author' => str_repeat('Long Author Name ', 6)]],
	'70 characters without a space' => [['name' => 'long', 'display' => str_repeat('NoSpaces70', 7), 'author' => 'Author One']],
	'other alphabets' => [['name' => 'helper', 'display' => 'Плагин «Помощник»', 'author' => 'Δημήτρης']],
])->with([
	'rising' => [range(1, 52)],
	'spike' => [[1000, 1000, 90000, 1000, 1000]],
	'flat' => [array_fill(0, 52, 1000)],
]);

test('a card without a series centres its text above the address row', function (array $winner): void {
	$layout = rewindCardLayout(['winner' => $winner, 'series' => []]);
	$boxes = array_column(array_slice($layout['texts'], 0, -1), 'box');
	$above = min(array_column($boxes, 1));
	$below = $layout['logo']['y'] - max(array_column($boxes, 3));

	expect($layout['line'])->toBe([])
		->and($above)->toBeGreaterThan(30)
		->and(abs($above - $below))->toBeLessThan(12);
})->with([
	'short name' => [['name' => 'sailing', 'display' => 'Sailing', 'author' => 'LlemonDuck']],
	'long name' => [['name' => 'long', 'display' => 'Public Chat And NPC Overhead Chat Remover With More Quest Helper Tiles', 'author' => 'Author One']],
	'no author' => [['name' => 'sailing', 'display' => 'Sailing']],
]);

test('characters the fonts cannot draw are left out', function (): void {
	$mixed = array_column(rewindCardLayout(['winner' => ['name' => 'helper', 'display' => 'Café 中文 🔥 Helper', 'author' => '日本']])['texts'], 'text');
	$none = array_column(rewindCardLayout(['winner' => ['name' => 'some-plugin', 'display' => '中文插件', 'author' => 'Zoë ⭐']])['texts'], 'text');

	expect($mixed)->toHaveCount(5)->toContain('Café Helper')
		->and($none)->toHaveCount(6)->toContain('some-plugin', 'by Zoë');
});

test('a year image holds the year, the address and a shape that keeps clear of both', function (int $year): void {
	$layout = app(RewindPreviewImage::class)->yearLayout($year);
	$points = array_merge(...array_column($layout['shapes'], 'points'));
	$horizontal = array_column($points, 0);
	$vertical = array_column($points, 1);
	$boxes = array_column($layout['texts'], 'box', 'text');

	expect($layout['texts'])->toHaveCount(3)
		->and($boxes)->toHaveKey((string) $year)
		->and(min($horizontal))->toBeGreaterThan($boxes[(string) $year][2])
		->and(max($horizontal))->toBeLessThan(1200)
		->and(min($vertical))->toBeGreaterThan(0)
		->and(max($vertical))->toBeLessThan($layout['logo']['y'])
		->and(min($horizontal))->toBeLessThan(max($horizontal));
})->with([2024, 2025, 2026, 2031]);

test('an unknown year or card has no image', function (string $path, array $routes): void {
	fakeRewindImageApi($routes);

	$this->get($path)->assertNotFound();

	expect("{$this->rewindStoragePath}/app/og/rewind")->not->toBeDirectory();
})->with([
	'unknown card' => ['/og/rewind/2025/not-a-card.png', []],
	'year not in the index' => ['/og/rewind/2026.png', []],
	'card of a year not in the index' => ['/og/rewind/2026/fastest-growth.png', []],
	'year marked as a preview' => ['/og/rewind/2025.png', ['rewind/2025' => rewindImageYear(['preview' => true])]],
	'malformed year' => ['/og/rewind/25.png', []],
	'malformed card' => ['/og/rewind/2025/Fastest_Growth.png', []],
]);

test('a stored image of a year that is not open stays hidden', function (string $path, string $file): void {
	fakeRewindImageApi(['rewind' => ['years' => []]]);
	File::ensureDirectoryExists(dirname(rewindStoredImage($file)));
	File::put(rewindStoredImage($file), 'hidden image');

	$response = $this->get($path)->assertNotFound();

	expect($response->headers->get(EdgeCache::HEADER))->toBe('no-store');
})->with([
	'year' => ['/og/rewind/2025.png', '2025'],
	'card' => ['/og/rewind/2025/fastest-growth.png', '2025/fastest-growth'],
]);

test('the plugin image still renders', function (): void {
	fakeRewindImageApi();

	$content = (string) $this->get('/og/listed-plugin.png')
		->assertSuccessful()
		->assertHeader('Content-Type', 'image/png')
		->getContent();

	expect(getimagesizefromstring($content)[0] ?? null)->toBe(1200)
		->and("{$this->rewindStoragePath}/app/og/".PluginPreviewImage::VERSION.'/listed-plugin.png')->toBeFile();
});

test('long text is shrunk, wrapped and cut so it never runs past its width', function (): void {
	$drawing = app(OgImageDrawing::class);
	$text = 'An Extraordinarily Long Plugin Display Name That Would Never Fit On One Line At Seventy Six Points Or Even Two';
	$fitted = $drawing->fitText($text, OgImageDrawing::FONT_BOLD, 76, 40, 1124, 2);
	$unbroken = $drawing->fitText(str_repeat('x', 200), OgImageDrawing::FONT_BOLD, 76, 40, 1124, 2);
	$short = $drawing->fitText('Sailing', OgImageDrawing::FONT_BOLD, 76, 40, 1124, 2);

	expect($fitted['lines'])->toHaveCount(2)
		->and($fitted['size'])->toBe(40)
		->and(end($fitted['lines']))->toEndWith('…')
		->and($unbroken['lines'])->toHaveCount(1)
		->and($unbroken['lines'][0])->toEndWith('…')
		->and($short)->toBe(['size' => 76, 'lines' => ['Sailing']]);

	foreach ([$fitted, $unbroken] as $result) {
		foreach ($result['lines'] as $line) {
			expect($drawing->textWidth($line, $result['size'], OgImageDrawing::FONT_BOLD))->toBeLessThanOrEqual(1124);
		}
	}
});
