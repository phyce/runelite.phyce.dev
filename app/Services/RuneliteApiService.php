<?php

namespace App\Services;

use App\Exceptions\RuneliteApiUnavailableException;
use App\Http\Middleware\EdgeCache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RuneliteApiService
{
	private string $baseUrl;

	/** @var array{0: array<string, array<mixed>>, 1: array<string, array<mixed>>}|null */
	private ?array $developerLookups = null;

	/**
	 * Fields the browser actually reads off the shared plugin list: the homepage
	 * table and the header search. This list is embedded in every Inertia
	 * response, so anything the client never touches is dead weight on the wire.
	 *
	 * @var list<string>
	 */
	private const CLIENT_PLUGIN_FIELDS = [
		'id',
		'name',
		'display',
		'author',
		'description',
		'tags',
		'warning',
		'updated_on',
		'all_time_high',
		'current_installs',
	];

	public function __construct()
	{
		$this->baseUrl = rtrim(config('services.runelite_api.url'), '/');
	}

	/** @return array<mixed> */
	public function getPlugins(array $parameters = []): array
	{
		return $this->cached('plugins', $parameters, 60, function () use ($parameters) {
			return $this->fetch('plugins', $parameters) ?? [];
		});
	}

	/**
	 * The plugin list as it is handed to the client, stripped to the fields the
	 * frontend reads. `git_repo`, `support` and `created_on` are only ever read
	 * off the single-plugin and ranking-entry props, never off this list.
	 *
	 * @return array<mixed>
	 */
	public function getClientPlugins(array $parameters = []): array
	{
		$keep = array_flip(self::CLIENT_PLUGIN_FIELDS);
		$keepWithReleaseTime = $keep + ['created_on' => true];

		return array_map(
			fn (array $plugin): array => array_intersect_key($plugin, ($plugin['current_installs'] ?? null) === 0 ? $keepWithReleaseTime : $keep),
			$this->getPlugins($parameters),
		);
	}

	public function getHome(): array
	{
		return $this->cached('home', [], 300, function () {
			return $this->fetch('home', []) ?? throw $this->unavailable('home', 'no homepage data');
		});
	}

	public function getRemovedPlugins(): array
	{
		return $this->cached('plugins/removed', [], 3600, function () {
			return $this->fetch('plugins/removed', []) ?? [];
		});
	}

	public function getHubHistory(): array
	{
		return $this->cached('hub/history', [], 300, function () {
			return $this->fetch('hub/history', []) ?? throw $this->unavailable('hub/history', 'no history index');
		});
	}

	public function getHubStats(): array
	{
		return $this->cached('hub/stats', [], 300, function () {
			return $this->fetch('hub/stats', []) ?? throw $this->unavailable('hub/stats', 'no hub stats');
		});
	}

	public function getEndpoints(): array
	{
		return $this->cached('endpoints', [], 300, function () {
			$endpoints = $this->fetch('endpoints', []);

			if (! is_array($endpoints['groups'] ?? null) || $endpoints['groups'] === []) {
				throw $this->unavailable('endpoints', 'no endpoint list');
			}

			return $endpoints;
		});
	}

	public function getHubHistoryMonth(string $month): ?array
	{
		return $this->cached("hub/history/{$month}", [], 300, function () use ($month) {
			return $this->fetch('hub/history/'.rawurlencode($month), []);
		});
	}

	/** @return array<mixed>|null */
	public function getPlugin(string $name, array $parameters = []): ?array
	{
		return $this->cached("plugin/{$name}", $parameters, 60, function () use ($name, $parameters) {
			return $this->fetch('plugin/'.rawurlencode($name), $parameters);
		});
	}

	/** @return array<mixed> */
	public function getPluginHistory(string $name, array $parameters = []): array
	{
		return $this->cached("plugin/{$name}/history", $parameters, 30, function () use ($name, $parameters) {
			return $this->fetch('plugin/'.rawurlencode($name).'/history', $parameters) ?? [];
		});
	}

	public function getPluginDaily(string $name): ?array
	{
		return $this->cached("plugin/{$name}/daily", [], 60, function () use ($name) {
			return $this->fetch('plugin/'.rawurlencode($name).'/daily', []);
		});
	}

	/** @return array<mixed> */
	public function getTopHundred(): array
	{
		return $this->cached('plugins/top', [], 300, function () {
			return $this->fetch('plugins/top', []) ?? [];
		});
	}

	/** @return array<mixed> */
	public function getTopAbsolute(string $period): array
	{
		return $this->cached('plugins/top/absolute', ['period' => $period], 300, function () use ($period) {
			return $this->fetch('plugins/top/absolute', ['period' => $period]) ?? [];
		});
	}

	/** @return array<mixed> */
	public function getTopRelative(string $period): array
	{
		return $this->cached('plugins/top/relative', ['period' => $period], 300, function () use ($period) {
			return $this->fetch('plugins/top/relative', ['period' => $period]) ?? [];
		});
	}

	/** @return array<mixed>|null */
	public function getRandomPlugin(): ?array
	{
		return $this->fetch('plugins/random', []);
	}

	public function getDevelopers(): array
	{
		return $this->cached('developers', [], 3600, function () {
			return $this->fetch('developers', []) ?? [];
		});
	}

	public function getDeveloper(string $slug): ?array
	{
		return $this->cached("developers/{$slug}", [], 3600, function () use ($slug) {
			return $this->fetch('developers/'.rawurlencode($slug), []);
		});
	}

	public function getDeveloperTop(): array
	{
		return $this->cached('developers/top', [], 3600, function () {
			return $this->fetch('developers/top', []) ?? [];
		});
	}

	public function getDevelopersPopular(string $period): array
	{
		return $this->cached('developers/top/popular', ['period' => $period], 3600, function () use ($period) {
			return $this->fetch('developers/top/popular', ['period' => $period]) ?? [];
		});
	}

	public function getDevelopersGrowing(string $period): array
	{
		return $this->cached('developers/top/growing', ['period' => $period], 3600, function () use ($period) {
			return $this->fetch('developers/top/growing', ['period' => $period]) ?? [];
		});
	}

	public function getTags(): array
	{
		return $this->cached('tags', [], 3600, function () {
			return $this->fetch('tags', []) ?? [];
		});
	}

	public function getTag(string $slug): ?array
	{
		return $this->cached("tags/{$slug}", [], 3600, function () use ($slug) {
			return $this->fetch('tags/'.rawurlencode($slug), []);
		});
	}

	public function getTagsTop(): array
	{
		return $this->cached('tags/top', [], 3600, function () {
			return $this->fetch('tags/top', []) ?? [];
		});
	}

	public function getTagsPopular(string $period): array
	{
		return $this->cached('tags/top/popular', ['period' => $period], 3600, function () use ($period) {
			return $this->fetch('tags/top/popular', ['period' => $period]) ?? [];
		});
	}

	public function getTagsGrowing(string $period): array
	{
		return $this->cached('tags/top/growing', ['period' => $period], 3600, function () use ($period) {
			return $this->fetch('tags/top/growing', ['period' => $period]) ?? [];
		});
	}

	public function getPluginDevelopers(string $name, string $author): array
	{
		return $this->listedPluginDevelopers($name) ?? $this->matchedPluginDevelopers($author);
	}

	public function getRelatedPlugins(string $name, int $limit = 12): array
	{
		try {
			return $this->cached("plugin/{$name}/related", ['limit' => $limit], 3600, function () use ($name, $limit) {
				return $this->fetch('plugin/'.rawurlencode($name).'/related', ['limit' => $limit]) ?? [];
			});
		} catch (RuneliteApiUnavailableException) {
			return [];
		}
	}

	private function listedPluginDevelopers(string $name): ?array
	{
		try {
			$developers = $this->cached("plugin/{$name}/developers", [], 3600, function () use ($name) {
				return $this->fetch('plugin/'.rawurlencode($name).'/developers', []);
			});
		} catch (RuneliteApiUnavailableException) {
			return null;
		}

		if (! $this->isDeveloperList($developers)) {
			return null;
		}

		$developersBySlug = $this->developersBySlug();

		return array_map(function (array $developer) use ($developersBySlug): array {
			$slug = $developer['slug'] ?? null;
			$indexEntry = $slug === null ? null : ($developersBySlug[$slug] ?? null);

			return [
				'slug' => $slug,
				'name' => $developer['name'],
				'plugin_count' => $indexEntry['plugin_count'] ?? null,
				'total_installs' => $indexEntry['total_installs'] ?? null,
				'contributing_since' => $indexEntry['contributing_since'] ?? null,
			];
		}, $developers);
	}

	private function isDeveloperList(mixed $developers): bool
	{
		if (! is_array($developers) || ! array_is_list($developers)) {
			return false;
		}

		foreach ($developers as $developer) {
			if (! is_array($developer) || ! is_string($developer['name'] ?? null) || $developer['name'] === '') {
				return false;
			}

			$slug = $developer['slug'] ?? null;

			if ($slug !== null && (! is_string($slug) || $slug === '')) {
				return false;
			}
		}

		return true;
	}

	private function developersBySlug(): array
	{
		try {
			$developers = $this->getDevelopers()['developers'] ?? [];
		} catch (RuneliteApiUnavailableException) {
			return [];
		}

		return array_column($developers, null, 'slug');
	}

	private function matchedPluginDevelopers(string $author): array
	{
		$author = trim($author);

		if ($author === '') {
			return [];
		}

		$names = $this->matchDeveloper($author) !== null ? [$author] : $this->splitAuthors($author);

		return array_values(array_map(fn (string $name): array => $this->matchDeveloper($name) ?? [
			'slug' => null,
			'name' => $name,
			'plugin_count' => null,
			'total_installs' => null,
			'contributing_since' => null,
		], $names));
	}

	private function matchDeveloper(string $name): ?array
	{
		[$exact, $loose] = $this->developerLookups();

		return $exact[mb_strtolower($name)] ?? $loose[$this->looseKey($name)] ?? null;
	}

	private function developerLookups(): array
	{
		if ($this->developerLookups !== null) {
			return $this->developerLookups;
		}

		try {
			$developers = $this->getDevelopers()['developers'] ?? [];
		} catch (RuneliteApiUnavailableException) {
			$developers = [];
		}

		$exact = [];
		$loose = [];

		foreach ($developers as $developer) {
			$entry = [
				'slug' => $developer['slug'],
				'name' => $developer['name'],
				'plugin_count' => $developer['plugin_count'],
				'total_installs' => $developer['total_installs'],
				'contributing_since' => $developer['contributing_since'],
			];

			$exact[mb_strtolower($developer['name'])] ??= $entry;

			$key = $this->looseKey($developer['name']);

			if ($key !== '') {
				$loose[$key] ??= $entry;
			}
		}

		return $this->developerLookups = [$exact, $loose];
	}

	private function looseKey(string $name): string
	{
		return preg_replace('/[^a-z0-9]/', '', mb_strtolower($name)) ?? '';
	}

	private function splitAuthors(string $author): array
	{
		$expanded = preg_replace_callback(
			'#https?://\S+#i',
			fn (array $match): string => basename(rtrim($match[0], '/')),
			$author,
		) ?? $author;

		$separated = preg_replace('/\band\b/i', ',', $expanded) ?? $expanded;
		$parts = preg_split('#[,&|/]| \+ #', $separated) ?: [];
		$parts = array_map(fn (string $part): string => $this->creditedName(trim($part, " \t-_()[].")), $parts);

		return array_values(array_filter($parts, fn (string $part): bool => $part !== ''));
	}

	private function creditedName(string $part): string
	{
		$position = mb_strripos($part, ' by ');

		if ($position === false || $position === 0) {
			return $part;
		}

		$credited = trim(mb_substr($part, $position + mb_strlen(' by ')), " \t-_()[].");

		return preg_match('/[\p{L}\p{Nd}]/u', $credited) === 1 ? $credited : $part;
	}

	/**
	 * The `data` of a successful API response, or null when the API says the
	 * thing does not exist (404).
	 *
	 * @return array<mixed>|null
	 *
	 * @throws RuneliteApiUnavailableException when the API is unreachable or answers with any other error
	 */
	private function fetch(string $endpoint, array $parameters): ?array
	{
		try {
			$response = Http::get("{$this->baseUrl}/{$endpoint}", $parameters);
		} catch (ConnectionException $exception) {
			throw $this->unavailable($endpoint, $exception->getMessage(), $exception);
		}

		return $this->data($endpoint, $response);
	}

	private function data(string $endpoint, Response $response): ?array
	{
		if ($response->notFound()) {
			return null;
		}

		if (! $response->successful()) {
			throw $this->unavailable($endpoint, "HTTP {$response->status()}");
		}

		$json = $response->json();

		if (! ($json['success'] ?? false)) {
			return null;
		}

		return $json['data'] ?? null;
	}

	private function unavailable(string $endpoint, string $reason, ?ConnectionException $previous = null): RuneliteApiUnavailableException
	{
		Log::warning("RuneLite API /{$endpoint} unavailable: {$reason}");
		request()->attributes->set(EdgeCache::API_UNAVAILABLE, true);

		return new RuneliteApiUnavailableException($endpoint, $reason, $previous);
	}

	/**
	 * @param  callable(): mixed  $callback
	 */
	private function cached(string $endpoint, array $parameters, int $ttl, callable $callback): mixed
	{
		ksort($parameters);
		$key = 'runelite:'.md5($endpoint.':'.serialize($parameters));

		return Cache::remember($key, $ttl, $callback);
	}
}
