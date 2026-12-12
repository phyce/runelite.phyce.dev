<?php

namespace App\Services;

use GdImage;

class PluginPreviewImage
{
	public const VERSION = 3;

	private const WIDTH = OgImageDrawing::WIDTH;

	private const HEIGHT = OgImageDrawing::HEIGHT;

	private const SCALE = 3;

	private const BACKGROUND = [23, 23, 23];

	private const WHITE = [255, 255, 255];

	private const LIGHT = [245, 245, 245];

	private const ORANGE = [255, 108, 33];

	private const GRID = [255, 108, 33];

	private const GRID_OPACITY = 0.08;

	private const GRID_ROWS = [130, 250, 370, 490];

	private const FILL = [197, 72, 4];

	private const FILL_OPACITY = 0.28;

	private const LINE_WIDTH = 7;

	private const LINE_START = -12;

	private const LINE_END = 1212;

	private const LINE_POINTS = 150;

	private const LINE_MINIMUM_SPAN = 0.2;

	private const TEXT_WIDTH = 1080;

	private const NAME_TOP = 56;

	private const NAME_SIZE = 74;

	private const NAME_SINGLE_LINE_MINIMUM_SIZE = 54;

	private const NAME_TWO_LINE_SIZE = 60;

	private const NAME_MINIMUM_SIZE = 40;

	private const NAME_LEADING = 1.14;

	private const AUTHOR_SIZE = 36;

	private const AUTHOR_MINIMUM_SIZE = 26;

	private const AUTHOR_SHARE = 0.7;

	private const AUTHOR_GAP = 16;

	private const CHART_GAP = 30;

	private const ROW_BOTTOM = 46;

	private const ROW_CLEARANCE = 22;

	private const LOGO_SIZE = 80;

	private const LOGO_RADIUS = 17;

	private const LOGO_GAP = 22;

	private const DOMAIN = 'runelite.phyce.dev';

	private const DOMAIN_SIZE = 39;

	private const POPPINS_CHARACTERS = '/^[\x{20}-\x{7E}\x{A0}-\x{FF}\x{131}\x{152}\x{153}\x{2BC}\x{2C6}\x{2DA}\x{2DC}\x{2013}\x{2014}\x{2018}-\x{201A}\x{201C}-\x{201E}\x{2022}\x{2026}\x{2039}\x{203A}\x{2044}\x{20AC}\x{2122}\x{2212}\x{2215}]*$/u';

	public function __construct(private OgImageDrawing $drawing) {}

	public function render(array $plugin, array $history): string
	{
		$layout = $this->layout($plugin, $history);
		$image = $this->chart($layout['line']);

		imagealphablending($image, true);
		$this->logo($image, $layout['logo']);

		foreach ($layout['texts'] as $text) {
			imagettftext($image, $text['size'], 0, $text['x'], $text['y'], $this->colour($image, $text['colour']), $text['font'], $text['text']);
		}

		return $this->drawing->png($image);
	}

