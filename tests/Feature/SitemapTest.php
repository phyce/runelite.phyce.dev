<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SitemapTest extends TestCase
{
	private array $plugins = [];

	private bool $pluginsUnavailable = false;

	private array $removed = [];

	private bool $removedUnavailable = false;

	public function test_sitemap_lists_plugins_at_their_new_urls_only(): void
	{
		$this->plugins = [$this->plugin('quest-helper'), $this->plugin('timeline')];
		$this->fakeRuneliteApi();

		$locations = $this->sitemapLocations();

		foreach (['quest-helper', 'timeline'] as $name) {
			$this->assertContains(route('plugin.show', ['name' => $name]), $locations);
			$this->assertNotContains(url($name), $locations);
		}

		$this->assertSame([], array_values(array_filter(
			$locations,
			fn (string $location): bool => preg_match('#^https?://[^/]+/(quest-helper|timeline)$#', $location) === 1,
		)));
	}

	public function test_sitemap_lists_the_top_plugin_lists_under_plugins_and_none_of_their_old_addresses(): void
	{
		$this->plugins = [$this->plugin('quest-helper')];
		$this->fakeRuneliteApi();

		$locations = $this->sitemapLocations();

		foreach (['/plugins/top', '/plugins/top/absolute', '/plugins/top/relative'] as $path) {
			$this->assertContains(url($path), $locations);
		}

		$this->assertSame([], array_values(array_filter(
			$locations,
			fn (string $location): bool => preg_match('#^https?://[^/]+/top(/|\?|$)#', $location) === 1,
		)));
	}

	public function test_sitemap_is_cached_for_an_hour_then_rebuilt(): void
	{
		$this->freezeTime();
		$this->plugins = [$this->plugin('quest-helper')];
		$this->fakeRuneliteApi();

		$this->assertNotContains(route('plugin.show', ['name' => 'timeline']), $this->sitemapLocations());

		$this->plugins[] = $this->plugin('timeline');

		$this->travel(59)->minutes();

		$this->assertNotContains(route('plugin.show', ['name' => 'timeline']), $this->sitemapLocations());

		$this->travel(2)->minutes();

		$this->assertContains(route('plugin.show', ['name' => 'timeline']), $this->sitemapLocations());
	}

	public function test_the_homepage_no_longer_writes_the_sitemap(): void
	{
		$this->plugins = [$this->plugin('quest-helper')];
		$this->fakeRuneliteApi();

		$this->get(route('home'))->assertSuccessful();

		$this->assertFalse(Cache::has('sitemap.xml'));
	}

	public function test_an_api_outage_with_nothing_cached_is_a_503_and_is_not_cached(): void
	{
		$this->plugins = [$this->plugin('quest-helper')];
		$this->pluginsUnavailable = true;
		$this->fakeRuneliteApi();

		$this->get('/sitemap.xml')->assertServiceUnavailable();
		$this->assertFalse(Cache::has('sitemap.xml'));

		$this->pluginsUnavailable = false;

		$this->assertContains(route('plugin.show', ['name' => 'quest-helper']), $this->sitemapLocations());
	}

	public function test_an_empty_plugin_list_is_a_503_and_not_an_empty_sitemap(): void
	{
		$this->fakeRuneliteApi();

		$this->get('/sitemap.xml')->assertServiceUnavailable();
		$this->assertFalse(Cache::has('sitemap.xml'));
	}

	public function test_a_cached_sitemap_is_served_through_an_api_outage(): void
	{
		$this->plugins = [$this->plugin('quest-helper')];
		$this->fakeRuneliteApi();

		$this->sitemapLocations();

		$this->pluginsUnavailable = true;
		$this->travel(2)->minutes();

		$this->assertContains(route('plugin.show', ['name' => 'quest-helper']), $this->sitemapLocations());
	}

	public function test_sitemap_lists_the_archive_and_removed_plugin_pages(): void
	{
		$this->plugins = [$this->plugin('quest-helper')];
		$this->removed = [
			['name' => 'old-helper', 'removed_on' => '2024-05-06T07:08:09Z', 'removal_reason' => 'broken', 'removal_group' => 'broken'],
			['name' => 'undated-helper', 'removed_on' => null, 'removal_reason' => 'true', 'removal_group' => 'none'],
			['name' => 'details', 'renamed_to' => 'volcanic-mine', 'removed_on' => '2023-01-01T00:00:00Z'],
			['name' => 'quest-helper', 'removed_on' => '2022-01-01T00:00:00Z', 'removal_reason' => 'true'],
		];
		$this->fakeRuneliteApi();

		$entries = $this->sitemapEntries();

		$this->assertSame(['changefreq' => 'weekly', 'priority' => '0.6', 'lastmod' => null], $entries[route('archive')]);
		$this->assertSame('monthly', $entries[route('plugin.show', ['name' => 'old-helper'])]['changefreq']);
		$this->assertSame('0.4', $entries[route('plugin.show', ['name' => 'old-helper'])]['priority']);
		$this->assertStringStartsWith('2024-05-06T07:08:09', $entries[route('plugin.show', ['name' => 'old-helper'])]['lastmod']);
		$this->assertSame(['changefreq' => 'monthly', 'priority' => '0.4', 'lastmod' => null], $entries[route('plugin.show', ['name' => 'undated-helper'])]);
		$this->assertSame('0.7', $entries[route('plugin.show', ['name' => 'quest-helper'])]['priority']);
		$this->assertArrayNotHasKey(route('plugin.show', ['name' => 'details']), $entries);
		$this->assertArrayNotHasKey(url('details'), $entries);
		$this->assertSame([], array_values(array_filter(
			array_keys($entries),
			fn (string $location): bool => str_contains($location, 'details') || str_contains($location, 'volcanic-mine'),
		)));
		$this->assertCount(1, array_keys($this->sitemapLocations(), route('plugin.show', ['name' => 'quest-helper']), true));
	}

	public function test_sitemap_survives_the_removed_plugins_endpoint_being_down(): void
	{
		$this->plugins = [$this->plugin('quest-helper')];
		$this->removed = [['name' => 'old-helper', 'removed_on' => '2024-05-06T07:08:09Z']];
		$this->removedUnavailable = true;
		$this->fakeRuneliteApi();

		$locations = $this->sitemapLocations();

		$this->assertContains(route('plugin.show', ['name' => 'quest-helper']), $locations);
		$this->assertContains(route('archive'), $locations);
		$this->assertNotContains(route('plugin.show', ['name' => 'old-helper']), $locations);
	}

	private function sitemapEntries(): array
	{
		$response = $this->get('/sitemap.xml')->assertSuccessful();

		$xml = simplexml_load_string($response->getContent());
		$entries = [];

		foreach ($xml->url as $url) {
			$entries[(string) $url->loc] = [
				'changefreq' => isset($url->changefreq) ? (string) $url->changefreq : null,
				'priority' => isset($url->priority) ? (string) $url->priority : null,
				'lastmod' => isset($url->lastmod) ? (string) $url->lastmod : null,
			];
		}

		return $entries;
	}

	private function sitemapLocations(): array
	{
		$response = $this->get('/sitemap.xml')->assertSuccessful();

		$xml = simplexml_load_string($response->getContent());
		$xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');

		return array_map('strval', $xml->xpath('//s:url/s:loc'));
	}

	private function fakeRuneliteApi(): void
	{
		Http::fake([
			'*/plugins' => fn () => $this->pluginsUnavailable
				? Http::response(['success' => false, 'data' => 'Plugin cache not yet available'], 503)
				: Http::response(['success' => true, 'data' => $this->plugins]),
			'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
			'*/tags' => Http::response(['success' => true, 'data' => ['computed_at' => 'now', 'count' => 0, 'tags' => []]]),
			'*/plugins/removed' => fn () => $this->removedUnavailable
				? Http::response(['success' => false, 'data' => 'No plugins found'], 503)
				: Http::response(['success' => true, 'data' => $this->removed]),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);
	}

	private function plugin(string $name): array
	{
		return [
			'id' => 1,
			'name' => $name,
			'display' => ucwords(str_replace('-', ' ', $name)),
			'author' => 'Author One',
			'description' => 'Does things.',
			'tags' => 'quests',
			'warning' => '',
			'updated_on' => '2024-06-01T00:00:00.000Z',
			'all_time_high' => 300,
			'current_installs' => 100,
		];
	}
}
