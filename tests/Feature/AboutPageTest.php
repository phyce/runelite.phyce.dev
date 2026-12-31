<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AboutPageTest extends TestCase
{
	public function test_about_page_renders_the_about_component_without_calling_the_api(): void
	{
		withoutSeasonalLinks();
		$this->fakeRuneliteApi();

		$this->get('/about')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->component('About'));

		Http::assertNotSent(fn (ApiRequest $request): bool => str_starts_with($request->url(), rtrim(config('services.runelite_api.url'), '/')));
	}

	public function test_about_page_carries_its_title_description_canonical_and_json_ld(): void
	{
		$this->fakeRuneliteApi();

		$url = route('about');

		$this->assertMatchesRegularExpression('#^https?://[^/]+/about$#', $url);

		$head = new DOMXPath($this->parseHtml($this->get('/about')->assertSuccessful()->getContent()));
		$jsonLd = json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true);

		$titles = array_map(fn ($node): string => $node->textContent, iterator_to_array($head->query('//title')));

		$this->assertNotEmpty($titles);
		$this->assertSame(['About | RuneLite Plugin Stats'], array_values(array_unique($titles)));
		$this->assertSame(
			'What RuneLite Plugin Stats tracks, how the numbers are collected, and where the data comes from.',
			$head->evaluate('string(//meta[@name="description"]/@content)'),
		);
		$this->assertSame($url, $head->evaluate('string(//link[@rel="canonical"]/@href)'));
		$this->assertSame($url, $head->evaluate('string(//meta[@property="og:url"]/@content)'));
		$this->assertSame('index, follow', $head->evaluate('string(//meta[@name="robots"]/@content)'));
		$this->assertSame('AboutPage', $jsonLd['@type']);
		$this->assertSame('About RuneLite Plugin Stats', $jsonLd['name']);
		$this->assertSame($url, $jsonLd['url']);
	}

	public function test_sitemap_lists_the_about_page_monthly_at_half_priority(): void
	{
		$this->fakeRuneliteApi();

		$response = $this->get('/sitemap.xml')->assertSuccessful();

		$xml = simplexml_load_string($response->getContent());
		$xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
		$entries = $xml->xpath('//s:url[s:loc="'.route('about').'"]');

		$this->assertCount(1, $entries);
		$entries[0]->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
		$this->assertSame('monthly', (string) $entries[0]->xpath('s:changefreq')[0]);
		$this->assertSame('0.5', (string) $entries[0]->xpath('s:priority')[0]);
	}

	public function test_the_about_route_wins_over_a_plugin_named_about(): void
	{
		$this->fakeRuneliteApi([
			'*/plugin/about' => Http::response(['success' => true, 'data' => $this->plugin('about', 'About')]),
		]);

		$this->get('/about')
			->assertSuccessful()
			->assertHeaderMissing('Location')
			->assertInertia(fn ($page) => $page->component('About'));
	}

	private function parseHtml(string $html): DOMDocument
	{
		$document = new DOMDocument;
		$document->loadHTML($html, LIBXML_NOERROR);

		return $document;
	}

	private function fakeRuneliteApi(array $overrides = []): void
	{
		Http::fake($overrides + [
			'*/plugins' => Http::response(['success' => true, 'data' => [$this->plugin('quest-helper', 'Quest Helper')]]),
			'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
			'*/tags' => Http::response(['success' => true, 'data' => ['computed_at' => 'now', 'count' => 0, 'tags' => []]]),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);
	}

	private function plugin(string $name, string $display): array
	{
		return [
			'id' => 1,
			'name' => $name,
			'display' => $display,
			'author' => 'Author One',
			'description' => "{$display} does things.",
			'tags' => 'quests',
			'warning' => '',
			'created_on' => '2020-01-01T00:00:00.000Z',
			'updated_on' => '2024-06-01T00:00:00.000Z',
			'all_time_high' => 300,
			'current_installs' => 100,
		];
	}
}
