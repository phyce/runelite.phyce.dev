<?php

use App\Services\PluginPreviewImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
	$this->storagePath = sys_get_temp_dir().'/plugin-name-encoding-'.uniqid();
	File::ensureDirectoryExists($this->storagePath);
	$this->app->useStoragePath($this->storagePath);
});

afterEach(function (): void {
	File::deleteDirectory($this->storagePath);
});

function pluginNameEncodingPlugin(string $name): array
{
	return [
		'id' => crc32($name),
		'name' => $name,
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

function fakePluginNameEncodingApi(): void
{
	$history = [
		['count' => 100, 'date' => '2024-01-01T00:00:00Z'],
		['count' => 150, 'date' => '2024-02-01T00:00:00Z'],
		['count' => 120, 'date' => '2024-03-01T00:00:00Z'],
	];
	$fakes = [];

	foreach (['quest-helper', 'gpu.plus-2'] as $name) {
		$fakes["*/plugin/{$name}/history*"] = Http::response(['success' => true, 'data' => $history]);
		$fakes["*/plugin/{$name}/*"] = Http::response(['success' => true, 'data' => []]);
		$fakes["*/plugin/{$name}"] = Http::response(['success' => true, 'data' => pluginNameEncodingPlugin($name)]);
	}

	Http::fake($fakes + [
		'*/plugin/*' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function pluginNameEncodingLookups(): array
{
	return Http::recorded()
		->map(fn (array $pair): string => (string) parse_url($pair[0]->url(), PHP_URL_PATH))
		->filter(fn (string $path): bool => str_starts_with($path, '/plugin/'))
		->values()
		->all();
}

function pluginNameEncodingStoredFiles(): array
{
	$folder = storage_path('app/og');

	return File::isDirectory($folder) ? File::allFiles($folder) : [];
}

test('a plugin address with an encoded question mark or hash answers 404, writes no file and only asks the api for the whole name', function (string $address): void {
	fakePluginNameEncodingApi();

	$this->get($address)->assertNotFound();

	expect(pluginNameEncodingStoredFiles())->toBe([])
		->and(pluginNameEncodingLookups())->not->toBeEmpty()
		->and(pluginNameEncodingLookups())->each->toMatch('#^/plugin/(quest-helper|Quest-Helper)(%3F|%23)#');
})->with([
	'the plugin page with a question mark' => ['/plugin/quest-helper%3Fx=1'],
	'the plugin page with a hash' => ['/plugin/quest-helper%23x'],
	'the preview image with a question mark' => ['/og/quest-helper%3Fx=1.png'],
	'the preview image with a hash' => ['/og/quest-helper%23x.png'],
	'the installs download with a question mark' => ['/plugin/quest-helper%3Fx=1/installs/full'],
	'the old address with a question mark' => ['/quest-helper%3Fx=1'],
	'the old address with a hash' => ['/quest-helper%23x'],
	'the old address in capitals with a question mark' => ['/Quest-Helper%3Fx=1'],
	'the plugin page in capitals with a question mark' => ['/plugin/Quest-Helper%3Fx=1'],
]);

test('a real plugin still answers 200 for its page and its preview image, and its old address still redirects', function (): void {
	fakePluginNameEncodingApi();

	$this->get('/plugin/quest-helper')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('PluginDetail')->where('plugin.name', 'quest-helper'));

	$this->get('/og/quest-helper.png')
		->assertSuccessful()
		->assertHeader('Content-Type', 'image/png');

	$this->get('/quest-helper')
		->assertMovedPermanently()
		->assertHeader('Location', route('plugin.show', ['name' => 'quest-helper']));

	expect(File::exists(storage_path('app/og/'.PluginPreviewImage::VERSION.'/quest-helper.png')))->toBeTrue()
		->and(pluginNameEncodingStoredFiles())->toHaveCount(1);
});

test('a plugin name with dots, dashes and digits reaches the api unchanged', function (): void {
	fakePluginNameEncodingApi();

	$this->get('/plugin/gpu.plus-2')
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('PluginDetail')->where('plugin.name', 'gpu.plus-2'));

	expect(pluginNameEncodingLookups())->toContain('/plugin/gpu.plus-2')
		->and(collect(pluginNameEncodingLookups())->every(fn (string $path): bool => str_starts_with($path, '/plugin/gpu.plus-2')))->toBeTrue();
});
