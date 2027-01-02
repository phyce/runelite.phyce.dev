<?php

namespace App\Services;

class RewindPresenter
{
	public const NUMBERS_KEY = 'year-in-numbers';

	public const REMOVALS_KEY = 'notable-removals';

	private const KEY_PATTERN = '/^[a-z0-9][a-z0-9-]*$/';

	private const DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

	private const WEEK_PATTERN = '/^\d{4}-W\d{2}$/';

	private const MONTH_PATTERN = '/^(\d{4})-(0[1-9]|1[0-2])$/';

	private const DATED_NUMBERS = [
		'plugins_start',
		'plugins_end',
		'developers_end',
		'players_peak',
		'players_avg_start',
		'players_avg_end',
	];

	private const COUNTED_NUMBERS = ['released', 'removed', 'updates_published', 'new_developers'];

	private const STATISTIC_NUMBERS = [
		'plugins_end',
		'released',
		'removed',
		'updates_published',
		'developers_end',
		'new_developers',
		'players_peak',
		'players_avg_end',
	];

	private const METRIC_DAYS = ['date', 'from', 'to', 'released_on', 'reached_on', 'first_release'];

	private const METRIC_WEEKS = ['first_week', 'last_week'];

	private const METRIC_MONTHS = ['high_month', 'low_month', 'recovery_month'];

	private const FIRST_CARD = 'most-popular-release';

	private const SHARE_CARD = 'biggest-comeback';

	private const PLUGIN_CARD = 'plugin-of-the-year';

	private const DEVELOPER_CARD = 'developer-of-the-year';

	private const DEVELOPER_PART = 'installs_gained';

	private const GAINED_LABEL = 'Installs gained';

	private const YEAR_END_LABEL = 'Install count at end of year';

	private const YEAR_END_PHRASE = 'installs at end of year';

	private const CARD_LABELS = [
		'most-popular-release' => self::YEAR_END_LABEL,
		'instant-classic' => self::YEAR_END_LABEL,
		'most-popular-developer' => self::YEAR_END_LABEL,
		'rising-star' => self::YEAR_END_LABEL,
		self::SHARE_CARD => 'Installs regained',
	];

	private const NOTABLE_BY_PEAK = 5;

	private const UPDATE_FIELDS = ['slug', 'label', 'kind', 'date', 'title', 'url'];

	public function __construct(
		private RemovalPresenter $removals,
		private StoryRepository $stories,
	) {}

	public function years(mixed $index): array
	{
		$years = [];

		foreach (is_array($index) && is_array($index['years'] ?? null) ? $index['years'] : [] as $entry) {
			$year = is_array($entry) ? ($entry['year'] ?? null) : null;

			if (! is_int($year) || $year < 1000 || $year > 9999 || isset($years[$year])) {
				continue;
			}

			$years[$year] = [
				'year' => $year,
				'from' => $this->day($entry['from'] ?? null),
				'to' => $this->day($entry['to'] ?? null),
				'months' => $this->monthKeys($entry['months'] ?? null, $year),
			];
		}

		krsort($years);

		return array_values($years);
	}

	public function latestYear(mixed $index): ?int
	{
		return $this->years($index)[0]['year'] ?? null;
	}

	public function publishedMonths(mixed $index): array
	{
		$months = [];

		foreach ($this->years($index) as $year) {
			array_push($months, ...$year['months']);
		}

		$months = array_values(array_unique($months));
		sort($months);

		return $months;
	}

	public function span(mixed $data): array
	{
		return [
			'from' => is_array($data) ? $this->day($data['from'] ?? null) : null,
			'to' => is_array($data) ? $this->day($data['to'] ?? null) : null,
		];
	}

	public function numbers(mixed $numbers): array
	{
		if (! is_array($numbers)) {
			return [];
		}

		$present = [];

		foreach (self::DATED_NUMBERS as $key) {
			$point = $this->point($numbers[$key] ?? null);

			if ($point !== null) {
				$present[$key] = $point;
			}
		}

		foreach (self::COUNTED_NUMBERS as $key) {
			if (is_int($numbers[$key] ?? null)) {
				$present[$key] = $numbers[$key];
			}
		}

		return $present;
	}

