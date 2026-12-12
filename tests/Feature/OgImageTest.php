<?php

namespace Tests\Feature;

use App\Services\OgImageDrawing;
use App\Services\PluginPreviewImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OgImageTest extends TestCase
{
	private string $storagePath;

	private ?string $publicPath = null;

	private array $plugins = [];

	private array $histories = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->storagePath = sys_get_temp_dir().'/og-storage-'.uniqid();
		File::ensureDirectoryExists($this->storagePath);
		$this->app->useStoragePath($this->storagePath);

		$this->plugins = [
			'listed-plugin' => $this->plugin('listed-plugin'),
			'removed-plugin' => $this->plugin('removed-plugin') + [
				'removed_on' => '2024-05-06T07:08:09Z',
				'removal_reason' => 'broken',
				'removal_group' => 'broken',
				'removal_group_label' => 'Broken',
			],
			'renamed-plugin' => ['name' => 'renamed-plugin', 'renamed_to' => 'listed-plugin'],
		];

		$this->fakeRuneliteApi();
	}

	protected function tearDown(): void
	{
		File::deleteDirectory($this->storagePath);

		if ($this->publicPath !== null) {
			File::deleteDirectory($this->publicPath);
		}

		parent::tearDown();
	}

	public function test_a_listed_plugin_has_an_image(): void
	{
		$this->assertPngImage('listed-plugin');
	}

	public function test_a_removed_plugin_has_an_image(): void
	{
		$this->assertPngImage('removed-plugin');
	}

	public function test_a_renamed_name_has_no_image(): void
	{
		$this->get('/og/renamed-plugin.png')->assertNotFound();

		$this->assertFileDoesNotExist($this->storedImage('renamed-plugin'));
	}

	public function test_a_renamed_name_has_no_image_even_when_one_was_cached_before_the_rename(): void
	{
		File::ensureDirectoryExists(dirname($this->storedImage('renamed-plugin')));
		File::put($this->storedImage('renamed-plugin'), 'stale image');

		$this->get('/og/renamed-plugin.png')->assertNotFound();
	}

	public function test_an_image_keeps_its_own_cache_header_and_stays_out_of_the_page_cache(): void
	{
		$this->get('/og/listed-plugin.png')
			->assertSuccessful()
			->assertHeader('Cache-Control', 'max-age=86400, public')
			->assertHeaderMissing('X-Cache');

		$this->get('/og/listed-plugin.png')
			->assertSuccessful()
			->assertHeader('Cache-Control', 'max-age=86400, public')
			->assertHeaderMissing('X-Cache');
	}

	public function test_an_unknown_name_has_no_image(): void
	{
		$this->get('/og/no-such-plugin.png')->assertNotFound();
	}

	public function test_an_image_is_stored_under_the_current_look_version(): void
	{
		$this->get('/og/listed-plugin.png')->assertSuccessful();

		$this->assertSame("{$this->storagePath}/app/og/".PluginPreviewImage::VERSION.'/listed-plugin.png', $this->storedImage('listed-plugin'));
		$this->assertFileExists($this->storedImage('listed-plugin'));
		$this->assertFileDoesNotExist("{$this->storagePath}/app/og/listed-plugin.png");
	}

	public function test_an_image_is_stored_under_look_version_three(): void
	{
		$this->get('/og/listed-plugin.png')->assertSuccessful();

		$this->assertSame(3, PluginPreviewImage::VERSION);
		$this->assertFileExists("{$this->storagePath}/app/og/3/listed-plugin.png");
	}

	public function test_an_image_stored_under_the_previous_look_version_is_never_served(): void
	{
		File::ensureDirectoryExists("{$this->storagePath}/app/og/2");
		File::put("{$this->storagePath}/app/og/2/listed-plugin.png", 'look with figures');

		$response = $this->get('/og/listed-plugin.png')->assertSuccessful();

		$this->assertNotSame('look with figures', $response->getContent());
		$this->assertPngOfPreviewSize((string) $response->getContent());
		$this->assertSame('look with figures', File::get("{$this->storagePath}/app/og/2/listed-plugin.png"));
	}

	public function test_the_image_holds_no_figures_even_for_a_plugin_with_large_ones(): void
	{
		$plugin = ['display' => 'Quest Helper', 'author' => 'Zoinkwiz', 'current_installs' => 1234567, 'all_time_high' => 9876543] + $this->plugin('listed-plugin');

		$layout = $this->previewLayout($plugin, $this->history(range(1000, 1400)));
		$texts = array_column($layout['texts'], 'text');

		$this->assertSame(['Quest Helper', 'by Zoinkwiz', 'runelite.phyce.dev'], $texts);

		foreach ($texts as $text) {
			$this->assertDoesNotMatchRegularExpression('/^[\d\s,.]+$/u', $text);
			$this->assertStringNotContainsString('1,234,567', $text);
			$this->assertStringNotContainsString('9,876,543', $text);
			$this->assertStringNotContainsStringIgnoringCase('ACTIVE INSTALLS', $text);
			$this->assertStringNotContainsStringIgnoringCase('ALL-TIME HIGH', $text);
		}
	}

	public function test_a_removed_plugin_has_the_same_layout_as_a_listed_one(): void
	{
		$history = $this->history([100, 150, 120, 90]);
		$listed = $this->plugin('listed-plugin');
		$removed = $listed + array_diff_key($this->plugins['removed-plugin'], $listed);

		$this->assertArrayHasKey('removed_on', $removed);
		$this->assertSame($this->previewLayout($listed, $history), $this->previewLayout($removed, $history));
	}

	public function test_the_author_and_the_address_row_are_drawn_larger_than_before(): void
	{
		$layout = $this->previewLayout($this->plugin('listed-plugin'), $this->history([100, 150, 120]));
		$sizes = array_column($layout['texts'], 'size', 'text');
		$boxes = array_column($layout['texts'], 'box', 'text');

		$this->assertGreaterThanOrEqual(24 * 1.5, $sizes['by Author One']);
		$this->assertLessThanOrEqual($sizes['Listed Plugin'] * 0.7, $sizes['by Author One']);
		$this->assertGreaterThanOrEqual(25.5 * 1.5, $sizes['runelite.phyce.dev']);
		$this->assertGreaterThanOrEqual(52 * 1.5, $layout['logo']['size']);
		$this->assertGreaterThanOrEqual(11 * 1.5, $layout['logo']['radius']);

		$rowLeft = $layout['logo']['x'];
		$rowRight = $boxes['runelite.phyce.dev'][2];

		$this->assertGreaterThan($rowLeft + $layout['logo']['size'], $boxes['runelite.phyce.dev'][0]);
		$this->assertEqualsWithDelta(OgImageDrawing::WIDTH - $rowRight, $rowLeft, 4);
	}

	public function test_the_author_stays_clearly_smaller_than_a_name_shrunk_to_two_small_lines(): void
	{
		$plugin = ['display' => str_repeat('Overhead Chat Remover ', 5), 'author' => 'Author One'] + $this->plugin('listed-plugin');

		$layout = $this->previewLayout($plugin, $this->history([100, 150, 120]));
		$name = $layout['texts'][0];
		$author = collect($layout['texts'])->firstWhere('text', 'by Author One');

		$this->assertSame(2, count(array_filter($layout['texts'], fn (array $text): bool => $text['size'] === $name['size'] && $text['colour'] === [255, 255, 255])));
		$this->assertLessThan(54, $name['size']);
		$this->assertLessThanOrEqual($name['size'] * 0.7, $author['size']);
	}

	public function test_an_image_stored_before_the_new_look_is_never_served(): void
	{
		File::ensureDirectoryExists("{$this->storagePath}/app/og");
		File::put("{$this->storagePath}/app/og/listed-plugin.png", 'old look');

		$response = $this->get('/og/listed-plugin.png')->assertSuccessful();

		$this->assertNotSame('old look', $response->getContent());
		$this->assertPngOfPreviewSize((string) $response->getContent());
		$this->assertSame('old look', File::get("{$this->storagePath}/app/og/listed-plugin.png"));
	}

	public function test_a_stale_image_is_served_once_and_then_replaced(): void
	{
		File::ensureDirectoryExists(dirname($this->storedImage('listed-plugin')));
		File::put($this->storedImage('listed-plugin'), 'stale image');
		touch($this->storedImage('listed-plugin'), time() - 25 * 3600);

		$this->assertSame('stale image', $this->get('/og/listed-plugin.png')->assertSuccessful()->getContent());

		clearstatcache();
		$this->assertPngOfPreviewSize(File::get($this->storedImage('listed-plugin')));
		$this->assertGreaterThan(time() - 3600, filemtime($this->storedImage('listed-plugin')));
		$this->assertPngOfPreviewSize((string) $this->get('/og/listed-plugin.png')->getContent());
	}

	public function test_an_image_is_drawn_for_a_plugin_with_no_history(): void
	{
		$this->histories['listed-plugin'] = [];

		$this->assertPngImage('listed-plugin');
		$this->assertSame([], $this->previewLayout($this->plugin('listed-plugin'), [])['line']);
	}

	public function test_an_image_is_drawn_for_a_plugin_with_two_readings(): void
	{
		$history = $this->history([100, 150]);
		$this->histories['listed-plugin'] = $history;

		$this->assertPngImage('listed-plugin');
		$this->assertSame([], $this->previewLayout($this->plugin('listed-plugin'), $history)['line']);
	}

	public function test_an_image_is_drawn_for_a_plugin_with_a_long_history(): void
	{
		$history = $this->history(array_map(fn (int $hour): int => 5000 + $hour * 3 + ($hour % 24) * 40, range(0, 19999)));
		$this->histories['listed-plugin'] = $history;

		$this->assertPngImage('listed-plugin');
		$this->assertCount(150, $this->previewLayout($this->plugin('listed-plugin'), $history)['line']);
	}

	public function test_a_name_outside_the_poppins_characters_is_drawn_with_the_fallback_font(): void
	{
		$plugin = ['display' => 'Плагин Помощник 中文', 'author' => 'Δημήτρης'] + $this->plugin('listed-plugin');
		$this->plugins['listed-plugin'] = $plugin;

		$this->assertPngImage('listed-plugin');

		$fonts = $this->fontsByText($this->previewLayout($plugin, $this->history([100, 150, 120])));
		$this->assertSame(OgImageDrawing::FONT_BOLD, $fonts['Плагин Помощник 中文']);
		$this->assertSame(OgImageDrawing::FONT_REGULAR, $fonts['by Δημήτρης']);
		$this->assertSame(public_path('fonts/poppins-500.woff2'), $fonts['runelite.phyce.dev']);
	}

	public function test_the_poppins_fonts_are_used_for_a_name_inside_their_characters(): void
	{
		$plugin = ['display' => 'Café Señor «Helper»', 'author' => 'Zoë'] + $this->plugin('listed-plugin');

		$fonts = $this->fontsByText($this->previewLayout($plugin, $this->history([100, 150, 120])));

		$this->assertSame(public_path('fonts/poppins-700.woff2'), $fonts['Café Señor «Helper»']);
		$this->assertSame(public_path('fonts/poppins-500.woff2'), $fonts['by Zoë']);
	}

	public function test_the_old_fonts_are_used_when_the_poppins_files_are_missing(): void
	{
		$this->usePublicPathWithFonts(null);

		$this->assertPngImage('listed-plugin');
		$this->assertOnlyFallbackFonts();
	}

	public function test_the_old_fonts_are_used_when_the_poppins_files_cannot_be_read(): void
	{
		$this->usePublicPathWithFonts('not a font');

		$this->assertPngImage('listed-plugin');
		$this->assertOnlyFallbackFonts();
	}

	public function test_text_never_meets_the_line(): void
	{
		$shapes = [
			'rising' => range(1, 400),
			'falling' => range(400, 1, -1),
			'spike' => array_map(fn (int $index): int => $index === 200 ? 90000 : 1000, range(0, 399)),
			'dip' => array_map(fn (int $index): int => $index === 200 ? 1 : 1000, range(0, 399)),
			'flat' => array_fill(0, 400, 1000),
			'few' => [5, 1, 9],
		];
		$plugins = [
			$this->plugin('listed-plugin'),
			['display' => 'Public Chat And NPC Overhead Chat Remover', 'author' => str_repeat('Long Author Name ', 6), 'current_installs' => 1234567, 'all_time_high' => 9876543] + $this->plugin('listed-plugin'),
			['display' => str_repeat('NoSpaces', 5), 'author' => ''] + $this->plugin('listed-plugin'),
			['display' => str_repeat('Overhead Chat Remover ', 5), 'author' => str_repeat('Long Author Name ', 6)] + $this->plugin('listed-plugin'),
		];

		foreach ($plugins as $plugin) {
			foreach ($shapes as $counts) {
				$layout = $this->previewLayout($plugin, $this->history($counts));
				[$top, $bottom] = $layout['band'];
				$reach = $layout['lineWidth'] / 2;

				$heights = array_column($layout['line'], 1);

				$this->assertNotEmpty($heights);
				$this->assertGreaterThanOrEqual($top, min($heights));
				$this->assertLessThanOrEqual($bottom, max($heights));

				foreach ($layout['texts'] as $text) {
					[$left, $upper, $right, $lower] = $text['box'];

					$this->assertTrue($lower < $top - $reach || $upper > $bottom + $reach, "{$text['text']} meets the line band");
					$this->assertGreaterThanOrEqual(0, $left);
					$this->assertGreaterThanOrEqual(0, $upper);
					$this->assertLessThanOrEqual(OgImageDrawing::WIDTH, $right);
					$this->assertLessThanOrEqual(OgImageDrawing::HEIGHT, $lower);
				}

				$this->assertGreaterThan($bottom + $reach, $layout['logo']['y']);
				$this->assertGreaterThanOrEqual(0, $layout['logo']['x']);
				$this->assertLessThanOrEqual(OgImageDrawing::WIDTH, $layout['logo']['x'] + $layout['logo']['size']);
				$this->assertLessThanOrEqual(OgImageDrawing::HEIGHT, $layout['logo']['y'] + $layout['logo']['size']);
			}
		}
	}

	private function assertPngImage(string $name): void
	{
		$response = $this->get("/og/{$name}.png")
			->assertSuccessful()
			->assertHeader('Content-Type', 'image/png');

		$this->assertStringStartsWith("\x89PNG\r\n\x1a\n", (string) $response->getContent());
		$this->assertPngOfPreviewSize((string) $response->getContent());
		$this->assertFileExists($this->storedImage($name));
		$this->assertSame((string) $response->getContent(), File::get($this->storedImage($name)));
	}

	private function assertPngOfPreviewSize(string $png): void
	{
		$size = getimagesizefromstring($png);

		$this->assertIsArray($size);
		$this->assertSame([OgImageDrawing::WIDTH, OgImageDrawing::HEIGHT, IMAGETYPE_PNG], [$size[0], $size[1], $size[2]]);
		$this->assertSame('image/png', $size['mime']);
	}

	private function assertOnlyFallbackFonts(): void
	{
		$fonts = array_unique(array_column($this->previewLayout($this->plugin('listed-plugin'), $this->history([100, 150, 120]))['texts'], 'font'));
		sort($fonts);

		$this->assertSame([OgImageDrawing::FONT_BOLD, OgImageDrawing::FONT_REGULAR], $fonts);
	}

	private function usePublicPathWithFonts(?string $contents): void
	{
		$this->publicPath = sys_get_temp_dir().'/og-public-'.uniqid();
		File::ensureDirectoryExists("{$this->publicPath}/fonts");

		if ($contents !== null) {
			File::put("{$this->publicPath}/fonts/poppins-500.woff2", $contents);
			File::put("{$this->publicPath}/fonts/poppins-700.woff2", $contents);
		}

		$this->app->usePublicPath($this->publicPath);
	}

	private function previewLayout(array $plugin, array $history): array
	{
		return $this->app->make(PluginPreviewImage::class)->layout($plugin, $history);
	}

	private function fontsByText(array $layout): array
	{
		return array_column($layout['texts'], 'font', 'text');
	}

	private function storedImage(string $name): string
	{
		return storage_path('app/og/'.PluginPreviewImage::VERSION."/{$name}.png");
	}

	private function history(array $counts): array
	{
		return array_map(fn (int $count, int $hour): array => [
			'count' => $count,
			'date' => gmdate('Y-m-d\TH:i:s\Z', 1704067200 + $hour * 3600),
		], $counts, array_keys($counts));
	}

	private function fakeRuneliteApi(): void
	{
		$fakes = [];

		foreach (array_keys($this->plugins) as $name) {
			$fakes["*/plugin/{$name}/history*"] = fn () => Http::response(['success' => true, 'data' => $this->histories[$name] ?? [
				['count' => 100, 'date' => '2024-01-01T00:00:00Z'],
				['count' => 150, 'date' => '2024-02-01T00:00:00Z'],
				['count' => 120, 'date' => '2024-03-01T00:00:00Z'],
			]]);
			$fakes["*/plugin/{$name}"] = fn () => Http::response(['success' => true, 'data' => $this->plugins[$name]]);
			$fakes["*/plugin/{$name}?*"] = fn () => Http::response(['success' => true, 'data' => $this->plugins[$name]]);
		}

		Http::fake($fakes + [
			'*/plugin/*' => Http::response(['success' => false, 'data' => 'Plugin not found'], 404),
			'*' => Http::response(['success' => true, 'data' => []]),
		]);
	}

	private function plugin(string $name): array
	{
		return [
			'id' => crc32($name),
			'name' => $name,
			'display' => ucwords(str_replace('-', ' ', $name)),
			'author' => 'Author One',
			'description' => 'Does things.',
			'tags' => 'quests',
			'warning' => '',
			'created_on' => '2021-03-01T00:00:00Z',
			'updated_on' => '2024-01-01T00:00:00Z',
			'all_time_high' => 900,
			'current_installs' => 120,
		];
	}
}
