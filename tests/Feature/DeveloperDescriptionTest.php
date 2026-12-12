<?php

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function fakeDeveloperDescriptionApi(int $pluginCount, int $totalInstalls): void
{
	Http::fake([
		'*/developers/mr-sableye' => Http::response(['success' => true, 'data' => [
			'slug' => 'mr-sableye',
			'name' => 'Mr. Sableye',
			'aliases' => null,
			'plugin_count' => $pluginCount,
			'total_installs' => $totalInstalls,
			'peak_installs' => $totalInstalls,
			'plugins' => [],
			'inactive_plugins' => [],
		]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

test('a developer description counts plugins in the right number and leaves out the install total', function (int $pluginCount, int $totalInstalls, string $counts): void {
	fakeDeveloperDescriptionApi($pluginCount, $totalInstalls);

	$document = new DOMDocument;
	$document->loadHTML($this->get('/developers/mr-sableye')->assertSuccessful()->getContent(), LIBXML_NOERROR);
	$head = new DOMXPath($document);

	$description = "Mr. Sableye has {$counts}. See their portfolio, growth, collaborators, and ranking.";
	$descriptions = [
		$head->evaluate('string(//meta[@name="description"]/@content)'),
		$head->evaluate('string(//meta[@property="og:description"]/@content)'),
		json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true)['description'],
	];

	foreach ($descriptions as $text) {
		expect($text)->toBe($description)
			->and(str_replace($counts, '', $text))->not->toContain(number_format($totalInstalls));
	}
})->with([
	'one plugin, one install' => [1, 1, '1 plugin on the RuneLite plugin hub'],
	'one plugin, many installs' => [1, 395861, '1 plugin on the RuneLite plugin hub'],
	'many plugins, one install' => [2, 1, '2 plugins on the RuneLite plugin hub'],
	'many plugins, many installs' => [11, 1079058, '11 plugins on the RuneLite plugin hub'],
	'no installs' => [1, 0, '1 plugin on the RuneLite plugin hub'],
]);

test('a developer page carries no install total in its meta, Open Graph, Twitter or structured-data description', function (): void {
	fakeDeveloperDescriptionApi(7, 2468135);

	$document = new DOMDocument;
	$document->loadHTML($this->get('/developers/mr-sableye')->assertSuccessful()->getContent(), LIBXML_NOERROR);
	$head = new DOMXPath($document);

	expect([
		$head->evaluate('string(//meta[@name="description"]/@content)'),
		$head->evaluate('string(//meta[@property="og:description"]/@content)'),
		$head->evaluate('string(//meta[@name="twitter:description"]/@content)'),
		json_decode($head->evaluate('string(//script[@type="application/ld+json"])'), true)['description'],
	])->each->toBe('Mr. Sableye has 7 plugins on the RuneLite plugin hub. See their portfolio, growth, collaborators, and ranking.')
		->not->toContain('2,468,135');
});
