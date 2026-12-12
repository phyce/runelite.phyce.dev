<?php

namespace App\Services;

use GdImage;

class OgImageDrawing
{
	public const WIDTH = 1200;

	public const HEIGHT = 630;

	public const FONT_BOLD = '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf';

	public const FONT_REGULAR = '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf';

	public const FONT_MONOSPACE = '/usr/share/fonts/truetype/dejavu/DejaVuSansMono-Bold.ttf';

	public const LOGO_X = 32;

	public const LOGO_Y = 44;

	public const LOGO_SIZE = 80;

	public const STATISTIC_PADDING = 44;

	private const ELLIPSIS = '…';

	public function canvas(): GdImage
	{
		$width = self::WIDTH;
		$height = self::HEIGHT;

		$image = imagecreatetruecolor($width, $height);
		imagealphablending($image, true);
		imagesavealpha($image, true);

		// ── Gradient background — cool near-black at top, warm dark at bottom ──
		$gradientBands = 60;
		for ($band = 0; $band < $gradientBands; $band++) {
			$bandTop = (int) ($band * $height / $gradientBands);
			$bandBottom = (int) (($band + 1) * $height / $gradientBands);
			$progress = $band / ($gradientBands - 1);
			imagefilledrectangle($image, 0, $bandTop, $width, $bandBottom, imagecolorallocate($image,
				(int) (8 + (26 - 8) * $progress),   // R: 8 → 26
				(int) (8 + (10 - 8) * $progress),    // G: 8 → 10
				(int) (12 - (int) (7 * $progress))   // B: 12 → 5
			));
		}

		return $image;
	}

	public function trend(
		GdImage $image,
		array $counts,
		int $chartY1 = 28,
		int $dotY2 = self::HEIGHT - 126,   // dots stay above the stats text
	): void {
		$width = self::WIDTH;
		$height = self::HEIGHT;

		// ── History dots as background ────────────────────────────────────
		// Bucket-average to a fixed dot count so every plugin looks visually
		// consistent regardless of how long it has been published.
		$rawCounts = array_values(array_filter(array_map('intval', $counts)));
		$historyLength = count($rawCounts);

		if ($historyLength <= 2) {
			return;
		}

		$targetDots = 48;
		$buckets = min($historyLength, $targetDots);
		$sampled = [];
		for ($bucketIndex = 0; $bucketIndex < $buckets; $bucketIndex++) {
			$start = (int) round($bucketIndex * $historyLength / $buckets);
			$end = (int) round(($bucketIndex + 1) * $historyLength / $buckets);
			$bucket = array_slice($rawCounts, $start, max(1, $end - $start));
			$sampled[] = (int) round(array_sum($bucket) / count($bucket));
		}

		$dotCount = count($sampled);
		$minimumCount = min($sampled);
		$maximumCount = max($sampled);
		$range = max($maximumCount - $minimumCount, 1);

		$chartX1 = 0;
		$chartX2 = $width;
		$chartHeight = $dotY2 - $chartY1;

		// Pre-compute dot positions
		$points = [];
		for ($dotIndex = 0; $dotIndex < $dotCount; $dotIndex++) {
			$points[] = [
				'x' => (int) ($chartX1 + ($dotCount > 1 ? $dotIndex / ($dotCount - 1) : 0) * ($chartX2 - $chartX1)),
				'y' => (int) ($dotY2 - (($sampled[$dotIndex] - $minimumCount) / $range) * $chartHeight * 0.85),
			];
		}

		// Alternating filled bands — each band spans 2 dot segments as one polygon
		// so there are no internal seam lines within a colour band
		$lightFillColour = imagecolorallocatealpha($image, 255, 108, 33, 98);
		$darkFillColour = imagecolorallocatealpha($image, 160, 55, 5, 98);
		$bandIndex = 0;
		for ($bandStart = 0; $bandStart < $dotCount - 1; $bandStart += 3) {
			$end = min($bandStart + 3, $dotCount - 1);
			// Polygon: bottom-left → follow curve → bottom-right
			$polygon = [$points[$bandStart]['x'], $height];
			for ($dotIndex = $bandStart; $dotIndex <= $end; $dotIndex++) {
				$polygon[] = $points[$dotIndex]['x'];
				$polygon[] = $points[$dotIndex]['y'];
			}
			$polygon[] = $points[$end]['x'];
			$polygon[] = $height;
			imagefilledpolygon($image, $polygon, ($bandIndex % 2 === 0) ? $lightFillColour : $darkFillColour);
			$bandIndex++;
		}

		// Dots — three concentric circles give a soft glow
		for ($dotIndex = 0; $dotIndex < $dotCount; $dotIndex++) {
			$x = $points[$dotIndex]['x'];
			$y = $points[$dotIndex]['y'];
			imagefilledellipse($image, $x, $y, 30, 30, imagecolorallocatealpha($image, 197, 71, 4, 114));
			imagefilledellipse($image, $x, $y, 17, 17, imagecolorallocatealpha($image, 230, 85, 10, 86));
			imagefilledellipse($image, $x, $y, 8, 8, imagecolorallocatealpha($image, 255, 120, 40, 42));
		}
	}

