<?php

namespace App\Http\Controllers;

use App\Services\PluginPreviewImage;
use App\Services\RuneliteApiService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OgImageController extends Controller
{
	public function __construct(
		private RuneliteApiService $runeliteApi,
		private PluginPreviewImage $previewImage,
	) {}

	private const CACHE_TTL = 86400; // 24 hours

	public function __invoke(Request $request, string $name): Response
	{
		$plugin = $this->runeliteApi->getPlugin($name, []);

		if ($plugin === null || ! empty($plugin['renamed_to'])) {
			abort(404);
		}

		$cachePath = storage_path('app/og/'.PluginPreviewImage::VERSION."/{$name}.png");
		$exists = file_exists($cachePath);
		$isStale = $exists && (time() - filemtime($cachePath)) >= self::CACHE_TTL;

		if (! $exists) {
			// First request: generate synchronously
			$this->generateAndSave($name, $plugin, $cachePath);
		} elseif ($isStale) {
			// Stale: serve existing image now, regenerate after response is sent
			defer(function () use ($name, $plugin, $cachePath) {
				$this->generateAndSave($name, $plugin, $cachePath);
			});
		}

		return response(file_get_contents($cachePath), 200, [
			'Content-Type' => 'image/png',
			'Cache-Control' => 'public, max-age='.self::CACHE_TTL,
		]);
	}

	/** @param array<mixed> $plugin */
	private function generateAndSave(string $name, array $plugin, string $cachePath): void
	{
		$history = $this->runeliteApi->getPluginHistory($name, []);
		$png = $this->render($plugin, $history);
		@mkdir(dirname($cachePath), 0755, true);
		file_put_contents($cachePath, $png);
	}

	/** @param array<mixed> $history */
	private function render(array $plugin, array $history): string
	{
		return $this->previewImage->render($plugin, $history);
	}
}
