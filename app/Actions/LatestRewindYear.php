<?php

namespace App\Actions;

use App\Services\RewindApi;
use App\Services\RewindPresenter;
use Illuminate\Support\Facades\Cache;
use Throwable;

class LatestRewindYear
{
	private const CHECK_SECONDS = 60;

	private const LIFETIME_SECONDS = 86400;

	public function __construct(
		private RewindApi $rewindApi,
		private RewindPresenter $presenter,
	) {}

	public function handle(): ?int
	{
		$known = Cache::memo()->get($this->cacheKey());

		if ($known !== null) {
			if (now()->getTimestamp() < $known['check_at']) {
				return $known['year'];
			}

			$this->remember($known['year']);
		}

		$year = $this->ask($known['year'] ?? null);
		$this->remember($year);

		return $year;
	}

	private function ask(?int $known): ?int
	{
		try {
			return $this->presenter->latestYear($this->rewindApi->index());
		} catch (Throwable $exception) {
			report($exception);

			return $known;
		}
	}

	private function remember(?int $year): void
	{
		Cache::memo()->put($this->cacheKey(), [
			'year' => $year,
			'check_at' => now()->getTimestamp() + self::CHECK_SECONDS,
		], self::LIFETIME_SECONDS);
	}

	private function cacheKey(): string
	{
		return 'rewind:latest-year:'.(config('rewind.unlocked') === true ? 'open' : 'closed');
	}
}
