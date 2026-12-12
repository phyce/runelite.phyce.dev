<?php

namespace Tests\Feature;

use App\Http\Controllers\ArchiveController;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\Request as ApiRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ArchivePageTest extends TestCase
{
	private string $storiesPath;

	private bool $removedUnavailable = false;

	protected function setUp(): void
	{
		parent::setUp();

		$this->storiesPath = sys_get_temp_dir().'/archive-stories-'.uniqid();
		File::ensureDirectoryExists($this->storiesPath);
		config(['stories.path' => $this->storiesPath]);
	}

	protected function tearDown(): void
	{
		File::deleteDirectory($this->storiesPath);

		parent::tearDown();
	}

	public function test_the_archive_renders_with_its_title_canonical_and_meta(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$url = route('archive');

		$this->assertMatchesRegularExpression('#^https?://[^/]+/archive$#', $url);

		$response = $this->get('/archive')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->component('Archive'));

		$head = new DOMXPath($this->parseHtml($response->getContent()));
		$jsonLd = json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true);
		$description = 'All 5 plugins removed from the RuneLite Plugin Hub, with the reason, the removal date, how long each was listed and its peak installs.';

		$this->assertSame(['Removed Plugins Archive | RuneLite Plugin Stats'], $this->titles($head));
		$this->assertSame($description, $head->evaluate('string(//meta[@name="description"]/@content)'));
		$this->assertSame($url, $head->evaluate('string(//link[@rel="canonical"]/@href)'));
		$this->assertSame($url, $head->evaluate('string(//meta[@property="og:url"]/@content)'));
		$this->assertSame('Removed Plugins Archive | RuneLite Plugin Stats', $head->evaluate('string(//meta[@property="og:title"]/@content)'));
		$this->assertSame('summary_large_image', $head->evaluate('string(//meta[@name="twitter:card"]/@content)'));
		$this->assertSame('index, follow', $head->evaluate('string(//meta[@name="robots"]/@content)'));
		$this->assertSame('CollectionPage', $jsonLd['@type']);
		$this->assertSame($url, $jsonLd['url']);
		$this->assertSame(5, $jsonLd['mainEntity']['numberOfItems']);
		$this->assertSame(route('plugin.show', ['name' => 'newest-removal']), $jsonLd['mainEntity']['itemListElement'][0]['url']);
	}

	public function test_the_canonical_url_stays_bare_when_a_group_is_selected(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$head = new DOMXPath($this->parseHtml($this->get('/archive?group=broken')->assertSuccessful()->getContent()));

		$this->assertSame(route('archive'), $head->evaluate('string(//link[@rel="canonical"]/@href)'));
	}

	public function test_rows_carry_only_the_displayed_fields_newest_removal_first(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$response = $this->get('/archive')->assertSuccessful();

		$this->assertSame([
			[
				'name' => 'newest-removal',
				'display' => 'Newest Removal',
				'author' => 'Author One',
				'reason' => 'Freezes the client',
				'group' => 'broken',
				'removed_on' => '2026-11-01T20:56:09Z',
				'listed_for' => '5 days',
				'listed_days' => 5,
				'all_time_high' => 1200,
				'story' => null,
			],
			[
				'name' => 'quiet-exit',
				'display' => 'Quiet Exit',
				'author' => 'Author Two',
				'reason' => 'No reason given',
				'group' => 'none',
				'removed_on' => '2024-05-06T07:08:09Z',
				'listed_for' => '3 years 2 months',
				'listed_days' => 1162,
				'all_time_high' => 900,
				'story' => null,
			],
			[
				'name' => 'deleted-one',
				'display' => 'Deleted One',
				'author' => 'Author Two',
				'reason' => 'Deleted',
				'group' => 'deleted',
				'removed_on' => '2023-02-01T00:00:00Z',
				'listed_for' => '1 year',
				'listed_days' => 365,
				'all_time_high' => 40,
				'story' => null,
			],
			[
				'name' => 'bare-plugin',
				'display' => 'bare-plugin',
				'author' => null,
				'reason' => 'Unpublished',
				'group' => 'unpublished',
				'removed_on' => '2020-06-18T09:14:43Z',
				'listed_for' => null,
				'listed_days' => null,
				'all_time_high' => null,
				'story' => null,
			],
			[
				'name' => 'undated-removal',
				'display' => 'Undated Removal',
				'author' => 'Author Three',
				'reason' => 'Violates 3pc guidelines',
				'group' => 'rules',
				'removed_on' => null,
				'listed_for' => null,
				'listed_days' => null,
				'all_time_high' => 0,
				'story' => null,
			],
		], $response->inertiaProps('removedPlugins'));
	}

	public function test_group_chips_follow_the_main_fixture_by_label_when_counts_tie(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$this->get('/archive')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->where('groups', [])
				->where('filters', [
					['key' => 'all', 'label' => 'All', 'count' => 5],
					['key' => 'broken', 'label' => 'Broken', 'count' => 1],
					['key' => 'deleted', 'label' => 'Deleted', 'count' => 1],
					['key' => 'rules', 'label' => 'Rule violation', 'count' => 1],
					['key' => 'unpublished', 'label' => 'Unpublished', 'count' => 1],
					['key' => 'none', 'label' => 'No reason given', 'count' => 1],
				]));
	}

	public function test_group_chips_run_largest_first_then_by_label_with_none_and_other_last(): void
	{
		File::put("{$this->storiesPath}/unmaintained-1.md", implode("\n", [
			'---',
			'title: Left behind',
			'summary: Why it was left behind.',
			'source: Plugin Hub commit | https://github.com/runelite/plugin-hub/commit/abc123',
			'---',
			'Body.',
		]));

		$plugins = [];
		$groups = [
			['other', 'Other', 5],
			['leagues-is-over', 'Leagues is over', 2],
			['none', 'No reason given', 1],
			['unmaintained', 'Unmaintained', 3],
			['deleted', 'Deleted', 2],
			['violates-3pc-guidelines', 'Violates 3pc guidelines', 4],
			['broken-things', 'broken things', 2],
		];

		foreach ($groups as [$key, $label, $count]) {
			for ($index = 1; $index <= $count; $index++) {
				$plugins[] = $this->removedPlugin("{$key}-{$index}", [
					'removal_reason' => $key === 'other' ? "one-off reason {$index}" : $label,
					'removal_group' => $key,
					'removal_group_label' => $label,
				]);
			}
		}

		$this->fakeRuneliteApi($plugins);

		$this->get('/archive')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->where('filters', [
					['key' => 'all', 'label' => 'All', 'count' => 19],
					['key' => 'notable', 'label' => 'Notable', 'count' => 1],
					['key' => 'violates-3pc-guidelines', 'label' => 'Violates 3pc guidelines', 'count' => 4],
					['key' => 'unmaintained', 'label' => 'Unmaintained', 'count' => 3],
					['key' => 'broken-things', 'label' => 'broken things', 'count' => 2],
					['key' => 'deleted', 'label' => 'Deleted', 'count' => 2],
					['key' => 'leagues-is-over', 'label' => 'Leagues is over', 'count' => 2],
					['key' => 'none', 'label' => 'No reason given', 'count' => 1],
					['key' => 'other', 'label' => 'Other', 'count' => 5],
				]));
	}

	public function test_a_deleted_reason_reads_deleted_under_its_own_filter(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$response = $this->get('/archive?group=deleted')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('groups', ['deleted']));

		$deleted = array_values(array_filter(
			$response->inertiaProps('removedPlugins'),
			fn (array $row): bool => $row['group'] === 'deleted',
		));

		$this->assertSame([['deleted-one', 'Deleted']], array_map(fn (array $row): array => [$row['name'], $row['reason']], $deleted));
		$this->assertContains(['key' => 'deleted', 'label' => 'Deleted', 'count' => 1], $response->inertiaProps('filters'));
	}

	public function test_a_group_in_the_url_preselects_that_group(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$this->get('/archive?group=broken')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->component('Archive')->where('groups', ['broken'])->missing('group')->has('removedPlugins', 5));
	}

	public function test_an_unknown_group_falls_back_to_all(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		foreach (['/archive?group=nonsense', '/archive?group=author', '/archive?group=notable', '/archive?group[]=broken'] as $url) {
			$this->get($url)
				->assertSuccessful()
				->assertInertia(fn ($page) => $page->where('groups', []));
		}
	}

	public function test_several_groups_in_the_url_are_all_selected(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$this->get('/archive?group=broken.deleted')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->component('Archive')->where('groups', ['broken', 'deleted'])->has('removedPlugins', 5));
	}

	public function test_unknown_groups_are_dropped_and_the_known_ones_kept(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		foreach ([
			'/archive?group=broken.nonsense' => ['broken'],
			'/archive?group=nonsense.deleted.author' => ['deleted'],
			'/archive?group=notable.unpublished' => ['unpublished'],
			'/archive?group=all.rules' => ['rules'],
			'/archive?group=broken..deleted.' => ['broken', 'deleted'],
		] as $url => $groups) {
			$this->get($url)
				->assertSuccessful()
				->assertInertia(fn ($page) => $page->where('groups', $groups));
		}
	}

	public function test_comma_joined_groups_are_one_unknown_key_and_mean_all(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$this->get('/archive?group=broken,deleted')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('groups', [])->has('removedPlugins', 5));
	}

	public function test_selected_groups_follow_the_filter_order_once_each(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$this->get('/archive?group=none.deleted.broken.deleted.none.broken')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('groups', ['broken', 'deleted', 'none']));
	}

	public function test_only_unknown_groups_means_all(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		foreach (['/archive?group=nonsense.author', '/archive?group=all', '/archive?group=.', '/archive?group=', '/archive?group=BROKEN'] as $url) {
			$this->get($url)
				->assertSuccessful()
				->assertInertia(fn ($page) => $page->where('groups', [])->has('removedPlugins', 5));
		}
	}

	public function test_the_canonical_url_stays_bare_when_several_groups_are_selected(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$response = $this->get('/archive?group=broken.deleted.none')->assertSuccessful();
		$head = new DOMXPath($this->parseHtml($response->getContent()));

		$this->assertSame(['broken', 'deleted', 'none'], $response->inertiaProps('groups'));
		$this->assertSame(route('archive'), $head->evaluate('string(//link[@rel="canonical"]/@href)'));
		$this->assertSame(route('archive'), $head->evaluate('string(//meta[@property="og:url"]/@content)'));
	}

	public function test_notable_leads_the_selected_groups_when_the_page_has_it(): void
	{
		File::put("{$this->storiesPath}/quiet-exit.md", implode("\n", [
			'---',
			'title: The quiet exit',
			'summary: Why Quiet Exit left without a word.',
			'source: Plugin Hub commit | https://github.com/runelite/plugin-hub/commit/abc123',
			'---',
			'Body.',
		]));

		$this->fakeRuneliteApi($this->removedPlugins());

		$this->get('/archive?group=broken.notable')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('groups', ['notable', 'broken']));
	}

	public function test_an_api_outage_is_a_503_and_is_not_cached(): void
	{
		$this->removedUnavailable = true;
		$this->fakeRuneliteApi($this->removedPlugins());

		$this->get('/archive')->assertServiceUnavailable();

		$this->removedUnavailable = false;

		$this->get('/archive')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->has('removedPlugins', 5));
	}

	public function test_an_unreachable_api_is_a_503(): void
	{
		Http::fake([
			'*/plugins/removed' => Http::failedConnection(),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);

		$this->get('/archive')->assertServiceUnavailable();
	}

	public function test_an_empty_archive_renders_without_a_count(): void
	{
		$this->fakeRuneliteApi([]);

		$response = $this->get('/archive')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->where('removedPlugins', [])
				->where('filters', [['key' => 'all', 'label' => 'All', 'count' => 0]])
				->where('groups', []));

		$head = new DOMXPath($this->parseHtml($response->getContent()));

		$this->assertSame(
			'Every plugin removed from the RuneLite Plugin Hub, with the reason, the removal date, how long each was listed and its peak installs.',
			$head->evaluate('string(//meta[@name="description"]/@content)'),
		);
	}

	public function test_the_archive_is_not_swallowed_by_the_plugin_catch_all(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$this->assertSame(ArchiveController::class.'@index', Route::getRoutes()->match(request()->create('/archive'))->getActionName());

		$this->get('/archive')->assertSuccessful()->assertInertia(fn ($page) => $page->component('Archive'));

		Http::assertNotSent(fn (ApiRequest $request): bool => str_contains($request->url(), '/plugin/archive'));
	}

	public function test_the_archive_page_does_not_ship_the_full_plugin_list(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$this->get('/archive')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->missing('removedPlugins.0.description')->missing('removedPlugins.0.git_repo')->missing('plugins'));

		Http::assertNotSent(fn (ApiRequest $request): bool => str_ends_with(parse_url($request->url(), PHP_URL_PATH) ?? '', '/plugins'));
	}

	public function test_without_stories_there_is_no_notable_chip(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$response = $this->get('/archive')->assertSuccessful();

		$this->assertNotContains('notable', array_column($response->inertiaProps('filters'), 'key'));
		$this->assertSame([], array_values(array_filter(array_column($response->inertiaProps('removedPlugins'), 'story'))));
	}

	public function test_a_story_marks_its_row_and_adds_the_notable_chip(): void
	{
		File::put("{$this->storiesPath}/quiet-exit.md", implode("\n", [
			'---',
			'title: The quiet exit',
			'summary: Why Quiet Exit left without a word.',
			'source: Plugin Hub commit | https://github.com/runelite/plugin-hub/commit/abc123',
			'---',
			'Body.',
		]));

		$this->fakeRuneliteApi($this->removedPlugins());

		$response = $this->get('/archive?group=notable')
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->where('groups', ['notable'])
				->where('filters.0', ['key' => 'all', 'label' => 'All', 'count' => 5])
				->where('filters.1', ['key' => 'notable', 'label' => 'Notable', 'count' => 1]));

		$stories = array_column($response->inertiaProps('removedPlugins'), 'story', 'name');

		$this->assertSame('Why Quiet Exit left without a word.', $stories['quiet-exit']);
		$this->assertNull($stories['newest-removal']);
	}

	public function test_a_partial_reload_asking_for_the_plugin_list_on_the_archive_gets_nothing(): void
	{
		$this->fakeRuneliteApi($this->removedPlugins());

		$version = (string) $this->get('/archive')->assertSuccessful()->viewData('page')['version'];

		$response = $this->withHeaders([
			'X-Inertia' => 'true',
			'X-Inertia-Version' => $version,
			'X-Inertia-Partial-Component' => 'Archive',
			'X-Inertia-Partial-Data' => 'plugins',
		])->get('/archive')->assertSuccessful();

		$this->assertArrayNotHasKey('plugins', $response->json('props'));
		$this->assertArrayNotHasKey('removedPlugins', $response->json('props'));
	}

	private function fakeRuneliteApi(array $removed): void
	{
		Http::fake([
			'*/plugins/removed' => fn () => $this->removedUnavailable
				? Http::response(['success' => false, 'data' => 'No plugins found'], 503)
				: Http::response(['success' => true, 'data' => $removed]),
			'*/plugins' => Http::response(['success' => true, 'data' => [[
				'id' => 1,
				'name' => 'listed-plugin',
				'display' => 'Listed Plugin',
				'author' => 'Author One',
				'description' => 'Still listed.',
				'tags' => 'quests',
				'warning' => '',
				'created_on' => '2024-01-01T00:00:00Z',
				'updated_on' => '2024-06-01T00:00:00Z',
				'all_time_high' => 200,
				'current_installs' => 100,
			]]]),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);
	}

	private function removedPlugins(): array
	{
		return [
			$this->removedPlugin('undated-removal', [
				'display' => 'Undated Removal',
				'author' => 'Author Three',
				'removed_on' => null,
				'all_time_high' => 0,
				'removal_reason' => 'violates 3pc guidelines',
				'removal_group' => 'rules',
				'removal_group_label' => 'Rule violation',
			]),
			$this->removedPlugin('quiet-exit', [
				'display' => 'Quiet Exit',
				'created_on' => '2021-03-01T00:00:00Z',
				'removed_on' => '2024-05-06T07:08:09Z',
				'all_time_high' => 900,
				'removal_reason' => 'true',
			]),
			[
				'name' => 'bare-plugin',
				'removed_on' => '2020-06-18T09:14:43Z',
				'removal_reason' => 'unpublished',
				'removal_group' => 'unpublished',
				'removal_group_label' => 'Unpublished',
			],
			$this->removedPlugin('newest-removal', [
				'display' => 'Newest Removal',
				'author' => 'Author One',
				'created_on' => '2026-10-27T10:00:00Z',
				'removed_on' => '2026-11-01T20:56:09Z',
				'all_time_high' => 1200,
				'removal_reason' => 'freezes the client',
				'removal_group' => 'broken',
				'removal_group_label' => 'Broken',
			]),
			$this->removedPlugin('deleted-one', [
				'display' => 'Deleted One',
				'created_on' => '2022-02-01T00:00:00Z',
				'removed_on' => '2023-02-01T00:00:00Z',
				'all_time_high' => 40,
				'removal_reason' => 'deleted',
				'removal_group' => 'deleted',
				'removal_group_label' => 'Deleted',
			]),
		];
	}

	private function removedPlugin(string $name, array $overrides = []): array
	{
		return $overrides + [
			'id' => crc32($name),
			'name' => $name,
			'git_repo' => "https://github.com/example/{$name}.git",
			'display' => $name,
			'author' => 'Author Two',
			'support' => '',
			'description' => 'Did things.',
			'tags' => 'quests',
			'warning' => '',
			'created_on' => '2021-03-01T00:00:00Z',
			'updated_on' => '2023-01-01T00:00:00Z',
			'all_time_high' => 900,
			'current_installs' => 120,
			'removed_on' => '2024-05-06T07:08:09Z',
			'removal_reason' => 'true',
			'removal_group' => 'none',
			'removal_group_label' => 'No reason given',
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