	public function changes(mixed $numbers, mixed $previousNumbers): array
	{
		$current = $this->numbers($numbers);
		$previous = $this->numbers($previousNumbers);
		$changes = [];

		foreach (self::STATISTIC_NUMBERS as $key) {
			if (! isset($current[$key], $previous[$key])) {
				continue;
			}

			$now = is_array($current[$key]) ? $current[$key]['value'] : $current[$key];
			$before = is_array($previous[$key]) ? $previous[$key]['value'] : $previous[$key];
			$by = $now - $before;

			if ($by === 0) {
				continue;
			}

			$changes[$key] = [
				'by' => $by,
				'percent' => $before === 0 ? null : ($by < 0 ? -1 : 1) * (int) round(abs($by) * 100 / $before),
			];
		}

		return $changes;
	}

	public function cards(mixed $cards, array $profiles = []): array
	{
		$shown = [];

		foreach (is_array($cards) ? $cards : [] as $card) {
			$presented = $this->card($card, $profiles);

			if ($presented !== null && ! isset($shown[$presented['key']])) {
				$shown[$presented['key']] = $presented;
			}
		}

		return array_values($shown);
	}

	public function deck(mixed $data): array
	{
		$data = is_array($data) ? $data : [];
		$numbers = $this->numbers($data['numbers'] ?? null);
		$removals = $this->notableRemovals($data['removals'] ?? null);
		$cards = array_column($this->cards($data['cards'] ?? null), 'key');
		$first = array_values(array_intersect($cards, [self::FIRST_CARD]));

		return [
			...$first,
			...(array_intersect_key($numbers, array_flip(self::STATISTIC_NUMBERS)) !== [] ? [self::NUMBERS_KEY] : []),
			...array_values(array_diff($cards, $first)),
			...($removals['entries'] !== [] ? [self::REMOVALS_KEY] : []),
		];
	}

	public function findCard(mixed $cards, string $key): ?array
	{
		foreach ($this->cards($cards) as $card) {
			if ($card['key'] === $key) {
				return $card;
			}
		}

		return null;
	}

	public function winnerName(array $card): string
	{
		return $card['kind'] === 'developer' ? $card['winner']['name'] : $card['winner']['display'];
	}

	public function keyNumber(array $card): string
	{
		$value = $card['metric']['value'];

		return is_int($value) ? number_format($value) : number_format($value, 1);
	}

	public function keyPhrase(array $card): string
	{
		$label = $card['metric']['label'];

		return $label === self::YEAR_END_LABEL ? self::YEAR_END_PHRASE : mb_strtolower($label);
	}

	public function notableRemovals(mixed $removals): array
	{
		$plugins = [];

		foreach (is_array($removals) ? $removals : [] as $removal) {
			$plugin = $this->plugin($removal);

			if ($plugin === null) {
				continue;
			}

			$plugins[] = [
				'name' => $plugin['name'],
				'display' => $plugin['display'],
				'removed_on' => $this->day($removal['removed_on'] ?? null),
				'reason' => $this->removals->reason(is_string($removal['reason'] ?? null) ? $removal['reason'] : null),
				'peak' => is_int($removal['peak'] ?? null) ? $removal['peak'] : 0,
			];
		}

		$storied = [];

		foreach ($plugins as $plugin) {
			$story = $this->stories->find($plugin['name']);

			if ($story !== null) {
				$storied[] = [
					'name' => $plugin['name'],
					'display' => $plugin['display'],
					'removed_on' => $plugin['removed_on'],
					'story' => ['title' => $story['title'], 'summary' => $story['summary']],
				];
			}
		}

		if ($storied !== []) {
			return ['count' => count($plugins), 'by' => 'story', 'entries' => $storied];
		}

		usort($plugins, fn (array $left, array $right): int => [$right['peak'], $left['name']] <=> [$left['peak'], $right['name']]);

		return ['count' => count($plugins), 'by' => 'peak', 'entries' => array_slice($plugins, 0, self::NOTABLE_BY_PEAK)];
	}

