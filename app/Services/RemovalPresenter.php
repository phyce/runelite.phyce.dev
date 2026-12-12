<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Str;

class RemovalPresenter
{
	private const NO_REASON = ['', 'true', 'none'];

	private const REASON_EDGES = '/^[^\p{L}\p{Nd}]+|[^\p{L}\p{Nd}]+$/u';

	public function isRemoved(array $plugin): bool
	{
		return array_key_exists('removal_reason', $plugin) || array_key_exists('removal_group', $plugin);
	}

	public function notice(array $plugin): ?array
	{
		if (! $this->isRemoved($plugin)) {
			return null;
		}

		return [
			'removed_on' => $this->date($plugin['removed_on'] ?? null)?->toIso8601ZuluString(),
			'reason' => $this->reason($plugin['removal_reason'] ?? null),
		];
	}

	public function successor(array $plugin): ?array
	{
		if (! $this->isRemoved($plugin) || ! is_array($plugin['history'] ?? null)) {
			return null;
		}

		$name = (string) ($plugin['name'] ?? '');
		$newest = null;

		foreach ($plugin['history'] as $entry) {
			if (! $this->isSuccessorEntry($entry, $name)) {
				continue;
			}

			$date = $this->calendarDay($entry['date'] ?? null);

			if ($newest === null || ($date ?? '') >= ($newest['date'] ?? '')) {
				$newest = [
					'type' => $entry['type'],
					'name' => $entry['to']['name'],
					'label' => $this->successorLabel($entry['to'], $plugin),
					'date' => $date,
				];
			}
		}

		return $newest;
	}

	public function successorSentence(array $successor): string
	{
		$lead = $successor['type'] === 'replaced' ? 'Replaced by' : 'Renamed to';
		$date = $this->date($successor['date'] ?? null);

		return $date !== null
			? "{$lead} {$successor['label']} on {$date->format('j F Y')}."
			: "{$lead} {$successor['label']}.";
	}

	public function reason(?string $reason): string
	{
		$reason = trim((string) $reason);
		$core = (string) preg_replace(self::REASON_EDGES, '', mb_strtolower($reason));

		return in_array($core, self::NO_REASON, true) ? 'No reason given' : Str::ucfirst($reason);
	}

	public function removedOn(array $plugin): ?CarbonImmutable
	{
		return $this->date($plugin['removed_on'] ?? null);
	}

	public function listedDays(?string $createdOn, ?string $removedOn): ?int
	{
		[$created, $removed] = [$this->date($createdOn), $this->date($removedOn)];

		if ($created === null || $removed === null || $removed->lessThan($created)) {
			return null;
		}

		return (int) floor($created->diffInDays($removed));
	}

	public function listedFor(?string $createdOn, ?string $removedOn): ?string
	{
		[$created, $removed] = [$this->date($createdOn), $this->date($removedOn)];

		if ($created === null || $removed === null || $removed->lessThan($created)) {
			return null;
		}

		$span = $created->diff($removed);

		$parts = match (true) {
			$span->y > 0 => [[$span->y, 'year'], [$span->m, 'month']],
			$span->m > 0 => [[$span->m, 'month'], [$span->d, 'day']],
			$span->d > 0 => [[$span->d, 'day']],
			default => [],
		};

		$words = array_map(
			fn (array $part): string => $part[0].' '.Str::plural($part[1], $part[0]),
			array_filter($parts, fn (array $part): bool => $part[0] > 0),
		);

		return $words === [] ? 'Less than a day' : implode(' ', $words);
	}

	private function isSuccessorEntry(mixed $entry, string $name): bool
	{
		if (! is_array($entry) || ! in_array($entry['type'] ?? null, ['renamed', 'replaced'], true)) {
			return false;
		}

		$from = $entry['from'] ?? null;
		$to = $entry['to'] ?? null;

		return is_array($from) && is_array($to)
			&& ($from['name'] ?? null) === $name
			&& ($to['linked'] ?? null) === true
			&& is_string($to['name'] ?? null)
			&& trim($to['name']) !== ''
			&& $to['name'] !== $name;
	}

	private function successorLabel(array $to, array $plugin): string
	{
		$display = trim((string) ($to['display'] ?? ''));

		return $display === '' || $display === trim((string) ($plugin['display'] ?? ''))
			? $to['name']
			: $display;
	}

	private function calendarDay(mixed $value): ?string
	{
		if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
			return null;
		}

		return $this->date($value)?->format('Y-m-d') === $value ? $value : null;
	}

	private function date(mixed $value): ?CarbonImmutable
	{
		if (! is_string($value) || trim($value) === '') {
			return null;
		}

		try {
			return CarbonImmutable::parse($value)->utc();
		} catch (InvalidFormatException) {
			return null;
		}
	}
}
