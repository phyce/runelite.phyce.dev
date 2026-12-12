<?php

namespace App\Actions;

use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

class BuildInstallsFile
{
	public const FULL = 'full';

	private const COLUMNS = ['date', 'peak_installs', 'hourly_readings'];

	private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR;

	private const DAY_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})\z/';

	private const SPAN_PATTERN = '/^(\d{4}-\d{2}-\d{2})-to-(\d{4}-\d{2}-\d{2})\z/';

	private const URI_COMPONENT_KEEPS = ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')'];

	public function handle(string $plugin, string $name, array $daily, string $range = self::FULL): array
	{
		if (! $this->isRange($range)) {
			throw new InvalidArgumentException("Not a range of days: {$range}");
		}

		$days = $this->days($daily['days'] ?? null);
		$span = $this->span($range);

		if ($span !== null) {
			$days = array_values(array_filter(
				$days,
				fn (array $day): bool => is_string($day[0]) && strcmp($day[0], $span[0]) >= 0 && strcmp($day[0], $span[1]) <= 0,
			));
		}

		$fields = [
			'plugin' => $this->json($plugin),
			'name' => $this->json($name),
			'url' => $this->json($this->pageUrl($plugin)),
			'day_start_hour_utc' => $this->json($this->dayStartHour($daily['day_start_hour_utc'] ?? null)),
			'earlier_names' => $this->list(array_map(
				fn (array $entry): array => ['name' => $entry['name'], 'last_day' => $entry['until']],
				$this->joined($daily['joined'] ?? null),
			)),
			'columns' => $this->json(self::COLUMNS),
			'days' => $this->list($days),
		];

		$lines = array_map(
			fn (string $key, string $value): string => '  '.$this->json($key).': '.$value,
			array_keys($fields),
			$fields,
		);

		return [
			'fileName' => $this->fileName($plugin, $range),
			'text' => "{\n".implode(",\n", $lines)."\n}\n",
		];
	}

	public function isRange(string $range): bool
	{
		if ($range === self::FULL) {
			return true;
		}

		$span = $this->span($range);

		return $span !== null && $this->isDay($span[0]) && $this->isDay($span[1]) && strcmp($span[0], $span[1]) <= 0;
	}

	public function fileName(string $plugin, string $range = self::FULL): string
	{
		$safeName = preg_replace('/^[-.]+|-+\z/', '', (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $plugin));

		if ($safeName === null || $safeName === '') {
			$safeName = 'plugin';
		}

		return "{$safeName}-installs-{$range}.json";
	}

	private function span(string $range): ?array
	{
		if (preg_match(self::SPAN_PATTERN, $range, $match) !== 1) {
			return null;
		}

		return [$match[1], $match[2]];
	}

	private function isDay(mixed $value): bool
	{
		if (! is_string($value) || preg_match(self::DAY_PATTERN, $value, $match) !== 1) {
			return false;
		}

		$year = (int) $match[1];

		return $year >= 100 && checkdate((int) $match[2], (int) $match[3], $year);
	}

	private function days(mixed $days): array
	{
		if (! is_array($days) || ! array_is_list($days)) {
			return [];
		}

		$rows = array_values(array_filter(
			$days,
			fn (mixed $row): bool => is_array($row) && array_is_list($row) && count($row) >= 3,
		));

		usort($rows, fn (array $left, array $right): int => $this->compareDates($left[0], $right[0]));

		return $rows;
	}

	private function compareDates(mixed $left, mixed $right): int
	{
		if (is_string($left) && is_string($right)) {
			return strcmp($left, $right) <=> 0;
		}

		if ((is_int($left) || is_float($left)) && (is_int($right) || is_float($right))) {
			return $left <=> $right;
		}

		return 0;
	}

	private function joined(mixed $joined): array
	{
		if (! is_array($joined) || ! array_is_list($joined)) {
			return [];
		}

		$entries = array_values(array_filter(
			$joined,
			fn (mixed $entry): bool => is_array($entry) && is_string($entry['name'] ?? null) && $this->isDay($entry['until'] ?? null),
		));

		usort($entries, fn (array $left, array $right): int => strcmp($left['until'], $right['until']) <=> 0);

		return $entries;
	}

	private function dayStartHour(mixed $hour): int
	{
		if ((is_int($hour) || is_float($hour)) && $hour >= 0 && $hour < 24 && floor($hour) == $hour) {
			return (int) $hour;
		}

		return 0;
	}

	private function pageUrl(string $plugin): string
	{
		$encoded = strtr(rawurlencode($plugin), self::URI_COMPONENT_KEEPS);
		$path = str_replace('{name}', $encoded, '/'.Route::getRoutes()->getByName('plugin.show')->uri());

		return rtrim((string) config('app.url'), '/').rtrim($path, '/');
	}

	private function list(array $items): string
	{
		if ($items === []) {
			return '[]';
		}

		return "[\n    ".implode(",\n    ", array_map(fn (mixed $item): string => $this->json($item), $items))."\n  ]";
	}

	private function json(mixed $value): string
	{
		return json_encode($value, self::JSON_FLAGS);
	}
}
