<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Services\ScriptSafeJsonLd;
use Artesaos\SEOTools\Contracts\JsonLd as JsonLdContract;
use Artesaos\SEOTools\Facades\JsonLd;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

const STRUCTURED_DATA_DESCRIPTION = '</script><script>alert(1)</script><!-- & -->';
const STRUCTURED_DATA_DISPLAY = 'Bold <b>Plugin</b>';
const STRUCTURED_DATA_AUTHOR = 'Smith & Jones';

function structuredDataPlugin(array $overrides = []): array
{
	return $overrides + [
		'id' => 7,
		'name' => 'escape-test',
		'display' => STRUCTURED_DATA_DISPLAY,
		'author' => STRUCTURED_DATA_AUTHOR,
		'description' => STRUCTURED_DATA_DESCRIPTION,
		'tags' => 'overlay',
		'warning' => '',
		'created_on' => '2020-01-01T00:00:00.000Z',
		'updated_on' => '2024-06-01T00:00:00.000Z',
		'all_time_high' => 300,
		'current_installs' => 100,
	];
}

function fakeStructuredDataApi(array $plugin): void
{
	Http::fake([
		'*/plugin/escape-test/*' => Http::response(['success' => true, 'data' => []]),
		'*/plugin/escape-test' => Http::response(['success' => true, 'data' => $plugin]),
		'*/plugin/not-a-plugin' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function structuredDataInertiaHeaders(): array
{
	return [
		'X-Inertia' => 'true',
		'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
	];
}

function structuredDataBlocks(string $markup): array
{
	preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $markup, $matches);

	return $matches[1];
}

function structuredDataAttributeValues(string $markup): array
{
	preg_match_all('#<meta\b[^>]*\b(?:name|property)="(description|og:[^"]*|twitter:[^"]*)"[^>]*\bcontent="([^"]*)"#', $markup, $first, PREG_SET_ORDER);
	preg_match_all('#<meta\b[^>]*\bcontent="([^"]*)"[^>]*\b(?:name|property)="(description|og:[^"]*|twitter:[^"]*)"#', $markup, $second, PREG_SET_ORDER);

	$values = [];

	foreach ($first as $match) {
		$values[] = [$match[1], $match[2]];
	}

	foreach ($second as $match) {
		$values[] = [$match[2], $match[1]];
	}

	return $values;
}

function expectSafeStructuredData(string $markup): void
{
	$blocks = structuredDataBlocks($markup);

	expect(substr_count($markup, '<script type="application/ld+json">'))->toBe(1)
		->and($blocks)->toHaveCount(1)
		->and($blocks[0])->not->toContain('<')
		->and($blocks[0])->not->toContain('>')
		->and($blocks[0])->not->toContain('&');

	$decoded = json_decode($blocks[0], true);

	expect($decoded)->toBeArray()
		->and($decoded['description'])->toBe(STRUCTURED_DATA_DESCRIPTION)
		->and($decoded['name'])->toBe(STRUCTURED_DATA_DISPLAY)
		->and($decoded['author']['name'])->toBe(STRUCTURED_DATA_AUTHOR);
}

function expectEscapedShareAttributes(string $markup): void
{
	$values = structuredDataAttributeValues($markup);

	expect($values)->not->toBeEmpty();

	foreach ($values as [, $raw]) {
		expect($raw)->not->toContain('<')
			->and($raw)->not->toContain('>')
			->and(preg_replace('/&(?:amp|lt|gt|quot|#0?39|#x27);/', '', $raw))->not->toContain('&');
	}

	$decoded = array_map(fn (array $pair): string => html_entity_decode($pair[1], ENT_QUOTES | ENT_HTML5), $values);

	expect(implode("\n", $decoded))->toContain(STRUCTURED_DATA_DISPLAY)
		->toContain(STRUCTURED_DATA_AUTHOR)
		->toContain('</script><script>alert(1)</script>');
}

test('the server html of a plugin page holds one structured-data block that nothing in it can end', function (): void {
	fakeStructuredDataApi(structuredDataPlugin());

	expectSafeStructuredData($this->get('/plugin/escape-test')->assertSuccessful()->getContent());
});

test('the seoTags prop of an inertia visit holds one structured-data block that nothing in it can end', function (): void {
	fakeStructuredDataApi(structuredDataPlugin());

	$seoTags = $this->get('/plugin/escape-test', structuredDataInertiaHeaders())->assertSuccessful()->json('props.seoTags');

	expect($seoTags)->toBeString();

	expectSafeStructuredData($seoTags);
});

test('line and paragraph separators are escaped inside the structured-data block', function (): void {
	$description = "One\u{2028}two\u{2029}three";

	fakeStructuredDataApi(structuredDataPlugin(['description' => $description]));

	$blocks = structuredDataBlocks($this->get('/plugin/escape-test')->assertSuccessful()->getContent());

	expect($blocks)->toHaveCount(1)
		->and($blocks[0])->not->toContain("\u{2028}")
		->and($blocks[0])->not->toContain("\u{2029}")
		->and($blocks[0])->toContain('One\u2028two\u2029three')
		->and(json_decode($blocks[0], true)['description'])->toBe($description);
});

test('the description, open graph and twitter tags keep the same values escaped as attributes', function (): void {
	fakeStructuredDataApi(structuredDataPlugin());

	expectEscapedShareAttributes($this->get('/plugin/escape-test')->assertSuccessful()->getContent());
});

test('the description, open graph and twitter tags of the seoTags prop keep the same values escaped as attributes', function (): void {
	fakeStructuredDataApi(structuredDataPlugin());

	expectEscapedShareAttributes($this->get('/plugin/escape-test', structuredDataInertiaHeaders())->assertSuccessful()->json('props.seoTags'));
});

test('an error page has at most one structured-data block and it is valid json written by the escaping generator', function (): void {
	fakeStructuredDataApi(structuredDataPlugin());

	$fullLoad = structuredDataBlocks($this->get('/plugin/not-a-plugin')->assertNotFound()->getContent());

	expect(JsonLd::getFacadeRoot())->toBeInstanceOf(ScriptSafeJsonLd::class)
		->and(count($fullLoad))->toBeLessThanOrEqual(1);

	foreach ($fullLoad as $block) {
		expect(json_decode($block, true))->toBeArray();
	}

	$visit = structuredDataBlocks((string) $this->get('/plugin/not-a-plugin', structuredDataInertiaHeaders())->assertNotFound()->json('props.seoTags'));

	expect(count($visit))->toBeLessThanOrEqual(1);

	foreach ($visit as $block) {
		expect(json_decode($block, true))->toBeArray();
	}
});

test('the container, the contract and the facade all hand out the escaping generator', function (): void {
	expect(app('seotools.json-ld'))->toBeInstanceOf(ScriptSafeJsonLd::class)
		->and(app(JsonLdContract::class))->toBeInstanceOf(ScriptSafeJsonLd::class)
		->and(JsonLd::getFacadeRoot())->toBeInstanceOf(ScriptSafeJsonLd::class);
});
