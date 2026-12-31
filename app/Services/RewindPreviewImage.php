<?php

namespace App\Services;

class RewindPreviewImage
{
	public const VERSION = 2;

	private const CARD_STACK = 'card-stack';

	private const YEAR_SHAPES = [
		2024 => self::CARD_STACK,
		2025 => self::CARD_STACK,
		2026 => self::CARD_STACK,
	];

	private const CARD_TOP = 44;

	private const TITLE_SIZE = 32;

	private const TITLE_MINIMUM_SIZE = 24;

	private const NAME_GAP = 28;

	private const NAME_TWO_LINE_SIZE = 50;

	private const AUTHOR_SIZE = 32;

	private const AUTHOR_MINIMUM_SIZE = 24;

	private const AUTHOR_GAP = 14;

	private const NUMBER_SIZE = 46;

	private const NUMBER_GAP = 28;

	private const LABEL_SIZE = 32;

	private const LABEL_MINIMUM_SIZE = 22;

	private const LABEL_GAP = 18;

	private const GAP_SHARE_WITHOUT_LINE = 1.6;

	private const CHART_GAP = 26;

	private const ROW_CLEARANCE = 22;

	private const HEADING = 'Rewind';

	private const HEADING_SIZE = 88;

	private const YEAR_SIZE = 190;

	private const YEAR_GAP = 34;

	private const SHAPE_WIDTH = 368;

	private const SHAPE_GAP = 70;

	private const STACK_CARDS = [
		['tilt' => -9, 'colour' => [92, 38, 10]],
		['tilt' => 0, 'colour' => PreviewImageDrawing::FILL],
		['tilt' => 9, 'colour' => PreviewImageDrawing::ORANGE],
	];

	private const STACK_CARD_WIDTH = 200;

	private const STACK_CARD_HEIGHT = 280;

	private const STACK_CARD_RADIUS = 22;

	private const STACK_CARD_EDGE = 8;

	private const STACK_CORNER_STEPS = 12;

	private const STACK_PIVOT = 420;

	public function __construct(
		private PreviewImageDrawing $drawing,
		private OgImageDrawing $textFitter,
		private RewindPresenter $presenter,
	) {}

	public function card(int $year, array $card): string
	{
		$layout = $this->cardLayout($year, $card);

		return $this->drawing->render($layout['texts'], $layout['logo'], $layout['line'], gridTop: $layout['line'] === [] ? PreviewImageDrawing::HEIGHT : $layout['band'][0]);
	}

	public function year(int $year): string
	{
		$layout = $this->yearLayout($year);

		return $this->drawing->render($layout['texts'], $layout['logo'], shapes: $layout['shapes'], gridTop: PreviewImageDrawing::HEIGHT);
	}

	public function cardLayout(int $year, array $card): array
	{
		$row = $this->drawing->addressRow();
		$block = $this->cardTexts($year, $card, self::CARD_TOP);
		$bandTop = $block['bottom'] + self::CHART_GAP;
		$bandBottom = $row['top'] - self::ROW_CLEARANCE;
		$line = $this->drawing->linePoints(array_column($card['series'], 1), $bandTop, $bandBottom);

		if ($line === []) {
			$height = $this->cardTexts($year, $card, 0, self::GAP_SHARE_WITHOUT_LINE)['bottom'];
			$block = $this->cardTexts($year, $card, (int) round(($row['top'] - $height) / 2), self::GAP_SHARE_WITHOUT_LINE);
		}

		return [
			'texts' => [...$block['texts'], $row['text']],
			'logo' => $row['logo'],
			'band' => [$bandTop, $bandBottom],
			'line' => $line,
			'lineWidth' => PreviewImageDrawing::LINE_WIDTH,
		];
	}

	public function yearLayout(int $year): array
	{
		$row = $this->drawing->addressRow();
		$font = $this->drawing->boldFont(self::HEADING);
		$headingHeight = $this->drawing->capHeight(self::HEADING_SIZE, $font);
		$yearHeight = $this->drawing->capHeight(self::YEAR_SIZE, $font);
		$yearBox = $this->drawing->text((string) $year, $font, self::YEAR_SIZE, 0, 0, PreviewImageDrawing::ORANGE)['box'];
		$headingBox = $this->drawing->text(self::HEADING, $font, self::HEADING_SIZE, 0, 0, PreviewImageDrawing::WHITE)['box'];
		$left = (int) round((PreviewImageDrawing::WIDTH - ($yearBox[2] - $yearBox[0]) - self::SHAPE_GAP - self::SHAPE_WIDTH) / 2);
		$top = (int) round(($row['top'] - $headingHeight - self::YEAR_GAP - $yearHeight) / 2);
		$headingBaseline = $top + $headingHeight;
		$yearBaseline = $headingBaseline + self::YEAR_GAP + $yearHeight;

		return [
			'texts' => [
				$this->drawing->text(self::HEADING, $font, self::HEADING_SIZE, $left - $headingBox[0], $headingBaseline, PreviewImageDrawing::WHITE),
				$this->drawing->text((string) $year, $font, self::YEAR_SIZE, $left - $yearBox[0], $yearBaseline, PreviewImageDrawing::ORANGE),
				$row['text'],
			],
			'logo' => $row['logo'],
			'shapes' => $this->shapes($year, PreviewImageDrawing::WIDTH - $left - self::SHAPE_WIDTH / 2, ($top + $yearBaseline) / 2),
		];
	}

