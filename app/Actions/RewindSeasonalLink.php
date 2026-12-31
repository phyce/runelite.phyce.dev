<?php

namespace App\Actions;

use Carbon\CarbonImmutable;

class RewindSeasonalLink
{
	public function __construct(private LatestRewindYear $latestRewindYear) {}

	public function handle(): ?array
	{
		$year = $this->latestRewindYear->handle();

		if ($year === null || now()->greaterThanOrEqualTo(CarbonImmutable::create($year + 1, 2, 1, 0, 0, 0, 'UTC'))) {
			return null;
		}

		return [
			'label' => "Rewind {$year}",
			'href' => route('rewind.year', ['year' => $year], false),
			'prefix' => route('rewind.index', [], false).'/',
			'button' => 'RewindButton',
		];
	}
}
