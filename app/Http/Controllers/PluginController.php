<?php

namespace App\Http\Controllers;

use App\Exceptions\RuneliteApiUnavailableException;
use App\Services\PluginTagService;
use App\Services\RemovalPresenter;
use App\Services\RuneliteApiService;
use App\Services\StoryRepository;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Response;

class PluginController extends Controller
{
	private const MAXIMUM_RENAME_HOPS = 5;

	public function __construct(
		private RuneliteApiService $runeliteApi,
		private PluginTagService $tags,
		private RemovalPresenter $removals,
		private StoryRepository $stories,
	) {}

	public function index(Request $request): Response
	{
		$title = 'All Plugins | RuneLite Plugin Stats';
		$description = 'Browse install counts, all-time highs, and growth trends for every RuneLite plugin.';

		SEOTools::setTitle($title);
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl(route('plugins.index'));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', $title);
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage(asset('img/link-preview.png'));
		SEOMeta::setCanonical(route('plugins.index'));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage(asset('img/link-preview.png'));
		JsonLd::addValue('url', route('plugins.index'));

		return inertia('Index', [
			'plugins' => fn (): array => $this->runeliteApi->getClientPlugins(),
		]);
	}

	public function show(Request $request, string $name): Response|RedirectResponse
	{
		$plugin = $this->runeliteApi->getPlugin($name);

		if ($plugin === null) {
			return $this->redirectToLowerCaseName($request, $name);
		}

		if ($this->isRenamed($plugin)) {
			return $this->redirectToPlugin($request, $this->resolveRename($plugin));
		}

		$isRemoved = $this->removals->isRemoved($plugin);
		$pluginName = ($plugin['display'] ?? '') !== '' ? $plugin['display'] : $plugin['name'];
		$title = "{$pluginName} | RuneLite Plugin Stats";

		$author = empty($plugin['author']) ? null : $plugin['author'];
		$releasedOn = empty($plugin['created_on']) ? null : Carbon::parse($plugin['created_on'])->utc()->format('j F Y');

		$pluginDescription = $plugin['description'] ?? '';
		$summary = $pluginDescription !== ''
			? $pluginDescription
			: "Install stats and history for the {$pluginName} RuneLite plugin.";

		$successor = $this->removals->successor($plugin);

		if ($isRemoved) {
			$metaParts = [];
			if ($author !== null) {
				$metaParts[] = "by {$author}";
			}
			if ($releasedOn !== null) {
				$metaParts[] = "released {$releasedOn}";
			}
			$metaPrefix = implode(', ', $metaParts);
			$descriptionText = $metaPrefix !== '' ? "{$metaPrefix}. {$summary}" : $summary;

			$removedOn = $this->removals->removedOn($plugin);
			$removalSentence = match (true) {
				$successor !== null => $this->removals->successorSentence($successor),
				$removedOn !== null => 'Removed from the Plugin Hub on '.$removedOn->format('j F Y').'.',
				default => 'Removed from the Plugin Hub.',
			};
			$descriptionText = $removalSentence.' '.Str::ucfirst($descriptionText);
		} else {
			$descriptionText = $this->listedDescription($pluginName, $author, $releasedOn, $pluginDescription !== '' ? $pluginDescription : 'Install stats and history.');
		}

		$description = Str::limit($descriptionText, 160);
		$imageUrl = route('og.image', ['name' => $name]);

		SEOTools::setTitle($title);
		SEOTools::setDescription($description);
		SEOTools::opengraph()->setUrl(route('plugin.show', $name));
		SEOTools::opengraph()->addProperty('type', 'website');
		SEOTools::opengraph()->addProperty('title', $title);
		SEOTools::opengraph()->addProperty('description', $description);
		SEOTools::opengraph()->addProperty('site_name', config('app.name'));
		SEOTools::opengraph()->addImage($imageUrl);
		SEOMeta::setCanonical(route('plugin.show', $name));
		SEOMeta::addMeta('robots', 'index, follow');
		TwitterCard::setTitle($title);
		TwitterCard::setDescription($description);
		TwitterCard::setType('summary_large_image');
		TwitterCard::setImage($imageUrl);

		JsonLd::setType('SoftwareApplication');
		JsonLd::addValue('name', $pluginName);
		JsonLd::addValue('description', $summary);
		JsonLd::addValue('url', route('plugin.show', $name));
		JsonLd::addValue('image', $imageUrl);
		JsonLd::addValue('applicationCategory', 'GameApplication');
		JsonLd::addValue('operatingSystem', 'Windows, macOS, Linux');

		if (! $isRemoved) {
			JsonLd::addValue('sameAs', "https://runelite.net/plugin-hub/show/{$name}");
		}

		if (! empty($plugin['author'])) {
			JsonLd::addValue('author', [
				'@type' => 'Person',
				'name' => $plugin['author'],
			]);
		}

		if (! empty($plugin['created_on'])) {
			JsonLd::addValue('datePublished', Carbon::parse($plugin['created_on'])->toDateString());
		}

		if (! empty($plugin['updated_on'])) {
			JsonLd::addValue('dateModified', Carbon::parse($plugin['updated_on'])->toDateString());
		}

		if (! $isRemoved && isset($plugin['current_installs'])) {
			JsonLd::addValue('interactionStatistic', [
				'@type' => 'InteractionCounter',
				'interactionType' => 'https://schema.org/InstallAction',
				'userInteractionCount' => $plugin['current_installs'],
			]);
		}

		$story = $this->stories->find($plugin['name']);

		return inertia('PluginDetail', [
			'plugin' => $plugin,
			'related' => $this->runeliteApi->getRelatedPlugins($name),
			'developers' => $this->runeliteApi->getPluginDevelopers($plugin['name'], $plugin['author'] ?? ''),
			'tagLinks' => $isRemoved ? $this->listedTagLinks($plugin) : $this->tags->tagsForPlugin($plugin),
			'removal' => $this->removals->notice($plugin),
			'successor' => $successor,
			'story' => $story === null ? null : [
				'title' => $story['title'],
				'html' => $story['html'],
				'sources' => $story['sources'],
			],
		]);
	}

