<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function linkPreviewPlugin(): array
{
	return [
		'id' => 1,
		'name' => 'quest-helper',
		'display' => 'Quest Helper',
		'author' => 'Author One',
		'description' => 'Helps with quests.',
		'tags' => 'quests',
		'warning' => '',
		'created_on' => '2020-01-01T00:00:00.000Z',
		'updated_on' => '2024-06-01T00:00:00.000Z',
		'all_time_high' => 300,
		'current_installs' => 100,
	];
}

function linkPreviewMetaContent(string $html, string $attribute, string $name): ?string
{
	$document = new DOMDocument;
	$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR);

	$node = (new DOMXPath($document))->query("//head/meta[@{$attribute}='{$name}']")->item(0);

	return $node instanceof DOMElement ? $node->getAttribute('content') : null;
}

test('the page names the link preview image as its og and twitter image', function (string $address): void {
	Http::fake([
		'*/home' => Http::response(['success' => true, 'data' => [
			'generated_at' => '2026-10-05T01:05:00.000Z',
			'trending' => [linkPreviewPlugin() + ['gain' => 250]],
		]]),
		'*/plugins/top' => Http::response(['success' => true, 'data' => ['rankings' => []]]),
		'*/plugins' => Http::response(['success' => true, 'data' => [linkPreviewPlugin()]]),
		'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);

	$html = $this->get($address)->assertSuccessful()->getContent();

	expect(linkPreviewMetaContent($html, 'property', 'og:image'))->toEndWith('/img/link-preview.png')
		->and(linkPreviewMetaContent($html, 'name', 'twitter:image'))->toEndWith('/img/link-preview.png');
})->with([
	'the home page' => '/',
	'the plugin list' => '/plugins',
]);

test('the link preview image is a 1200 by 630 png', function (): void {
	$path = public_path('img/link-preview.png');

	expect($path)->toBeFile();

	$size = getimagesize($path);

	expect($size)->toBeArray()
		->and($size[0])->toBe(1200)
		->and($size[1])->toBe(630)
		->and($size['mime'])->toBe('image/png');
});

test('nothing names the old link preview image any more', function (): void {
	$oldName = 'og-'.'static';
	$mentions = [];

	foreach (['app', 'resources', 'routes', 'config', 'tests'] as $folder) {
		foreach (File::allFiles(base_path($folder), true) as $file) {
			if (str_contains($file->getContents(), $oldName)) {
				$mentions[] = "{$folder}/{$file->getRelativePathname()}";
			}
		}
	}

	expect($mentions)->toBe([])
		->and(public_path("img/{$oldName}.png"))->not->toBeFile();
});
