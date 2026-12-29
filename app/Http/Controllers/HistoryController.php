<?php

namespace App\Http\Controllers;

use App\Exceptions\RuneliteApiUnavailableException;
use App\Services\RuneliteApiService;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Carbon\CarbonImmutable;
use Inertia\Response;

class HistoryController extends Controller
{
	private const ITEM_FIELDS = [
		'updates' => ['slug', 'label', 'kind', 'title', 'url', 'summary', 'impact'],
		'releases' => ['name', 'display', 'author'],
		'restored' => ['name', 'display', 'author'],
		'removals' => ['name', 'display', 'author'],
	];

	private const MONTH_COUNTS = ['releases', 'restored', 'removals', 'updates'];

	private const FIRST_CHUNK_DAYS = 20;

	private const FIRST_CHUNK_MONTHS = 4;

	public function __construct(
		private RuneliteApiService $runeliteApi,
	) {}

	public function index(): Response
	{
		$index = $this->runeliteApi->getHubHistory();
		$months = $this->months($index['months'] ?? null);
		[$firstDay, $lastDay] = $this->span($index['first_day'] ?? null, $index['last_day'] ?? null, $months);

		$title = 'Plugin Hub History | RuneLite Plugin Stats';
		$description = 'A timeline of the RuneLite Plugin Hub since December 2019: plugins released and removed, major Old School RuneScape updates and player counts.';
		$url = route('history');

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

		JsonLd::setType('CollectionPage');
		JsonLd::addValue('name', 'RuneLite Plugin Hub History');
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', $url);

		return inertia('History', [
			'months' => $months,
			'feed' => $this->firstChunk($months),
			'firstDay' => $firstDay,
			'lastDay' => $lastDay,
		]);
	}

	private function months(mixed $list): array
	{
		if (! is_array($list)) {
			return [];
		}

		$months = [];

		foreach ($list as $entry) {
			$month = is_array($entry) ? ($entry['month'] ?? null) : null;

			if (! is_string($month) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1 || isset($months[$month])) {
				continue;
			}

			$months[$month] = ['month' => $month];

			foreach (self::MONTH_COUNTS as $count) {
				$value = $entry[$count] ?? 0;
				$months[$month][$count] = is_int($value) && $value > 0 ? $value : 0;
			}
		}

		krsort($months);

		return array_values($months);
	}

	private function span(mixed $first, mixed $last, array $months): array
	{
		$firstDay = $this->calendarDay($first);
		$lastDay = $this->calendarDay($last);

		if ($firstDay !== null && $lastDay !== null && $firstDay <= $lastDay) {
			return [$firstDay, $lastDay];
		}

		if ($months === []) {
			$only = $firstDay === null ? $lastDay : ($lastDay === null ? $firstDay : null);

			return [$only, $only];
		}

		$monthFirst = $months[array_key_last($months)]['month'].'-01';
		$newest = CarbonImmutable::createFromFormat('!Y-m', $months[0]['month'], 'UTC');
		$today = CarbonImmutable::now('UTC')->toDateString();
		$monthLast = max($newest->toDateString(), min($newest->endOfMonth()->toDateString(), $today));

		$firstDay ??= $monthFirst;
		$lastDay ??= $monthLast;

		return $firstDay <= $lastDay ? [$firstDay, $lastDay] : [$monthFirst, $monthLast];
	}

	private function calendarDay(mixed $value): ?string
	{
		if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
			return null;
		}

		return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
	}

	private function firstChunk(array $months): array
	{
		$chunk = [];
		$collectedDays = 0;

		foreach ($months as $month) {
			if (count($chunk) === self::FIRST_CHUNK_MONTHS || $collectedDays >= self::FIRST_CHUNK_DAYS) {
				break;
			}

			if ($month['releases'] + $month['restored'] + $month['removals'] + $month['updates'] === 0) {
				continue;
			}

			try {
				$data = $this->runeliteApi->getHubHistoryMonth($month['month']);
			} catch (RuneliteApiUnavailableException) {
				break;
			}

			$days = $this->days($data['days'] ?? null, $month['month']);
			$chunk[] = ['month' => $month['month'], 'days' => $days];
			$collectedDays += count($days);
		}

		return $chunk;
	}

	private function days(mixed $list, string $month): array
	{
		if (! is_array($list)) {
			return [];
		}

		$days = [];

		foreach ($list as $entry) {
			$date = is_array($entry) ? ($entry['date'] ?? null) : null;

			if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ! str_starts_with($date, "{$month}-")) {
				continue;
			}

			$day = ['date' => $date];

			foreach (array_keys(self::ITEM_FIELDS) as $kind) {
				$items = $this->items($entry[$kind] ?? null, $kind);

				if ($items !== []) {
					$day[$kind] = $items;
				}
			}

			if (count($day) > 1) {
				$days[] = $day;
			}
		}

		return $days;
	}

	private function items(mixed $list, string $kind): array
	{
		if (! is_array($list)) {
			return [];
		}

		$fields = array_flip(self::ITEM_FIELDS[$kind]);
		$items = [];

		foreach ($list as $item) {
			if (! is_array($item)) {
				continue;
			}

			$named = $kind === 'updates'
				? is_string($item['label'] ?? null) || is_string($item['title'] ?? null)
				: is_string($item['name'] ?? null) && $item['name'] !== '';

			if ($named) {
				$items[] = array_intersect_key($item, $fields);
			}
		}

		return $items;
	}
}
