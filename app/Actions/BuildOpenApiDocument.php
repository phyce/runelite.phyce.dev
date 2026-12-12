<?php

namespace App\Actions;

use Illuminate\Support\Str;

class BuildOpenApiDocument
{
	private const METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'];

	private const PLACEHOLDER_PATTERN = '#\{([^{}/]+)\}#';

	public function handle(array $groups, ?array $rateLimit): array
	{
		$paths = [];

		foreach ($groups as $group) {
			foreach ($group['endpoints'] as $endpoint) {
				$method = strtolower($endpoint['method']);

				if (! in_array($method, self::METHODS, true) || isset($paths[$endpoint['path']][$method])) {
					continue;
				}

				$paths[$endpoint['path']][$method] = $this->operation($endpoint, $group['label']);
			}
		}

		return [
			'openapi' => '3.0.3',
			'info' => $this->withoutNulls([
				'title' => 'RuneLite Plugin Stats API',
				'description' => $this->rateLimitSentence($rateLimit),
				'version' => '1.0.0',
			]),
			'servers' => [['url' => rtrim((string) config('services.runelite_api.client_url'), '/')]],
			'tags' => array_map(
				fn (string $label): array => ['name' => $label],
				array_values(array_unique(array_column($groups, 'label'))),
			),
			'paths' => (object) $paths,
		];
	}

	private function operation(array $endpoint, string $tag): array
	{
		$parameters = $this->parameters($endpoint);

		return $this->withoutNulls([
			'tags' => [$tag],
			'summary' => $endpoint['summary'] !== '' ? $endpoint['summary'] : null,
			'description' => $this->description($endpoint),
			'operationId' => $endpoint['id'],
			'parameters' => $parameters !== [] ? $parameters : null,
			'responses' => [
				'200' => [
					'description' => 'OK',
					'content' => [
						'application/json' => [
							'schema' => [
								'type' => 'object',
								'properties' => [
									'success' => ['type' => 'boolean'],
									'data' => (object) [],
								],
							],
						],
					],
				],
				'429' => ['description' => 'Too many requests'],
			],
		]);
	}

	private function parameters(array $endpoint): array
	{
		preg_match_all(self::PLACEHOLDER_PATTERN, $endpoint['path'], $matches);

		$described = array_column($endpoint['parameters'], null, 'name');
		$parameters = [];

		foreach (array_unique($matches[1]) as $placeholder) {
			$parameter = $described[$placeholder] ?? null;

			$parameters[] = $parameter !== null && $parameter['in'] === 'path'
				? $this->parameter($parameter)
				: ['name' => $placeholder, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
		}

		foreach ($endpoint['parameters'] as $parameter) {
			if ($parameter['in'] === 'query') {
				$parameters[] = $this->parameter($parameter);
			}
		}

		return $parameters;
	}

	private function parameter(array $parameter): array
	{
		return $this->withoutNulls([
			'name' => $parameter['name'],
			'in' => $parameter['in'],
			'required' => $parameter['required'],
			'description' => $parameter['description'] !== '' ? $parameter['description'] : null,
			'schema' => ['type' => 'string'] + ($parameter['values'] !== null ? ['enum' => $parameter['values']] : []),
			'example' => $parameter['example'],
		]);
	}

	private function description(array $endpoint): ?string
	{
		$sentences = array_filter([
			trim($endpoint['description']),
			$endpoint['updates'] !== null ? 'Updates: '.rtrim(trim($endpoint['updates']), '.').'.' : '',
		], fn (string $sentence): bool => $sentence !== '');

		return $sentences === [] ? null : implode(' ', $sentences);
	}

	private function rateLimitSentence(?array $rateLimit): ?string
	{
		$perMinute = $rateLimit['per_minute'] ?? null;

		if (! is_int($perMinute)) {
			return null;
		}

		return 'Rate limit: '.number_format($perMinute).' '.Str::plural('request', $perMinute).' a minute.';
	}

	private function withoutNulls(array $values): array
	{
		return array_filter($values, fn (mixed $value): bool => $value !== null);
	}
}