	public function layout(array $plugin, array $history): array
	{
		$bold = $this->readableFont(public_path('fonts/poppins-700.woff2'), OgImageDrawing::FONT_BOLD);
		$medium = $this->readableFont(public_path('fonts/poppins-500.woff2'), OgImageDrawing::FONT_REGULAR);

		$texts = [];
		$textBottom = self::NAME_TOP;
		$authorSize = self::AUTHOR_SIZE;
		$name = $this->displayName($plugin);

		if ($name !== '') {
			$nameFont = $this->fontFor($name, $bold, OgImageDrawing::FONT_BOLD);
			$fitted = $this->fitName($name, $nameFont);
			$authorSize = min(self::AUTHOR_SIZE, (int) floor($fitted['size'] * self::AUTHOR_SHARE));
			$baseline = self::NAME_TOP + $this->capHeight($fitted['size'], $nameFont);

			foreach ($fitted['lines'] as $index => $line) {
				if ($index > 0) {
					$baseline += (int) round($fitted['size'] * 4 / 3 * self::NAME_LEADING);
				}

				$texts[] = $this->centred($line, $nameFont, $fitted['size'], $baseline, self::WHITE);
			}

			$textBottom = $baseline + $this->descent($fitted['size'], $nameFont);
		}

		$author = trim((string) ($plugin['author'] ?? ''));

		if ($author !== '') {
			$authorFont = $this->fontFor($author, $medium, OgImageDrawing::FONT_REGULAR);
			$fitted = $this->drawing->fitText('by '.$author, $authorFont, $authorSize, self::AUTHOR_MINIMUM_SIZE, self::TEXT_WIDTH, 1);
			$baseline = $textBottom + self::AUTHOR_GAP + $this->capHeight($fitted['size'], $authorFont);
			$texts[] = $this->centred($fitted['lines'][0], $authorFont, $fitted['size'], $baseline, self::ORANGE);
			$textBottom = $baseline + $this->descent($fitted['size'], $authorFont);
		}

		foreach ($texts as $text) {
			$textBottom = max($textBottom, $text['box'][3]);
		}

		$bandTop = $textBottom + self::CHART_GAP;

		$logoTop = self::HEIGHT - self::ROW_BOTTOM - self::LOGO_SIZE;
		$domainBox = imagettfbbox(self::DOMAIN_SIZE, 0, $medium, self::DOMAIN);
		$logoX = (int) round((self::WIDTH - self::LOGO_SIZE - self::LOGO_GAP - ($domainBox[2] - $domainBox[0])) / 2);
		$domainBaseline = $logoTop + (int) round((self::LOGO_SIZE + $this->capHeight(self::DOMAIN_SIZE, $medium)) / 2);
		$domain = $this->text(self::DOMAIN, $medium, self::DOMAIN_SIZE, $logoX + self::LOGO_SIZE + self::LOGO_GAP, $domainBaseline, self::LIGHT);
		$texts[] = $domain;

		$bandBottom = min($logoTop, $domain['box'][1]) - self::ROW_CLEARANCE;

		return [
			'texts' => $texts,
			'logo' => ['x' => $logoX, 'y' => $logoTop, 'size' => self::LOGO_SIZE, 'radius' => self::LOGO_RADIUS],
			'band' => [$bandTop, $bandBottom],
			'line' => $this->linePoints($history, $bandTop, $bandBottom),
			'lineWidth' => self::LINE_WIDTH,
		];
	}

	private function displayName(array $plugin): string
	{
		$display = trim(preg_replace('/\s+/u', ' ', (string) ($plugin['display'] ?? '')) ?? '');

		return $display !== '' ? $display : trim((string) ($plugin['name'] ?? ''));
	}

	private function readableFont(string $font, string $fallback): string
	{
		return is_file($font) && @imagettfbbox(12, 0, $font, 'H') !== false ? $font : $fallback;
	}

	private function fontFor(string $text, string $font, string $fallback): string
	{
		return preg_match(self::POPPINS_CHARACTERS, $text) === 1 ? $font : $fallback;
	}

	private function fitName(string $name, string $font): array
	{
		if ($this->drawing->textWidth($name, self::NAME_SINGLE_LINE_MINIMUM_SIZE, $font) <= self::TEXT_WIDTH) {
			return $this->drawing->fitText($name, $font, self::NAME_SIZE, self::NAME_SINGLE_LINE_MINIMUM_SIZE, self::TEXT_WIDTH, 1);
		}

		$text = $this->breakLongWords($name, $font);
		$fitted = $this->drawing->fitText($text, $font, self::NAME_TWO_LINE_SIZE, self::NAME_MINIMUM_SIZE, self::TEXT_WIDTH, 2);

		if (count($fitted['lines']) !== 2 || implode(' ', $fitted['lines']) !== $text) {
			return $fitted;
		}

		return ['size' => $fitted['size'], 'lines' => $this->balancedLines($text, $font, $fitted['size'])];
	}

	private function breakLongWords(string $text, string $font): string
	{
		return implode(' ', array_map(
			fn (string $word): string => $this->drawing->textWidth($word, self::NAME_MINIMUM_SIZE, $font) > self::TEXT_WIDTH ? $this->splitWord($word, $font) : $word,
			explode(' ', $text),
		));
	}

