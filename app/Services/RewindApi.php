<?php

namespace App\Services;

use App\Exceptions\RuneliteApiUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class RewindApi
{
	private const CACHE_LIFETIME_SECONDS = 3600;

	private const EMPTY_INDEX_LIFETIME_SECONDS = 60;

	private const EMPTY_INDEX = ['years' => []];

	private const INDEX_TIMEOUT_SECONDS = 2;

	public function index(): array
	{
		$token = $this->openToken();

		return $this->cached($token, 'rewind', function () use ($token): array {
			if ($token !== null) {
				return ['years' => $this->openYears()];
			}

			return $this->fetch('rewind', null, self::INDEX_TIMEOUT_SECONDS) ?? self::EMPTY_INDEX;
		});
	}

	public function year(int $year): ?array
	{
		$token = $this->openToken();
		$endpoint = "rewind/{$year}";
		$data = $this->cached($token, $endpoint, fn (): ?array => $this->fetch($endpoint, $token));

		if (! is_array($data) || ($data['year'] ?? null) !== $year || ! $this->isServable($data, $token)) {
			return null;
		}

		return $data;
	}

	public function month(int $year, string $month): ?array
	{
		$token = $this->openToken();
		$data = $this->cached($token, "rewind/{$year}/{$month}", fn (): ?array => $this->fetch("rewind/{$year}/".rawurlencode($month), $token));

		if (! is_array($data) || ($data['month'] ?? null) !== sprintf('%04d-%s', $year, $month) || ! $this->isServable($data, $token)) {
			return null;
		}

		return $data;
	}

	private function openYears(): array
	{
		$years = [];

		for ($year = (int) config('rewind.first_year'); $year <= now('UTC')->year; $year++) {
			$data = $this->year($year);

			if ($data === null) {
				continue;
			}

			$years[] = [
				'year' => $year,
				'from' => $data['from'] ?? null,
				'to' => $data['to'] ?? null,
				'months' => array_values(array_column(array_filter(is_array($data['months'] ?? null) ? $data['months'] : [], 'is_array'), 'month')),
			];
		}

		return $years;
	}

	private function isServable(array $data, ?string $token): bool
	{
		return $token !== null || ($data['preview'] ?? false) === false;
	}

	private function openToken(): ?string
	{
		$token = config('services.runelite_api.token');

		return config('rewind.unlocked') === true && is_string($token) && $token !== '' ? $token : null;
	}

	private function fetch(string $endpoint, ?string $token, ?int $timeoutSeconds = null): ?array
	{
		$url = rtrim((string) config('services.runelite_api.url'), '/')."/{$endpoint}";
		$client = $timeoutSeconds === null ? Http::createPendingRequest() : Http::connectTimeout($timeoutSeconds)->timeout($timeoutSeconds);

		if ($token === null) {
			try {
				$response = $client->get($url);
			} catch (ConnectionException $exception) {
				throw $this->unavailable($endpoint, $exception->getMessage(), $exception);
			}

			return $this->data($endpoint, $response);
		}

		try {
			$response = $client->get($url, ['authorization' => $token]);
		} catch (Throwable) {
			throw $this->unavailable($endpoint, 'the request failed');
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

		return new RuneliteApiUnavailableException($endpoint, $reason, $previous);
	}

	private function cached(?string $token, string $endpoint, callable $callback): mixed
	{
		return Cache::remember('rewind:'.($token === null ? 'closed' : 'open').":{$endpoint}", fn (mixed $value): int => $value === self::EMPTY_INDEX ? self::EMPTY_INDEX_LIFETIME_SECONDS : self::CACHE_LIFETIME_SECONDS, $callback);
	}
}
