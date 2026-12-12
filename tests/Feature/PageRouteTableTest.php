<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
	$this->storagePath = sys_get_temp_dir().'/page-route-storage-'.uniqid();
	File::ensureDirectoryExists($this->storagePath);
	$this->app->useStoragePath($this->storagePath);
});

afterEach(function (): void {
	File::deleteDirectory($this->storagePath);
});

function pageRouteTable(): array
{
	return json_decode(file_get_contents(resource_path('js/utils/pageRoutes.json')), true, flags: JSON_THROW_ON_ERROR);
}

function pageRouteExamples(): array
{
	return [
		'name' => 'quest-helper',
		'username' => 'mr-sableye',
		'slug' => 'skilling',
		'year' => '2026',
		'month' => '01',
		'card' => 'installs',
		'range' => 'full',
	];
}

function pageRouteSiteRoutes(): array
{
	return collect(Route::getRoutes()->getRoutes())
		->filter(fn (RouteDefinition $route): bool => in_array('GET', $route->methods(), true)
			&& str_starts_with((string) $route->getControllerClass(), 'App\\Http\\Controllers\\'))
		->values()
		->all();
}

function pageRouteDefinition(RouteDefinition $route): string
{
	return '/'.ltrim($route->uri(), '/');
}

function pageRouteAddress(RouteDefinition $route): string
{
	$address = pageRouteDefinition($route);

	foreach ($route->parameterNames() as $parameter) {
		$address = str_replace('{'.$parameter.'}', pageRouteExamples()[$parameter], $address);
	}

	return $address;
}

function pageRoutePlugin(): array
{
	return [
		'id' => 1,
		'name' => 'quest-helper',
		'display' => 'Quest Helper',
		'author' => 'Mr. Sableye',
		'description' => 'Quest Helper does things.',
		'tags' => 'skilling',
		'warning' => '',
		'created_on' => '2020-01-01T00:00:00.000Z',
		'updated_on' => '2024-06-01T00:00:00.000Z',
		'all_time_high' => 300,
		'current_installs' => 100,
	];
}

function fakePageRouteApi(): void
{
	Http::fake([
		'*/plugins' => Http::response(['success' => true, 'data' => [pageRoutePlugin()]]),
		'*/plugin/quest-helper/*' => Http::response(['success' => true, 'data' => []]),
		'*/plugin/quest-helper' => Http::response(['success' => true, 'data' => pageRoutePlugin()]),
		'*/developers/mr-sableye' => Http::response(['success' => true, 'data' => [
			'slug' => 'mr-sableye', 'name' => 'Mr. Sableye', 'aliases' => null,
			'plugin_count' => 1, 'contributing_since' => '2020-01-01T00:00:00Z', 'days_contributing' => 2000,
			'last_updated' => '2024-06-01T00:00:00Z', 'days_since_update' => 50,
			'total_installs' => 100, 'peak_installs' => 300,
			'ranks' => ['installs' => 1],
			'plugins' => [['plugin' => pageRoutePlugin(), 'coauthors' => null, 'contributing_since' => '2020-01-01T00:00:00Z']],
			'inactive_plugins' => [],
		]]),
		'*/tags/skilling' => Http::response(['success' => true, 'data' => [
			'slug' => 'skilling', 'name' => 'skilling', 'aliases' => null,
			'plugin_count' => 1, 'first_used' => '2020-01-01T00:00:00Z', 'days_used' => 2000,
			'last_updated' => '2024-06-01T00:00:00Z', 'days_since_update' => 50,
			'total_installs' => 100, 'peak_installs' => 300,
			'ranks' => ['installs' => 1],
			'plugins' => [['plugin' => pageRoutePlugin(), 'other_tags' => []]],
		]]),
		'*/endpoints' => Http::response(['success' => true, 'data' => [
			'rate_limit' => ['per_minute' => 120, 'burst' => 60],
			'response' => 'Every response is JSON.',
			'groups' => [[
				'key' => 'plugins',
				'label' => 'Plugins',
				'endpoints' => [[
					'id' => 'plugins', 'method' => 'GET', 'path' => '/plugins', 'summary' => 'Every plugin',
					'description' => 'Every plugin.', 'updates' => 'Hourly', 'params' => [], 'example' => '/plugins',
				]],
			]],
		]]),
		'*/hub/stats' => Http::response(['success' => true, 'data' => [
			'generated_at' => '2026-10-05T02:30:00Z',
			'data_through' => '2026-10-05T01:00:00Z',
			'day_start_hour_utc' => 0,
			'first_day' => '2026-10-04',
			'last_day' => '2026-10-04',
			'columns' => ['date', 'plugins', 'installs', 'median', 'average', 'over_1k', 'over_10k', 'over_100k', 'releases', 'restored', 'removals', 'plugin_updates', 'developers'],
			'rows' => [['2026-10-04', 1000, 2000000, 900, 2000, 450, 120, 9, 2, 0, 1, 12, 700]],
			'undated_removed' => 0,
		]]),
		'*' => Http::response(['success' => true, 'data' => []]),
	]);
}

function pageRouteInertiaHeaders(): array
{
	return [
		'X-Inertia' => 'true',
		'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
	];
}

test('every parameter of a site route has an example', function (): void {
	$missing = collect(pageRouteSiteRoutes())
		->flatMap(fn (RouteDefinition $route): array => array_diff($route->parameterNames(), array_keys(pageRouteExamples())))
		->unique()
		->values()
		->all();

	expect($missing)->toBe([]);
});

test('every entry of the page route table has a known component and shape', function (): void {
	$pages = collect(glob(resource_path('js/pages/{,*/}*.vue'), GLOB_BRACE))
		->map(fn (string $path): string => str($path)->after(resource_path('js/pages/'))->beforeLast('.vue')->toString())
		->all();

	foreach (pageRouteTable() as $definition => $entry) {
		expect($entry)->toHaveKeys(['component', 'shape'])
			->and($pages)->toContain($entry['component'])
			->and(['table', 'detail', 'cards', 'text', 'history'])->toContain($entry['shape']);
	}
});

test('the page route table lists every page route in route order with the component the server renders', function (): void {
	fakePageRouteApi();

	$rendered = [];

	foreach (pageRouteSiteRoutes() as $route) {
		$response = $this->get(pageRouteAddress($route), pageRouteInertiaHeaders());

		if ($response->getStatusCode() !== 200 || $response->headers->get('X-Inertia') !== 'true') {
			continue;
		}

		$rendered[pageRouteDefinition($route)] = $response->json('component');
	}

	$table = array_map(fn (array $entry): string => $entry['component'], pageRouteTable());

	expect($rendered)->toHaveCount(22)
		->and($table)->toBe($rendered);
});

test('a full load of every page in the table renders the component the table gives it', function (): void {
	fakePageRouteApi();

	foreach (pageRouteSiteRoutes() as $route) {
		$definition = pageRouteDefinition($route);

		if (! array_key_exists($definition, pageRouteTable())) {
			continue;
		}

		$this->get(pageRouteAddress($route))
			->assertOk()
			->assertInertia(fn ($page) => $page->component(pageRouteTable()[$definition]['component'], false));
	}
});
