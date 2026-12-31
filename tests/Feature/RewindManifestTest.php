<?php

use Tests\TestCase;

uses(TestCase::class);

const REWIND_MANIFEST = 'rewind.manifest.json';
const REWIND_WORDS = '/rewind|comeback|instant[ -]?classic|rising[ -]?star|(?:plugin|developer)[ -]?of[ -]?the[ -]?year/i';

function rewindManifest(): array
{
	$manifest = json_decode((string) file_get_contents(base_path(REWIND_MANIFEST)), true, flags: JSON_THROW_ON_ERROR);

	expect($manifest)->toBeArray()->toHaveKeys(['folders', 'files', 'hooks', 'skip']);

	return $manifest;
}

function rewindManifestSkips(array $manifest, string $relative): bool
{
	foreach ($manifest['skip'] as $pattern) {
		if (str_starts_with($pattern, '/')) {
			if (fnmatch(substr($pattern, 1), $relative, FNM_PATHNAME)) {
				return true;
			}

			continue;
		}

		if (fnmatch($pattern, basename($relative))) {
			return true;
		}
	}

	return false;
}

function rewindManifestOwns(array $manifest, string $relative): bool
{
	if (in_array($relative, $manifest['files'], true)) {
		return true;
	}

	foreach ($manifest['folders'] as $folder) {
		if ($relative === $folder || str_starts_with($relative, $folder.'/')) {
			return true;
		}
	}

	return false;
}

function rewindManifestLines(string $path): array
{
	return preg_split('/\r\n|\n|\r/', (string) file_get_contents($path));
}

function rewindManifestHookLines(array $manifest): array
{
	$lines = [];

	foreach ($manifest['hooks'] as $hook) {
		$lines[$hook['file']][] = $hook['line'];
	}

	return $lines;
}

function rewindSharedFindings(array $manifest): array
{
	$hookLines = rewindManifestHookLines($manifest);
	$findings = [];
	$pending = [''];

	while ($pending !== []) {
		$directory = array_pop($pending);
		$names = scandir($directory === '' ? base_path() : base_path($directory));
		sort($names);

		foreach ($names as $name) {
			if ($name === '.' || $name === '..') {
				continue;
			}

			$relative = $directory === '' ? $name : "{$directory}/{$name}";

			if (rewindManifestSkips($manifest, $relative) || rewindManifestOwns($manifest, $relative)) {
				continue;
			}

			if (preg_match(REWIND_WORDS, $name, $match)) {
				$findings[] = "{$relative}: its name holds \"{$match[0]}\" but it is not listed in ".REWIND_MANIFEST;
			}

			$path = base_path($relative);

			if (is_dir($path)) {
				$pending[] = $relative;

				continue;
			}

			if (! is_file($path)) {
				continue;
			}

			foreach (rewindManifestLines($path) as $index => $line) {
				if (preg_match(REWIND_WORDS, $line, $match) && ! in_array($line, $hookLines[$relative] ?? [], true)) {
					$findings[] = $relative.':'.($index + 1).": holds \"{$match[0]}\" but the file is not listed in ".REWIND_MANIFEST;
				}
			}
		}
	}

	return $findings;
}

test('every file and folder the manifest lists exists and carries the word in its path', function (): void {
	$manifest = rewindManifest();
	$findings = [];

	foreach ($manifest['folders'] as $folder) {
		if (! is_dir(base_path($folder))) {
			$findings[] = "{$folder}: listed as a folder but missing";
		}
	}

	foreach ($manifest['files'] as $file) {
		if (! is_file(base_path($file))) {
			$findings[] = "{$file}: listed as a file but missing";
		}
	}

	foreach ([...$manifest['folders'], ...$manifest['files']] as $path) {
		if (! preg_match('/rewind/i', $path)) {
			$findings[] = "{$path}: listed but its path lacks the word";
		}
	}

	expect($findings)->toBe([]);
});

test('every hook line is in its file exactly once', function (): void {
	$findings = [];

	foreach (rewindManifest()['hooks'] as $hook) {
		$path = base_path($hook['file']);
		$count = is_file($path) ? count(array_keys(rewindManifestLines($path), $hook['line'], true)) : 0;

		if ($count !== 1) {
			$findings[] = "{$hook['file']}: holds the hook line {$count} times, want exactly once";
		}
	}

	expect($findings)->toBe([]);
});

test('no other file names or holds the word or a card name', function (): void {
	expect(rewindSharedFindings(rewindManifest()))->toBe([]);
});
