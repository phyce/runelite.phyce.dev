<?php

namespace App\Actions;

use App\Exceptions\RuneliteApiUnavailableException;
use App\Services\RewindApi;
use App\Services\RewindPresenter;
use Spatie\Sitemap\Contracts\Sitemapable;
use Spatie\Sitemap\Tags\Url;

class RewindSitemapUrls implements Sitemapable
{
	public function __construct(
		private RewindPresenter $rewind,
		private RewindApi $rewindApi,
	) {}

	public function toSitemapTag(): array
	{
		$urls = [];

		foreach ($this->rewindYears() as $entry) {
			$urls[] = Url::create(route('rewind.year', ['year' => $entry['year']]))
				->setPriority(0.7)
				->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY);

			foreach ($entry['months'] as $month) {
				$urls[] = Url::create(route('rewind.month', ['year' => $entry['year'], 'month' => substr($month, 5, 2)]))
					->setPriority(0.4)
					->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY);
			}
		}

		return $urls;
	}

	private function rewindYears(): array
	{
		try {
			return array_reverse($this->rewind->years($this->rewindApi->index()));
		} catch (RuneliteApiUnavailableException) {
			return [];
		}
	}
}
