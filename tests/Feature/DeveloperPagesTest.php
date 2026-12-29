<?php

namespace Tests\Feature;

use App\Services\RemovalPresenter;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The API resolves any spelling of a developer's name to their profile, so the
 * site redirects every variant to the canonical slug rather than serving
 * duplicate pages.
 */
class DeveloperPagesTest extends TestCase
{
	public function test_developer_profile_redirects_other_spellings_to_the_canonical_slug(): void
	{
		$this->fakeRuneliteApi();

		$this->get('/developers/'.rawurlencode('Mr. Sableye'))
			->assertMovedPermanently()
			->assertRedirect(route('developers.show', ['username' => 'mr-sableye']));
	}

	public function test_developer_profile_renders_at_its_canonical_slug(): void
	{
		$this->fakeRuneliteApi();

		$this->get(route('developers.show', ['username' => 'mr-sableye']))
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('developer.slug', 'mr-sableye'));
	}

	public function test_an_earlier_slug_redirects_permanently_to_the_page_the_api_answers_with(): void
	{
		$profile = ['slug' => 'louishong', 'name' => 'LouisHong'] + $this->profile([], []);

		Http::fake([
			'*/developers/thelouishong' => Http::response(['success' => true, 'data' => $profile]),
			'*/developers/louishong' => Http::response(['success' => true, 'data' => $profile]),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);

		$this->get('/developers/thelouishong')
			->assertMovedPermanently()
			->assertRedirect(route('developers.show', ['username' => 'louishong']));

		$this->get(route('developers.show', ['username' => 'louishong']))
			->assertSuccessful()
			->assertInertia(fn ($page) => $page->where('developer.slug', 'louishong'));
	}

	public function test_unknown_developer_returns_404(): void
	{
		$this->fakeRuneliteApi();

		$this->get('/developers/nobody-at-all')->assertNotFound();
	}

	public function test_developer_profile_lists_inactive_plugins_in_the_served_order(): void
	{
		$this->fakeDeveloperProfile($this->profile(
			[$this->activeEntry('active-one', 'Active One', 500)],
			[
				['plugin' => $this->plugin('broken-thing', 'Broken Thing', 900, ['unavailable_reason' => '  Incompatible with the latest RuneLite version. ']), 'state' => 'unavailable'],
				['plugin' => $this->plugin('old-overlay', '', 120), 'state' => 'unavailable'],
				$this->removedEntry('gone-helper', 'Gone Helper', 4200, '2025-06-01T10:00:00Z', 'unmaintained'),
				$this->removedEntry('silent-exit', 'Silent Exit', 75, '2024-02-03T04:05:06Z', ''),
				$this->removedEntry('lost-date', 'Lost Date', 31, null, 'author request'),
			],
		));

		$removals = app(RemovalPresenter::class);

		$response = $this->get(route('developers.show', ['username' => 'mr-sableye']))
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->component('Developers/Show')
				->missing('developer.inactive_plugins')
				->where('developer.plugins.0.plugin.name', 'active-one')
				->where('inactivePlugins', [
					['name' => 'broken-thing', 'display' => 'Broken Thing', 'state' => 'unavailable', 'reason' => 'Incompatible with the latest RuneLite version.', 'removed_on' => null, 'all_time_high' => 900],
					['name' => 'old-overlay', 'display' => 'old-overlay', 'state' => 'unavailable', 'reason' => '', 'removed_on' => null, 'all_time_high' => 120],
					['name' => 'gone-helper', 'display' => 'Gone Helper', 'state' => 'removed', 'reason' => $removals->reason('unmaintained'), 'removed_on' => '2025-06-01T10:00:00Z', 'all_time_high' => 4200],
					['name' => 'silent-exit', 'display' => 'Silent Exit', 'state' => 'removed', 'reason' => $removals->reason(''), 'removed_on' => '2024-02-03T04:05:06Z', 'all_time_high' => 75],
					['name' => 'lost-date', 'display' => 'Lost Date', 'state' => 'removed', 'reason' => $removals->reason('author request'), 'removed_on' => null, 'all_time_high' => 31],
				]));

		$rows = $response->inertiaProps('inactivePlugins');

		$this->assertCount(5, $rows);

		foreach ($rows as $row) {
			$this->assertSame(['name', 'display', 'state', 'reason', 'removed_on', 'all_time_high'], array_keys($row));
		}

		$this->assertSame(['Unmaintained', 'No reason given', 'Author request'], array_column(array_slice($rows, 2), 'reason'));
	}

	public function test_developer_profile_without_inactive_plugins_gives_an_empty_list(): void
	{
		$this->fakeRuneliteApi();

		$this->get(route('developers.show', ['username' => 'mr-sableye']))
			->assertSuccessful()
			->assertInertia(fn ($page) => $page
				->component('Developers/Show')
				->where('inactivePlugins', [])
				->missing('developer.inactive_plugins'));
	}

	public function test_malformed_inactive_plugin_entries_are_dropped(): void
	{
		$this->fakeDeveloperProfile($this->profile([], [
			'not an entry',
			['plugin' => ['display' => 'No Name', 'all_time_high' => 10], 'state' => 'removed', 'removed_on' => null, 'removal_reason' => 'gone'],
			['plugin' => 'just-a-name', 'state' => 'unavailable'],
			['plugin' => $this->plugin('unlisted-name', 'Unlisted', 5), 'state' => 'new'],
			['plugin' => $this->plugin('kept-unavailable', 'Kept Unavailable', 40, ['unavailable_reason' => 'Broken']), 'state' => 'unavailable'],
			$this->removedEntry('kept-removed', 'Kept Removed', 60, '2023-01-02T03:04:05Z', 'Abandoned'),
		]));

		$response = $this->get(route('developers.show', ['username' => 'mr-sableye']))->assertSuccessful();

		$this->assertSame(['kept-unavailable', 'kept-removed'], array_column($response->inertiaProps('inactivePlugins'), 'name'));
	}

	public function test_developer_json_ld_owns_lists_active_plugins_only(): void
	{
		$this->fakeDeveloperProfile($this->profile(
			[$this->activeEntry('active-one', 'Active One', 500), $this->activeEntry('active-two', 'Active Two', 80)],
			[
				['plugin' => $this->plugin('broken-thing', 'Broken Thing', 900, ['unavailable_reason' => 'Broken']), 'state' => 'unavailable'],
				$this->removedEntry('gone-helper', 'Gone Helper', 4200, '2025-06-01T10:00:00Z', 'unmaintained'),
			],
		));

		$response = $this->get(route('developers.show', ['username' => 'mr-sableye']))->assertSuccessful();

		$document = new DOMDocument;
		$document->loadHTML($response->getContent(), LIBXML_NOERROR);
		$jsonLd = json_decode((new DOMXPath($document))->evaluate('string(//script[@type="application/ld+json"])'), true);

		$this->assertSame('Person', $jsonLd['@type']);
		$this->assertSame(['Active One', 'Active Two'], array_column($jsonLd['owns'], 'name'));
	}

	private function fakeDeveloperProfile(array $profile): void
	{
		Http::fake([
			'*/developers/mr-sableye' => Http::response(['success' => true, 'data' => $profile]),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);
	}

	private function profile(array $plugins, array $inactivePlugins): array
	{
		return [
			'slug' => 'mr-sableye',
			'name' => 'Mr. Sableye',
			'aliases' => null,
			'plugin_count' => count($plugins) + 2,
			'contributing_since' => '2021-03-01T00:00:00Z',
			'days_contributing' => 1000,
			'last_updated' => '2026-10-01T00:00:00Z',
			'days_since_update' => 50,
			'total_installs' => 1000,
			'peak_installs' => 6000,
			'ranks' => ['installs' => 12],
			'plugins' => $plugins,
			'inactive_plugins' => $inactivePlugins,
		];
	}

	private function activeEntry(string $name, string $display, int $installs): array
	{
		return [
			'plugin' => $this->plugin($name, $display, $installs * 2, ['current_installs' => $installs]),
			'coauthors' => null,
			'contributing_since' => '2021-03-01T00:00:00Z',
		];
	}

	private function removedEntry(string $name, string $display, int $peak, ?string $removedOn, string $reason): array
	{
		return [
			'plugin' => $this->plugin($name, $display, $peak, ['disabled' => 'true']),
			'state' => 'removed',
			'removed_on' => $removedOn,
			'removal_reason' => $reason,
			'removal_group' => 'other',
			'removal_group_label' => 'Other',
		];
	}

	private function plugin(string $name, string $display, int $peak, array $extra = []): array
	{
		return [
			'id' => crc32($name),
			'name' => $name,
			'git_repo' => "https://github.com/example/{$name}.git",
			'display' => $display,
			'author' => 'Mr. Sableye',
			'support' => '',
			'description' => 'A plugin.',
			'tags' => '',
			'warning' => '',
			'created_on' => '2021-03-01T00:00:00Z',
			'updated_on' => '2026-10-01T00:00:00Z',
			'all_time_high' => $peak,
			'current_installs' => 0,
			...$extra,
		];
	}

	private function fakeRuneliteApi(): void
	{
		$profile = [
			'slug' => 'mr-sableye',
			'name' => 'Mr. Sableye',
			'aliases' => ['Mr Sableye', 'Mr. Sableye'],
			'plugin_count' => 0,
			'contributing_since' => null,
			'days_contributing' => 0,
			'last_updated' => null,
			'days_since_update' => 0,
			'total_installs' => 0,
			'peak_installs' => 0,
			'ranks' => ['installs' => 1],
			'plugins' => [],
		];

		Http::fake([
			'*/developers/Mr.%20Sableye' => Http::response(['success' => true, 'data' => $profile]),
			'*/developers/mr-sableye' => Http::response(['success' => true, 'data' => $profile]),
			'*/developers/nobody-at-all' => Http::response(['success' => false, 'data' => 'Developer not found'], 404),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);
	}
}
