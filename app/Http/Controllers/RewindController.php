<?php

namespace App\Http\Controllers;

use App\Exceptions\RuneliteApiUnavailableException;
use App\Services\RewindApi;
use App\Services\RewindPresenter;
use App\Services\RuneliteApiService;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class RewindController extends Controller
{
	public function __construct(
		private RuneliteApiService $runeliteApi,
		private RewindApi $rewindApi,
		private RewindPresenter $presenter,
	) {}

	public function index(): RedirectResponse
	{
		$latest = $this->presenter->latestYear($this->rewindApi->index());

		abort_if($latest === null, 404);

		return redirect()->route('rewind.year', ['year' => $latest]);
	}

	public function year(Request $request, string $year): Response
	{
		$year = (int) $year;
		$published = $this->presenter->years($this->rewindApi->index());
		$entry = $this->publishedYear($published, $year);

		abort_if($entry === null, 404);

		$data = $this->rewindApi->year($year);

		abort_if(! $this->isYearFile($data, $year), 404);

		$cards = $this->presenter->cards($data['cards'] ?? null, $this->profiles());
		$props = $this->yearProps($data, $entry, $published, $cards);
		$requestedCard = $request->query('card');
		$marked = is_string($requestedCard) ? collect($cards)->firstWhere('key', $requestedCard) : null;
		$props['marked'] = in_array($requestedCard, $props['deck'], true) ? $requestedCard : null;

		$title = "RuneLite Plugin Hub Rewind {$year} | RuneLite Plugin Stats";
		$description = "The standout RuneLite plugins and developers of {$year}: the most popular release, the fastest growth, the biggest comeback, the developer of the year and more, with the year in numbers.";
		$url = route('rewind.year', ['year' => $year]);

		SEOTools::setTitle($title);
		SEOTools::setDescription($description);
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOMeta::setCanonical($url);
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setType('summary_large_image');

		if ($marked === null) {
			$image = route('og.rewind.year', ['year' => $year]);

			SEOTools::opengraph()->setUrl($url);
			SEOTools::opengraph()->addProperty('title', $title);
			SEOTools::opengraph()->addProperty('description', $description);
			TwitterCard::setTitle($title);
			TwitterCard::setDescription($description);
		} else {
			$image = route('og.rewind.card', ['year' => $year, 'card' => $marked['key']]);
			$winner = $this->presenter->winnerName($marked);
			$shareTitle = "{$marked['title']}: {$winner} | RuneLite Plugin Hub Rewind {$year}";
			$shareDescription = "{$marked['title']} in the RuneLite Plugin Hub Rewind {$year}: {$winner}, {$this->presenter->keyNumber($marked)} ".mb_strtolower($marked['metric']['label']).'.';

			SEOTools::opengraph()->setUrl(route('rewind.year', ['year' => $year, 'card' => $marked['key']]));
			SEOTools::opengraph()->addProperty('title', $shareTitle);
			SEOTools::opengraph()->addProperty('description', $shareDescription);
			TwitterCard::setTitle($shareTitle);
			TwitterCard::setDescription($shareDescription);
		}

		SEOTools::opengraph()->addImage($image);
		TwitterCard::setImage($image);

		JsonLd::setType('CollectionPage');
		JsonLd::addValue('name', "RuneLite Plugin Hub Rewind {$year}");
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', $url);
		JsonLd::addValue('mainEntity', [
			'@type' => 'ItemList',
			'numberOfItems' => count($cards),
			'itemListElement' => array_map(
				fn (array $card, int $index): array => array_filter([
					'@type' => 'ListItem',
					'position' => $index + 1,
					'name' => "{$card['title']}: {$this->presenter->winnerName($card)}",
					'url' => $this->winnerUrl($card),
				]),
				$cards,
				array_keys($cards),
			),
		]);

		return inertia('Rewind/Year', $props);
	}

	public function month(string $year, string $month): Response
	{
		$year = (int) $year;
		$key = sprintf('%04d-%s', $year, $month);
		$months = $this->presenter->publishedMonths($this->rewindApi->index());
		$position = array_search($key, $months, true);

		abort_if($position === false, 404);

		$data = $this->rewindApi->month($year, $month);

		abort_if(! is_array($data) || ($data['month'] ?? null) !== $key, 404);

		$date = CarbonImmutable::create($year, (int) $month, 1);
		$monthName = $date->format('F');
		$title = "{$monthName} {$year} on the RuneLite Plugin Hub | RuneLite Plugin Stats";
		$description = "What happened on the RuneLite Plugin Hub in {$monthName} {$year}: the plugins that gained the most installs, the biggest new release, every release and removal, and the month's Old School RuneScape updates.";
		$url = route('rewind.month', ['year' => $year, 'month' => $month]);
		$image = route('og.rewind.year', ['year' => $year]);

		SEOTools::setTitle($title);
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl($url);
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', $title);
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage($image);
		SEOMeta::setCanonical($url);
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle($title);
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage($image);

		JsonLd::setType('CollectionPage');
		JsonLd::addValue('name', "{$monthName} {$year} on the RuneLite Plugin Hub");
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', $url);

		return inertia('Rewind/Month', $this->monthProps($data, $year, $key, $months, $position));
	}

	private function monthProps(array $data, int $year, string $key, array $months, int $position): array
	{
		return [
			'year' => $year,
			'month' => $key,
			...$this->presenter->span($data),
			'numbers' => $this->presenter->monthNumbers($data['numbers'] ?? null),
			'highlights' => (object) $this->presenter->highlights($data['highlights'] ?? null),
			'releases' => $this->presenter->releases($data['releases'] ?? null),
			'removals' => $this->presenter->monthRemovals($data['removals'] ?? null),
			'updates' => $this->presenter->updates($data['updates'] ?? null, true),
			'previous' => $months[$position - 1] ?? null,
			'next' => $months[$position + 1] ?? null,
		];
	}

	private function yearProps(array $data, array $entry, array $published, array $cards): array
	{
		return [
			'year' => $entry['year'],
			'from' => $entry['from'],
			'to' => $entry['to'],
			'numbers' => (object) $this->presenter->numbers($data['numbers'] ?? null),
			'changes' => (object) $this->presenter->changes($data['numbers'] ?? null, $this->previousNumbers($published, $entry['year'])),
			'cards' => $cards,
			'deck' => $this->presenter->deck($data),
			'removals' => $this->presenter->notableRemovals($data['removals'] ?? null),
			'updates' => $this->presenter->updates($data['updates'] ?? null),
			'months' => $this->presenter->months($data['months'] ?? null, $entry['year']),
			'marked' => null,
			'otherYears' => array_values(array_filter(
				array_column($published, 'year'),
				fn (int $other): bool => $other !== $entry['year'],
			)),
		];
	}

	private function publishedYear(array $published, int $year): ?array
	{
		foreach ($published as $entry) {
			if ($entry['year'] === $year) {
				return $entry;
			}
		}

		return null;
	}

	private function previousNumbers(array $published, int $year): mixed
	{
		if ($this->publishedYear($published, $year - 1) === null) {
			return null;
		}

		try {
			$previous = $this->rewindApi->year($year - 1);
		} catch (RuneliteApiUnavailableException) {
			return null;
		}

		return $this->isYearFile($previous, $year - 1) ? ($previous['numbers'] ?? null) : null;
	}

	private function isYearFile(mixed $data, int $year): bool
	{
		return is_array($data) && ($data['year'] ?? null) === $year;
	}

	private function profiles(): array
	{
		try {
			$developers = $this->runeliteApi->getDevelopers()['developers'] ?? [];
		} catch (RuneliteApiUnavailableException) {
			return [];
		}

		$profiles = [];

		foreach (is_array($developers) ? $developers : [] as $developer) {
			if (is_array($developer) && is_string($developer['slug'] ?? null) && $developer['slug'] !== '') {
				$profiles[$developer['slug']] = true;
			}
		}

		return $profiles;
	}

	private function winnerUrl(array $card): ?string
	{
		if ($card['kind'] === 'plugin') {
			return route('plugin.show', ['name' => $card['winner']['name']]);
		}

		return $card['winner']['profile'] ? route('developers.show', ['username' => $card['winner']['slug']]) : null;
	}
}
