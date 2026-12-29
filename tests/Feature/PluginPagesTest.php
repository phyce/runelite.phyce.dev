<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Closure;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PluginPagesTest extends TestCase
{
	public function test_plugin_page_renders_at_its_new_url_with_every_canonical_reference_on_it(): void
	{
		$this->fakeRuneliteApi();

		$url = route('plugin.show', ['name' => 'quest-helper']);

		$this->assertStringEndsWith('/plugin/quest-helper', $url);

		$html = $this->get('/plugin/quest-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->component('PluginDetail')->where('plugin.name', 'quest-helper'))
			->getContent();

		$head = new DOMXPath($this->parseHtml($html));
		$jsonLd = json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true);

		$this->assertSame($url, $head->evaluate('string(//link[@rel="canonical"]/@href)'));
		$this->assertSame($url, $head->evaluate('string(//meta[@property="og:url"]/@content)'));
		$this->assertSame($url, $jsonLd['url']);
		$this->assertSame(route('og.image', ['name' => 'quest-helper']), $head->evaluate('string(//meta[@property="og:image"]/@content)'));
	}

	public function test_old_plugin_url_redirects_permanently_in_one_hop(): void
	{
		$this->fakeRuneliteApi();

		$response = $this->get('/quest-helper');

		$response->assertMovedPermanently();
		$response->assertHeader('Location', route('plugin.show', ['name' => 'quest-helper']));
		$this->assertMatchesRegularExpression('#^https?://[^/]+/plugin/quest-helper$#', $response->headers->get('Location'));

		$this->get($response->headers->get('Location'))
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->component('PluginDetail'));
	}

	public function test_the_redirect_keeps_the_url_query_string_exactly_and_ignores_cookie_params(): void
	{
		$this->fakeRuneliteApi();

		$response = $this->withCookie('getParams', json_encode(['period' => 'week']))
			->get('/quest-helper?utm_source=newsletter&range=month');

		$response->assertMovedPermanently();
		$response->assertHeader('Location', route('plugin.show', ['name' => 'quest-helper']).'?utm_source=newsletter&range=month');
		$this->assertSame(
			['period' => 'week', 'range' => 'month'],
			json_decode($response->getCookie('getParams')->getValue(), true),
		);
	}

	public function test_a_cookie_alone_adds_no_query_string_to_the_redirect(): void
	{
		$this->fakeRuneliteApi();

		$this->withCookie('getParams', json_encode(['period' => 'week', 'range' => 'month']))
			->get('/quest-helper')
			->assertMovedPermanently()
			->assertHeader('Location', route('plugin.show', ['name' => 'quest-helper']));
	}

	public function test_an_unknown_name_is_a_404_and_not_a_redirect(): void
	{
		$this->fakeRuneliteApi();

		$this->get('/not-a-plugin')
			->assertNotFound()
			->assertHeaderMissing('Location');
	}

	public function test_an_api_outage_on_an_old_url_is_a_503_and_not_a_404(): void
	{
		$this->fakeRuneliteApi(['*/plugin/quest-helper' => Http::response(['success' => false, 'data' => 'Error reading plugin cache'], 500)]);

		$this->get('/quest-helper')
			->assertServiceUnavailable()
			->assertHeaderMissing('Location');
	}

	public function test_the_timeline_plugin_redirects_like_any_other(): void
	{
		$this->fakeRuneliteApi();

		$this->get('/timeline')
			->assertMovedPermanently()
			->assertHeader('Location', route('plugin.show', ['name' => 'timeline']));

		$this->assertStringEndsWith('/plugin/timeline', route('plugin.show', ['name' => 'timeline']));
	}

	public function test_repeated_old_url_requests_are_redirected_every_time_and_never_cached(): void
	{
		$this->fakeRuneliteApi();

		$target = route('plugin.show', ['name' => 'quest-helper']);
		$inertiaVisit = [
			'X-Inertia' => 'true',
			'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
		];

		$this->get('/quest-helper?range=week')
			->assertMovedPermanently()
			->assertHeader('Location', "{$target}?range=week")
			->assertHeader('X-Cache', 'MISS');

		$this->get('/quest-helper?range=week')
			->assertMovedPermanently()
			->assertHeader('Location', "{$target}?range=week")
			->assertHeader('X-Cache', 'MISS');

		$this->get('/quest-helper', $inertiaVisit)
			->assertMovedPermanently()
			->assertHeader('Location', $target)
			->assertHeader('X-Cache', 'MISS');

		$this->get('/quest-helper', $inertiaVisit)
			->assertMovedPermanently()
			->assertHeader('Location', $target)
			->assertHeader('X-Cache', 'MISS');

		$this->get($target)->assertSuccessful()->assertHeader('X-Cache', 'MISS');
		$this->get($target)->assertSuccessful()->assertHeader('X-Cache', 'HIT');
		$this->get('/quest-helper')->assertMovedPermanently()->assertHeader('Location', $target);
	}

	#[DataProvider('chartWindowQueries')]
	public function test_chart_window_parameters_do_not_reach_the_api_or_the_canonical(string $query, array $cookie): void
	{
		$this->fakeRuneliteApi();

		$url = route('plugin.show', ['name' => 'quest-helper']);
		$request = $cookie === [] ? $this : $this->withCookie('getParams', json_encode($cookie));

		$html = $request->get("/plugin/quest-helper?{$query}")
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->component('PluginDetail')->where('plugin.name', 'quest-helper'))
			->getContent();

		$head = new DOMXPath($this->parseHtml($html));

		$this->assertSame($url, $head->evaluate('string(//link[@rel="canonical"]/@href)'));
		$this->assertSame($url, $head->evaluate('string(//meta[@property="og:url"]/@content)'));

		Http::assertSent(fn (ApiRequest $apiRequest): bool => str_ends_with(parse_url($apiRequest->url(), PHP_URL_PATH) ?? '', '/plugin/quest-helper')
			&& parse_url($apiRequest->url(), PHP_URL_QUERY) === null);
		Http::assertNotSent(fn (ApiRequest $apiRequest): bool => str_ends_with(parse_url($apiRequest->url(), PHP_URL_PATH) ?? '', '/plugin/quest-helper')
			&& parse_url($apiRequest->url(), PHP_URL_QUERY) !== null);
		Http::assertNotSent(fn (ApiRequest $apiRequest): bool => preg_match('/[?&](range|from|to|fromdate|todate)=/', $apiRequest->url()) === 1);
	}

	public static function chartWindowQueries(): array
	{
		return [
			'from and to' => ['from=2026-01-01&to=2026-02-01', []],
			'old range' => ['range=week', []],
			'old fromdate and todate' => ['fromdate=2026-06-01&todate=2026-06-20', []],
			'range from the cookie' => ['from=2026-01-01&to=2026-02-01', ['range' => 'month']],
		];
	}

	public function test_the_meta_description_gives_the_release_date_day_first_in_utc(): void
	{
		$this->fakeRuneliteApi($this->pluginOverride(['created_on' => '2020-01-01T01:30:00+02:00']));

		$head = new DOMXPath($this->parseHtml($this->get('/plugin/quest-helper')->assertSuccessful()->getContent()));

		$this->assertSame(
			'Quest Helper is a RuneLite plugin by Author One, released 31 December 2019. Quest Helper does things.',
			$head->evaluate('string(//meta[@name="description"]/@content)'),
		);
	}

	public function test_credit_phrases_in_the_author_field_name_the_credited_developers(): void
	{
		$this->fakeRuneliteApi($this->pluginOverride(['author' => 'Original by Mouldy, QoL Edit by TheRailgun']) + [
			'*/developers' => Http::response(['success' => true, 'data' => ['developers' => [
				$this->developer('mouldy', 'Mouldy'),
				$this->developer('therailgun', 'TheRailgun'),
			]]]),
		]);

		$this->get('/plugin/quest-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->where('plugin.author', 'Original by Mouldy, QoL Edit by TheRailgun')
				->has('developers', 2)
				->where('developers.0.name', 'Mouldy')
				->where('developers.0.slug', 'mouldy')
				->where('developers.0.plugin_count', 2)
				->where('developers.1.name', 'TheRailgun')
				->where('developers.1.slug', 'therailgun'));
	}

	#[DataProvider('authorFields')]
	public function test_the_author_field_is_split_into_developer_names(string $author, array $names): void
	{
		$this->fakeRuneliteApi($this->pluginOverride(['author' => $author]));

		$this->get('/plugin/quest-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->where('developers', fn ($developers): bool => collect($developers)->pluck('name')->all() === $names)
				->where('developers', fn ($developers): bool => collect($developers)->every(fn (array $developer): bool => $developer['slug'] === null)));
	}

	public static function authorFields(): array
	{
		return [
			'credit phrases without profiles' => ['Original by Mouldy, QoL Edit by TheRailgun', ['Mouldy', 'TheRailgun']],
			'credit phrase in any case' => ['Ported BY Someone', ['Someone']],
			'the last by wins' => ['Made by hand by Crafter', ['Crafter']],
			'by inside a word' => ['Abby', ['Abby']],
			'by inside words joined by and' => ['Bobby and Toby', ['Bobby', 'Toby']],
			'nothing after by' => ['Made by', ['Made by']],
			'only punctuation after by' => ['Made by !!', ['Made by !!']],
		];
	}

	public function test_a_hub_only_developer_follows_the_author_developers_with_their_slug_and_figures(): void
	{
		$this->fakeRuneliteApi($this->pluginOverride(['author' => 'Phyce, TheLouisHong']) + [
			'*/plugin/quest-helper/developers' => Http::response(['success' => true, 'data' => [
				['name' => 'Phyce', 'slug' => 'phyce'],
				['name' => 'TheLouisHong', 'slug' => 'louishong'],
				['name' => 'Banzaj', 'slug' => 'banzaj'],
			]]),
			'*/developers' => Http::response(['success' => true, 'data' => ['developers' => [
				$this->developer('banzaj', 'Banzaj', 1, 40, '2026-11-16T20:03:38Z'),
				$this->developer('louishong', 'LouisHong', 2, 4924, '2024-02-26T21:13:02Z'),
				$this->developer('phyce', 'Phyce', 3, 9000, '2020-05-01T00:00:00Z'),
			]]]),
		]);

		$this->get('/plugin/quest-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('developers', [
				$this->developer('phyce', 'Phyce', 3, 9000, '2020-05-01T00:00:00Z'),
				$this->developer('louishong', 'TheLouisHong', 2, 4924, '2024-02-26T21:13:02Z'),
				$this->developer('banzaj', 'Banzaj', 1, 40, '2026-11-16T20:03:38Z'),
			]));

		Http::assertSent(fn (ApiRequest $apiRequest): bool => parse_url($apiRequest->url(), PHP_URL_PATH) === '/plugin/quest-helper/developers');
	}

	public function test_an_author_name_links_the_page_its_person_has_under_another_slug(): void
	{
		$this->fakeRuneliteApi($this->pluginOverride(['author' => 'TheLouisHong, Former Helper']) + [
			'*/plugin/quest-helper/developers' => Http::response(['success' => true, 'data' => [
				['name' => 'TheLouisHong', 'slug' => 'louishong'],
				['name' => 'Former Helper', 'slug' => null],
			]]),
			'*/developers' => Http::response(['success' => true, 'data' => ['developers' => [
				$this->developer('louishong', 'LouisHong', 2, 4924, '2024-02-26T21:13:02Z'),
				$this->developer('former-helper', 'Former Helper'),
			]]]),
		]);

		$this->get('/plugin/quest-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('developers', [
				$this->developer('louishong', 'TheLouisHong', 2, 4924, '2024-02-26T21:13:02Z'),
				['slug' => null, 'name' => 'Former Helper', 'plugin_count' => null, 'total_installs' => null, 'contributing_since' => null],
			]));
	}

	#[DataProvider('unusableDeveloperListAnswers')]
	public function test_a_developer_list_answer_that_is_not_a_successful_list_keeps_the_author_matching(Closure $answer): void
	{
		$this->fakeRuneliteApi($this->pluginOverride(['author' => 'Original by Mouldy, QoL Edit by TheRailgun']) + [
			'*/plugin/quest-helper/developers' => $answer(),
			'*/developers' => Http::response(['success' => true, 'data' => ['developers' => [
				$this->developer('mouldy', 'Mouldy'),
				$this->developer('therailgun', 'TheRailgun'),
			]]]),
		]);

		$this->get('/plugin/quest-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('developers', [
				$this->developer('mouldy', 'Mouldy'),
				$this->developer('therailgun', 'TheRailgun'),
			]));

		Http::assertSent(fn (ApiRequest $apiRequest): bool => parse_url($apiRequest->url(), PHP_URL_PATH) === '/plugin/quest-helper/developers');
	}

	public static function unusableDeveloperListAnswers(): array
	{
		return [
			'not found' => [fn () => Http::response(['success' => false, 'data' => 'Plugin not found'], 404)],
			'cache not built' => [fn () => Http::response(['success' => false, 'data' => 'Developer metrics cache not yet available'], 503)],
			'server error' => [fn () => Http::response(['success' => false, 'data' => 'Error reading the plugin developers'], 500)],
			'unreachable' => [fn () => Http::failedConnection()],
			'not successful' => [fn () => Http::response(['success' => false, 'data' => []])],
			'not a list' => [fn () => Http::response(['success' => true, 'data' => ['developers' => []]])],
			'an entry without a name' => [fn () => Http::response(['success' => true, 'data' => [['slug' => 'mouldy']]])],
			'an empty slug' => [fn () => Http::response(['success' => true, 'data' => [['name' => 'Mouldy', 'slug' => '']]])],
		];
	}

	public function test_random_is_a_temporary_redirect_to_a_new_plugin_url(): void
	{
		$this->fakeRuneliteApi();

		$response = $this->get('/random');

		$response->assertFound();
		$response->assertHeader('Location', route('plugin.show', ['name' => 'quest-helper']));
		$this->assertStringContainsString('/plugin/', $response->headers->get('Location'));
	}

	private function parseHtml(string $html): DOMDocument
	{
		$document = new DOMDocument;
		$document->loadHTML($html, LIBXML_NOERROR);

		return $document;
	}

	private function fakeRuneliteApi(array $overrides = []): void
	{
		$questHelper = $this->plugin('quest-helper', 'Quest Helper');
		$timeline = $this->plugin('timeline', 'Timeline');

		Http::fake($overrides + [
			'*/plugins/random' => Http::response(['success' => true, 'data' => $questHelper]),
			'*/plugins' => Http::response(['success' => true, 'data' => [$questHelper, $timeline]]),
			'*/plugin/quest-helper/developers' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
			'*/plugin/quest-helper/*' => Http::response(['success' => true, 'data' => []]),
			'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => $questHelper]),
			'*/plugin/quest-helper?*' => Http::response(['success' => true, 'data' => $questHelper]),
			'*/plugin/timeline' => Http::response(['success' => true, 'data' => $timeline]),
			'*/plugin/not-a-plugin' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
			'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);
	}

	private function pluginOverride(array $fields): array
	{
		$questHelper = $fields + $this->plugin('quest-helper', 'Quest Helper');

		return [
			'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => $questHelper]),
			'*/plugin/quest-helper?*' => Http::response(['success' => true, 'data' => $questHelper]),
		];
	}

	private function developer(string $slug, string $name, int $pluginCount = 2, int $totalInstalls = 500, string $contributingSince = '2024-11-27T03:08:45Z'): array
	{
		return [
			'slug' => $slug,
			'name' => $name,
			'plugin_count' => $pluginCount,
			'total_installs' => $totalInstalls,
			'contributing_since' => $contributingSince,
		];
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
