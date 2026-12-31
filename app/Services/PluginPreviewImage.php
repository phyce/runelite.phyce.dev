<?php

namespace App\Services;

class PluginPreviewImage
{
	public const VERSION = 3;

	private const NAME_TOP = 56;

	private const AUTHOR_SIZE = 36;

	private const AUTHOR_MINIMUM_SIZE = 26;

	private const AUTHOR_SHARE = 0.7;

	private const AUTHOR_GAP = 16;

	private const CHART_GAP = 30;

	private const ROW_CLEARANCE = 22;

	public function __construct(private PreviewImageDrawing $drawing) {}

	public function render(array $plugin, array $history): string
	{
		$layout = $this->layout($plugin, $history);

		return $this->drawing->render($layout['texts'], $layout['logo'], $layout['line']);
	}

	public function layout(array $plugin, array $history): array
	{
		$texts = [];
		$textBottom = self::NAME_TOP;
		$authorSize = self::AUTHOR_SIZE;
		$displayName = $this->displayName($plugin);

		if ($displayName !== '') {
			$name = $this->drawing->name($displayName, self::NAME_TOP);
			$authorSize = min(self::AUTHOR_SIZE, (int) floor($name['size'] * self::AUTHOR_SHARE));
			$texts = $name['texts'];
			$textBottom = $name['bottom'];
		}

		$author = trim((string) ($plugin['author'] ?? ''));

		if ($author !== '') {
			$line = $this->drawing->singleLine('by '.$author, $this->drawing->mediumFont($author), $authorSize, self::AUTHOR_MINIMUM_SIZE, $textBottom + self::AUTHOR_GAP, PreviewImageDrawing::ORANGE);
			$texts[] = $line['text'];
			$textBottom = $line['bottom'];
		}

		foreach ($texts as $text) {
			$textBottom = max($textBottom, $text['box'][3]);
		}

		$row = $this->drawing->addressRow();
		$texts[] = $row['text'];
		$bandTop = $textBottom + self::CHART_GAP;
		$bandBottom = $row['top'] - self::ROW_CLEARANCE;

		return [
			'texts' => $texts,
			'logo' => $row['logo'],
			'band' => [$bandTop, $bandBottom],
			'line' => $this->drawing->linePoints(array_column($history, 'count'), $bandTop, $bandBottom),
			'lineWidth' => PreviewImageDrawing::LINE_WIDTH,
		];
	}

	private function displayName(array $plugin): string
	{
		$display = trim(preg_replace('/\s+/u', ' ', (string) ($plugin['display'] ?? '')) ?? '');

		return $display !== '' ? $display : trim((string) ($plugin['name'] ?? ''));
	}
}
