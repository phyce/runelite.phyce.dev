<?php

use App\Actions\BuildInstallsFile;
use App\Http\Controllers\PluginInstallsController;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class);

function installsDownloadDays(): array
{
	return [
		['2024-04-20', 1300, 24],
		['2024-04-19', 1200, 5],
		['2024-04-22', 1500, 23],
	];
}

function installsDownloadDaily(array $overrides = []): array
{
	return $overrides + [
		'day_start_hour_utc' => 0,
		'days' => installsDownloadDays(),
		'events' => [],
	];
}

function installsDownloadPlugin(array $overrides = []): array
{
	return $overrides + [
		'id' => 1,
		'name' => 'quest-helper',
		'display' => 'Quest Helper',
		'author' => 'Author One',
		'description' => 'Does things.',
		'tags' => 'quests',
		'warning' => '',
		'created_on' => '2021-03-01T00:00:00Z',
		'updated_on' => '2024-01-01T00:00:00Z',
		'all_time_high' => 1500,
		'current_installs' => 1500,
	];
}

function fakeInstallsDownloadApi(mixed $daily = null, ?array $plugin = null): void
{
	Http::fake([
		'*/plugin/quest-helper/daily' => is_string($daily)
			? Http::response($daily, 200, ['Content-Type' => 'application/json'])
			: Http::response(['success' => true, 'data' => $daily ?? installsDownloadDaily()]),
		'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => $plugin ?? installsDownloadPlugin()]),
		'*/plugin/renamed-plugin' => Http::response(['success' => true, 'data' => ['name' => 'renamed-plugin', 'renamed_to' => 'quest-helper']]),
		'*/plugin/renamed-plugin/daily' => Http::response(['success' => true, 'data' => installsDownloadDaily()]),
		'*/plugin/*' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function installsDownload(string $range = 'full'): TestResponse
{
	return test()->get("/plugin/quest-helper/installs/{$range}")->assertOk();
}

function installsDownloadJson(TestResponse $response): array
{
	return json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
}

function installsDownloadFileName(TestResponse $response): string
{
	expect($response->headers->get('Content-Disposition'))->toMatch('/^attachment; filename="[^"]+"$/');

	return str($response->headers->get('Content-Disposition'))->between('filename="', '"')->toString();
}

function installsDownloadPluginRequests(): array
{
	return collect(Http::recorded())
		->map(fn (array $exchange): string => (string) parse_url($exchange[0]->url(), PHP_URL_PATH))
		->filter(fn (string $path): bool => str_starts_with($path, '/plugin/'))
		->values()
		->all();
}

beforeEach(function (): void {
	config(['app.url' => 'https://runelite.phyce.net']);
});

test('the download address is its own route ahead of the plugin catch-all', function (): void {
	fakeInstallsDownloadApi();

	expect(Route::getRoutes()->match(request()->create('/plugin/quest-helper/installs/full'))->getActionName())
		->toBe(PluginInstallsController::class)
		->and(route('plugin.installs', ['name' => 'quest-helper', 'range' => '2024-04-20-to-2024-04-22'], false))
		->toBe('/plugin/quest-helper/installs/2024-04-20-to-2024-04-22');
});

test('names the file after the hub name and says full when the chart shows every day', function (): void {
	fakeInstallsDownloadApi();

	$response = installsDownload();

	expect(installsDownloadFileName($response))->toBe('quest-helper-installs-full.json')
		->and(app(BuildInstallsFile::class)->fileName('gpu'))->toBe('gpu-installs-full.json')
		->and($response->headers->get('Content-Type'))->toBe('application/octet-stream');
});

test('keeps the file name safe and the page address encoded when the name needs it', function (): void {
	$builder = app(BuildInstallsFile::class);
	$file = $builder->handle('../odd name/x?', 'Odd "Name"', installsDownloadDaily());
	$parsed = json_decode($file['text'], true, flags: JSON_THROW_ON_ERROR);

	expect($file['fileName'])->toBe('odd-name-x-installs-full.json')
		->and($builder->fileName('///'))->toBe('plugin-installs-full.json')
		->and($parsed['plugin'])->toBe('../odd name/x?')
		->and($parsed['name'])->toBe('Odd "Name"')
		->and($parsed['url'])->toBe('https://runelite.phyce.net/plugin/..%2Fodd%20name%2Fx%3F');
});

test('holds the plugin, its page, the column names and every day oldest first with the values unchanged', function (): void {
	config(['app.url' => 'https://runelite.phyce.net/']);
	fakeInstallsDownloadApi();

	$parsed = installsDownloadJson(installsDownload());

	expect($parsed)->toBe([
		'plugin' => 'quest-helper',
		'name' => 'Quest Helper',
		'url' => 'https://runelite.phyce.net/plugin/quest-helper',
		'day_start_hour_utc' => 0,
		'earlier_names' => [],
		'columns' => ['date', 'peak_installs', 'hourly_readings'],
		'days' => [
			['2024-04-19', 1200, 5],
			['2024-04-20', 1300, 24],
			['2024-04-22', 1500, 23],
		],
	])
		->and($parsed['columns'])->toHaveCount(count(installsDownloadDays()[0]))
		->and(installsDownloadDays()[0])->toBe(['2024-04-20', 1300, 24]);
});

test('carries the hour a day starts and the earlier names whose history is joined in', function (): void {
	fakeInstallsDownloadApi(installsDownloadDaily([
		'day_start_hour_utc' => 1,
		'joined' => [['name' => 'old-quest-helper', 'until' => '2024-04-20']],
	]));

	$parsed = installsDownloadJson(installsDownload());

	expect($parsed['day_start_hour_utc'])->toBe(1)
		->and($parsed['earlier_names'])->toBe([
			['name' => 'old-quest-helper', 'last_day' => '2024-04-20'],
		]);
});

test('writes one day to a line so the file reads in a text editor', function (): void {
	fakeInstallsDownloadApi();

	expect(explode("\n", installsDownload()->getContent()))->toBe([
		'{',
		'  "plugin": "quest-helper",',
		'  "name": "Quest Helper",',
		'  "url": "https://runelite.phyce.net/plugin/quest-helper",',
		'  "day_start_hour_utc": 0,',
		'  "earlier_names": [],',
		'  "columns": ["date","peak_installs","hourly_readings"],',
		'  "days": [',
		'    ["2024-04-19",1200,5],',
		'    ["2024-04-20",1300,24],',
		'    ["2024-04-22",1500,23]',
		'  ]',
		'}',
		'',
	]);
});

test('is valid JSON for a plugin with no days yet', function (): void {
	fakeInstallsDownloadApi(installsDownloadDaily(['days' => []]));

	expect(installsDownloadJson(installsDownload())['days'])->toBe([]);
});

test('names a file of part of the history after its first and last day', function (): void {
	fakeInstallsDownloadApi();

	$builder = app(BuildInstallsFile::class);

	expect(installsDownloadFileName(installsDownload('2024-04-20-to-2024-04-22')))
		->toBe('quest-helper-installs-2024-04-20-to-2024-04-22.json')
		->and($builder->fileName('../odd name/x?', '2024-04-20-to-2024-04-22'))
		->toBe('odd-name-x-installs-2024-04-20-to-2024-04-22.json')
		->and($builder->fileName('quest-helper', '2026-10-20-to-2026-11-18'))
		->toBe('quest-helper-installs-2026-10-20-to-2026-11-18.json');
});

test('keeps only the days of the range, its first and last day included, and every other field as the full file', function (): void {
	fakeInstallsDownloadApi();

	$full = installsDownloadJson(installsDownload());
	$ranged = installsDownloadJson(installsDownload('2024-04-20-to-2024-04-22'));

	expect($ranged['days'])->toBe([
		['2024-04-20', 1300, 24],
		['2024-04-22', 1500, 23],
	])
		->and(array_column($ranged['days'], 0))->not->toContain('2024-04-19')
		->and(['days' => null] + $ranged)->toBe(['days' => null] + $full)
		->and(installsDownloadJson(installsDownload('2024-04-19-to-2024-04-19'))['days'])
		->toBe([['2024-04-19', 1200, 5]]);
});

test('writes an empty list of days for a range that holds none', function (): void {
	fakeInstallsDownloadApi();

	$response = installsDownload('2024-04-21-to-2024-04-21');

	expect($response->getContent())->toContain("  \"days\": []\n")
		->and(installsDownloadJson($response)['days'])->toBe([])
		->and(installsDownloadFileName($response))->toBe('quest-helper-installs-2024-04-21-to-2024-04-21.json');
});

test('writes exactly the full file when the range covers every day', function (): void {
	fakeInstallsDownloadApi();

	$full = installsDownload();

	expect(installsDownload('2024-04-19-to-2024-04-22')->getContent())->toBe($full->getContent())
		->and(installsDownloadFileName($full))->toBe('quest-helper-installs-full.json')
		->and(installsDownloadJson($full)['days'])->toHaveCount(3);
});

test('sends the file as a download with its length in bytes', function (): void {
	fakeInstallsDownloadApi(plugin: installsDownloadPlugin(['display' => 'Quête Helper ✓']));

	$response = installsDownload('2024-04-20-to-2024-04-22');
	$body = $response->getContent();

	expect($response->headers->get('Content-Type'))->toBe('application/octet-stream')
		->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="quest-helper-installs-2024-04-20-to-2024-04-22.json"')
		->and($response->headers->get('Content-Length'))->toBe((string) strlen($body))
		->and(strlen($body))->toBeGreaterThan(mb_strlen($body))
		->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
		->and($response->headers->get('X-Robots-Tag'))->toBe('noindex');
});

test('is never served from the page cache', function (): void {
	fakeInstallsDownloadApi();

	installsDownload()->assertHeaderMissing('X-Cache');
	installsDownload()->assertHeaderMissing('X-Cache');
	installsDownload('2024-04-20-to-2024-04-22')->assertHeaderMissing('X-Cache');
});

test('asks the API for the plugin and its daily history with no parameters, as the browser does', function (): void {
	fakeInstallsDownloadApi();

	installsDownload();

	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	Http::assertSent(fn (ApiRequest $request): bool => $request->url() === "{$apiUrl}/plugin/quest-helper/daily");
	Http::assertNotSent(fn (ApiRequest $request): bool => str_contains($request->url(), '/daily?'));
});

test('writes slashes and characters beyond ASCII as they are, whole numbers without a decimal point, and drops rows that are not lists of three', function (): void {
	fakeInstallsDownloadApi(
		'{"success":true,"data":{"day_start_hour_utc":5.0,"days":[["2024-04-20",1300.0,24.0,"x/y"],["2024-04-19",1200],{"date":"2024-04-18","peak":1,"readings":2},"2024-04-17",null,["2024-04-21",1400,24]],"events":[]}}',
		installsDownloadPlugin(['display' => 'Quêst/Helper ✓ “new”']),
	);

	expect(installsDownload()->getContent())->toBe(implode("\n", [
		'{',
		'  "plugin": "quest-helper",',
		'  "name": "Quêst/Helper ✓ “new”",',
		'  "url": "https://runelite.phyce.net/plugin/quest-helper",',
		'  "day_start_hour_utc": 5,',
		'  "earlier_names": [],',
		'  "columns": ["date","peak_installs","hourly_readings"],',
		'  "days": [',
		'    ["2024-04-20",1300,24,"x/y"],',
		'    ["2024-04-21",1400,24]',
		'  ]',
		'}',
		'',
	]));
});

test('writes the hour a day starts only when it is a whole hour of the day', function (mixed $hour, int $written): void {
	fakeInstallsDownloadApi(installsDownloadDaily(['day_start_hour_utc' => $hour]));

	expect(installsDownloadJson(installsDownload())['day_start_hour_utc'])->toBe($written);
})->with([
	'zero' => [0, 0],
	'twenty-three' => [23, 23],
	'twenty-four' => [24, 0],
	'negative' => [-1, 0],
	'a fraction' => [2.5, 0],
	'missing' => [null, 0],
]);

test('lists earlier names by their last day and leaves out entries without a name or a real day', function (): void {
	fakeInstallsDownloadApi(installsDownloadDaily(['joined' => [
		['name' => 'later-name', 'until' => '2024-04-21'],
		['name' => 'earlier-name', 'until' => '2024-04-19'],
		['name' => 'no-day', 'until' => '2024-02-30'],
		['until' => '2024-04-20'],
		['name' => 42, 'until' => '2024-04-20'],
		'not-an-entry',
	]]));

	expect(installsDownloadJson(installsDownload())['earlier_names'])->toBe([
		['name' => 'earlier-name', 'last_day' => '2024-04-19'],
		['name' => 'later-name', 'last_day' => '2024-04-21'],
	]);
});

test('answers 404 for a range that is not a pair of real days in order', function (string $range): void {
	fakeInstallsDownloadApi();

	$this->get("/plugin/quest-helper/installs/{$range}")->assertNotFound();

	expect(installsDownloadPluginRequests())->toBe([]);
})->with([
	'a word' => 'everything',
	'one day' => '2024-04-20',
	'an open end' => '2024-04-20-to-',
	'not written as YYYY-MM-DD' => '2024-4-20-to-2024-04-22',
	'full in capitals' => 'FULL',
	'a day that does not exist' => '2024-02-30-to-2024-03-01',
	'a leap day in a year without one' => '2023-02-29-to-2023-03-01',
	'a thirteenth month' => '2024-04-20-to-2024-13-01',
	'the first day after the last' => '2024-04-22-to-2024-04-20',
]);

test('answers 404 for an unknown plugin', function (): void {
	fakeInstallsDownloadApi();

	$this->get('/plugin/no-such-plugin/installs/full')->assertNotFound();

	expect(installsDownloadPluginRequests())->toBe(['/plugin/no-such-plugin']);
});

test('answers 404 for a renamed plugin', function (): void {
	fakeInstallsDownloadApi();

	$this->get('/plugin/renamed-plugin/installs/full')->assertNotFound();
	$this->get('/plugin/renamed-plugin/installs/2024-04-20-to-2024-04-22')->assertNotFound();

	expect(installsDownloadPluginRequests())->not->toContain('/plugin/renamed-plugin/daily');
});

test('answers 404 when the API has no daily history for the plugin', function (): void {
	Http::fake([
		'*/plugin/quest-helper/daily' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
		'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => installsDownloadPlugin()]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);

	$this->get('/plugin/quest-helper/installs/full')->assertNotFound();
});
