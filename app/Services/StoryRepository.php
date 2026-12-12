<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use UnexpectedValueException;

class StoryRepository
{
	private const NAME_PATTERN = '/^[a-z0-9][a-z0-9-]*$/';

	private const FIELD_PATTERN = '/^(title|summary|source):(.*)$/';

	private const DELIMITER = '---';

	public function find(string $name): ?array
	{
		return $this->stories()[$name] ?? null;
	}

	public function all(): array
	{
		return array_values($this->stories());
	}

	private function stories(): array
	{
		$path = rtrim((string) config('stories.path'), '/');

		return Cache::rememberForever('stories:'.md5($path), fn (): array => $this->load($path));
	}

	private function load(string $path): array
	{
		$files = glob("{$path}/*.md") ?: [];
		sort($files);

		$stories = [];

		foreach ($files as $file) {
			$name = basename($file, '.md');

			try {
				$stories[$name] = $this->parse($name, (string) file_get_contents($file));
			} catch (UnexpectedValueException $exception) {
				Log::warning("Story {$file} skipped: {$exception->getMessage()}");
			}
		}

		return $stories;
	}

	private function parse(string $name, string $contents): array
	{
		if (preg_match(self::NAME_PATTERN, $name) !== 1) {
			throw new UnexpectedValueException('the file name is not a plugin hub name');
		}

		$contents = preg_replace('/^\x{FEFF}/u', '', str_replace(["\r\n", "\r"], "\n", $contents)) ?? '';
		$lines = explode("\n", $contents);

		if (rtrim($lines[0]) !== self::DELIMITER) {
			throw new UnexpectedValueException('the file does not start with a --- line');
		}

		$closing = null;

		foreach (array_slice($lines, 1, null, true) as $index => $line) {
			if (rtrim($line) === self::DELIMITER) {
				$closing = $index;

				break;
			}
		}

		if ($closing === null) {
			throw new UnexpectedValueException('the header has no closing --- line');
		}

		$fields = [];
		$sources = [];

		foreach (array_slice($lines, 1, $closing - 1) as $line) {
			if (trim($line) === '') {
				continue;
			}

			if (preg_match(self::FIELD_PATTERN, $line, $match) !== 1) {
				throw new UnexpectedValueException("unexpected header line \"{$line}\"");
			}

			$key = $match[1];
			$value = trim($match[2]);

			if ($value === '') {
				throw new UnexpectedValueException("{$key} is empty");
			}

			if ($key === 'source') {
				$sources[] = $this->source($value);

				continue;
			}

			if (array_key_exists($key, $fields)) {
				throw new UnexpectedValueException("{$key} is given more than once");
			}

			$fields[$key] = $value;
		}

		foreach (['title', 'summary'] as $required) {
			if (! array_key_exists($required, $fields)) {
				throw new UnexpectedValueException("{$required} is missing");
			}
		}

		if ($sources === []) {
			throw new UnexpectedValueException('there is no source');
		}

		$body = trim(implode("\n", array_slice($lines, $closing + 1)));

		if ($body === '') {
			throw new UnexpectedValueException('the body is empty');
		}

		return [
			'name' => $name,
			'title' => $fields['title'],
			'summary' => $fields['summary'],
			'sources' => $sources,
			'html' => trim(Str::markdown($body, [
				'html_input' => 'strip',
				'allow_unsafe_links' => false,
			])),
		];
	}

	private function source(string $value): array
	{
		$parts = explode('|', $value);

		if (count($parts) !== 2) {
			throw new UnexpectedValueException("source \"{$value}\" is not \"label | url\"");
		}

		$label = trim($parts[0]);
		$url = trim($parts[1]);

		if ($label === '') {
			throw new UnexpectedValueException("source \"{$value}\" has no label");
		}

		if (! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false) {
			throw new UnexpectedValueException("source \"{$value}\" does not have an https:// URL");
		}

		return ['label' => $label, 'url' => $url];
	}
}
