<?php

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
	Http::preventStrayRequests();

	config([
		'app.url' => 'https://runelite.phyce.dev',
		'services.runelite_api.client_url' => 'https://api-runelite.phyce.dev',
		'services.cloudflare.zone_id' => 'zone-one',
		'services.cloudflare.purge_token' => purgeEdgeCacheToken(),
	]);
});

function purgeEdgeCacheToken(): string
{
	return 'purge-token-that-must-stay-secret';
}

function runEdgeCachePurge(): array
{
	$exitCode = Artisan::call('edge-cache:purge');

	return [$exitCode, Artisan::output()];
}

test('without a zone or a token nothing is sent and the deploy goes on', function (?string $zoneId, ?string $token): void {
	Http::fake();
	config([
		'services.cloudflare.zone_id' => $zoneId,
		'services.cloudflare.purge_token' => $token,
	]);

	[$exitCode, $output] = runEdgeCachePurge();

	expect($exitCode)->toBe(0)
		->and(trim($output))->toBe('Edge cache purge skipped: CLOUDFLARE_ZONE_ID or CLOUDFLARE_PURGE_TOKEN is not set.')
		->and($output)->not->toContain(purgeEdgeCacheToken());

	Http::assertNothingSent();
})->with([
	'neither' => [null, null],
	'no zone' => [null, purgeEdgeCacheToken()],
	'no token' => ['zone-one', null],
	'empty values' => ['', ''],
]);

test('a purge asks cloudflare once to drop the site host and the api host', function (?string $apiUrl, string $body, string $line): void {
	config(['services.runelite_api.client_url' => $apiUrl]);
	Http::fake([
		'api.cloudflare.com/*' => Http::response(['success' => true, 'errors' => [], 'messages' => [], 'result' => ['id' => 'zone-one']]),
	]);

	[$exitCode, $output] = runEdgeCachePurge();

	expect($exitCode)->toBe(0)
		->and(trim($output))->toBe($line)
		->and($output)->not->toContain(purgeEdgeCacheToken());

	Http::assertSentCount(1);
	Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
		&& $request->url() === 'https://api.cloudflare.com/client/v4/zones/zone-one/purge_cache'
		&& $request->body() === $body
		&& $request->hasHeader('Content-Type', 'application/json')
		&& $request->header('Authorization') === ['Bearer '.purgeEdgeCacheToken()]);
})->with([
	'two hosts' => ['https://api-runelite.phyce.dev', '{"hosts":["runelite.phyce.dev","api-runelite.phyce.dev"]}', 'Edge cache purged for runelite.phyce.dev, api-runelite.phyce.dev.'],
	'the same host twice' => ['https://runelite.phyce.dev/api', '{"hosts":["runelite.phyce.dev"]}', 'Edge cache purged for runelite.phyce.dev.'],
	'an api address without a host' => ['not a url', '{"hosts":["runelite.phyce.dev"]}', 'Edge cache purged for runelite.phyce.dev.'],
	'no api address' => [null, '{"hosts":["runelite.phyce.dev"]}', 'Edge cache purged for runelite.phyce.dev.'],
]);

test('a site address without a host fails in one line and sends nothing', function (): void {
	Http::fake();
	config(['app.url' => 'not a url']);

	[$exitCode, $output] = runEdgeCachePurge();

	expect($exitCode)->toBe(1)
		->and(trim($output))->toBe('Edge cache purge failed: APP_URL has no host.');

	Http::assertNothingSent();
});

test('a refused purge prints the status and the cloudflare errors and fails', function (): void {
	Http::fake([
		'api.cloudflare.com/*' => Http::response([
			'success' => false,
			'errors' => [['code' => 10000, 'message' => 'Authentication error']],
			'messages' => [],
			'result' => null,
		], 403),
	]);

	[$exitCode, $output] = runEdgeCachePurge();

	expect($exitCode)->toBe(1)
		->and($output)->toContain('403')
		->and($output)->toContain('10000 Authentication error')
		->and($output)->not->toContain(purgeEdgeCacheToken());

	Http::assertSentCount(1);
});

test('an answer without success true fails even with status 200', function (): void {
	Http::fake([
		'api.cloudflare.com/*' => Http::response('<html>bad gateway</html>', 200),
	]);

	[$exitCode, $output] = runEdgeCachePurge();

	expect($exitCode)->toBe(1)
		->and($output)->toContain('200')
		->and($output)->not->toContain(purgeEdgeCacheToken());
});

test('a connection failure fails after one try without printing the token', function (): void {
	$attempts = 0;
	Http::fake(function (Request $request) use (&$attempts): PromiseInterface {
		$attempts++;

		return Http::failedConnection('cURL error 28: timed out with Bearer '.purgeEdgeCacheToken())($request);
	});

	[$exitCode, $output] = runEdgeCachePurge();

	expect($exitCode)->toBe(1)
		->and($attempts)->toBe(1)
		->and($output)->toContain('could not reach Cloudflare')
		->and($output)->toContain('cURL error 28')
		->and($output)->not->toContain(purgeEdgeCacheToken());
});
