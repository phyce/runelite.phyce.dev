<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class PurgeEdgeCache extends Command
{
	protected $signature = 'edge-cache:purge';

	protected $description = 'Ask Cloudflare to drop everything it keeps for the site host';

	public function handle(): int
	{
		$zoneId = (string) config('services.cloudflare.zone_id');
		$token = (string) config('services.cloudflare.purge_token');

		if ($zoneId === '' || $token === '') {
			$this->line('Edge cache purge skipped: CLOUDFLARE_ZONE_ID or CLOUDFLARE_PURGE_TOKEN is not set.');

			return self::SUCCESS;
		}

		$siteHost = $this->host(config('app.url'));

		if ($siteHost === null) {
			$this->error('Edge cache purge failed: APP_URL has no host.');

			return self::FAILURE;
		}

		$hosts = array_values(array_unique(array_filter(
			[$siteHost, $this->host(config('services.runelite_api.client_url'))],
			is_string(...),
		)));

		try {
			$response = Http::withToken($token)
				->acceptJson()
				->timeout(10)
				->post("https://api.cloudflare.com/client/v4/zones/{$zoneId}/purge_cache", ['hosts' => $hosts]);
		} catch (ConnectionException $exception) {
			$this->error($this->withoutToken("Edge cache purge failed: could not reach Cloudflare ({$exception->getMessage()}).", $token));

			return self::FAILURE;
		}

		if ($response->json('success') === true) {
			$this->info('Edge cache purged for '.implode(', ', $hosts).'.');

			return self::SUCCESS;
		}

		$this->error($this->withoutToken("Edge cache purge failed with status {$response->status()}: {$this->errorMessages($response)}", $token));

		return self::FAILURE;
	}

	private function host(mixed $url): ?string
	{
		$host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

		return is_string($host) && $host !== '' ? strtolower($host) : null;
	}

	private function errorMessages(Response $response): string
	{
		$errors = $response->json('errors');

		if (! is_array($errors) || $errors === []) {
			return 'no error message';
		}

		return collect($errors)
			->map(fn (mixed $error): string => is_array($error)
				? trim(($error['code'] ?? '').' '.($error['message'] ?? ''))
				: (string) json_encode($error))
			->implode('; ');
	}

	private function withoutToken(string $text, string $token): string
	{
		return str_replace($token, '[token]', $text);
	}
}
