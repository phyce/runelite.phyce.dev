<?php

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function indexPhpServerVariables(): array
{
	return [
		'SCRIPT_NAME' => '/index.php',
		'SCRIPT_FILENAME' => public_path('index.php'),
	];
}

function indexPhpPlugin(): array
{
	return [
		'id' => 1,
		'name' => 'quest-helper',
		'display' => 'Quest Helper',
		'author' => 'Author One',
		'description' => 'Quest Helper does things.',
		'tags' => 'quests',
		'warning' => '',
		'created_on' => '2020-01-01T00:00:00.000Z',
		'updated_on' => '2024-06-01T00:00:00.000Z',
		'all_time_high' => 300,
		'current_installs' => 100,
	];
}

function fakeIndexPhpApi(): void
{
	Http::fake([
		'*/plugin/quest-helper/*' => Http::response(['success' => true, 'data' => []]),
		'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => indexPhpPlugin()]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function indexPhpCanonical(string $html): string
{
	$document = new DOMDocument;
	$document->loadHTML($html, LIBXML_NOERROR);

	return (new DOMXPath($document))->evaluate('string(//link[@rel="canonical"]/@href)');
}

test('an address reached through index.php is sent once to the same address without it', function (string $address, string $target): void {
	fakeIndexPhpApi();
	$root = url('/');

	$response = $this->withServerVariables(indexPhpServerVariables())->get($root.$address);

	$response->assertMovedPermanently();

	expect($response->headers->get('Location'))->toBe($root.$target)
		->and($response->headers->get('Location'))->not->toContain('index.php')
		->and($response->headers->has('X-Cache'))->toBeFalse()
		->and($response->headers->getCookies())->toBe([]);
})->with([
	'the bare script' => ['/index.php', '/'],
	'the bare script with a query string' => ['/index.php?x=1', '/?x=1'],
	'a page' => ['/index.php/plugins/top', '/plugins/top'],
	'a plugin page with a query string' => ['/index.php/plugin/quest-helper?x=1', '/plugin/quest-helper?x=1'],
	'an old plugin address' => ['/index.php/quest-helper', '/quest-helper'],
]);

test('an address reached without index.php is served as before', function (): void {
	fakeIndexPhpApi();
	$root = url('/');

	$this->withServerVariables(indexPhpServerVariables())
		->get($root.'/plugins/top')
		->assertSuccessful()
		->assertHeader('X-Cache', 'MISS');
});

test('the response cache never stores the redirect under the clean address or the page under the index.php one', function (): void {
	fakeIndexPhpApi();
	$root = url('/');

	$this->withServerVariables(indexPhpServerVariables());

	$this->get($root.'/index.php/plugin/quest-helper')
		->assertMovedPermanently()
		->assertHeader('Location', $root.'/plugin/quest-helper');

	$clean = $this->get($root.'/plugin/quest-helper')
		->assertSuccessful()
		->assertHeader('X-Cache', 'MISS');

	expect(indexPhpCanonical($clean->getContent()))->toBe($root.'/plugin/quest-helper');

	$this->get($root.'/plugin/quest-helper')
		->assertSuccessful()
		->assertHeader('X-Cache', 'HIT');

	$this->get($root.'/index.php/plugin/quest-helper')
		->assertMovedPermanently()
		->assertHeader('Location', $root.'/plugin/quest-helper');
});
