<?php

namespace App\Actions;

use App\Services\RemovalPresenter;

class BuildHomeSections
{
	private const PLUGIN_SECTIONS = [
		'trending' => 12,
		'top_month' => 12,
		'new_releases' => 12,
		'popular_recent' => 12,
		'recently_updated' => 12,
	];

	private const DEVELOPER_LIMIT = 10;

	private const LATEST_LIMIT = 8;

	private const LATEST_TYPES = ['releases', 'restored', 'removals', 'update'];

	private const LATEST_FIELDS = ['type', 'date', 'count', 'plugins', 'label', 'title', 'url', 'reason'];

	public function __construct(private RemovalPresenter $removals) {}

	public function handle(array $home): array
	{
		$shown = [];
		$sections = [];

		foreach (self::PLUGIN_SECTIONS as $key => $limit) {
			$entries = [];

			foreach ($this->candidates($home, $key) as $candidate) {
				$name = $candidate['name'] ?? null;

				if (! is_string($name) || $name === '' || isset($shown[$name])) {
					continue;
				}

				$shown[$name] = true;
				$entries[] = $this->pluginEntry($candidate);

				if (count($entries) === $limit) {
					break;
				}
			}

			$sections[] = ['key' => $key, 'entries' => $entries];
		}

		$sections[] = ['key' => 'popular_developers', 'entries' => $this->developerEntries($home)];
		$sections[] = ['key' => 'latest', 'entries' => $this->latestEntries($home)];

		return array_values(array_filter($sections, fn (array $section): bool => $section['entries'] !== []));
	}

	private function candidates(array $home, string $key): array
	{
		$list = $home[$key] ?? null;

		return is_array($list) ? array_values(array_filter($list, is_array(...))) : [];
	}

	private function pluginEntry(array $candidate): array
	{
		return [
			'name' => $candidate['name'],
			'display' => $this->optionalString($candidate['display'] ?? null) ?? $candidate['name'],
			'author' => $this->optionalString($candidate['author'] ?? null),
			'current_installs' => $this->optionalInteger($candidate['current_installs'] ?? null),
			'created_on' => $this->optionalString($candidate['created_on'] ?? null),
			'updated_on' => $this->optionalString($candidate['updated_on'] ?? null),
			'gain' => $this->optionalInteger($candidate['gain'] ?? null),
			'percent' => $this->positivePercent($candidate['pct'] ?? null),
		];
	}

	private function developerEntries(array $home): array
	{
		$developers = [];

		foreach ($this->candidates($home, 'popular_developers') as $candidate) {
			$slug = $this->optionalString($candidate['slug'] ?? null);
			$name = $this->optionalString($candidate['name'] ?? null);

			if ($slug === null || $name === null || isset($developers[$slug])) {
				continue;
			}

			$developers[$slug] = [
				'slug' => $slug,
				'name' => $name,
				'plugin_count' => $this->optionalInteger($candidate['plugin_count'] ?? null),
				'total_installs' => $this->optionalInteger($candidate['total_installs'] ?? null),
				'absolute_growth' => $this->optionalInteger($candidate['absolute_growth'] ?? null),
			];

			if (count($developers) === self::DEVELOPER_LIMIT) {
				break;
			}
		}

		return array_values($developers);
	}

	private function latestEntries(array $home): array
	{
		$items = array_filter(
			$this->candidates($home, 'latest'),
			fn (array $item): bool => in_array($item['type'] ?? null, self::LATEST_TYPES, true),
		);

		return array_map(
			fn (array $item): array => $this->latestEntry($item),
			array_slice(array_values($items), 0, self::LATEST_LIMIT),
		);
	}

	private function latestEntry(array $item): array
	{
		$entry = array_intersect_key($item, array_flip(self::LATEST_FIELDS));

		if (is_string($entry['reason'] ?? null)) {
			$entry['reason'] = $this->removals->reason($entry['reason']);
		}

		return $entry;
	}

	private function optionalString(mixed $value): ?string
	{
		return is_string($value) && trim($value) !== '' ? $value : null;
	}

	private function optionalInteger(mixed $value): ?int
	{
		return is_int($value) || is_float($value) ? (int) round($value) : null;
	}

	private function positivePercent(mixed $value): ?float
	{
		return (is_int($value) || is_float($value)) && $value > 0 ? round((float) $value, 2) : null;
	}
}
