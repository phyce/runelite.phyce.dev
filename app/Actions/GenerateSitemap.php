<?php

namespace App\Actions;

use App\Exceptions\RuneliteApiUnavailableException;
use App\Services\RemovalPresenter;
use App\Services\RuneliteApiService;
use Carbon\Carbon;
use Illuminate\Container\Attributes\Tag;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

class GenerateSitemap
{
	public const URL_SOURCES = 'sitemap.url-sources';

	public function __construct(
		private RuneliteApiService $runeliteApi,
		private RemovalPresenter $removals,
		#[Tag(self::URL_SOURCES)] private iterable $urlSources,
	) {}

	public function handle(array $plugins): string
	{
		$sitemap = Sitemap::create()
			->add(
				Url::create(route('home'))
					->setPriority(1.0)
					->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
			)
			->add(
				Url::create(route('plugins.index'))
					->setPriority(0.9)
					->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
			)
			->add(
				Url::create(route('plugins.top'))
					->setPriority(0.8)
					->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
			)
			->add(
				Url::create(route('plugins.top.absolute'))
					->setPriority(0.8)
					->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
			)
			->add(
				Url::create(route('plugins.top.relative'))
					->setPriority(0.8)
					->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
			);

		foreach (['developers.index', 'developers.top', 'developers.popular', 'developers.growing'] as $developerRoute) {
			$sitemap->add(
				Url::create(route($developerRoute))
					->setPriority(0.8)
					->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
			);
		}

		foreach (['tags.index', 'tags.cloud', 'tags.top', 'tags.popular', 'tags.growing'] as $tagRoute) {
			$sitemap->add(
				Url::create(route($tagRoute))
					->setPriority(0.8)
					->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
			);
		}

		$sitemap->add(
			Url::create(route('history'))
				->setPriority(0.8)
				->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
		);

		$sitemap->add(
			Url::create(route('about'))
				->setPriority(0.5)
				->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
		);

		$sitemap->add(
			Url::create(route('archive'))
				->setPriority(0.6)
				->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY)
		);

		$sitemap->add(
			Url::create(route('api.documentation'))
				->setPriority(0.6)
				->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY)
		);

		$sitemap->add(
			Url::create(route('stats'))
				->setPriority(0.7)
				->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
		);

		foreach ($this->urlSources as $source) {
			$sitemap->add($source);
		}

		foreach ($this->runeliteApi->getTags()['tags'] ?? [] as $tag) {
			$sitemap->add(
				Url::create(route('tag.show', ['slug' => $tag['slug']]))
					->setPriority(0.6)
					->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY)
			);
		}

		foreach ($plugins as $plugin) {
			$sitemap->add(
				Url::create(route('plugin.show', ['name' => $plugin['name']]))
					->setLastModificationDate(Carbon::parse($plugin['updated_on']))
					->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY)
					->setPriority(0.7)
			);
		}

		$listedNames = array_flip(array_column($plugins, 'name'));

		foreach ($this->removedPlugins() as $plugin) {
			if (isset($listedNames[$plugin['name']])) {
				continue;
			}

			$url = Url::create(route('plugin.show', ['name' => $plugin['name']]))
				->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
				->setPriority(0.4);
			$removedOn = $this->removals->removedOn($plugin);

			if ($removedOn !== null) {
				$url->setLastModificationDate($removedOn);
			}

			$sitemap->add($url);
		}

		foreach ($this->runeliteApi->getDevelopers()['developers'] ?? [] as $developer) {
			$sitemap->add(
				Url::create(route('developers.show', ['username' => $developer['slug']]))
					->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY)
					->setPriority(0.6)
			);
		}

		return $sitemap->render();
	}

	private function removedPlugins(): array
	{
		try {
			$removed = $this->runeliteApi->getRemovedPlugins();
		} catch (RuneliteApiUnavailableException) {
			return [];
		}

		return array_filter(
			$removed,
			fn (mixed $plugin): bool => is_array($plugin)
				&& is_string($plugin['name'] ?? null)
				&& $plugin['name'] !== ''
				&& ! isset($plugin['renamed_to']),
		);
	}
}
