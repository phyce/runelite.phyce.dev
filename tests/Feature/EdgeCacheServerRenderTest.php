<?php

use App\Http\Middleware\EdgeCache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function edgeCacheSsrServerAnswers(string $ssrUrl): bool
{
	try {
		Http::connectTimeout(1)->timeout(2)->get($ssrUrl.'/health');

		return true;
	} catch (ConnectionException) {
		return false;
	}
}

function edgeCacheSsrPlugin(): array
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

test('a page rendered by the real ssr server carries the mark the keep header looks for', function (string $address, int $maxAge): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');

	if (! edgeCacheSsrServerAnswers($ssrUrl)) {
		$this->markTestSkipped("No SSR server answers at {$ssrUrl}, so there is no server HTML to check.");
	}

	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	config([
		'inertia.ssr.throw_on_error' => true,
		'edge_cache.enabled' => true,
	]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	Http::fake([
		$apiUrl.'/plugins' => Http::response(['success' => true, 'data' => [edgeCacheSsrPlugin()]]),
		$apiUrl.'/plugin/quest-helper' => Http::response(['success' => true, 'data' => edgeCacheSsrPlugin()]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);

	$response = $this->get($address)->assertSuccessful();

	$document = new DOMDocument;
	$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR);

	expect((new DOMXPath($document))->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe(1)
		->and($response->headers->all(strtolower(EdgeCache::HEADER)))
		->toBe(["public, max-age={$maxAge}, stale-while-revalidate=86400, stale-if-error=604800"]);
})->with([
	'all plugins' => ['/plugins', 3600],
	'a plugin page' => ['/plugin/quest-helper', 86400],
]);