	public function updates(mixed $updates, bool $withImpact = false): array
	{
		$shown = [];

		foreach (is_array($updates) ? $updates : [] as $update) {
			if (! is_array($update) || ($this->text($update['label'] ?? null) ?? $this->text($update['title'] ?? null)) === null) {
				continue;
			}

			$entry = [];

			foreach (self::UPDATE_FIELDS as $field) {
				$entry[$field] = $this->text($update[$field] ?? null);
			}

			$entry['date'] = $this->day($update['date'] ?? null);

			if ($withImpact && is_array($update['impact'] ?? null)) {
				$entry['impact'] = $update['impact'];
			}

			$shown[] = $entry;
		}

		return $shown;
	}

	public function months(mixed $months, int $year): array
	{
		$shown = [];

		foreach (is_array($months) ? $months : [] as $entry) {
			$month = is_array($entry) ? ($entry['month'] ?? null) : null;

			if (! $this->isMonthOf($month, $year) || isset($shown[$month])) {
				continue;
			}

			$gainer = $this->plugin($entry['top_gainer'] ?? null);

			$shown[$month] = [
				'month' => $month,
				'released' => is_int($entry['released'] ?? null) ? $entry['released'] : 0,
				'removed' => is_int($entry['removed'] ?? null) ? $entry['removed'] : 0,
				'top_gainer' => $gainer === null ? null : [
					'name' => $gainer['name'],
					'display' => $gainer['display'],
					'gain' => is_int($entry['top_gainer']['gain'] ?? null) ? $entry['top_gainer']['gain'] : null,
				],
				'updates' => array_values(array_filter(
					is_array($entry['updates'] ?? null) ? $entry['updates'] : [],
					fn (mixed $label): bool => is_string($label) && trim($label) !== '',
				)),
			];
		}

		ksort($shown);

		return array_values($shown);
	}

	public function monthNumbers(mixed $numbers): array
	{
		return array_diff_key($this->numbers($numbers), array_flip(['updates_published', 'developers_end', 'players_peak', 'players_avg_start', 'players_avg_end']));
	}

	public function highlights(mixed $highlights): array
	{
		if (! is_array($highlights)) {
			return [];
		}

		$shown = [];
		$gained = $this->plugin($highlights['most_gained'] ?? null);

		if ($gained !== null && is_int($highlights['most_gained']['gain'] ?? null)) {
			$shown['most_gained'] = $gained + $this->integers($highlights['most_gained'], ['gain', 'start', 'end']);
		}

		$growing = $this->plugin($highlights['fastest_growing'] ?? null);
		$growth = $highlights['fastest_growing']['gain_pct'] ?? null;

		if ($growing !== null && (is_int($growth) || is_float($growth))) {
			$shown['fastest_growing'] = $growing + ['gain_pct' => (float) $growth] + $this->integers($highlights['fastest_growing'], ['gain', 'start', 'end']);
		}

		$release = $this->plugin($highlights['biggest_release'] ?? null);

		if ($release !== null && is_int($highlights['biggest_release']['installs'] ?? null)) {
			$shown['biggest_release'] = $release + [
				'installs' => $highlights['biggest_release']['installs'],
				'date' => $this->day($highlights['biggest_release']['date'] ?? null),
			];
		}

		return $shown;
	}

	public function releases(mixed $releases): array
	{
		$shown = [];

		foreach (is_array($releases) ? $releases : [] as $release) {
			$plugin = $this->plugin($release);

			if ($plugin !== null) {
				$shown[] = [
					'name' => $plugin['name'],
					'display' => $plugin['display'],
					'author' => $plugin['author'],
					'date' => $this->day($release['date'] ?? null),
				];
			}
		}

		return $shown;
	}

	public function monthRemovals(mixed $removals): array
	{
		$shown = [];

		foreach (is_array($removals) ? $removals : [] as $removal) {
			$plugin = $this->plugin($removal);

			if ($plugin !== null) {
				$shown[] = [
					'name' => $plugin['name'],
					'display' => $plugin['display'],
					'author' => $plugin['author'],
					'date' => $this->day($removal['date'] ?? null),
					'reason' => $this->removals->reason(is_string($removal['reason'] ?? null) ? $removal['reason'] : null),
					'peak' => is_int($removal['peak'] ?? null) ? $removal['peak'] : null,
				];
			}
		}

		return $shown;
	}

