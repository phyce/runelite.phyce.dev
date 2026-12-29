<?php

namespace App\Http\Controllers;

use App\Services\RemovalPresenter;
use App\Services\RuneliteApiService;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Response;

class DeveloperController extends Controller
{
	private const PERIODS = ['day', 'week', 'month', 'year', 'all'];

	private const GROWING_PERIODS = ['day', 'week', 'month', 'year'];

	private const INACTIVE_STATES = ['unavailable', 'removed'];

	public function __construct(
		private RuneliteApiService $runeliteApi,
		private RemovalPresenter $removals,
	) {}

	public function index(): Response
	{
		$data = $this->runeliteApi->getDevelopers();

		$count = $data['count'] ?? 0;
		$description = $count
			? 'Browse all '.number_format($count).' RuneLite plugin developers, with install counts, plugin counts, and how long each has been contributing to the plugin hub.'
			: 'Browse every RuneLite plugin developer, with install counts, plugin counts, and how long each has been contributing to the plugin hub.';

		SEOTools::setTitle('Developers | RuneLite Plugin Stats');
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl(route('developers.index'));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', 'Developers | RuneLite Plugin Stats');
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('developers.index'));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle('All RuneLite Plugin Developers');
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));
		JsonLd::addValue('url', route('developers.index'));

		return inertia('Developers/Index', [
			'developers' => $data,
		]);
	}

	public function top(): Response
	{
		$data = $this->runeliteApi->getDeveloperTop();

		$description = 'The top 100 RuneLite plugin developers ranked by popularity, growth, and player retention. Updated daily.';

		SEOTools::setTitle('Top Developers | RuneLite Plugin Stats');
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl(route('developers.top'));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', 'Top Developers | RuneLite Plugin Stats');
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('developers.top'));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle('Top 100 RuneLite Plugin Developers');
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));

		$this->addRankingJsonLd(
			$data['entries'] ?? [],
			'Top RuneLite Plugin Developers',
			$description,
			route('developers.top'),
		);

		return inertia('Developers/Top', [
			'rankings' => $data,
		]);
	}

	public function popular(Request $request): Response
	{
		$period = $this->resolvePeriod($request);
		$data = $this->runeliteApi->getDevelopersPopular($period);

		$description = 'See which RuneLite plugin developers are gaining the most installs across their plugins. Filter by day, week, month, year, or all time.';

		SEOTools::setTitle('Most Popular Developers | RuneLite Plugin Stats');
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl(route('developers.popular'));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', 'Most Popular Developers | RuneLite Plugin Stats');
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('developers.popular'));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle('Most Popular RuneLite Plugin Developers');
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));

		$this->addRankingJsonLd(
			$data['entries'] ?? [],
			'Most Popular RuneLite Plugin Developers',
			$description,
			route('developers.popular'),
		);

		return inertia('Developers/Popular', [
			'rankings' => $data,
			'period' => $period,
		]);
	}

	public function growing(Request $request): Response
	{
		$period = $this->resolvePeriod($request, self::GROWING_PERIODS);
		$data = $this->runeliteApi->getDevelopersGrowing($period);

		$description = 'See which RuneLite plugin developers are growing the fastest by percentage. Filter by day, week, month, or year.';

		SEOTools::setTitle('Fastest Growing Developers | RuneLite Plugin Stats');
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl(route('developers.growing'));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', 'Fastest Growing Developers | RuneLite Plugin Stats');
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('developers.growing'));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle('Fastest Growing RuneLite Plugin Developers');
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));

		$this->addRankingJsonLd(
			$data['entries'] ?? [],
			'Fastest Growing RuneLite Plugin Developers',
			$description,
			route('developers.growing'),
		);

		return inertia('Developers/Growing', [
			'rankings' => $data,
			'period' => $period,
		]);
	}

	public function show(string $username): Response|RedirectResponse
	{
		$developer = $this->runeliteApi->getDeveloper($username);

		if (! isset($developer['slug'], $developer['name'])) {
			abort(404);
		}

		if ($username !== $developer['slug']) {
			return redirect()->route('developers.show', ['username' => $developer['slug']], 301);
		}

		$name = $developer['name'];
		$pluginCount = $developer['plugin_count'] ?? 0;
		$pluginsWord = Str::plural('plugin', (int) $pluginCount);
		$title = "{$name} | RuneLite Plugin Stats";
		$description = "{$name} has {$pluginCount} {$pluginsWord} on the RuneLite plugin hub. See their portfolio, growth, collaborators, and ranking.";

		SEOTools::setTitle($title);
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl(route('developers.show', $username));
		SEOTools::opengraph()->addProperty('type', 'profile');
		SEOTools::opengraph()->addProperty('title', $title);
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('developers.show', $username));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle($title);
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));

		JsonLd::setType('Person');
		JsonLd::addValue('name', $name);
		JsonLd::addValue('url', route('developers.show', $username));
		JsonLd::addValue('description', $description);

		if (! empty($developer['aliases'])) {
			JsonLd::addValue('alternateName', $developer['aliases']);
		}

		JsonLd::addValue('owns', collect($developer['plugins'] ?? [])
			->map(fn (array $entry) => [
				'@type' => 'SoftwareApplication',
				'name' => $entry['plugin']['display'] ?? $entry['plugin']['name'],
				'applicationCategory' => 'GameApplication',
				'operatingSystem' => 'Windows, macOS, Linux',
				'url' => route('plugin.show', $entry['plugin']['name']),
				'sameAs' => "https://runelite.net/plugin-hub/show/{$entry['plugin']['name']}",
				'interactionStatistic' => [
					'@type' => 'InteractionCounter',
					'interactionType' => 'https://schema.org/InstallAction',
					'userInteractionCount' => $entry['plugin']['current_installs'],
				],
			])->values()->all());

		return inertia('Developers/Show', [
			'developer' => Arr::except($developer, ['inactive_plugins']),
			'inactivePlugins' => $this->inactivePlugins($developer['inactive_plugins'] ?? []),
		]);
	}

	private function inactivePlugins(mixed $entries): array
	{
		if (! is_array($entries)) {
			return [];
		}

		return collect($entries)
			->filter(fn (mixed $entry): bool => is_array($entry)
				&& is_string($entry['plugin']['name'] ?? null)
				&& $entry['plugin']['name'] !== ''
				&& in_array($entry['state'] ?? null, self::INACTIVE_STATES, true))
			->map(fn (array $entry): array => $this->inactivePlugin($entry))
			->values()
			->all();
	}

	private function inactivePlugin(array $entry): array
	{
		$plugin = $entry['plugin'];
		$display = $plugin['display'] ?? null;
		$peak = $plugin['all_time_high'] ?? null;
		$isRemoved = $entry['state'] === 'removed';

		return [
			'name' => $plugin['name'],
			'display' => is_string($display) && $display !== '' ? $display : $plugin['name'],
			'state' => $entry['state'],
			'reason' => $isRemoved ? $this->removalReason($entry) : $this->unavailableReason($plugin),
			'removed_on' => $isRemoved ? $this->removals->removedOn($entry)?->toIso8601ZuluString() : null,
			'all_time_high' => is_int($peak) ? $peak : null,
		];
	}

	private function removalReason(array $entry): string
	{
		$reason = $entry['removal_reason'] ?? null;

		return $this->removals->reason(is_string($reason) ? $reason : null);
	}

	private function unavailableReason(array $plugin): string
	{
		$reason = $plugin['unavailable_reason'] ?? null;

		return is_string($reason) ? trim($reason) : '';
	}

	/**
	 * @param  list<string>  $allowed
	 */
	private function resolvePeriod(Request $request, array $allowed = self::PERIODS): string
	{
		$period = $request->query('period', 'month');

		return in_array($period, $allowed, true) ? $period : 'month';
	}

	/**
	 * @param  array<int, array<string, mixed>>  $entries
	 */
	private function addRankingJsonLd(array $entries, string $name, string $description, string $url): void
	{
		$listElements = collect($entries)
			->map(fn (array $entry) => [
				'@type' => 'ListItem',
				'position' => $entry['rank'],
				'item' => [
					'@type' => 'Person',
					'name' => $entry['name'],
					'url' => route('developers.show', $entry['slug']),
				],
			])->values()->all();

		JsonLd::setType('ItemList');
		JsonLd::addValue('name', $name);
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', $url);
		JsonLd::addValue('numberOfItems', count($listElements));
		JsonLd::addValue('itemListOrder', 'https://schema.org/ItemListOrderDescending');
		JsonLd::addValue('itemListElement', $listElements);
	}
}
