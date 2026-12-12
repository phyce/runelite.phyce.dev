<?php

namespace App\Http\Controllers;

use App\Services\RuneliteApiService;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Illuminate\Http\Request;
use Inertia\Response;

class MetricsController extends Controller
{
	/** @var list<string> */
	private const PERIODS = ['24h', '7d', '30d', '180d', '1y'];

	public function __construct(private RuneliteApiService $runeliteApi) {}

	public function top100(): Response
	{
		$data = $this->runeliteApi->getTopHundred();

		$title = 'Current Top 100 RuneLite Plugins | RuneLite Plugin Stats';
		$description = 'The top 100 RuneLite plugins for OSRS, ranked by popularity, growth, and player retention. Updated daily.';

		SEOTools::setTitle($title);
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl(route('plugins.top'));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', $title);
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('plugins.top'));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle('Top 100 RuneLite Plugins');
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));

		$listElements = collect($data['rankings'] ?? [])
			->take(100)
			->map(fn (array $entry) => [
				'@type' => 'ListItem',
				'position' => $entry['rank'],
				'item' => [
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
				],
			])->values()->all();

		JsonLd::setType('ItemList');
		JsonLd::addValue('name', 'Top 100 RuneLite Plugins');
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', route('plugins.top'));
		JsonLd::addValue('numberOfItems', count($listElements));
		JsonLd::addValue('itemListOrder', 'https://schema.org/ItemListOrderDescending');
		JsonLd::addValue('itemListElement', $listElements);

		return inertia('Top100', [
			'metrics' => $data,
		]);
	}

	public function topAbsolute(Request $request): Response
	{
		$period = $this->resolvePeriod($request);
		$data = $this->runeliteApi->getTopAbsolute($period);

		SEOTools::setTitle('Most Popular | RuneLite Plugin Stats');
		SEOTools::setDescription('See which RuneLite plugins are gaining the most new installs. Filter by 24 hours, 7 days, 30 days, 6 months, or 1 year.');
		SEOTools::opengraph()->setUrl(route('plugins.top.absolute'));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', 'Most Popular | RuneLite Plugin Stats');
		SEOTools::opengraph()->addProperty('description', 'See which RuneLite plugins are gaining the most new installs.');
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('plugins.top.absolute'));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));
		JsonLd::addValue('url', route('plugins.top.absolute'));

		return inertia('TopAbsolute', [
			'entries' => $data,
			'period' => $period,
		]);
	}

	public function topRelative(Request $request): Response
	{
		$period = $this->resolvePeriod($request);
		$data = $this->runeliteApi->getTopRelative($period);

		SEOTools::setTitle('Fastest Growing | RuneLite Plugin Stats');
		SEOTools::setDescription('See which RuneLite plugins are growing the fastest. Filter by 24 hours, 7 days, 30 days, 6 months, or 1 year.');
		SEOTools::opengraph()->setUrl(route('plugins.top.relative'));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', 'Fastest Growing | RuneLite Plugin Stats');
		SEOTools::opengraph()->addProperty('description', 'See which RuneLite plugins are growing the fastest.');
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('plugins.top.relative'));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));
		JsonLd::addValue('url', route('plugins.top.relative'));

		return inertia('TopRelative', [
			'entries' => $data,
			'period' => $period,
		]);
	}

	/**
	 * The `getParams` cookie carries `period` across every page, so these can be handed a window
	 * from the developer pages ("month", "year", …), which the plugin endpoints reject outright.
	 * Anything that is not one of our own windows falls back to the 30 day default.
	 */
	private function resolvePeriod(Request $request): string
	{
		$period = $request->query('period', '30d');

		return in_array($period, self::PERIODS, true) ? $period : '30d';
	}
}