	public function isMonthOf(mixed $month, int $year): bool
	{
		return is_string($month) && preg_match(self::MONTH_PATTERN, $month, $match) === 1 && (int) $match[1] === $year;
	}

	private function card(mixed $card, array $profiles): ?array
	{
		if (! is_array($card)) {
			return null;
		}

		$key = $card['key'] ?? null;
		$title = $this->text($card['title'] ?? null);
		$kind = $card['kind'] ?? null;
		$metric = $this->metric($card['metric'] ?? null, $key === self::SHARE_CARD);

		if ($key === self::DEVELOPER_CARD && $metric !== null) {
			$metric = $this->developerMetric($metric);
		} elseif ($key === self::PLUGIN_CARD && $metric !== null) {
			$metric = $this->pluginMetric($metric, $card['metric']);
		} elseif (is_string($key) && isset(self::CARD_LABELS[$key]) && $metric !== null) {
			$metric = [...$metric, 'label' => self::CARD_LABELS[$key]];
		}

		if (! is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1 || $title === null || ! in_array($kind, ['plugin', 'developer'], true) || $metric === null) {
			return null;
		}

		$winner = $this->entry($kind, $card['winner'] ?? null, $profiles);

		if ($winner === null) {
			return null;
		}

		$runnersUp = [];

		foreach (is_array($card['runners_up'] ?? null) ? $card['runners_up'] : [] as $runnerUp) {
			$entry = $this->entry($kind, $runnerUp, $profiles);
			$value = is_array($runnerUp) ? ($runnerUp['value'] ?? null) : null;

			if ($entry !== null && in_array($key, [self::PLUGIN_CARD, self::DEVELOPER_CARD], true)) {
				$runnersUp[] = $entry;
			} elseif ($entry !== null && (is_int($value) || is_float($value))) {
				$share = $key === self::SHARE_CARD ? $this->share($runnerUp['share'] ?? null) : null;
				$runnersUp[] = $entry + ['value' => $value] + ($share === null ? [] : ['share' => $share]);
			}
		}

		return [
			'key' => $key,
			'title' => $title,
			'kind' => $kind,
			'foil' => ($card['foil'] ?? false) === true,
			'winner' => $winner,
			'runners_up' => $runnersUp,
			'metric' => $metric,
			'series' => $this->series($card['series'] ?? null),
		];
	}

	private function entry(string $kind, mixed $entry, array $profiles): ?array
	{
		if ($kind === 'plugin') {
			return $this->plugin($entry);
		}

		if (! is_array($entry) || ! is_string($entry['slug'] ?? null) || $entry['slug'] === '') {
			return null;
		}

		return [
			'slug' => $entry['slug'],
			'name' => $this->text($entry['name'] ?? null) ?? $entry['slug'],
			'plugins' => is_int($entry['plugins'] ?? null) ? $entry['plugins'] : null,
			'profile' => isset($profiles[$entry['slug']]),
		];
	}

	private function plugin(mixed $entry): ?array
	{
		if (! is_array($entry) || ! is_string($entry['name'] ?? null) || trim($entry['name']) === '' || str_contains($entry['name'], '/')) {
			return null;
		}

		return [
			'name' => $entry['name'],
			'display' => $this->text($entry['display'] ?? null) ?? $entry['name'],
			'author' => $this->authors($entry['author'] ?? null),
			'released_on' => $this->day($entry['released_on'] ?? null),
			'removed_on' => $this->day($entry['removed_on'] ?? null),
		];
	}

