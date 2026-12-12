<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function mainHeadingSsrServerAnswers(string $ssrUrl): bool
{
	try {
		Http::connectTimeout(1)->timeout(2)->get($ssrUrl.'/health');

		return true;
	} catch (ConnectionException) {
		return false;
	}
}

function mainHeadingPlugin(): array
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

test('the server html holds one main heading and the site name in the header is not one', function (string $address, string $heading): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');

	if (! mainHeadingSsrServerAnswers($ssrUrl)) {
		$this->markTestSkipped("No SSR server answers at {$ssrUrl}, so there is no server HTML to check.");
	}

	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	config(['inertia.ssr.throw_on_error' => true]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	Http::fake([
		$apiUrl.'/plugins' => Http::response(['success' => true, 'data' => [mainHeadingPlugin()]]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);

	$document = new DOMDocument;
	$document->loadHTML('<?xml encoding="UTF-8">'.$this->get($address)->assertSuccessful()->getContent(), LIBXML_NOERROR);
	$html = new DOMXPath($document);

	expect($html->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe(1)
		->and(array_map(fn (DOMNode $node): string => trim($node->textContent), iterator_to_array($html->query('//h1'))))->toBe([$heading])
		->and($html->query('//main//h1')->length)->toBe(1)
		->and(array_map(fn (DOMNode $node): string => $node->nodeName, iterator_to_array($html->query('//header//*[contains(concat(" ", @class, " "), " app-header__title ")]'))))->toBe(['span']);
})->with([
	'all plugins' => ['/plugins', 'All Plugins'],
	'tag cloud' => ['/tags/cloud', 'Tag Cloud'],
	'home' => ['/', 'What\'s happening on the RuneLite Plugin Hub'],
	'top 100' => ['/plugins/top', 'Current Top 100 RuneLite Plugins'],
]);
