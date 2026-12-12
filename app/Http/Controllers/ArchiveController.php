<?php

namespace App\Http\Controllers;

use App\Services\RemovalPresenter;
use App\Services\RuneliteApiService;
use App\Services\StoryRepository;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Illuminate\Http\Request;
use Inertia\Response;

class ArchiveController extends Controller
{
	private const TRAILING_GROUPS = ['none', 'other'];

	private const JSON_LD_ITEMS = 100;

	public function __construct(
		private RuneliteApiService $runeliteApi,
		private RemovalPresenter $removals,
		private StoryRepository $stories,
	) {}

	public function index(Request $request): Response
	{
		$plugins = array_values(array_filter(
			$this->runeliteApi->getRemovedPlugins(),
			fn (mixed $plugin): bool => is_array($plugin) && isset($plugin['name']) && ! isset($plugin['renamed_to']),
		));

		$rows = array_map(fn (array $plugin): array => $this->row($plugin), $plugins);

		usort($rows, fn (array $firstRow, array $secondRow): int => [$firstRow['removed_on'] === null, $secondRow['removed_on'], $firstRow['name']]
			<=> [$secondRow['removed_on'] === null, $firstRow['removed_on'], $secondRow['name']]);

		$filters = $this->filters($rows, $this->groupLabels($plugins));
		$groups = $this->selectedGroups($request->query('group'), $filters);

		$title = 'Removed Plugins Archive | RuneLite Plugin Stats';
		$details = 'with the reason, the removal date, how long each was listed and its peak installs.';
		$description = $rows === []
			? "Every plugin removed from the RuneLite Plugin Hub, {$details}"
			: 'All '.number_format(count($rows))." plugins removed from the RuneLite Plugin Hub, {$details}";
		$url = route('archive');

		SEOTools::setTitle($title);
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl($url);
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', $title);
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical($url);
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle($title);
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));

		$listed = array_slice($rows, 0, self::JSON_LD_ITEMS);

		JsonLd::setType('CollectionPage');
		JsonLd::addValue('name', 'Removed RuneLite Plugins Archive');
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', $url);
		JsonLd::addValue('mainEntity', [
			'@type' => 'ItemList',
			'numberOfItems' => count($rows),
			'itemListElement' => array_map(
				fn (array $row, int $index): array => [
					'@type' => 'ListItem',
					'position' => $index + 1,
					'name' => $row['display'],
					'url' => route('plugin.show', ['name' => $row['name']]),
				],
				$listed,
				array_keys($listed),
			),
		]);

		return inertia('Archive', [
			'removedPlugins' => $rows,
			'filters' => $filters,
			'groups' => $groups,
		]);
	}

	private function selectedGroups(mixed $requested, array $filters): array
	{
		if (! is_string($requested)) {
			return [];
		}

		$wanted = array_map('trim', explode('.', $requested));

		return array_values(array_filter(
			array_column($filters, 'key'),
			fn (string $key): bool => $key !== 'all' && in_array($key, $wanted, true),
		));
	}

	private function row(array $plugin): array
	{
		$story = $this->stories->find($plugin['name']);
		$createdOn = $plugin['created_on'] ?? null;
		$removedOn = $this->removals->removedOn($plugin)?->toIso8601ZuluString();
		$peak = $plugin['all_time_high'] ?? null;

		return [
			'name' => $plugin['name'],
			'display' => ($plugin['display'] ?? '') !== '' ? $plugin['display'] : $plugin['name'],
			'author' => ($plugin['author'] ?? '') !== '' ? $plugin['author'] : null,
			'reason' => $this->removals->reason($plugin['removal_reason'] ?? null),
			'group' => $this->groupKey($plugin),
			'removed_on' => $removedOn,
			'listed_for' => $this->removals->listedFor($createdOn, $removedOn),
			'listed_days' => $this->removals->listedDays($createdOn, $removedOn),
			'all_time_high' => is_int($peak) ? $peak : null,
			'story' => $story['summary'] ?? null,
		];
	}

	private function groupKey(array $plugin): string
	{
		$group = $plugin['removal_group'] ?? '';

		return is_string($group) && $group !== '' && ! in_array($group, ['all', 'notable'], true) ? $group : 'other';
	}

	private function groupLabels(array $plugins): array
	{
		$labels = [];

		foreach ($plugins as $plugin) {
			$label = $plugin['removal_group_label'] ?? '';

			if (is_string($label) && $label !== '') {
				$labels[$this->groupKey($plugin)] ??= $label;
			}
		}

		$labels['other'] ??= 'Other';

		return $labels;
	}

	private function filters(array $rows, array $labels): array
	{
		$groups = [];

		foreach ($rows as $row) {
			$groups[$row['group']] ??= ['key' => $row['group'], 'label' => $labels[$row['group']] ?? $row['group'], 'count' => 0];
			$groups[$row['group']]['count']++;
		}

		usort($groups, fn (array $firstGroup, array $secondGroup): int => $this->trailingPosition($firstGroup['key']) <=> $this->trailingPosition($secondGroup['key'])
			?: $secondGroup['count'] <=> $firstGroup['count']
			?: strcmp(mb_strtolower($firstGroup['label']), mb_strtolower($secondGroup['label']))
			?: strcmp($firstGroup['key'], $secondGroup['key']));

		$filters = [['key' => 'all', 'label' => 'All', 'count' => count($rows)]];
		$notable = count(array_filter($rows, fn (array $row): bool => $row['story'] !== null));

		if ($notable > 0) {
			$filters[] = ['key' => 'notable', 'label' => 'Notable', 'count' => $notable];
		}

		return [...$filters, ...$groups];
	}

	private function trailingPosition(string $group): int
	{
		$position = array_search($group, self::TRAILING_GROUPS, true);

		return $position === false ? -1 : $position;
	}
}