	private function cardTexts(int $year, array $card, int $top, float $gapShare = 1): array
	{
		$title = "{$card['title']} {$year}";
		$titleLine = $this->drawing->singleLine($title, $this->drawing->boldFont($title), self::TITLE_SIZE, self::TITLE_MINIMUM_SIZE, $top, PreviewImageDrawing::ORANGE);
		$name = $this->drawing->name($this->winnerName($card), $titleLine['bottom'] + (int) round(self::NAME_GAP * $gapShare), self::NAME_TWO_LINE_SIZE);
		$texts = [$titleLine['text'], ...$name['texts']];
		$bottom = $name['bottom'];
		$author = $this->drawable($card['winner']['author'] ?? '');

		if ($author !== '') {
			$authorLine = $this->drawing->singleLine("by {$author}", $this->drawing->mediumFont($author), self::AUTHOR_SIZE, self::AUTHOR_MINIMUM_SIZE, $bottom + (int) round(self::AUTHOR_GAP * $gapShare), PreviewImageDrawing::ORANGE);
			$texts[] = $authorLine['text'];
			$bottom = $authorLine['bottom'];
		}

		array_push($texts, ...$this->numberTexts($card, $bottom + (int) round(self::NUMBER_GAP * $gapShare)));

		return ['texts' => $texts, 'bottom' => max(array_map(fn (array $text): int => $text['box'][3], $texts))];
	}

	private function numberTexts(array $card, int $top): array
	{
		$number = $this->presenter->keyNumber($card);
		$label = mb_strtolower($card['metric']['label']);
		$numberFont = $this->drawing->boldFont($number);
		$labelFont = $this->drawing->mediumFont($label);
		$labelLeft = $this->textFitter->textWidth($number, self::NUMBER_SIZE, $numberFont) + self::LABEL_GAP;
		$fitted = $this->textFitter->fitText($label, $labelFont, self::LABEL_SIZE, self::LABEL_MINIMUM_SIZE, PreviewImageDrawing::TEXT_WIDTH - $labelLeft, 1);
		$width = $labelLeft + $this->textFitter->textWidth($fitted['lines'][0], $fitted['size'], $labelFont);
		$left = (int) round((PreviewImageDrawing::WIDTH - $width) / 2);
		$baseline = $top + $this->drawing->capHeight(self::NUMBER_SIZE, $numberFont);

		return [
			$this->drawing->text($number, $numberFont, self::NUMBER_SIZE, $left, $baseline, PreviewImageDrawing::WHITE),
			$this->drawing->text($fitted['lines'][0], $labelFont, $fitted['size'], $left + $labelLeft, $baseline, PreviewImageDrawing::LIGHT),
		];
	}

	private function shapes(int $year, float $centreX, float $centreY): array
	{
		$shapes = match (self::YEAR_SHAPES[$year] ?? self::CARD_STACK) {
			self::CARD_STACK => $this->cardStack(),
		};
		$points = array_merge(...array_column($shapes, 'points'));
		$horizontal = array_column($points, 0);
		$vertical = array_column($points, 1);
		$moveX = $centreX - (min($horizontal) + max($horizontal)) / 2;
		$moveY = $centreY - (min($vertical) + max($vertical)) / 2;

		return array_map(fn (array $shape): array => [
			...$shape,
			'points' => array_map(fn (array $point): array => [$point[0] + $moveX, $point[1] + $moveY], $shape['points']),
		], $shapes);
	}

	private function cardStack(): array
	{
		$shapes = [];

		foreach (self::STACK_CARDS as $card) {
			$shapes[] = ['points' => $this->tiltedCard($card['tilt'], self::STACK_CARD_EDGE), 'colour' => PreviewImageDrawing::BACKGROUND];
			$shapes[] = ['points' => $this->tiltedCard($card['tilt'], 0), 'colour' => $card['colour']];
		}

		return $shapes;
	}

	private function tiltedCard(int $tilt, int $edge): array
	{
		$angle = deg2rad($tilt);
		$radius = self::STACK_CARD_RADIUS + $edge;
		$innerX = self::STACK_CARD_WIDTH / 2 + $edge - $radius;
		$innerY = self::STACK_CARD_HEIGHT / 2 + $edge - $radius;
		$points = [];

		foreach ([[1, -1, -90], [1, 1, 0], [-1, 1, 90], [-1, -1, 180]] as [$directionX, $directionY, $start]) {
			for ($step = 0; $step <= self::STACK_CORNER_STEPS; $step++) {
				$corner = deg2rad($start + 90 * $step / self::STACK_CORNER_STEPS);
				$x = $directionX * $innerX + $radius * cos($corner);
				$y = $directionY * $innerY + $radius * sin($corner) - self::STACK_PIVOT;
				$points[] = [$x * cos($angle) - $y * sin($angle), $x * sin($angle) + $y * cos($angle)];
			}
		}

		return $points;
	}

	private function winnerName(array $card): string
	{
		$name = $this->drawable($this->presenter->winnerName($card));

		return $name !== '' ? $name : ($card['winner']['slug'] ?? $card['winner']['name']);
	}

	private function drawable(string $text): string
	{
		return trim(preg_replace(['/[^\p{Latin}\p{Greek}\p{Cyrillic}\p{Common}]|[\x{200B}-\x{200F}\x{2600}-\x{10FFFF}]/u', '/\s+/u'], ['', ' '], $text) ?? '');
	}
}
