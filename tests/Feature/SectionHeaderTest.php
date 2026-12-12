<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class);

const SECTION_HEADER_TABS = [
	'plugin-tabs' => [
		['All Plugins', '/plugins'],
		['Top', '/plugins/top'],
		['Most Popular', '/plugins/top/absolute'],
		['Fastest Growing', '/plugins/top/relative'],
	],
	'developer-tabs' => [
		['All Developers', '/developers'],
		['Top', '/developers/top'],
		['Most Popular', '/developers/popular'],
		['Fastest Growing', '/developers/growing'],
	],
	'tag-tabs' => [
		['All Tags', '/tags'],
		['Top', '/tags/top'],
		['Most Popular', '/tags/popular'],
		['Fastest Growing', '/tags/growing'],
	],
];

function fakeSectionHeaderApi(): void
{
	$apiUrl = rtrim((string) config('services.runelite_api.url'), '/');

	Http::fake([
		$apiUrl.'/plugins' => Http::response(['success' => true, 'data' => [[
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
		]]]),
		$apiUrl.'/*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function sectionHeaderHtml(TestResponse $response): DOMXPath
{
	$document = new DOMDocument;
	$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR);

	return new DOMXPath($document);
}

function sectionHeaderSsrServerAnswers(string $ssrUrl): bool
{
	try {
		Http::connectTimeout(1)->timeout(2)->get($ssrUrl.'/health');

		return true;
	} catch (ConnectionException) {
		return false;
	}
}

function sectionHeaderClassQuery(string $class): string
{
	return "//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]";
}

function sectionHeaderTextOf(DOMXPath $html, string $query): array
{
	return array_map(
		fn (DOMNode $node): string => trim($node->textContent),
		iterator_to_array($html->query($query)),
	);
}

function sectionHeaderLinksInside(DOMXPath $html, string $query): array
{
	return array_map(
		fn (DOMElement $link): array => [trim($link->textContent), $link->getAttribute('href')],
		iterator_to_array($html->query($query.'//a')),
	);
}

test('each tab page server renders one section header holding its heading, its subtitle and its four section tabs with only the current one active', function (string $address, string $title, string $subtitle, string $tabsClass, string $currentTab): void {
	$ssrUrl = rtrim((string) config('inertia.ssr.url'), '/');
	$serverRenders = sectionHeaderSsrServerAnswers($ssrUrl);

	config(['inertia.ssr.throw_on_error' => $serverRenders]);
	Http::preventStrayRequests();
	Http::allowStrayRequests([$ssrUrl.'/*']);
	fakeSectionHeaderApi();

	$html = sectionHeaderHtml($this->get($address)->assertSuccessful());
	$sectionHeader = sectionHeaderClassQuery('section-header');
	$tabs = SECTION_HEADER_TABS[$tabsClass];

	expect($html->query('//div[@id="app"][@data-server-rendered="true"]')->length)->toBe($serverRenders ? 1 : 0)
		->and($html->query($sectionHeader)->length)->toBe($serverRenders ? 1 : 0)
		->and(sectionHeaderTextOf($html, $sectionHeader.'//h1'))->toBe($serverRenders ? [$title] : [])
		->and(sectionHeaderTextOf($html, $sectionHeader.sectionHeaderClassQuery('section-header__subtitle')))->toBe($serverRenders ? [$subtitle] : [])
		->and(sectionHeaderLinksInside($html, $sectionHeader.sectionHeaderClassQuery($tabsClass)))->toBe($serverRenders ? $tabs : [])
		->and(sectionHeaderTextOf($html, $sectionHeader.sectionHeaderClassQuery($tabsClass.'__tab--active')))->toBe($serverRenders ? [$currentTab] : [])
		->and(sectionHeaderTextOf($html, $sectionHeader.sectionHeaderClassQuery($tabsClass.'__tab--inactive')))->toBe($serverRenders ? array_values(array_diff(array_column($tabs, 0), [$currentTab])) : []);
})->with([
	'all plugins' => ['/plugins', 'All Plugins', 'Every plugin on the RuneLite Plugin Hub for OldSchool RuneScape.', 'plugin-tabs', 'All Plugins'],
	'top plugins' => ['/plugins/top', 'Current Top 100 RuneLite Plugins', 'Ranked by popularity, growth, player retention, and various other metrics.', 'plugin-tabs', 'Top'],
	'most popular plugins' => ['/plugins/top/absolute', 'Most Popular', 'Ranked by total install count gained in the selected time period.', 'plugin-tabs', 'Most Popular'],
	'fastest growing plugins' => ['/plugins/top/relative', 'Fastest Growing', 'Ranked by relative install count growth in the selected time period.', 'plugin-tabs', 'Fastest Growing'],
	'all developers' => ['/developers', 'All Developers', 'Developer index, ranked by total install count.', 'developer-tabs', 'All Developers'],
	'top developers' => ['/developers/top', 'Top Developers', 'Ranked by popularity, growth, player retention, and various other metrics.', 'developer-tabs', 'Top'],
	'most popular developers' => ['/developers/popular', 'Most Popular Developers', 'Ranked by total install count gained in the selected time period.', 'developer-tabs', 'Most Popular'],
	'fastest growing developers' => ['/developers/growing', 'Fastest Growing Developers', 'Ranked by relative install count growth in the selected time period.', 'developer-tabs', 'Fastest Growing'],
	'all tags' => ['/tags', 'All Tags', 'Every tag used by RuneLite plugins.', 'tag-tabs', 'All Tags'],
	'top tags' => ['/tags/top', 'Top Tags', 'Ranked by popularity, growth, and various other metrics.', 'tag-tabs', 'Top'],
	'most popular tags' => ['/tags/popular', 'Most Popular Tags', 'Ranked by total install count gained in the selected time period.', 'tag-tabs', 'Most Popular'],
	'fastest growing tags' => ['/tags/growing', 'Fastest Growing Tags', 'Ranked by relative install count growth in the selected time period.', 'tag-tabs', 'Fastest Growing'],
]);