	private function splitWord(string $word, string $font): string
	{
		$characters = mb_str_split($word);
		$best = null;

		for ($position = 1; $position < count($characters); $position++) {
			$head = implode('', array_slice($characters, 0, $position));
			$tail = implode('', array_slice($characters, $position));
			$width = max($this->drawing->textWidth($head, self::NAME_MINIMUM_SIZE, $font), $this->drawing->textWidth($tail, self::NAME_MINIMUM_SIZE, $font));
			$natural = preg_match('/[-_.\/]$/u', $head) === 1
				|| (preg_match('/[\p{Ll}\p{N}]$/u', $head) === 1 && preg_match('/^\p{Lu}/u', $tail) === 1);
			$rank = [$width > self::TEXT_WIDTH ? 1 : 0, $natural ? 0 : 1, $width];

			if ($best === null || $rank < $best['rank']) {
				$best = ['rank' => $rank, 'text' => $head.' '.$tail];
			}
		}

		return $best['text'] ?? $word;
	}

	private function balancedLines(string $text, string $font, int $size): array
	{
		$words = explode(' ', $text);
		$best = null;

		for ($split = 1; $split < count($words); $split++) {
			$lines = [implode(' ', array_slice($words, 0, $split)), implode(' ', array_slice($words, $split))];
			$width = max($this->drawing->textWidth($lines[0], $size, $font), $this->drawing->textWidth($lines[1], $size, $font));

			if ($best === null || $width < $best['width']) {
				$best = ['width' => $width, 'lines' => $lines];
			}
		}

		return $best['lines'];
	}

	private function capHeight(int $size, string $font): int
	{
		return -imagettfbbox($size, 0, $font, 'H')[7];
	}

	private function descent(int $size, string $font): int
	{
		return imagettfbbox($size, 0, $font, 'g')[1];
	}

	private function text(string $text, string $font, float $size, int $x, int $baseline, array $colour): array
	{
		$box = imagettfbbox($size, 0, $font, $text);

		return [
			'text' => $text,
			'font' => $font,
			'size' => $size,
			'x' => $x,
			'y' => $baseline,
			'colour' => $colour,
			'box' => [
				$x + min($box[0], $box[6]),
				$baseline + min($box[5], $box[7]),
				$x + max($box[2], $box[4]),
				$baseline + max($box[1], $box[3]),
			],
		];
	}

	private function centred(string $text, string $font, float $size, int $baseline, array $colour): array
	{
		$box = imagettfbbox($size, 0, $font, $text);
		$left = min($box[0], $box[6]);
		$right = max($box[2], $box[4]);

		return $this->text($text, $font, $size, (int) round((self::WIDTH - ($right - $left)) / 2 - $left), $baseline, $colour);
	}

	private function linePoints(array $history, int $top, int $bottom): array
	{
		$counts = array_values(array_filter(array_map('intval', array_column($history, 'count'))));
		$total = count($counts);

		if ($total <= 2) {
			return [];
		}

		$buckets = min($total, self::LINE_POINTS);
		$values = [];

		for ($bucket = 0; $bucket < $buckets; $bucket++) {
			$start = (int) round($bucket * $total / $buckets);
			$end = (int) round(($bucket + 1) * $total / $buckets);
			$slice = array_slice($counts, $start, max(1, $end - $start));
			$values[] = array_sum($slice) / count($slice);
		}

		$low = min($values);
		$high = max($values);
		$span = max($high - $low, $high * self::LINE_MINIMUM_SPAN, 1);
		$base = ($low + $high - $span) / 2;
		$last = count($values) - 1;
		$points = [];

		foreach ($values as $index => $value) {
			$points[] = [
				self::LINE_START + (self::LINE_END - self::LINE_START) * $index / $last,
				$bottom - ($value - $base) / $span * ($bottom - $top),
			];
		}

		return $points;
	}

	private function chart(array $points): GdImage
	{
		$scale = self::SCALE;
		$large = imagecreatetruecolor(self::WIDTH * $scale, self::HEIGHT * $scale);
		imagealphablending($large, true);
		imagefilledrectangle($large, 0, 0, self::WIDTH * $scale - 1, self::HEIGHT * $scale - 1, $this->colour($large, self::BACKGROUND));

		$grid = $this->colour($large, $this->blend(self::GRID, self::BACKGROUND, self::GRID_OPACITY));

		foreach (self::GRID_ROWS as $row) {
			imagefilledrectangle($large, 0, ($row - 1) * $scale, self::WIDTH * $scale - 1, ($row + 1) * $scale - 1, $grid);
		}

		if ($points !== []) {
			$this->fill($large, $points);
			$this->stroke($large, $points);
		}

		$image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
		imagecopyresampled($image, $large, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, self::WIDTH * $scale, self::HEIGHT * $scale);

		return $image;
	}

