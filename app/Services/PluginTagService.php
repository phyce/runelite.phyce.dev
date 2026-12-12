<?php

namespace App\Services;

class PluginTagService
{
	/**
	 * @param  array<mixed>  $plugin
	 * @return list<array{slug: string, label: string}>
	 */
	public function tagsForPlugin(array $plugin): array
	{
		$raw = $plugin['tags'] ?? '';

		if (! is_string($raw) || trim($raw) === '') {
			return [];
		}

		$links = [];

		foreach (explode(',', $raw) as $tag) {
			$tag = trim($tag);
			$slug = self::slug($tag);

			if ($slug !== '' && ! array_key_exists($slug, $links)) {
				$links[$slug] = ['slug' => $slug, 'label' => $tag];
			}
		}

		return array_values($links);
	}

	public function mapGraph(array $tags, array $plugins, int $linksPerTag): array
	{
		usort($tags, fn (array $firstTag, array $secondTag): int => [$secondTag['plugin_count'] ?? 0, $secondTag['total_installs'] ?? 0, $firstTag['slug']]
			<=> [$firstTag['plugin_count'] ?? 0, $firstTag['total_installs'] ?? 0, $secondTag['slug']]);

		$nodes = array_map(fn (array $tag): array => [
			$tag['slug'],
			$tag['name'],
			$tag['plugin_count'] ?? 0,
			$tag['total_installs'] ?? 0,
		], $tags);

		$position = array_flip(array_column($nodes, 0));
		$members = array_fill(0, count($nodes), 0);
		$shared = [];

		foreach ($plugins as $plugin) {
			$present = [];

			foreach ($this->tagsForPlugin($plugin) as $link) {
				if (isset($position[$link['slug']])) {
					$present[] = $position[$link['slug']];
				}
			}

			sort($present);

			foreach ($present as $presentIndex => $tagPosition) {
				$members[$tagPosition]++;

				foreach (array_slice($present, $presentIndex + 1) as $partnerPosition) {
					$shared[$tagPosition][$partnerPosition] = ($shared[$tagPosition][$partnerPosition] ?? 0) + 1;
				}
			}
		}

		$strengths = [];
		$partners = [];

		foreach ($shared as $tagPosition => $row) {
			foreach ($row as $partnerPosition => $count) {
				$partners[$tagPosition][] = $partnerPosition;
				$partners[$partnerPosition][] = $tagPosition;

				if ($count >= 2) {
					$strengths[$tagPosition][$partnerPosition] = $strengths[$partnerPosition][$tagPosition] = $count / ($members[$tagPosition] + $members[$partnerPosition] - $count);
				}
			}
		}

		$links = [];
		$add = function (int $tagPosition, int $partnerPosition, float $strength) use (&$links): void {
			$key = min($tagPosition, $partnerPosition).':'.max($tagPosition, $partnerPosition);
			$links[$key] = [min($tagPosition, $partnerPosition), max($tagPosition, $partnerPosition), max($links[$key][2] ?? 0, round($strength, 3), 0.001)];
		};

		foreach ($strengths as $tagPosition => $row) {
			arsort($row);

			foreach (array_slice($row, 0, $linksPerTag, true) as $partnerPosition => $strength) {
				$add($tagPosition, $partnerPosition, $strength);
			}
		}

		foreach ($partners as $tagPosition => $candidates) {
			if (isset($strengths[$tagPosition])) {
				continue;
			}

			$anchor = array_reduce($candidates, fn (?int $best, int $candidate): int => $best === null || $members[$candidate] > $members[$best] ? $candidate : $best);
			$add($tagPosition, $anchor, 1 / ($members[$tagPosition] + $members[$anchor] - 1));
		}

		usort($links, fn (array $firstLink, array $secondLink): int => [$firstLink[0], $firstLink[1]] <=> [$secondLink[0], $secondLink[1]]);

		return ['nodes' => $nodes, 'links' => $links];
	}

	public static function slug(string $tag): string
	{
		return trim(preg_replace('/[^\p{L}\p{Nd}]+/u', '-', mb_strtolower(trim($tag))) ?? '', '-');
	}
}
