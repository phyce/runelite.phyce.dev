<?php

namespace App\Actions;

use Illuminate\Cache\FileStore;
use Illuminate\Support\Facades\Cache;

class RemoveExpiredCacheFiles
{
	public const GATE_KEY = 'expired-cache-files-removed';

	public const GATE_SECONDS = 300;

	public const BUDGET_SECONDS = 2.0;

	public function handleIfDue(): ?array
	{
		if (! Cache::getStore() instanceof FileStore) {
			return null;
		}

		if (! Cache::add(self::GATE_KEY, true, self::GATE_SECONDS)) {
			return null;
		}

		return $this->handle();
	}

	public function handle(float $budgetSeconds = self::BUDGET_SECONDS): array
	{
		$counts = ['checked' => 0, 'removed' => 0];
		$store = Cache::getStore();

		if (! $store instanceof FileStore) {
			return $counts;
		}

		clearstatcache();

		$deadline = hrtime(true) + (int) round(max(0.0, $budgetSeconds) * 1_000_000_000);
		$now = now()->getTimestamp();
		$folders = [rtrim($store->getDirectory(), '/')];

		while ($folders !== [] && hrtime(true) < $deadline) {
			$folder = array_pop($folders);
			$listing = @opendir($folder);

			if ($listing === false) {
				continue;
			}

			while (($entry = readdir($listing)) !== false) {
				if (hrtime(true) >= $deadline) {
					break;
				}

				if ($entry === '.' || $entry === '..') {
					continue;
				}

				$path = $folder.'/'.$entry;

				if (is_link($path)) {
					continue;
				}

				if (is_dir($path)) {
					$folders[] = $path;

					continue;
				}

				if (! is_file($path)) {
					continue;
				}

				$counts['checked']++;

				if ($this->hasExpired($path, $now) && @unlink($path)) {
					$counts['removed']++;
				}
			}

			closedir($listing);
		}

		return $counts;
	}

	private function hasExpired(string $path, int $now): bool
	{
		$file = @fopen($path, 'rb');

		if ($file === false) {
			return false;
		}

		$expiry = @fread($file, 10);
		fclose($file);

		return is_string($expiry)
			&& strlen($expiry) === 10
			&& ctype_digit($expiry)
			&& (int) $expiry <= $now;
	}
}