	private function fill(GdImage $image, array $points): void
	{
		$scale = self::SCALE;
		$fill = imagecolorallocatealpha($image, self::FILL[0], self::FILL[1], self::FILL[2], (int) round(127 * (1 - self::FILL_OPACITY)));
		$bottom = self::HEIGHT * $scale - 1;
		$last = count($points) - 1;
		$segment = 0;

		for ($column = 0; $column < self::WIDTH * $scale; $column++) {
			$x = ($column + 0.5) / $scale;

			while ($segment < $last - 1 && $points[$segment + 1][0] < $x) {
				$segment++;
			}

			[$x1, $y1] = $points[$segment];
			[$x2, $y2] = $points[$segment + 1];
			$y = $y1 + ($y2 - $y1) * ($x - $x1) / ($x2 - $x1);

			imagefilledrectangle($image, $column, (int) round($y * $scale), $column, $bottom, $fill);
		}
	}

	private function stroke(GdImage $image, array $points): void
	{
		$scale = self::SCALE;
		$radius = self::LINE_WIDTH * $scale / 2;
		$diameter = (int) round($radius * 2);
		$colour = $this->colour($image, self::ORANGE);
		$previous = null;

		foreach ($points as [$x, $y]) {
			$x *= $scale;
			$y *= $scale;

			imagefilledellipse($image, (int) round($x), (int) round($y), $diameter, $diameter, $colour);

			if ($previous !== null) {
				[$fromX, $fromY] = $previous;
				$length = hypot($x - $fromX, $y - $fromY);
				$normalX = -($y - $fromY) / $length * $radius;
				$normalY = ($x - $fromX) / $length * $radius;

				imagefilledpolygon($image, [
					(int) round($fromX + $normalX), (int) round($fromY + $normalY),
					(int) round($x + $normalX), (int) round($y + $normalY),
					(int) round($x - $normalX), (int) round($y - $normalY),
					(int) round($fromX - $normalX), (int) round($fromY - $normalY),
				], $colour);
			}

			$previous = [$x, $y];
		}
	}

	private function logo(GdImage $image, array $logo): void
	{
		$path = public_path('img/runelite.png');
		$source = is_file($path) ? @imagecreatefrompng($path) : false;

		if ($source === false) {
			return;
		}

		$size = $logo['size'];
		$small = imagecreatetruecolor($size, $size);
		imagealphablending($small, false);
		imagesavealpha($small, true);
		imagecopyresampled($small, $source, 0, 0, 0, 0, $size, $size, imagesx($source), imagesy($source));

		for ($y = 0; $y < $size; $y++) {
			for ($x = 0; $x < $size; $x++) {
				$coverage = $this->logoCoverage($x, $y, $size, $logo['radius']);

				if ($coverage <= 0) {
					continue;
				}

				$pixel = imagecolorat($small, $x, $y);
				$under = imagecolorat($image, $logo['x'] + $x, $logo['y'] + $y);
				$opacity = $coverage * (127 - (($pixel >> 24) & 127)) / 127;
				$mixed = $this->blend($this->channels($pixel), $this->channels($under), $opacity);

				imagesetpixel($image, $logo['x'] + $x, $logo['y'] + $y, $this->colour($image, $mixed));
			}
		}
	}

	private function logoCoverage(int $x, int $y, int $size, int $radius): float
	{
		$inside = 0;

		for ($column = 0; $column < 4; $column++) {
			for ($row = 0; $row < 4; $row++) {
				$sampleX = $x + ($column + 0.5) / 4;
				$sampleY = $y + ($row + 0.5) / 4;
				$centreX = min(max($sampleX, $radius), $size - $radius);
				$centreY = min(max($sampleY, $radius), $size - $radius);

				if (($sampleX - $centreX) ** 2 + ($sampleY - $centreY) ** 2 <= $radius ** 2) {
					$inside++;
				}
			}
		}

		return $inside / 16;
	}

	private function channels(int $pixel): array
	{
		return [($pixel >> 16) & 255, ($pixel >> 8) & 255, $pixel & 255];
	}

	private function blend(array $colour, array $under, float $opacity): array
	{
		return array_map(fn (int $top, int $bottom): int => (int) round($bottom + ($top - $bottom) * $opacity), $colour, $under);
	}

	private function colour(GdImage $image, array $colour): int
	{
		return imagecolorallocate($image, ...$colour);
	}
}
