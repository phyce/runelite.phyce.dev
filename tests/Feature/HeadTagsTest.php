<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

function headTagsPlugin(): array
{
	return [
		'id' => 1,
		'name' => 'quest-helper',
		'display' => 'Quest Helper',
		'author' => 'Author One',
		'description' => 'Quest Helper does "quoted" things & more.',
		'tags' => 'skilling',
		'warning' => '',
		'created_on' => '2020-01-01T00:00:00.000Z',
		'updated_on' => '2024-06-01T00:00:00.000Z',
		'all_time_high' => 300,
		'current_installs' => 100,
	];
}

function fakeHeadTagsApi(): void
{
	Http::fake([
		'*/home' => Http::response(['success' => true, 'data' => [
			'generated_at' => '2026-10-05T01:05:00.000Z',
			'data_through' => '2026-10-05T01:00:00.000Z',
			'trending' => [headTagsPlugin() + ['gain' => 250]],
		]]),
		'*/plugins' => Http::response(['success' => true, 'data' => [headTagsPlugin()]]),
		'*/plugin/quest-helper/*' => Http::response(['success' => true, 'data' => []]),
		'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => headTagsPlugin()]),
		'*/plugin/not-a-plugin' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
		'*/tags/skilling' => Http::response(['success' => true, 'data' => [
			'slug' => 'skilling', 'name' => 'skilling', 'aliases' => null,
			'plugin_count' => 1, 'first_used' => '2020-01-03T19:14:40Z', 'days_used' => 2413,
			'last_updated' => '2026-07-29T15:14:23Z', 'days_since_update' => 15,
			'total_installs' => 100, 'peak_installs' => 300,
			'ranks' => ['installs' => 2],
			'plugins' => [['plugin' => headTagsPlugin(), 'other_tags' => []]],
		]]),
		'*/developers' => Http::response(['success' => true, 'data' => ['developers' => []]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function headTagsInertiaHeaders(array $headers = []): array
{
	return $headers + [
		'X-Inertia' => 'true',
		'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
	];
}

function headTagsForgetSeoTools(): void
{
	foreach (['seotools', 'seotools.metatags', 'seotools.opengraph', 'seotools.twitter', 'seotools.json-ld', 'seotools.json-ld-multi'] as $abstract) {
		app()->forgetInstance($abstract);
		Facade::clearResolvedInstance($abstract);
	}
}

function headTagsIsSeoTag(DOMElement $element): bool
{
	if ($element->hasAttribute('data-inertia')) {
		return false;
	}

	return match ($element->nodeName) {
		'meta' => ! $element->hasAttribute('charset') && $element->getAttribute('name') !== 'viewport',
		'link' => in_array($element->getAttribute('rel'), ['canonical', 'amphtml', 'prev', 'next', 'alternate'], true),
		'script' => $element->getAttribute('type') === 'application/ld+json',
		default => false,
	};
}

function headTagsOf(string $html): array
{
	$document = new DOMDocument;
	$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR);

	$tags = [];

	foreach ((new DOMXPath($document))->query('//head/*') as $element) {
		if (! headTagsIsSeoTag($element)) {
			continue;
		}

		$attributes = [];

		foreach ($element->attributes as $attribute) {
			$attributes[$attribute->name] = $attribute->value;
		}

		ksort($attributes);

		$tags[] = [
			'tag' => $element->nodeName,
			'attributes' => $attributes,
			'text' => $element->nodeName === 'script' ? $element->textContent : '',
		];
	}

	return $tags;
}

function headTagsOfProp(mixed $markup): array
{
	expect($markup)->toBeString();

	return headTagsOf('<html><head>'.$markup.'</head></html>');
}

function headTagsValue(array $tags, string $key, string $name, string $value): ?string
{
	foreach ($tags as $tag) {
		if (($tag['attributes'][$key] ?? null) === $name) {
			return $tag['attributes'][$value] ?? null;
		}
	}

	return null;
}

test('an inertia visit carries exactly the head tags a full load of the same address prints', function (string $address): void {
	fakeHeadTagsApi();

	$fullLoad = headTagsOf($this->get($address)->assertSuccessful()->getContent());

	headTagsForgetSeoTools();

	$visit = headTagsOfProp($this->get($address, headTagsInertiaHeaders())->assertSuccessful()->json('props.seoTags'));

	expect($visit)->toBe($fullLoad)
		->and(headTagsValue($fullLoad, 'rel', 'canonical', 'href'))->toBe(url($address === '/' ? '' : $address))
		->and(headTagsValue($fullLoad, 'property', 'og:url', 'content'))->not->toBeNull()
		->and(headTagsValue($fullLoad, 'name', 'twitter:card', 'content'))->not->toBeNull()
		->and(headTagsValue($fullLoad, 'name', 'description', 'content'))->not->toBeNull()
		->and(array_column($fullLoad, 'tag'))->toContain('script');
})->with([
	'the homepage' => '/',
	'a plugin page' => '/plugin/quest-helper',
	'a tag page' => '/tag/skilling',
]);

test('the first load does not carry the head tags in its page object', function (string $address): void {
	fakeHeadTagsApi();

	$response = $this->get($address)->assertSuccessful();
	$page = $response->viewData('page');

	expect($page['props'])->not->toHaveKey('seoTags')
		->and($page['sharedProps'] ?? [])->not->toContain('seoTags')
		->and($response->getContent())->not->toContain('seoTags');
})->with([
	'the homepage' => '/',
	'a plugin page' => '/plugin/quest-helper',
	'a tag page' => '/tag/skilling',
]);

test('a partial reload asking for the plugin list on another page carries neither the list nor the head tags', function (): void {
	fakeHeadTagsApi();

	$props = $this->get('/plugin/quest-helper', headTagsInertiaHeaders([
		'X-Inertia-Partial-Component' => 'PluginDetail',
		'X-Inertia-Partial-Data' => 'plugins',
	]))->assertSuccessful()->json('props');

	expect($props)->not->toHaveKey('plugins')->not->toHaveKey('seoTags');
});

test('an error page reached by an inertia visit carries only what its full load prints', function (): void {
	fakeHeadTagsApi();

	$fullLoad = headTagsOf($this->get('/plugin/not-a-plugin')->assertNotFound()->getContent());

	headTagsForgetSeoTools();

	$visit = headTagsOfProp($this->get('/plugin/not-a-plugin', headTagsInertiaHeaders())->assertNotFound()->json('props.seoTags'));

	expect($visit)->toBe($fullLoad)->toBe([
		['tag' => 'script', 'attributes' => ['type' => 'application/ld+json'], 'text' => '{"@context":"https://schema.org"}'],
	]);
});
