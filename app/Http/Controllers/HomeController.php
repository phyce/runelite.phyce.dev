<?php

namespace App\Http\Controllers;

use App\Actions\BuildHomeSections;
use App\Services\RuneliteApiService;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Illuminate\Container\Attributes\Tag;
use Inertia\Response;

class HomeController extends Controller
{
	public const MORE_LINK_SOURCES = 'home.more-link-sources';

	public function __construct(
		private RuneliteApiService $runeliteApi,
		private BuildHomeSections $sections,
		#[Tag(self::MORE_LINK_SOURCES)] private iterable $moreLinkSources,
	) {}

	public function index(): Response
	{
		$home = $this->runeliteApi->getHome();

		$title = 'RuneLite Plugin Stats';
		$description = 'What is happening on the RuneLite Plugin Hub: trending and newly released plugins, recent updates, top developers, and install counts for every plugin.';
		$url = route('home');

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

		JsonLd::setType('WebSite');
		JsonLd::addValue('name', $title);
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', $url);

		$dataThrough = $home['data_through'] ?? null;

		return inertia('Home', [
			'sections' => $this->sections->handle($home),
			'dataThrough' => is_string($dataThrough) && $dataThrough !== '' ? $dataThrough : null,
			'moreLinks' => $this->moreLinks(),
		]);
	}

	private function moreLinks(): array
	{
		$links = [];

		foreach ($this->moreLinkSources as $source) {
			$link = $source->handle();

			if ($link !== null) {
				$links[] = $link;
			}
		}

		return $links;
	}
}
