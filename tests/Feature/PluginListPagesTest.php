<?php

use App\Http\Controllers\PermanentRedirectController;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

uses(TestCase::class);

const PLUGIN_LIST_TABS = [
	['All Plugins', '/plugins'],
	['Top', '/plugins/top'],
	['Most Popular', '/plugins/top/absolute'],
	['Fastest Growing', '/plugins/top/relative'],
];

function pluginListPagesPlugin(): array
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

function fakePluginListPagesApi(): void
{
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	Http::fake([
		$apiUrl.'/plugins' => Http::response(['success' => true, 'data' => [pluginListPagesPlugin()]]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function pluginListPagesHtml(TestResponse $response): DOMXPath
{
	$document = new DOMDocument;
	$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR);

	return new DOMXPath($document);
}

function pluginListPagesSsrServerAnswers(string $ssrUrl): bool
{
	try {
		Http::connectTimeout(1)->timeout(2)->get($ssrUrl.'/health');

		return true;
	} catch (ConnectionException) {
		return false;
	}
}

function pluginListPagesClassQuery(string $class): string
{
	return "//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]";
}

function pluginListPagesTextOf(DOMXPath $html, string $class): array
{
	return array_map(
		fn (DOMNode $node): string => trim($node->textContent),
		iterator_to_array($html->query(pluginListPagesClassQuery($class))),
	);
}

function pluginListPagesLinksInside(DOMXPath $html, string $class): array
{
	return array_map(
		fn (DOMElement $link): array => [trim($link->textContent), $link->getAttribute('href')],
		iterator_to_array($html->query(pluginListPagesClassQuery($class).'//a')),
	);
}

function pluginListPagesCurrentTabs(DOMXPath $html): array
{
	return array_map(
		fn (DOMElement $link): array => [trim($link->textContent), $link->getAttribute('aria-current')],
		iterator_to_array($html->query(pluginListPagesClassQuery('plugin-tabs').'//a[@aria-current]')),
	);
}

test('each old top address answers 301 with its new address under /plugins and keeps the query string exactly', function (string $address, string $routeName, string $queryString): void {
	fakePluginListPagesApi();

	$response = $this->get($address);

	$response->assertMovedPermanently();

	expect($response->headers->get('Location'))->toBe(route($routeName).$queryString)
		->and(Route::getRoutes()->match(request()->create($address))->getControllerClass())->toBe(PermanentRedirectController::class);

	Http::assertNothingSent();
})->with([
	'top 100' => ['/top', 'plugins.top', ''],
	'most popular' => ['/top/absolute', 'plugins.top.absolute', ''],
	'fastest growing' => ['/top/relative', 'plugins.top.relative', ''],
	'most popular with a period' => ['/top/absolute?period=7d', 'plugins.top.absolute', '?period=7d'],
	'fastest growing with a period' => ['/top/relative?period=1y', 'plugins.top.relative', '?period=1y'],
	'top 100 with a query in its own order and spelling' => ['/top?utm_source=a%20b&period=24h&utm_medium=x', 'plugins.top', '?utm_source=a%20b&period=24h&utm_medium=x'],
]);

test('a stored period cookie is not written into the redirect address', function (): void {
	fakePluginListPagesApi();

	$this->withCookie('getParams', json_encode(['period' => '7d']))
		->get('/top/absolute')
		->assertMovedPermanently()
		->assertHeader('Location', route('plugins.top.absolute'));
});

test('the page cache never stores a redirect, so it cannot drop or add a query string', function (): void {
	fakePluginListPagesApi();

	foreach ([['/top/absolute?period=7d', '?period=7d'], ['/top/absolute?period=7d', '?period=7d'], ['/top/absolute', '']] as [$address, $queryString]) {
		$this->get($address)
			->assertMovedPermanently()
			->assertHeader('Location', route('plugins.top.absolute').$queryString)
			->assertHeader('X-Cache', 'MISS');
	}
});

test('each plugin list answers 200 at its address with its page and its canonical address', function (string $address, string $routeName, string $component): void {
	fakePluginListPagesApi();

	$response = $this->get($address)
		->assertSuccessful()
		->assertInertia(fn (AssertableInertia $page) => $page->component($component));

	expect(route($routeName))->toBe(url($address))
		->and(pluginListPagesHtml($response)->evaluate('string(//link[@rel="canonical"]/@href)'))->toBe(route($routeName));
})->with([
	'all plugins' => ['/plugins', 'plugins.index', 'Index'],
	'top 100' => ['/plugins/top', 'plugins.top', 'Top100'],
	'most popular' => ['/plugins/top/absolute', 'plugins.top.absolute', 'TopAbsolute'],
	'fastest growing' => ['/plugins/top/relative', 'plugins.top.relative', 'TopRelative'],
]);

test('the server rendered plugin lists show the four plugin tabs, mark only the current one, and leave the top lists out of the link bar', function (string $address, string $currentTab, string $currentTabBarTab): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');
	$serverRenders = pluginListPagesSsrServerAnswers($ssrUrl);

	config(['inertia.ssr.throw_on_error' => $serverRenders]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	fakePluginListPagesApi();

	$html = pluginListPagesHtml($this->get($address)->assertSuccessful());
	$navigationLinks = [
		['Home', '/'],
		['Plugins', '/plugins'],
		['Developers', '/developers'],
		['Tags', '/tags'],
		['History', '/history'],
		['Archive', '/archive'],
		['About', '/about'],
		['API', '/api'],
		['Stats', '/stats'],
	];
	$navigationLabels = array_column(pluginListPagesLinksInside($html, 'app-navigation'), 0);

	expect($html->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe($serverRenders ? 1 : 0)
		->and(pluginListPagesLinksInside($html, 'plugin-tabs'))->toBe($serverRenders ? PLUGIN_LIST_TABS : [])
		->and(pluginListPagesTextOf($html, 'plugin-tabs__tab--active'))->toBe($serverRenders ? [$currentTab] : [])
		->and(pluginListPagesTextOf($html, 'plugin-tabs__tab--inactive'))->toBe($serverRenders ? array_values(array_diff(array_column(PLUGIN_LIST_TABS, 0), [$currentTab])) : [])
		->and(pluginListPagesCurrentTabs($html))->toBe($serverRenders ? [[$currentTab, 'page']] : [])
		->and(pluginListPagesLinksInside($html, 'app-navigation'))->toBe($serverRenders ? $navigationLinks : [])
		->and($navigationLabels)->not->toContain('Top')
		->and($navigationLabels)->not->toContain('Most Popular')
		->and($navigationLabels)->not->toContain('Fastest Growing')
		->and(pluginListPagesTextOf($html, 'app-navigation__link--active'))->toBe($serverRenders ? ['Plugins'] : [])
		->and(pluginListPagesTextOf($html, 'app-tab-bar__tab--active'))->toBe($serverRenders ? [$currentTabBarTab] : []);
})->with([
	'all plugins' => ['/plugins', 'All Plugins', 'Plugins'],
	'top 100' => ['/plugins/top', 'Top', 'Top'],
	'most popular' => ['/plugins/top/absolute', 'Most Popular', 'Top'],
	'fastest growing' => ['/plugins/top/relative', 'Fastest Growing', 'Top'],
]);
