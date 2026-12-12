<?php

namespace Tests\Feature;

use App\Services\RemovalPresenter;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RemovedPluginPagesTest extends TestCase
{
	private string $storiesPath;

	protected function setUp(): void
	{
		parent::setUp();

		$this->storiesPath = sys_get_temp_dir().'/removed-plugin-stories-'.uniqid();
		File::ensureDirectoryExists($this->storiesPath);
		config(['stories.path' => $this->storiesPath]);
	}

	protected function tearDown(): void
	{
		File::deleteDirectory($this->storiesPath);

		parent::tearDown();
	}

	public function test_a_removed_plugin_page_renders_with_its_removal_notice(): void
	{
		$this->fakeRuneliteApi(['old-helper' => $this->removedPlugin('old-helper')]);

		$response = $this->get('/plugin/old-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->component('PluginDetail')
				->where('plugin.name', 'old-helper')
				->where('removal', [
					'removed_on' => '2024-05-06T07:08:09Z',
					'reason' => 'Unmaintained',
				])
				->where('related', [])
				->where('story', null));

		$head = new DOMXPath($this->parseHtml($response->getContent()));
		$jsonLd = json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true);
		$description = $head->evaluate('string(//meta[@name="description"]/@content)');

		$this->assertSame(['Old Helper | RuneLite Plugin Stats'], $this->titles($head));
		$this->assertSame(
			'Removed from the Plugin Hub on 6 May 2024. By Author Two, released 1 March 2021. Helped with old things.',
			$description,
		);
		$this->assertSame(route('plugin.show', ['name' => 'old-helper']), $head->evaluate('string(//link[@rel="canonical"]/@href)'));
		$this->assertSame('index, follow', $head->evaluate('string(//meta[@name="robots"]/@content)'));
		$this->assertSame('SoftwareApplication', $jsonLd['@type']);
		$this->assertSame(route('plugin.show', ['name' => 'old-helper']), $jsonLd['url']);
		$this->assertArrayNotHasKey('sameAs', $jsonLd);
		$this->assertArrayNotHasKey('interactionStatistic', $jsonLd);
	}

	public function test_the_removed_description_is_limited_to_160_characters(): void
	{
		$this->fakeRuneliteApi(['old-helper' => $this->removedPlugin('old-helper', ['description' => str_repeat('Long words here. ', 20)])]);

		$head = new DOMXPath($this->parseHtml($this->get('/plugin/old-helper')->assertSuccessful()->getContent()));
		$description = $head->evaluate('string(//meta[@name="description"]/@content)');

		$this->assertStringStartsWith('Removed from the Plugin Hub on 6 May 2024. ', $description);
		$this->assertLessThanOrEqual(163, mb_strlen($description));
		$this->assertStringEndsWith('...', $description);
	}

	public function test_an_undated_removal_still_renders_and_says_the_date_is_unknown(): void
	{
		$this->fakeRuneliteApi(['old-helper' => $this->removedPlugin('old-helper', ['removed_on' => null])]);

		$response = $this->get('/plugin/old-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->component('PluginDetail')
				->where('removal.removed_on', null)
				->where('removal.reason', 'Unmaintained'));

		$head = new DOMXPath($this->parseHtml($response->getContent()));

		$this->assertStringStartsWith(
			'Removed from the Plugin Hub. By Author Two',
			$head->evaluate('string(//meta[@name="description"]/@content)'),
		);
	}

	public function test_a_removed_plugin_with_only_a_name_renders(): void
	{
		$this->fakeRuneliteApi(['bare-plugin' => [
			'name' => 'bare-plugin',
			'removal_reason' => 'true',
			'removal_group' => 'none',
		]]);

		$response = $this->get('/plugin/bare-plugin')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->component('PluginDetail')
				->where('plugin.name', 'bare-plugin')
				->where('removal', ['removed_on' => null, 'reason' => 'No reason given'])
				->where('developers', [])
				->where('tagLinks', []));

		$head = new DOMXPath($this->parseHtml($response->getContent()));
		$jsonLd = json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true);

		$this->assertSame(['bare-plugin | RuneLite Plugin Stats'], $this->titles($head));
		$this->assertSame(
			'Removed from the Plugin Hub. Install stats and history for the bare-plugin RuneLite plugin.',
			$head->evaluate('string(//meta[@name="description"]/@content)'),
		);
		$this->assertSame('bare-plugin', $jsonLd['name']);
		$this->assertArrayNotHasKey('author', $jsonLd);
		$this->assertArrayNotHasKey('datePublished', $jsonLd);
	}

	public function test_the_reason_display_rules(): void
	{
		$presenter = app(RemovalPresenter::class);

		$this->assertSame('No reason given', $presenter->reason('true'));
		$this->assertSame('No reason given', $presenter->reason(' True. '));
		$this->assertSame('No reason given', $presenter->reason('none'));
		$this->assertSame('No reason given', $presenter->reason('"None"'));
		$this->assertSame('No reason given', $presenter->reason(''));
		$this->assertSame('No reason given', $presenter->reason('--'));
		$this->assertSame('No reason given', $presenter->reason(null));
		$this->assertSame('Deleted', $presenter->reason('deleted'));
		$this->assertSame('Unpublished', $presenter->reason('unpublished'));
		$this->assertSame('None of the above', $presenter->reason('none of the above'));
		$this->assertSame('True story', $presenter->reason('true story'));
		$this->assertSame('Freezes the client on login', $presenter->reason('freezes the client on login'));
		$this->assertSame("Disabled at the author's request.", $presenter->reason("Disabled at the author's request."));
	}

	public function test_the_reason_rules_reach_the_removal_notice(): void
	{
		$cases = [
			'reason-true' => ['true', 'No reason given'],
			'reason-none' => ['None.', 'No reason given'],
			'reason-deleted' => ['deleted', 'Deleted'],
			'reason-unpublished' => ['unpublished', 'Unpublished'],
			'reason-verbatim' => ['violates 3pc guidelines', 'Violates 3pc guidelines'],
		];

		$plugins = [];

		foreach ($cases as $name => [$reason]) {
			$plugins[$name] = $this->removedPlugin($name, ['removal_reason' => $reason]);
		}

		$this->fakeRuneliteApi($plugins);

		foreach ($cases as $name => [, $shown]) {
			$this->get("/plugin/{$name}")
				->assertSuccessful()
				->assertInertia(fn ($page) => $page->where('removal.reason', $shown));
		}
	}

	public function test_tag_links_on_a_removed_page_only_point_at_tags_that_have_a_page(): void
	{
		$this->fakeRuneliteApi(
			['old-helper' => $this->removedPlugin('old-helper', ['tags' => 'quests,gone tag'])],
			['*/tags' => Http::response(['success' => true, 'data' => ['computed_at' => 'now', 'count' => 1, 'tags' => [
				['slug' => 'quests', 'name' => 'quests', 'plugin_count' => 3, 'total_installs' => 10, 'first_used' => null],
			]]])],
		);

		$this->get('/plugin/old-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('tagLinks', [['slug' => 'quests', 'label' => 'quests']]));
	}

	public function test_a_listed_plugin_has_no_removal_notice_and_keeps_its_hub_reference(): void
	{
		$this->fakeRuneliteApi(['quest-helper' => $this->listedPlugin('quest-helper')]);

		$response = $this->get('/plugin/quest-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('removal', null)->where('story', null));

		$jsonLd = json_decode((new DOMXPath($this->parseHtml($response->getContent())))->evaluate('string(//script[@type="application/ld+json"])'), true);

		$this->assertSame('https://runelite.net/plugin-hub/show/quest-helper', $jsonLd['sameAs']);
		$this->assertSame(100, $jsonLd['interactionStatistic']['userInteractionCount']);
	}

	public function test_unavailable_reason_and_previous_names_reach_the_page_props(): void
	{
		$this->fakeRuneliteApi(['quest-helper' => $this->listedPlugin('quest-helper', [
			'unavailable_reason' => 'Waiting on a fix for the latest game update',
			'previous_names' => ['quest-guide', 'questing'],
		])]);

		$this->get('/plugin/quest-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->where('plugin.unavailable_reason', 'Waiting on a fix for the latest game update')
				->where('plugin.previous_names', ['quest-guide', 'questing'])
				->where('removal', null));
	}

	#[DataProvider('pluginStates')]
	public function test_the_plugin_history_reaches_the_page_props_unchanged(bool $isRemoved): void
	{
		$history = [
			['date' => '2026-07-26', 'type' => 'renamed', 'from' => ['name' => 'prayer-time-infobox', 'display' => 'PvM Toolkit', 'linked' => true], 'to' => ['name' => 'combat-lab', 'display' => 'Combat Lab', 'linked' => true]],
			['date' => '2026-07-29', 'type' => 'released'],
			['date' => '2026-07-29', 'type' => 'renamed', 'from' => ['name' => 'combat-lab', 'display' => 'Combat Lab', 'linked' => false], 'to' => ['name' => 'pvm-tools', 'display' => 'PvM Toolkit', 'linked' => true]],
			['date' => '2026-08-13', 'type' => 'removed', 'reason' => 'broke'],
			['date' => '2026-09-01', 'type' => 'restored'],
		];
		$plugin = $isRemoved
			? $this->removedPlugin('pvm-tools', ['history' => $history])
			: $this->listedPlugin('pvm-tools', ['history' => $history]);

		$this->fakeRuneliteApi(['pvm-tools' => $plugin]);

		$response = $this->get('/plugin/pvm-tools')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->component('PluginDetail')
				->where('plugin.name', 'pvm-tools')
				->where('removal', fn ($removal): bool => ($removal !== null) === $isRemoved));

		$this->assertSame($history, $response->inertiaProps('plugin.history'));
	}

	public static function pluginStates(): array
	{
		return [
			'listed' => [false],
			'removed' => [true],
		];
	}

	#[DataProvider('successorShapes')]
	public function test_an_old_name_says_where_the_plugin_went(array $plugin, array $successor, string $description): void
	{
		$name = $plugin['name'];

		$this->fakeRuneliteApi([$name => $this->removedPlugin($name, $plugin)]);

		$response = $this->get("/plugin/{$name}")
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->component('PluginDetail')
				->where('plugin.name', $name)
				->where('successor', $successor)
				->where('removal.removed_on', $plugin['removed_on'])
				->where('removal.reason', ucfirst($plugin['removal_reason'])));

		$head = new DOMXPath($this->parseHtml($response->getContent()));

		$this->assertSame($description, $head->evaluate('string(//meta[@name="description"]/@content)'));
		$this->assertSame(["{$plugin['display']} | RuneLite Plugin Stats"], $this->titles($head));
	}

	public static function successorShapes(): array
	{
		return [
			'removed, then renamed to a name with the same display' => [
				[
					'name' => 'prayer-time-infobox',
					'display' => 'PvM Toolkit',
					'created_on' => '2026-04-25T21:05:35Z',
					'removed_on' => '2026-07-17T01:04:03Z',
					'removal_reason' => 'retired by author',
					'history' => [
						['date' => '2026-04-25', 'type' => 'released'],
						['date' => '2026-07-17', 'type' => 'removed', 'reason' => 'freezes client on login'],
						['date' => '2026-07-29', 'type' => 'renamed', 'from' => ['name' => 'prayer-time-infobox', 'display' => 'PvM Toolkit', 'linked' => true], 'to' => ['name' => 'pvm-tools', 'display' => 'PvM Toolkit', 'linked' => true]],
					],
				],
				['type' => 'renamed', 'name' => 'pvm-tools', 'label' => 'pvm-tools', 'date' => '2026-07-29'],
				'Renamed to pvm-tools on 29 July 2026. By Author Two, released 25 April 2026. Helped with old things.',
			],
			'renamed, then removed' => [
				[
					'name' => 'log-master',
					'display' => '[DEPRECATED] Collection Log Master',
					'created_on' => '2023-07-05T04:50:35Z',
					'removed_on' => '2026-03-18T14:01:29Z',
					'removal_reason' => 'discontinued; use collection-log-master instead',
					'history' => [
						['date' => '2023-07-05', 'type' => 'released'],
						['date' => '2025-09-14', 'type' => 'renamed', 'from' => ['name' => 'log-master', 'display' => '[DEPRECATED] Collection Log Master', 'linked' => true], 'to' => ['name' => 'collection-log-master', 'display' => 'Collection Log Master', 'linked' => true]],
						['date' => '2026-03-18', 'type' => 'removed', 'reason' => 'discontinued; use collection-log-master instead'],
					],
				],
				['type' => 'renamed', 'name' => 'collection-log-master', 'label' => 'Collection Log Master', 'date' => '2025-09-14'],
				'Renamed to Collection Log Master on 14 September 2025. By Author Two, released 5 July 2023. Helped with old things.',
			],
			'removed and replaced on the same day' => [
				[
					'name' => 'taskman',
					'display' => 'Taskman',
					'created_on' => '2022-09-22T17:23:12Z',
					'removed_on' => '2026-09-17T01:12:22Z',
					'removal_reason' => 'This plugin was deprecated and removed from the plugin hub. Please install Collection Log Master instead to keep tasking.',
					'history' => [
						['date' => '2022-09-22', 'type' => 'released'],
						['date' => '2026-09-17', 'type' => 'removed', 'reason' => 'This plugin was deprecated and removed from the plugin hub. Please install Collection Log Master instead to keep tasking.'],
						['date' => '2026-09-17', 'type' => 'replaced', 'from' => ['name' => 'taskman', 'display' => 'Taskman', 'linked' => true], 'to' => ['name' => 'collection-log-master', 'display' => 'Collection Log Master', 'linked' => true]],
					],
				],
				['type' => 'replaced', 'name' => 'collection-log-master', 'label' => 'Collection Log Master', 'date' => '2026-09-17'],
				'Replaced by Collection Log Master on 17 September 2026. By Author Two, released 22 September 2022. Helped with old things.',
			],
		];
	}

	#[DataProvider('entriesThatNameNoSuccessor')]
	public function test_a_removed_plugin_without_a_linked_successor_keeps_todays_notice_and_description(array $history): void
	{
		$this->fakeRuneliteApi(['old-helper' => $this->removedPlugin('old-helper', ['history' => $history])]);

		$response = $this->get('/plugin/old-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->where('successor', null)
				->where('removal', ['removed_on' => '2024-05-06T07:08:09Z', 'reason' => 'Unmaintained']));

		$head = new DOMXPath($this->parseHtml($response->getContent()));

		$this->assertSame(
			'Removed from the Plugin Hub on 6 May 2024. By Author Two, released 1 March 2021. Helped with old things.',
			$head->evaluate('string(//meta[@name="description"]/@content)'),
		);
	}

	public static function entriesThatNameNoSuccessor(): array
	{
		return [
			'no rename or replacement' => [[
				['date' => '2021-03-01', 'type' => 'released'],
				['date' => '2024-05-06', 'type' => 'removed', 'reason' => 'unmaintained'],
			]],
			'renamed from another name into this one' => [[
				['date' => '2021-03-01', 'type' => 'renamed', 'from' => ['name' => 'older-helper', 'display' => 'Older Helper', 'linked' => true], 'to' => ['name' => 'old-helper', 'display' => 'Old Helper', 'linked' => true]],
				['date' => '2024-05-06', 'type' => 'removed', 'reason' => 'unmaintained'],
			]],
			'successor not linked' => [[
				['date' => '2024-05-06', 'type' => 'removed', 'reason' => 'unmaintained'],
				['date' => '2024-06-01', 'type' => 'replaced', 'from' => ['name' => 'old-helper', 'display' => 'Old Helper', 'linked' => true], 'to' => ['name' => 'new-helper', 'display' => 'New Helper', 'linked' => false]],
			]],
			'successor is this name' => [[
				['date' => '2024-05-06', 'type' => 'removed', 'reason' => 'unmaintained'],
				['date' => '2024-06-01', 'type' => 'renamed', 'from' => ['name' => 'old-helper', 'display' => 'Old Helper', 'linked' => true], 'to' => ['name' => 'old-helper', 'display' => 'Old Helper Again', 'linked' => true]],
			]],
		];
	}

	public function test_the_newest_of_two_successors_is_the_one_shown(): void
	{
		$entries = fn (string $name): array => [
			'older' => ['date' => '2024-06-01', 'type' => 'renamed', 'from' => ['name' => $name, 'display' => 'Old Helper', 'linked' => true], 'to' => ['name' => 'first-helper', 'display' => 'First Helper', 'linked' => true]],
			'newer' => ['date' => '2025-02-03', 'type' => 'replaced', 'from' => ['name' => $name, 'display' => 'Old Helper', 'linked' => true], 'to' => ['name' => 'second-helper', 'display' => '', 'linked' => true]],
		];
		$expected = ['type' => 'replaced', 'name' => 'second-helper', 'label' => 'second-helper', 'date' => '2025-02-03'];

		$this->fakeRuneliteApi([
			'oldest-first' => $this->removedPlugin('oldest-first', ['history' => array_values($entries('oldest-first'))]),
			'newest-first' => $this->removedPlugin('newest-first', ['history' => array_reverse(array_values($entries('newest-first')))]),
		]);

		foreach (['oldest-first', 'newest-first'] as $name) {
			$response = $this->get("/plugin/{$name}")
				->assertSuccessful()
				->assertInertia(fn ($page) => $page->where('successor', $expected));

			$this->assertStringStartsWith(
				'Replaced by second-helper on 3 February 2025. By Author Two',
				(new DOMXPath($this->parseHtml($response->getContent())))->evaluate('string(//meta[@name="description"]/@content)'),
			);
		}
	}

	public function test_a_listed_plugin_has_no_successor(): void
	{
		$history = [
			['date' => '2024-06-01', 'type' => 'renamed', 'from' => ['name' => 'quest-helper', 'display' => 'Quest Helper', 'linked' => true], 'to' => ['name' => 'quest-guide', 'display' => 'Quest Guide', 'linked' => true]],
		];

		$this->fakeRuneliteApi(['quest-helper' => $this->listedPlugin('quest-helper', ['history' => $history])]);

		$this->get('/plugin/quest-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('removal', null)->where('successor', null));
	}

	public function test_a_story_shows_on_the_plugin_page(): void
	{
		File::put("{$this->storiesPath}/old-helper.md", implode("\n", [
			'---',
			'title: Why Old Helper was removed',
			'summary: It stopped working after an update.',
			'source: Plugin Hub pull request | https://github.com/runelite/plugin-hub/pull/1234',
			'---',
			'The **body** of the story.',
		]));

		$this->fakeRuneliteApi(['old-helper' => $this->removedPlugin('old-helper')]);

		$this->get('/plugin/old-helper')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->where('story.title', 'Why Old Helper was removed')
				->where('story.html', '<p>The <strong>body</strong> of the story.</p>')
				->where('story.sources', [['label' => 'Plugin Hub pull request', 'url' => 'https://github.com/runelite/plugin-hub/pull/1234']]));
	}

	public function test_a_removed_plugin_old_url_redirects_once_to_its_page(): void
	{
		$this->fakeRuneliteApi(['old-helper' => $this->removedPlugin('old-helper')]);

		$this->get('/old-helper')
			->assertMovedPermanently()
			->assertHeader('Location', route('plugin.show', ['name' => 'old-helper']));
	}

	public function test_a_renamed_plugin_url_redirects_to_the_new_name_with_its_query_string(): void
	{
		$this->fakeRuneliteApi([
			'details' => ['name' => 'details', 'renamed_to' => 'volcanic-mine'],
			'volcanic-mine' => $this->listedPlugin('volcanic-mine'),
		]);

		$response = $this->withCookie('getParams', json_encode(['period' => 'week']))
			->get('/plugin/details?utm_source=newsletter&range=month');

		$response->assertMovedPermanently();
		$response->assertHeader('Location', route('plugin.show', ['name' => 'volcanic-mine']).'?utm_source=newsletter&range=month');
		$this->assertMatchesRegularExpression('#^https?://[^/]+/plugin/volcanic-mine\?utm_source=newsletter&range=month$#', $response->headers->get('Location'));

		$this->get('/plugin/details')
			->assertMovedPermanently()
			->assertHeader('Location', route('plugin.show', ['name' => 'volcanic-mine']));
	}

	public function test_the_old_url_of_a_renamed_plugin_goes_straight_to_the_new_page(): void
	{
		$this->fakeRuneliteApi([
			'details' => ['name' => 'details', 'renamed_to' => 'volcanic-mine'],
			'volcanic-mine' => $this->listedPlugin('volcanic-mine'),
		]);

		$response = $this->get('/details?range=week');

		$response->assertMovedPermanently();
		$response->assertHeader('Location', route('plugin.show', ['name' => 'volcanic-mine']).'?range=week');

		$this->get($response->headers->get('Location'))
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->component('PluginDetail')->where('plugin.name', 'volcanic-mine'));
	}

	public function test_a_chain_of_renames_is_followed_to_the_last_name_in_one_hop(): void
	{
		$this->fakeRuneliteApi([
			'first-name' => ['name' => 'first-name', 'renamed_to' => 'second-name'],
			'second-name' => ['name' => 'second-name', 'renamed_to' => 'third-name'],
			'third-name' => $this->listedPlugin('third-name'),
		]);

		$this->get('/plugin/first-name')
			->assertMovedPermanently()
			->assertHeader('Location', route('plugin.show', ['name' => 'third-name']));

		$this->get('/first-name')
			->assertMovedPermanently()
			->assertHeader('Location', route('plugin.show', ['name' => 'third-name']));
	}

	public function test_a_rename_whose_target_is_unknown_is_a_404(): void
	{
		$this->fakeRuneliteApi(['ghost-old' => ['name' => 'ghost-old', 'renamed_to' => 'ghost-new']]);

		$this->get('/plugin/ghost-old')->assertNotFound()->assertHeaderMissing('Location');
		$this->get('/ghost-old')->assertNotFound()->assertHeaderMissing('Location');
	}

	public function test_a_rename_loop_is_a_404(): void
	{
		$this->fakeRuneliteApi([
			'loop-a' => ['name' => 'loop-a', 'renamed_to' => 'loop-b'],
			'loop-b' => ['name' => 'loop-b', 'renamed_to' => 'loop-a'],
		]);

		$this->get('/plugin/loop-a')->assertNotFound();
	}

	public function test_a_renamed_name_never_renders_a_page_or_fetches_its_related_plugins(): void
	{
		$this->fakeRuneliteApi([
			'details' => ['name' => 'details', 'renamed_to' => 'volcanic-mine'],
			'volcanic-mine' => $this->listedPlugin('volcanic-mine'),
		]);

		$response = $this->get('/plugin/details');

		$response->assertMovedPermanently();
		$this->assertStringNotContainsString('data-page', (string) $response->getContent());
		Http::assertNotSent(fn (ApiRequest $request): bool => str_contains($request->url(), '/plugin/details/'));
	}

	private function fakeRuneliteApi(array $plugins, array $overrides = []): void
	{
		$fakes = $overrides;

		foreach ($plugins as $name => $data) {
			$fakes["*/plugin/{$name}/related*"] = Http::response(['success' => false, 'data' => 'No related plugins found'], 404);
			$fakes["*/plugin/{$name}/*"] = Http::response(['success' => true, 'data' => []]);
			$fakes["*/plugin/{$name}"] = Http::response(['success' => true, 'data' => $data]);
			$fakes["*/plugin/{$name}?*"] = Http::response(['success' => true, 'data' => $data]);
		}

		Http::fake($fakes + [
			'*/plugin/*' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
			'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
			'*/tags' => Http::response(['success' => true, 'data' => ['computed_at' => 'now', 'count' => 0, 'tags' => []]]),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);
	}

	private function removedPlugin(string $name, array $overrides = []): array
	{
		return $overrides + [
			'id' => 7,
			'name' => $name,
			'git_repo' => 'https://github.com/example/old-helper.git',
			'display' => 'Old Helper',
			'author' => 'Author Two',
			'support' => '',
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

	private function listedPlugin(string $name, array $overrides = []): array
	{
		return $overrides + [
			'id' => 1,
			'name' => $name,
			'git_repo' => "https://github.com/example/{$name}.git",
			'display' => ucwords(str_replace('-', ' ', $name)),
			'author' => 'Author One',
			'support' => '',
			'description' => 'Does things.',
			'tags' => 'quests',
			'warning' => '',
			'created_on' => '2020-01-01T00:00:00Z',
			'updated_on' => '2024-06-01T00:00:00Z',
			'all_time_high' => 300,
			'current_installs' => 100,
		];
	}

	private function titles(DOMXPath $head): array
	{
		return array_values(array_unique(array_map(
			fn ($node): string => $node->textContent,
			iterator_to_array($head->query('//title')),
		)));
	}

	private function parseHtml(string $html): DOMDocument
	{
		$document = new DOMDocument;
		$document->loadHTML($html, LIBXML_NOERROR);

		return $document;
	}
}
