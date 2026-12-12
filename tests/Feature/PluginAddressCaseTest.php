<?php

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function pluginAddressCasePlugin(string $name, array $extra = []): array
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
		...$extra,
	];
}

function fakePluginAddressCaseApi(): void
{
	Http::fake([
		'*/plugin/quest-helper/*' => Http::response(['success' => true, 'data' => []]),
		'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => pluginAddressCasePlugin('quest-helper')]),
		'*/plugin/old-helper' => Http::response(['success' => true, 'data' => pluginAddressCasePlugin('old-helper', ['renamed_to' => 'quest-helper'])]),
		'*/plugin/*' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function pluginAddressCaseLookups(): array
{
	return Http::recorded()
		->map(fn (array $pair): ?string => preg_match('#(/plugin/[^/]+)$#', (string) parse_url($pair[0]->url(), PHP_URL_PATH), $match) === 1 ? $match[1] : null)
		->filter()
		->values()
		->all();
}

test('an upper-case plugin address is sent in one hop to the lower-case plugin page', function (string $address, string $queryString): void {
	fakePluginAddressCaseApi();
	$target = route('plugin.show', ['name' => 'quest-helper']).$queryString;

	$response = $this->get($address);

	$response->assertMovedPermanently()
		->assertHeader('Location', $target);

	$this->get($response->headers->get('Location'))
		->assertSuccessful()
		->assertInertia(fn ($page) => $page->component('PluginDetail')->where('plugin.name', 'quest-helper'));
})->with([
	'the plugin page' => ['/plugin/Quest-Helper', ''],
	'the old plugin address' => ['/Quest-Helper', ''],
	'all capitals' => ['/plugin/QUEST-HELPER', ''],
	'a query string' => ['/plugin/Quest-Helper?range=30d&utm_source=x', '?range=30d&utm_source=x'],
	'the old plugin address with a query string' => ['/Quest-Helper?range=30d', '?range=30d'],
	'a renamed plugin' => ['/plugin/Old-Helper', ''],
	'a renamed plugin at the old address' => ['/Old-Helper', ''],
]);

test('a name that exists in neither spelling answers 404', function (string $address, array $lookups): void {
	fakePluginAddressCaseApi();

	$this->get($address)->assertNotFound();

	expect(pluginAddressCaseLookups())->toBe($lookups);
})->with([
	'upper-case plugin page' => ['/plugin/No-Such-Plugin-Xyz', ['/plugin/No-Such-Plugin-Xyz', '/plugin/no-such-plugin-xyz']],
	'upper-case old address' => ['/No-Such-Plugin-Xyz', ['/plugin/No-Such-Plugin-Xyz', '/plugin/no-such-plugin-xyz']],
	'lower-case plugin page' => ['/plugin/no-such-plugin-xyz', ['/plugin/no-such-plugin-xyz']],
	'lower-case old address' => ['/no-such-plugin-xyz', ['/plugin/no-such-plugin-xyz']],
]);

test('a plugin found under its own name is looked up once', function (): void {
	fakePluginAddressCaseApi();

	$this->get('/plugin/quest-helper')->assertSuccessful();

	expect(pluginAddressCaseLookups())->toBe(['/plugin/quest-helper']);
});

test('an upper-case address asks the api for its own spelling, then the lower-case one', function (): void {
	fakePluginAddressCaseApi();

	$this->get('/plugin/Quest-Helper')->assertMovedPermanently();

	expect(pluginAddressCaseLookups())->toBe(['/plugin/Quest-Helper', '/plugin/quest-helper']);
});