	private function metric(mixed $metric, bool $withShare): ?array
	{
		$label = is_array($metric) ? $this->text($metric['label'] ?? null) : null;
		$value = is_array($metric) ? ($metric['value'] ?? null) : null;

		if ($label === null || (! is_int($value) && ! is_float($value))) {
			return null;
		}

		$shown = ['label' => $label, 'value' => $value];

		foreach (self::METRIC_DAYS as $key) {
			$day = $this->day($metric[$key] ?? null);

			if ($day !== null) {
				$shown[$key] = $day;
			}
		}

		foreach (self::METRIC_WEEKS as $key) {
			if (is_string($metric[$key] ?? null) && preg_match(self::WEEK_PATTERN, $metric[$key]) === 1) {
				$shown[$key] = $metric[$key];
			}
		}

		foreach (self::METRIC_MONTHS as $key) {
			$month = $metric[$key] ?? null;

			if (is_array($month) && is_string($month['month'] ?? null) && preg_match(self::MONTH_PATTERN, $month['month']) === 1 && is_int($month['value'] ?? null)) {
				$shown[$key] = ['month' => $month['month'], 'value' => $month['value']];
			}
		}

		if (is_int($metric['installs'] ?? null)) {
			$shown['installs'] = $metric['installs'];
		}

		$share = $withShare ? $this->share($metric['share'] ?? null) : null;

		if ($share !== null) {
			$shown['share'] = $share;
		}

		$parts = [];

		foreach (is_array($metric['parts'] ?? null) ? $metric['parts'] : [] as $part) {
			$partKey = is_array($part) ? $this->text($part['key'] ?? null) : null;
			$partLabel = is_array($part) ? $this->text($part['label'] ?? null) : null;

			if ($partKey !== null && $partLabel !== null && is_int($part['value'] ?? null) && is_int($part['rank'] ?? null)) {
				$parts[] = ['key' => $partKey, 'label' => $partLabel, 'value' => $part['value'], 'rank' => $part['rank']];
			}
		}

		if ($parts !== []) {
			$shown['parts'] = $parts;
		}

		return $shown;
	}

	private function developerMetric(array $metric): ?array
	{
		foreach ($metric['parts'] ?? [] as $part) {
			if ($part['key'] === self::DEVELOPER_PART) {
				return [...$metric, 'label' => self::GAINED_LABEL, 'value' => $part['value']];
			}
		}

		return null;
	}

	private function pluginMetric(array $metric, array $source): ?array
	{
		if (! is_int($source['gained'] ?? null)) {
			return null;
		}

		$shown = [...$metric, 'label' => self::GAINED_LABEL, 'value' => $source['gained']];

		if (is_int($source['updates'] ?? null) && $source['updates'] >= 0) {
			$shown['updates'] = $source['updates'];
		}

		$kept = $this->share($source['kept'] ?? null);

		if ($kept !== null) {
			$shown['kept'] = $kept;
		}

		return $shown;
	}

	private function series(mixed $series): array
	{
		$points = [];

		foreach (is_array($series) ? $series : [] as $point) {
			if (is_array($point) && count($point) === 2 && $this->day($point[0] ?? null) !== null && is_int($point[1] ?? null)) {
				$points[] = [$point[0], $point[1]];
			}
		}

		usort($points, fn (array $left, array $right): int => $left[0] <=> $right[0]);

		return $points;
	}

	private function point(mixed $point): ?array
	{
		if (! is_array($point) || $this->day($point['date'] ?? null) === null || ! is_int($point['value'] ?? null)) {
			return null;
		}

		return ['date' => $point['date'], 'value' => $point['value']];
	}

	private function share(mixed $value): int|float|null
	{
		return (is_int($value) || is_float($value)) && $value >= 0 && $value <= 100 ? $value : null;
	}

	private function monthKeys(mixed $months, int $year): array
	{
		$keys = array_values(array_unique(array_filter(
			is_array($months) ? $months : [],
			fn (mixed $month): bool => $this->isMonthOf($month, $year),
		)));
		sort($keys);

		return $keys;
	}

	private function integers(array $source, array $keys): array
	{
		$values = [];

		foreach ($keys as $key) {
			$values[$key] = is_int($source[$key] ?? null) ? $source[$key] : null;
		}

		return $values;
	}

	private function day(mixed $value): ?string
	{
		if (! is_string($value)) {
			return null;
		}

		$day = substr($value, 0, 10);

		return preg_match(self::DATE_PATTERN, $day) === 1 ? $day : null;
	}

	private function authors(mixed $value): ?string
	{
		$text = $this->text($value);

		return $text === null ? null : preg_replace('/\s*,\s*/', ', ', $text);
	}

	private function text(mixed $value): ?string
	{
		return is_string($value) && trim($value) !== '' ? trim($value) : null;
	}
}
