<?php

namespace App\Http\Controllers;

use App\Exceptions\RuneliteApiUnavailableException;
use App\Services\RuneliteApiService;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Inertia\Response;

class StatsController extends Controller
{
	private const METRICS = [
		[
			'key' => 'plugins',
			'column' => 'plugins',
			'label' => 'Plugins listed',
			'description' => 'How many active plugins the plugin hub repo contains.',
			'unit' => 'plugins',
			'unitOne' => 'plugin',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
		[
			'key' => 'installs',
			'column' => 'installs',
			'label' => 'Total installs',
			'description' => 'Total collective install count for all plugins.',
			'unit' => 'installs',
			'unitOne' => 'install',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
		[
			'key' => 'median',
			'column' => 'median',
			'label' => 'Median installs per plugin',
			'description' => 'The installs of the middle plugin when every listed plugin is ranked by installs.',
			'unit' => 'installs',
			'unitOne' => 'install',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
		[
			'key' => 'average',
			'column' => 'average',
			'label' => 'Average installs per plugin',
			'description' => 'Total installs divided by the number of plugins listed.',
			'unit' => 'installs',
			'unitOne' => 'install',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
		[
			'key' => 'over-1k',
			'column' => 'over_1k',
			'label' => 'Plugins with 1,000+ installs',
			'description' => 'Listed plugins with at least 1,000 installs.',
			'unit' => 'plugins',
			'unitOne' => 'plugin',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
		[
			'key' => 'over-10k',
			'column' => 'over_10k',
			'label' => 'Plugins with 10,000+ installs',
			'description' => 'Listed plugins with at least 10,000 installs.',
			'unit' => 'plugins',
			'unitOne' => 'plugin',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
		[
			'key' => 'over-100k',
			'column' => 'over_100k',
			'label' => 'Plugins with 100,000+ installs',
			'description' => 'Listed plugins with at least 100,000 installs.',
			'unit' => 'plugins',
			'unitOne' => 'plugin',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
		[
			'key' => 'releases',
			'column' => 'releases',
			'label' => 'Releases past week',
			'description' => 'Plugins released on the Plugin Hub.',
			'unit' => 'releases a week',
			'unitOne' => 'release a week',
			'noun' => 'releases',
			'nounOne' => 'release',
			'weekly' => true,
		],
		[
			'key' => 'removals',
			'column' => 'removals',
			'label' => 'Removals past week',
			'description' => 'Plugins removed from the Plugin Hub.',
			'unit' => 'removals a week',
			'unitOne' => 'removal a week',
			'noun' => 'removals',
			'nounOne' => 'removal',
			'weekly' => true,
		],
		[
			'key' => 'removal-age',
			'column' => 'median_days_before_removal',
			'label' => 'Time before removal',
			'description' => 'How long on average does the plugin last on the plugin hub before getting removed?',
			'unit' => 'days',
			'unitOne' => 'day',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
		[
			'key' => 'plugin-updates',
			'column' => 'plugin_updates',
			'label' => 'Plugin updates past week',
			'description' => 'New plugin versions published on the Plugin Hub.',
			'unit' => 'plugin updates a week',
			'unitOne' => 'plugin update a week',
			'noun' => 'plugin updates',
			'nounOne' => 'plugin update',
			'weekly' => true,
		],
		[
			'key' => 'developers',
			'column' => 'developers',
			'label' => 'Developers',
			'description' => 'Developers that have created or contributed to a plugin.',
			'unit' => 'developers',
			'unitOne' => 'developer',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
		[
			'key' => 'prs-submitted',
			'column' => 'prs_submitted',
			'label' => 'Pull requests submitted per day',
			'description' => 'Pull requests opened on the plugin hub repo each day, merged or not.',
			'unit' => 'pull requests',
			'unitOne' => 'pull request',
			'noun' => 'pull requests',
			'nounOne' => 'pull request',
			'weekly' => false,
		],
		[
			'key' => 'prs-merged',
			'column' => 'prs_merged',
			'label' => 'Pull requests merged',
			'description' => 'Pull requests merged into the plugin hub repo since December 2019.',
			'unit' => 'pull requests',
			'unitOne' => 'pull request',
			'noun' => null,
			'nounOne' => null,
			'weekly' => false,
		],
	];

	private const SHOWN_ONLY_WITH_NUMBERS = ['prs-submitted', 'prs-merged', 'removal-age'];

	private const WEEKLY_SPARKLINE = ['prs-submitted'];

	private const SPARKLINE_POINTS = 60;

	private const DAY_SECONDS = 86400;

	private const WEEK_DAYS = 7;

	private const DATE_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})\z/';

	private const DESCRIPTION = 'How the RuneLite Plugin Hub has changed since December 2019: plugins listed, releases, removals and active developers, plus total and median installs since April 2024.';

	public function __construct(private RuneliteApiService $runeliteApi) {}

	public function show(): Response
	{
		$stats = $this->runeliteApi->getHubStats();
		$columns = $this->columns($stats['columns'] ?? null);
		$rows = $this->rows($stats['rows'] ?? null, $columns);

		if ($rows === []) {
			throw new RuneliteApiUnavailableException('hub/stats', 'no usable rows');
		}

		$days = array_keys($rows);
		$firstDay = $days[0];
		$lastDay = $days[count($days) - 1];
		$metrics = $this->metrics($rows, $columns, $lastDay);

		if ($metrics === []) {
			throw new RuneliteApiUnavailableException('hub/stats', 'no known columns');
		}

		$title = 'The Plugin Hub in Numbers | RuneLite Plugin Stats';
		$description = self::DESCRIPTION;
		$url = route('stats');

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

		JsonLd::setType('Dataset');
		JsonLd::addValue('name', 'The RuneLite Plugin Hub in Numbers');
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', $url);
		JsonLd::addValue('temporalCoverage', $this->date($firstDay).'/'.$this->date($lastDay));
		JsonLd::addValue('variableMeasured', array_column($metrics, 'label'));
		JsonLd::addValue('creator', [
			'@type' => 'Person',
			'name' => 'Phyce',
			'url' => 'https://phyce.dev',
		]);

		return inertia('Stats', [
			'metrics' => $metrics,
		]);
	}

	private function columns(mixed $list): array
	{
		if (! is_array($list)) {
			return [];
		}

		$columns = [];

		foreach (array_values($list) as $index => $name) {
			if (is_string($name) && $name !== '' && ! isset($columns[$name])) {
				$columns[$name] = $index;
			}
		}

		return $columns;
	}

	private function rows(mixed $list, array $columns): array
	{
		$dateIndex = $columns['date'] ?? null;

		if (! is_array($list) || $dateIndex === null) {
			return [];
		}

		$rows = [];

		foreach ($list as $row) {
			if (! is_array($row)) {
				continue;
			}

			$day = $this->day($row[$dateIndex] ?? null);

			if ($day === null) {
				continue;
			}

			$values = [];

			foreach (self::METRICS as $metric) {
				$index = $columns[$metric['column']] ?? null;
				$value = $index === null ? null : ($row[$index] ?? null);
				$values[$metric['column']] = is_int($value) || (is_float($value) && is_finite($value)) ? $value : null;
			}

			$rows[$day] = $values;
		}

		ksort($rows);

		return $rows;
	}

	private function metrics(array $rows, array $columns, int $lastDay): array
	{
		$metrics = [];

		foreach (self::METRICS as $metric) {
			if (! isset($columns[$metric['column']])) {
				continue;
			}

			$daily = $this->dailySeries($rows, $metric['column']);
			$days = array_keys($daily);
			$firstDay = $days[0] ?? null;

			$series = $metric['weekly']
				? $this->weeklySeries($rows, $metric['column'], $firstDay ?? $lastDay, $lastDay)
				: $daily;

			if ($series === [] && in_array($metric['key'], self::SHOWN_ONLY_WITH_NUMBERS, true)) {
				continue;
			}

			$latest = $metric['weekly']
				? $this->pastWeek($rows, $metric['column'], $firstDay ?? $lastDay, $lastDay)
				: ($series === [] ? null : $series[array_key_last($series)]);

			$drawnByWeek = in_array($metric['key'], self::WEEKLY_SPARKLINE, true);

			$drawn = $drawnByWeek
				? $this->weeklySeries($rows, $metric['column'], $firstDay ?? $lastDay, array_key_last($daily) + 1)
				: $series;

			$metrics[] = $metric + [
				'firstDay' => $firstDay === null ? null : $this->date($firstDay),
				'gaps' => $this->gaps($days),
				'latest' => $latest === null ? null : [
					'value' => $latest['value'],
					'from' => $this->date($latest['from']),
					'to' => $this->date($latest['to']),
				],
				'sparkline' => $this->thin(
					array_map(fn (array $entry): int|float => $entry['value'], $drawn),
					$metric['weekly'] || $drawnByWeek ? self::WEEK_DAYS : 1,
				),
			];
		}

		return $metrics;
	}

	private function dailySeries(array $rows, string $column): array
	{
		$series = [];

		foreach ($rows as $day => $values) {
			$value = $values[$column];

			if ($value !== null) {
				$series[$day] = [
					'value' => $value,
					'from' => $day,
					'to' => $day,
				];
			}
		}

		return $series;
	}

	private function weeklySeries(array $rows, string $column, int $firstDay, int $lastDay): array
	{
		$weeks = [];

		foreach ($rows as $day => $values) {
			$value = $values[$column];

			if ($value === null) {
				continue;
			}

			$monday = $day - (($day + 3) % self::WEEK_DAYS);
			$weeks[$monday] = ($weeks[$monday] ?? 0) + $value;
		}

		$series = [];

		foreach ($weeks as $monday => $sum) {
			$sunday = $monday + self::WEEK_DAYS - 1;

			if ($sunday >= $lastDay) {
				continue;
			}

			$from = max($monday, $firstDay);
			$series[intdiv($from + $sunday, 2)] = ['value' => $sum, 'from' => $from, 'to' => $sunday];
		}

		return $series;
	}

	private function pastWeek(array $rows, string $column, int $firstDay, int $lastDay): ?array
	{
		$from = max($firstDay, $lastDay - self::WEEK_DAYS + 1);
		$sum = null;

		foreach ($rows as $day => $values) {
			if ($day >= $from && $values[$column] !== null) {
				$sum = ($sum ?? 0) + $values[$column];
			}
		}

		return $sum === null ? null : ['value' => $sum, 'from' => $from, 'to' => $lastDay];
	}

	private function thin(array $values, int $step): array
	{
		$days = array_keys($values);
		$count = count($days);

		if ($count === 0) {
			return [];
		}

		$picked = $count <= self::SPARKLINE_POINTS
			? range(0, $count - 1)
			: array_values(array_unique(array_map(
				fn (int $position): int => (int) round($position * ($count - 1) / (self::SPARKLINE_POINTS - 1)),
				range(0, self::SPARKLINE_POINTS - 1),
			)));

		$points = [];
		$previous = null;

		foreach ($picked as $index) {
			if ($previous !== null) {
				$gap = $this->firstGap($days, $previous, $index, $step);

				if ($gap !== null) {
					$points[] = [$this->date(intdiv($days[$gap - 1] + $days[$gap], 2)), null];
				}
			}

			$points[] = [$this->date($days[$index]), $values[$days[$index]]];
			$previous = $index;
		}

		return $points;
	}

	private function firstGap(array $days, int $from, int $to, int $step): ?int
	{
		for ($index = $from + 1; $index <= $to; $index++) {
			if ($step < $days[$index] - $days[$index - 1]) {
				return $index;
			}
		}

		return null;
	}

	private function gaps(array $days): array
	{
		$gaps = [];

		for ($index = 1; $index < count($days); $index++) {
			if ($days[$index] - $days[$index - 1] > 1) {
				$gaps[] = ['from' => $this->date($days[$index - 1] + 1), 'to' => $this->date($days[$index] - 1)];
			}
		}

		return $gaps;
	}

	private function day(mixed $date): ?int
	{
		if (! is_string($date) || preg_match(self::DATE_PATTERN, $date, $match) !== 1) {
			return null;
		}

		[, $year, $month, $dayOfMonth] = array_map('intval', $match);

		if (! checkdate($month, $dayOfMonth, $year)) {
			return null;
		}

		return intdiv(gmmktime(0, 0, 0, $month, $dayOfMonth, $year), self::DAY_SECONDS);
	}

	private function date(int $day): string
	{
		return gmdate('Y-m-d', $day * self::DAY_SECONDS);
	}
}