	private function listedDescription(string $pluginName, ?string $author, ?string $releasedOn, string $summary): string
	{
		$lead = "{$pluginName} is a RuneLite plugin";

		if ($author !== null) {
			$lead .= " by {$author}";
		}

		if ($releasedOn !== null) {
			$lead .= ", released {$releasedOn}";
		}

		return "{$lead}. {$summary}";
	}

	private function isRenamed(array $plugin): bool
	{
		return is_string($plugin['renamed_to'] ?? null) && trim($plugin['renamed_to']) !== '';
	}

	private function resolveRename(array $plugin): string
	{
		$visited = [$plugin['name'] ?? '' => true];

		for ($hop = 0; $hop < self::MAXIMUM_RENAME_HOPS; $hop++) {
			$target = trim($plugin['renamed_to']);

			if (isset($visited[$target])) {
				break;
			}

			$visited[$target] = true;
			$plugin = $this->runeliteApi->getPlugin($target);

			if ($plugin === null) {
				break;
			}

			if (! $this->isRenamed($plugin)) {
				return $target;
			}
		}

		abort(404);
	}

	private function redirectToPlugin(Request $request, string $name): RedirectResponse
	{
		$target = route('plugin.show', ['name' => $name]);
		$queryString = (string) $request->server->get('QUERY_STRING', '');

		return redirect()->to($queryString === '' ? $target : "{$target}?{$queryString}", 301);
	}

	private function listedTagLinks(array $plugin): array
	{
		try {
			$listed = array_flip(array_column($this->runeliteApi->getTags()['tags'] ?? [], 'slug'));
		} catch (RuneliteApiUnavailableException) {
			return [];
		}

		return array_values(array_filter(
			$this->tags->tagsForPlugin($plugin),
			fn (array $tagLink): bool => isset($listed[$tagLink['slug']]),
		));
	}

	public function random(Request $request): RedirectResponse
	{
		$plugin = $this->runeliteApi->getRandomPlugin();

		return redirect()->route('plugin.show', ['name' => $plugin['name']]);
	}

	public function redirectLegacy(Request $request, string $name): RedirectResponse
	{
		$plugin = $this->runeliteApi->getPlugin($name);

		if ($plugin === null) {
			return $this->redirectToLowerCaseName($request, $name);
		}

		return $this->redirectToPlugin($request, $this->isRenamed($plugin) ? $this->resolveRename($plugin) : $name);
	}

	private function redirectToLowerCaseName(Request $request, string $name): RedirectResponse
	{
		$lowerCaseName = Str::lower($name);
		$plugin = $lowerCaseName === $name ? null : $this->runeliteApi->getPlugin($lowerCaseName);

		if ($plugin === null) {
			abort(404);
		}

		return $this->redirectToPlugin($request, $this->isRenamed($plugin) ? $this->resolveRename($plugin) : $lowerCaseName);
	}
}