	public function accentBar(GdImage $image): void
	{
		// ── Left orange accent bar ─────────────────────────────────────────
		imagefilledrectangle($image, 0, 0, 7, self::HEIGHT, $this->orange($image));
	}

	public function logo(GdImage $image): void
	{
		// ── RuneLite logo — top-left ───────────────────────────────────────
		$logoPath = public_path('img/runelite.png');
		if (file_exists($logoPath)) {
			$logo = imagecreatefrompng($logoPath);
			imagecopyresampled($image, $logo, self::LOGO_X, self::LOGO_Y, 0, 0, self::LOGO_SIZE, self::LOGO_SIZE, imagesx($logo), imagesy($logo));
			imagedestroy($logo);
		}
	}

	public function statistic(GdImage $image, int $x, string $label, string $value, int $valueSize = 60): void
	{
		$height = self::HEIGHT;
		$statisticLabelY = $height - 96;  // label baseline — 96px from bottom
		$statisticNumberY = $height - 30;    // number baseline — 30px from bottom accent bar

		imagettftext($image, 18, 0, $x, $statisticLabelY, $this->gray300($image), self::FONT_BOLD, $label);
		imagettftext($image, $valueSize, 0, $x, $statisticNumberY, $this->gray100($image), self::FONT_BOLD, $value);
	}

	public function domain(GdImage $image): void
	{
		// Domain — right-aligned, baseline aligned with stat numbers, monospace font
		$domain = 'runelite.phyce.dev';
		$box = imagettfbbox(26, 0, self::FONT_MONOSPACE, $domain);
		$domainWidth = abs($box[2] - $box[0]);
		imagettftext($image, 26, 0, self::WIDTH - $domainWidth - self::STATISTIC_PADDING, self::HEIGHT - 30, $this->orangeDim($image), self::FONT_MONOSPACE, $domain);
	}

	public function png(GdImage $image): string
	{
		// ── Render ────────────────────────────────────────────────────────
		ob_start();
		imagepng($image, null, 8);
		$data = ob_get_clean();
		imagedestroy($image);

		return $data;
	}

	/** @return string[] */
	public function wrapText(string $text, int $size, string $font, int $maximumWidth): array
	{
		$words = preg_split('/\s+/', trim($text));
		$lines = [];
		$current = '';

		foreach ($words as $word) {
			$test = $current === '' ? $word : $current.' '.$word;
			$box = imagettfbbox($size, 0, $font, $test);
			$lineWidth = abs($box[2] - $box[0]);

			if ($lineWidth > $maximumWidth && $current !== '') {
				$lines[] = $current;
				$current = $word;
			} else {
				$current = $test;
			}
		}

		if ($current !== '') {
			$lines[] = $current;
		}

		return $lines;
	}

	public function fitText(string $text, string $font, int $size, int $minimumSize, int $maximumWidth, int $maximumLines): array
	{
		$text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

		for ($candidate = $size; $candidate >= $minimumSize; $candidate -= 2) {
			$lines = $this->wrapText($text, $candidate, $font, $maximumWidth);

			if (count($lines) <= $maximumLines && max(array_map(fn (string $line): int => $this->textWidth($line, $candidate, $font), $lines)) <= $maximumWidth) {
				return ['size' => $candidate, 'lines' => $lines];
			}
		}

		$lines = array_slice($this->wrapText($text, $minimumSize, $font, $maximumWidth), 0, $maximumLines);
		$truncated = count($lines) > 0 && implode(' ', $lines) !== $text;

		foreach ($lines as $index => $line) {
			$last = $index === count($lines) - 1;

			if ($this->textWidth($line, $minimumSize, $font) <= $maximumWidth && ! ($last && $truncated)) {
				continue;
			}

			$lines[$index] = $this->truncate($line, $minimumSize, $font, $maximumWidth);
		}

		return ['size' => $minimumSize, 'lines' => $lines];
	}

	public function textWidth(string $text, int $size, string $font): int
	{
		$box = imagettfbbox($size, 0, $font, $text);

		return abs($box[2] - $box[0]);
	}

	public function orange(GdImage $image): int
	{
		return imagecolorallocate($image, 255, 108, 33);
	}

	public function orangeDim(GdImage $image): int
	{
		return imagecolorallocate($image, 197, 71, 4);
	}

	public function white(GdImage $image): int
	{
		return imagecolorallocate($image, 255, 255, 255);
	}

	public function gray100(GdImage $image): int
	{
		return imagecolorallocate($image, 240, 240, 240);
	}

	public function gray300(GdImage $image): int
	{
		return imagecolorallocate($image, 190, 190, 190);
	}

	private function truncate(string $line, int $size, string $font, int $maximumWidth): string
	{
		$characters = mb_str_split(rtrim($line, ' .,;:'));

		while ($characters !== [] && $this->textWidth(implode('', $characters).self::ELLIPSIS, $size, $font) > $maximumWidth) {
			array_pop($characters);
		}

		return rtrim(implode('', $characters), ' .,;:').self::ELLIPSIS;
	}
}
