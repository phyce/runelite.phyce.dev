<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class);

function structuredDataAddressPlugin(string $name, string $display): array
{
	return [
		'id' => crc32($name),
		'name' => $name,
		'display' => $display,
		'author' => 'Mr. Sableye',
		'description' => "{$display} does things.",
		'tags' => 'overlay',
		'warning' => '',
		'created_on' => '2020-01-01T00:00:00.000Z',
		'updated_on' => '2024-06-01T00:00:00.000Z',
		'all_time_high' => 300,
		'current_installs' => 100,
	];
}

function structuredDataAddressPlugins(): array
{
	return [
		structuredDataAddressPlugin('quest-helper', 'Quest Helper'),
		structuredDataAddressPlugin('tile-packs', 'Tile Packs'),
	];
}

function structuredDataAddressEndpoints(): array
{
	return [
		'rate_limit' => ['per_minute' => 120, 'burst' => 60],
		'response' => 'Every response is JSON wrapped as {"success": true, "data": ...}.',
		'groups' => [[
			'key' => 'plugins',
			'label' => 'Plugins',
			'endpoints' => [[
				'id' => 'plugins',
				'method' => 'GET',
				'path' => '/plugins',
				'summary' => 'Summary of plugins',
				'description' => 'Description of plugins.',
				'updates' => 'Hourly',
				'params' => [],
				'example' => '/plugins',
			]],
		]],
	];
}

