<?php

namespace Tests\Feature;

use DOMDocument;
use DOMNode;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Tag pages mirror the developer section and are backed by the API's tag
 * endpoints (/tags, /tags/top, /tags/top/popular, /tags/top/growing,
 * /tags/{slug}). These tests pin the index payload, period resolution,
 * detail pass-through, canonical redirects, 404s, the sitemap, and the
 * plugin-page tag links.
 */
class TagPagesTest extends TestCase
{
	public function test_tag_index_lists_every_tag_including_rare_ones(): void
	{
		$this->fakeRuneliteApi();

		$response = $this->get(route('tags.index'));

		$response->assertSuccessful();

		$props = $response->viewData('page')['props'];

		$this->assertSame(['overlay', 'skilling', 'rare-tag'], array_column($props['tags'], 'slug'));
		$this->assertArrayNotHasKey('first_used', $props['tags'][0]);
	}

	public function test_cloud_page_maps_every_tag_by_plugin_count(): void
	{
		$this->fakeRuneliteApi();

		$response = $this->get(route('tags.cloud'));

		$response->assertSuccessful();

		$props = $response->viewData('page')['props'];

		$this->assertSame(['overlay', 'skilling', 'rare-tag'], array_column($props['nodes'], 0));
		$this->assertSame(['rare-tag', 'rare tag', 1, 5], $props['nodes'][2]);
		$this->assertSame([], $props['links']);
		$this->assertArrayNotHasKey('searchTags', $props);
	}

	public function test_top_page_passes_rankings_through(): void
	{
		$this->fakeRuneliteApi();

		$response = $this->get(route('tags.top'));

		$response->assertSuccessful();

		$entries = $response->viewData('page')['props']['rankings']['entries'];

		$this->assertSame([1, 2], array_column($entries, 'rank'));
	}

	public function test_popular_page_resolves_period_and_rejects_invalid_values(): void
	{
		$this->fakeRuneliteApi();

		$this->get(route('tags.popular', ['period' => 'week']))
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('period', 'week'));

