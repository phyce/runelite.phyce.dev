<?php

namespace App\Http\Controllers;

use App\Services\RewindApi;
use App\Services\RewindPresenter;
use App\Services\RewindPreviewImage;
use Illuminate\Http\Response;

class RewindImageController extends Controller
{
	public const CACHE_LIFETIME_SECONDS = 86400;

	public function __construct(
		private RewindApi $rewindApi,
		private RewindPresenter $presenter,
		private RewindPreviewImage $previewImage,
	) {}

	public function year(string $year): Response
	{
		$data = $this->publishedYear((int) $year);

		return $this->image((string) $data['year'], fn (): string => $this->previewImage->year($data['year']));
	}

	public function card(string $year, string $card): Response
	{
		$data = $this->publishedYear((int) $year);
		$found = $this->presenter->findCard($data['cards'] ?? null, $card);

		abort_if($found === null, 404);

		return $this->image("{$data['year']}/{$found['key']}", fn (): string => $this->previewImage->card($data['year'], $found));
	}

	private function publishedYear(int $year): array
	{
		$published = array_column($this->presenter->years($this->rewindApi->index()), 'year');

		abort_unless(in_array($year, $published, true), 404);

		$data = $this->rewindApi->year($year);

		abort_unless(is_array($data) && ($data['year'] ?? null) === $year, 404);

		return $data;
	}

	private function image(string $name, callable $render): Response
	{
		$cachePath = storage_path('app/og/rewind/'.RewindPreviewImage::VERSION."/{$name}.png");
		$exists = file_exists($cachePath);

		if (! $exists) {
			$this->save($cachePath, $render());
		} elseif ((time() - filemtime($cachePath)) >= self::CACHE_LIFETIME_SECONDS) {
			defer(fn () => $this->save($cachePath, $render()));
		}

		return response(file_get_contents($cachePath), 200, [
			'Content-Type' => 'image/png',
			'Cache-Control' => 'public, max-age='.self::CACHE_LIFETIME_SECONDS,
		]);
	}

	private function save(string $cachePath, string $png): void
	{
		@mkdir(dirname($cachePath), 0755, true);
		file_put_contents($cachePath, $png);
	}
}