function fakeStructuredDataAddressApi(): void
{
	$plugins = structuredDataAddressPlugins();

	Http::fake([
		'*/plugins' => Http::response(['success' => true, 'data' => $plugins]),
		'*/plugins/top' => Http::response(['success' => true, 'data' => [
			'rankings' => array_map(fn (array $plugin, int $index): array => ['rank' => $index + 1, 'plugin' => $plugin], $plugins, array_keys($plugins)),
		]]),
		'*/plugin/quest-helper/*' => Http::response(['success' => true, 'data' => []]),
		'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => $plugins[0]]),
		'*/tags/overlay' => Http::response(['success' => true, 'data' => [
			'slug' => 'overlay', 'name' => 'overlay', 'aliases' => null,
			'plugin_count' => 2, 'total_installs' => 200, 'peak_installs' => 600,
			'plugins' => array_map(fn (array $plugin): array => ['plugin' => $plugin, 'other_tags' => []], $plugins),
		]]),
		'*/developers/mr-sableye' => Http::response(['success' => true, 'data' => [
			'slug' => 'mr-sableye', 'name' => 'Mr. Sableye', 'aliases' => null,
			'plugin_count' => 2, 'total_installs' => 200, 'peak_installs' => 600,
			'plugins' => array_map(fn (array $plugin): array => ['plugin' => $plugin, 'coauthors' => null], $plugins),
			'inactive_plugins' => [],
		]]),
		'*/endpoints' => Http::response(['success' => true, 'data' => structuredDataAddressEndpoints()]),
		'*/hub/stats' => Http::response(['success' => true, 'data' => [
			'generated_at' => '2026-10-05T02:30:00Z',
			'day_start_hour_utc' => 0,
			'first_day' => '2026-10-01',
			'last_day' => '2026-10-02',
			'columns' => ['date', 'plugins', 'installs'],
			'rows' => [['2026-10-01', 1000, 2000000], ['2026-10-02', 1001, 2000100]],
			'undated_removed' => 0,
		]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function structuredDataAddressHead(TestResponse $response): array
{
	$document = new DOMDocument;
	$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR);
	$head = new DOMXPath($document);

	$blocks = array_map(
		fn (DOMNode $node): mixed => json_decode($node->textContent, true),
		iterator_to_array($head->query('//script[@type="application/ld+json"]')),
	);

	return [$head->evaluate('string(//link[@rel="canonical"]/@href)'), $blocks];
}

function structuredDataAddressUrls(mixed $node, ?string $key = null): array
{
	if (! is_array($node)) {
		return $key === 'url' && is_string($node) ? [$node] : [];
	}

	$urls = [];

	foreach ($node as $childKey => $value) {
		$urls = [...$urls, ...structuredDataAddressUrls($value, is_int($childKey) ? $key : $childKey)];
	}

	return $urls;
}

test('the structured data of every page names the page by its canonical address', function (string $address, string $routeName, string $type): void {
	fakeStructuredDataAddressApi();

	[$canonical, $blocks] = structuredDataAddressHead($this->get($address)->assertSuccessful());

	expect($blocks)->toHaveCount(1)
		->and($blocks[0]['@type'])->toBe($type)
		->and($blocks[0]['url'] ?? null)->toBe($canonical)
		->and($canonical)->toBe(route($routeName, match ($routeName) {
			'plugin.show' => ['name' => 'quest-helper'],
			'developers.show' => ['username' => 'mr-sableye'],
			'tag.show' => ['slug' => 'overlay'],
			default => [],
		}))
		->and(array_filter(structuredDataAddressUrls($blocks), fn (string $url): bool => str_contains($url, 'runelite.net')))->toBe([]);
})->with([
	'home' => ['/', 'home', 'WebSite'],
	'all plugins' => ['/plugins', 'plugins.index', 'WebPage'],
	'a plugin' => ['/plugin/quest-helper', 'plugin.show', 'SoftwareApplication'],
	'top 100' => ['/plugins/top', 'plugins.top', 'ItemList'],
	'most popular' => ['/plugins/top/absolute', 'plugins.top.absolute', 'WebPage'],
	'fastest growing' => ['/plugins/top/relative', 'plugins.top.relative', 'WebPage'],
	'developers' => ['/developers', 'developers.index', 'WebPage'],
	'top developers' => ['/developers/top', 'developers.top', 'ItemList'],
	'most popular developers' => ['/developers/popular', 'developers.popular', 'ItemList'],
	'fastest growing developers' => ['/developers/growing', 'developers.growing', 'ItemList'],
	'a developer' => ['/developers/mr-sableye', 'developers.show', 'Person'],
	'tags' => ['/tags', 'tags.index', 'ItemList'],
	'tag cloud' => ['/tags/cloud', 'tags.cloud', 'WebPage'],
	'top tags' => ['/tags/top', 'tags.top', 'ItemList'],
	'most popular tags' => ['/tags/popular', 'tags.popular', 'ItemList'],
	'fastest growing tags' => ['/tags/growing', 'tags.growing', 'ItemList'],
	'a tag' => ['/tag/overlay', 'tag.show', 'ItemList'],
	'about' => ['/about', 'about', 'AboutPage'],
	'archive' => ['/archive', 'archive', 'CollectionPage'],
	'history' => ['/history', 'history', 'CollectionPage'],
	'api' => ['/api', 'api.documentation', 'WebAPI'],
	'stats' => ['/stats', 'stats', 'Dataset'],
]);

test('plugin lists in structured data point at this site and keep the plugin hub as sameAs', function (string $address, string $listKey): void {
	fakeStructuredDataAddressApi();

	[, $blocks] = structuredDataAddressHead($this->get($address)->assertSuccessful());

	$items = array_map(fn (array $entry): array => $entry['item'] ?? $entry, $blocks[0][$listKey]);

	expect(array_column($items, 'url'))->toBe([
		route('plugin.show', ['name' => 'quest-helper']),
		route('plugin.show', ['name' => 'tile-packs']),
	])
		->and(array_column($items, 'sameAs'))->toBe([
			'https://runelite.net/plugin-hub/show/quest-helper',
			'https://runelite.net/plugin-hub/show/tile-packs',
		])
		->and(array_column($items, 'name'))->toBe(['Quest Helper', 'Tile Packs']);
})->with([
	'top 100' => ['/plugins/top', 'itemListElement'],
	'a tag' => ['/tag/overlay', 'itemListElement'],
	'a developer' => ['/developers/mr-sableye', 'owns'],
]);