		$this->get(route('tags.popular', ['period' => 'bogus']))
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('period', 'month'));
	}

	public function test_growing_page_rejects_all_time_period(): void
	{
		$this->fakeRuneliteApi();

		$this->get(route('tags.growing', ['period' => 'all']))
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('period', 'month'));
	}

	public function test_tag_detail_passes_api_payload_through(): void
	{
		$this->fakeRuneliteApi();

		$response = $this->get(route('tag.show', ['slug' => 'skilling']));

		$response->assertSuccessful();

		$tag = $response->viewData('page')['props']['tag'];

		$this->assertSame('skilling', $tag['name']);
		$this->assertSame(['wood-helper'], array_column(array_column($tag['plugins'], 'plugin'), 'name'));
		$this->assertSame('Skilling Plugins | RuneLite Plugin Stats', $response->viewData('page')['props']['title']);
		$this->assertSame('Skilling Plugins', $response->viewData('page')['props']['heading']);
	}

	public function test_tag_detail_head_carries_its_title(): void
	{
		$this->fakeRuneliteApi();

		$head = $this->headOf($this->get(route('tag.show', ['slug' => 'skilling']))->assertSuccessful()->getContent());

		$this->assertSame('Skilling Plugins | RuneLite Plugin Stats', $head->evaluate('string(//title)'));
		$this->assertSame('Skilling Plugins | RuneLite Plugin Stats', $head->evaluate('string(//meta[@property="og:title"]/@content)'));
		$this->assertSame('Skilling Plugins | RuneLite Plugin Stats', $head->evaluate('string(//meta[@name="twitter:title"]/@content)'));
		$this->assertSame(route('tag.show', ['slug' => 'skilling']), $head->evaluate('string(//link[@rel="canonical"]/@href)'));
		$this->assertSame('Wood Helper is the only RuneLite plugin tagged Skilling. See its install count, all-time high, and growth trend.', $head->evaluate('string(//meta[@name="description"]/@content)'));
		$this->assertStringNotContainsString('—', $head->evaluate('string(//title)'));
	}

	public function test_a_tag_with_several_plugins_names_three_of_them_and_no_install_total(): void
	{
		$plugins = array_map(
			fn (array $names): array => ['plugin' => ['name' => $names[0], 'display' => $names[1]] + $this->woodHelper(), 'other_tags' => []],
			[['wood-helper', 'Wood Helper'], ['fish-helper', 'Fish Helper'], ['mine-helper', 'Mine Helper'], ['cook-helper', 'Cook Helper']],
		);

		Http::fake(['*/tags/skilling' => Http::response(['success' => true, 'data' => ['plugin_count' => 4, 'total_installs' => 2468135, 'plugins' => $plugins] + $this->skillingProfile()])]);
		$this->fakeRuneliteApi();

		$head = $this->headOf($this->get(route('tag.show', ['slug' => 'skilling']))->assertSuccessful()->getContent());
		$description = '4 RuneLite plugins tagged Skilling, including Wood Helper, Fish Helper, Mine Helper. Install counts, all-time highs, and growth trends.';
		$descriptions = [
			$head->evaluate('string(//meta[@name="description"]/@content)'),
			$head->evaluate('string(//meta[@property="og:description"]/@content)'),
			$head->evaluate('string(//meta[@name="twitter:description"]/@content)'),
			json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true)['description'],
		];

		$this->assertSame(array_fill(0, 4, $description), $descriptions);

		foreach ($descriptions as $text) {
			$this->assertStringNotContainsString('2,468,135', $text);
		}
	}

	public function test_the_server_html_of_a_tag_page_holds_the_heading(): void
	{
		$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');

		try {
			Http::connectTimeout(1)->timeout(2)->get($ssrUrl.'/health');
		} catch (ConnectionException) {
			$this->markTestSkipped("No SSR server answers at {$ssrUrl}, so there is no server HTML to check.");
		}

		$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

		config(['inertia.ssr.throw_on_error' => true]);
		Http::preventStrayRequests();
		Http::allowStrayRequests([$ssrUrl.'/*']);
		Http::fake([
			$apiUrl.'/tags/skilling' => Http::response(['success' => true, 'data' => $this->skillingProfile()]),
			$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
		]);

		$html = $this->headOf($this->get(route('tag.show', ['slug' => 'skilling']))->assertSuccessful()->getContent());
		$texts = fn (string $path): array => array_map(fn (DOMNode $node): string => trim($node->textContent), iterator_to_array($html->query($path)));

		$this->assertSame(1, $html->query('//div[@id="app"][@data-server-rendered="true"]')->length);
		$this->assertSame(['Skilling Plugins'], $texts('//h1'));
		$this->assertSame(1, $html->query('//main//h1')->length);
		$this->assertSame(['Skilling Plugins | RuneLite Plugin Stats'], array_values(array_unique($texts('//title'))));
		$this->assertStringContainsString('RuneLite plugins tagged skilling, ranked by install count.', preg_replace('/\s+/', ' ', $html->evaluate('string(//main)')));
	}

	private function headOf(string $html): DOMXPath
	{
		$document = new DOMDocument;
		$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR);

		return new DOMXPath($document);
	}

	public function test_tag_detail_redirects_other_spellings_to_the_canonical_slug(): void
	{
		Http::fake(['*/tags/Skilling' => Http::response(['success' => true, 'data' => $this->skillingProfile()])]);
		$this->fakeRuneliteApi();

		$this->get('/tag/Skilling')
			->assertMovedPermanently()
			->assertRedirect(route('tag.show', ['slug' => 'skilling']));
	}

	public function test_unknown_tag_returns_404(): void
	{
		$this->fakeRuneliteApi();

		$this->get('/tag/not-a-real-tag')->assertNotFound();
	}

	public function test_a_tag_slug_that_reaches_an_api_ranking_returns_404(): void
	{
		$this->fakeRuneliteApi();

		$this->get('/tag/top')->assertNotFound();
	}

	public function test_sitemap_lists_every_tag_including_rare_ones(): void
	{
		$this->fakeRuneliteApi();

		$this->get('/sitemap.xml')
			->assertSuccessful()
			->assertSee(route('tags.cloud'), false)
			->assertSee(route('tag.show', ['slug' => 'overlay']), false)
			->assertSee(route('tag.show', ['slug' => 'rare-tag']), false);
	}

	public function test_plugin_detail_links_its_tags(): void
	{
		$this->fakeRuneliteApi();

		$response = $this->get(route('plugin.show', ['name' => 'better-mining']));

		$response->assertSuccessful();

		$this->assertSame(
			[
				['slug' => 'mining', 'label' => 'mining'],
				['slug' => 'grand-exchange', 'label' => 'Grand Exchange'],
			],
			$response->viewData('page')['props']['tagLinks'],
		);
	}

	private function fakeRuneliteApi(): void
	{
		$overlay = ['slug' => 'overlay', 'name' => 'overlay', 'plugin_count' => 165, 'total_installs' => 2467871, 'first_used' => '2020-02-27T22:24:06Z'];
		$skilling = ['slug' => 'skilling', 'name' => 'skilling', 'plugin_count' => 63, 'total_installs' => 1000000, 'first_used' => '2020-01-03T19:14:40Z'];
		$rare = ['slug' => 'rare-tag', 'name' => 'rare tag', 'plugin_count' => 1, 'total_installs' => 5, 'first_used' => '2024-01-01T00:00:00Z'];

		$rankEntry = fn (int $rank, array $tag): array => $tag + [
			'rank' => $rank,
			'absolute_growth' => 100,
			'pct_growth' => 1.5,
			'growth_base' => 1000,
		];

		$betterMining = [
			'id' => 2,
			'name' => 'better-mining',
			'display' => 'Better Mining',
			'author' => 'Author Two',
			'description' => 'Mining overlays.',
			'tags' => 'mining, Grand Exchange',
			'warning' => '',
			'updated_on' => '2024-06-01T00:00:00.000Z',
			'all_time_high' => 900,
			'current_installs' => 500,
		];

		Http::fake([
			'*/tags/top/popular*' => Http::response(['success' => true, 'data' => [
				'window' => 'week', 'computed_at' => 'now', 'entries' => [$rankEntry(1, $overlay)],
			]]),
			'*/tags/top/growing*' => Http::response(['success' => true, 'data' => [
				'window' => 'week', 'computed_at' => 'now', 'entries' => [$rankEntry(1, $skilling)],
			]]),
			'*/tags/top' => Http::response(['success' => true, 'data' => [
				'computed_at' => 'now', 'entries' => [$rankEntry(1, $overlay), $rankEntry(2, $skilling)],
			]]),
			'*/tags/skilling' => Http::response(['success' => true, 'data' => $this->skillingProfile()]),
			'*/tags/not-a-real-tag' => Http::response(['success' => false, 'data' => 'Tag not found'], 404),
			'*/tags' => Http::response(['success' => true, 'data' => [
				'computed_at' => 'now', 'count' => 3316, 'tags' => [$overlay, $skilling, $rare],
			]]),
			'*/plugin/better-mining' => Http::response(['success' => true, 'data' => $betterMining]),
			'*/plugin/better-mining/*' => Http::response(['success' => true, 'data' => []]),
			'*/plugins' => Http::response(['success' => true, 'data' => [$this->woodHelper(), $betterMining]]),
			'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);
	}

	/** @return array<string, mixed> */
	private function skillingProfile(): array
	{
		return [
			'slug' => 'skilling', 'name' => 'skilling', 'aliases' => null,
			'plugin_count' => 1, 'first_used' => '2020-01-03T19:14:40Z', 'days_used' => 2413,
			'last_updated' => '2026-07-29T15:14:23Z', 'days_since_update' => 15,
			'total_installs' => 100, 'peak_installs' => 300,
			'ranks' => ['installs' => 2],
			'plugins' => [['plugin' => $this->woodHelper(), 'other_tags' => ['woodcutting']]],
		];
	}

	/** @return array<string, mixed> */
	private function woodHelper(): array
	{
		return [
			'id' => 1,
			'name' => 'wood-helper',
			'display' => 'Wood Helper',
			'author' => 'Author One',
			'description' => 'Helps with woodcutting.',
			'tags' => 'skilling, woodcutting',
			'warning' => '',
			'updated_on' => '2024-06-01T00:00:00.000Z',
			'all_time_high' => 300,
			'current_installs' => 100,
		];
	}
}
