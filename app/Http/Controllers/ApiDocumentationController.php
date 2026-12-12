<?php

namespace App\Http\Controllers;

use App\Actions\BuildOpenApiDocument;
use App\Exceptions\RuneliteApiUnavailableException;
use App\Services\RuneliteApiService;
use Artesaos\SEOTools\Facades\JsonLd;
use Artesaos\SEOTools\Facades\SEOMeta;
use Artesaos\SEOTools\Facades\SEOTools;
use Artesaos\SEOTools\Facades\TwitterCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Inertia\Response;

class ApiDocumentationController extends Controller
{
	private const ID_PATTERN = '/^[A-Za-z0-9]+([_-][A-Za-z0-9]+)*\z/';

	private const PATH_PATTERN = '#^/[!-~]*\z#';

	private const PRIVATE_PATH_PATTERN = '#^/+admin(/|\?|\z)#i';

	private const PARAMETER_LOCATIONS = ['path', 'query'];

	private const OPENAPI_FILENAME = 'runelite-plugin-stats-openapi.json';

	public function __construct(
		private RuneliteApiService $runeliteApi,
		private BuildOpenApiDocument $openApiDocument,
	) {}

	public function show(): Response
	{
		['groups' => $groups] = $this->documentation();

		$title = 'API | RuneLite Plugin Stats';
		$description = 'JSON API for RuneLite Plugin Hub statistics: install counts and history for every plugin, developers, tags, removed plugins, hub totals and Old School RuneScape player counts. Try every endpoint in the browser.';
		$url = route('api.documentation');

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

		JsonLd::setType('WebAPI');
		JsonLd::addValue('name', 'RuneLite Plugin Stats API');
		JsonLd::addValue('description', $description);
		JsonLd::addValue('url', $url);
		JsonLd::addValue('documentation', $url);
		JsonLd::addValue('provider', [
			'@type' => 'Person',
			'name' => 'Phyce',
			'url' => 'https://phyce.dev',
		]);

		return inertia('ApiDocumentation', [
			'groups' => $this->withoutLongDescriptions($groups),
		]);
	}

	public function openApi(): JsonResponse
	{
		['groups' => $groups, 'rateLimit' => $rateLimit] = $this->documentation();

		return response()->json(
			$this->openApiDocument->handle($groups, $rateLimit),
			200,
			['Content-Disposition' => 'attachment; filename="'.self::OPENAPI_FILENAME.'"'],
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
		);
	}

	private function documentation(): array
	{
		$documentation = $this->runeliteApi->getEndpoints();
		$groups = $this->groups($documentation['groups'] ?? null);

		if ($groups === []) {
			throw new RuneliteApiUnavailableException('endpoints', 'no public endpoints listed');
		}

		return [
			'groups' => $groups,
			'rateLimit' => $this->rateLimit($documentation['rate_limit'] ?? null),
		];
	}

	private function withoutLongDescriptions(array $groups): array
	{
		return array_map(function (array $group): array {
			$group['endpoints'] = array_map(fn (array $endpoint): array => Arr::except($endpoint, ['description']), $group['endpoints']);

			return $group;
		}, $groups);
	}

	private function groups(mixed $list): array
	{
		if (! is_array($list)) {
			return [];
		}

		$groups = [];
		$seenIds = [];

		foreach ($list as $group) {
			if (! is_array($group) || ! is_array($group['endpoints'] ?? null)) {
				continue;
			}

			$key = $this->text($group['key'] ?? null);

			if ($key === null || isset($groups[$key])) {
				continue;
			}

			$endpoints = [];

			foreach ($group['endpoints'] as $entry) {
				$endpoint = $this->endpoint($entry);

				if ($endpoint === null || isset($seenIds[$endpoint['id']])) {
					continue;
				}

				$seenIds[$endpoint['id']] = true;
				$endpoints[] = $endpoint;
			}

			if ($endpoints !== []) {
				$groups[$key] = [
					'key' => $key,
					'label' => $this->text($group['label'] ?? null) ?? $key,
					'endpoints' => $endpoints,
				];
			}
		}

		return array_values($groups);
	}

	private function endpoint(mixed $entry): ?array
	{
		if (! is_array($entry)) {
			return null;
		}

		$id = $entry['id'] ?? null;
		$path = $entry['path'] ?? null;
		$example = $this->text($entry['example'] ?? null);

		if (! is_string($id) || preg_match(self::ID_PATTERN, $id) !== 1 || ! is_string($path) || preg_match(self::PATH_PATTERN, $path) !== 1) {
			return null;
		}

		if (preg_match(self::PRIVATE_PATH_PATTERN, $path) === 1 || ($example !== null && preg_match(self::PRIVATE_PATH_PATTERN, $example) === 1)) {
			return null;
		}

		$method = $this->text($entry['method'] ?? null);

		return [
			'id' => $id,
			'method' => $method === null ? 'GET' : strtoupper($method),
			'path' => $path,
			'summary' => $this->text($entry['summary'] ?? null) ?? '',
			'description' => $this->text($entry['description'] ?? null) ?? '',
			'updates' => $this->text($entry['updates'] ?? null),
			'parameters' => $this->parameters($entry['params'] ?? null),
			'example' => $example !== null && preg_match(self::PATH_PATTERN, $example) === 1 ? $example : null,
		];
	}

	private function parameters(mixed $list): array
	{
		if (! is_array($list)) {
			return [];
		}

		$parameters = [];

		foreach ($list as $parameter) {
			if (! is_array($parameter)) {
				continue;
			}

			$name = $this->text($parameter['name'] ?? null);
			$in = $parameter['in'] ?? null;

			if ($name === null || ! in_array($in, self::PARAMETER_LOCATIONS, true) || isset($parameters[$name])) {
				continue;
			}

			$parameters[$name] = [
				'name' => $name,
				'in' => $in,
				'required' => $in === 'path' || ($parameter['required'] ?? false) === true,
				'description' => $this->text($parameter['description'] ?? null) ?? '',
				'values' => $this->values($parameter['values'] ?? null),
				'example' => $this->scalar($parameter['example'] ?? null),
			];
		}

		return array_values($parameters);
	}

	private function values(mixed $list): ?array
	{
		if (! is_array($list)) {
			return null;
		}

		$values = [];

		foreach ($list as $value) {
			$text = $this->scalar($value);

			if ($text !== null) {
				$values[$text] = $text;
			}
		}

		return $values === [] ? null : array_values($values);
	}

	private function rateLimit(mixed $limit): ?array
	{
		if (! is_array($limit)) {
			return null;
		}

		$perMinute = $limit['per_minute'] ?? null;

		if (! is_int($perMinute) || $perMinute <= 0) {
			return null;
		}

		return ['per_minute' => $perMinute];
	}

	private function scalar(mixed $value): ?string
	{
		if (is_int($value) || is_float($value)) {
			return (string) $value;
		}

		return $this->text($value);
	}

	private function text(mixed $value): ?string
	{
		return is_string($value) && trim($value) !== '' ? $value : null;
	}
}
