<?php

namespace App\Actions;

class RewindHomeLink
{
	public function __construct(private LatestRewindYear $latestRewindYear) {}

	public function handle(): ?array
	{
		$year = $this->latestRewindYear->handle();

		if ($year === null) {
			return null;
		}

		return [
			'label' => "Rewind {$year}",
			'href' => route('rewind.year', ['year' => $year], false),
		];
	}
}
