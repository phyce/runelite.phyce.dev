<?php

namespace Tests\Feature;

use App\Services\StoryRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class StoryRepositoryTest extends TestCase
{
	private string $storiesPath;

	protected function setUp(): void
	{
		parent::setUp();

		$this->storiesPath = sys_get_temp_dir().'/stories-'.uniqid();
		File::ensureDirectoryExists($this->storiesPath);
		config(['stories.path' => $this->storiesPath]);
	}

	protected function tearDown(): void
	{
		File::deleteDirectory($this->storiesPath);

		parent::tearDown();
	}

	public function test_the_default_folder_is_resources_stories(): void
	{
		$this->assertSame(resource_path('stories'), (require config_path('stories.php'))['path']);
		$this->assertFileExists(resource_path('stories/.gitkeep'));
	}

	public function test_a_valid_story_is_found_and_rendered(): void
	{
		$this->story('example-plugin', $this->validStory());

		$story = app(StoryRepository::class)->find('example-plugin');

		$this->assertSame([
			'name' => 'example-plugin',
			'title' => 'Why Example Plugin was removed',
			'summary' => 'One or two sentences shown on cards and in the archive.',
			'sources' => [
				['label' => 'Plugin Hub pull request', 'url' => 'https://github.com/runelite/plugin-hub/pull/1234'],
				['label' => 'Jagex third-party client guidelines', 'url' => 'https://example.com/guidelines'],
			],
			'html' => "<p>The body, in <strong>Markdown</strong>.</p>\n<ul>\n<li>A list item</li>\n</ul>\n<p><a href=\"https://example.com/more\">A safe link</a></p>",
		], $story);

		$this->assertSame([$story], app(StoryRepository::class)->all());
		$this->assertNull(app(StoryRepository::class)->find('another-plugin'));
	}

	public function test_windows_line_endings_and_blank_header_lines_are_accepted(): void
	{
		$this->story('example-plugin', str_replace("\n", "\r\n", implode("\n", [
			'---',
			'title: A title',
			'',
			'summary: A summary.',
			'source: A source | https://example.com/source',
			'---',
			'',
			'Body text.',
		])));

		$this->assertSame('<p>Body text.</p>', app(StoryRepository::class)->find('example-plugin')['html']);
	}

	public function test_every_kind_of_invalid_file_is_skipped_and_logged(): void
	{
		Log::spy();

		$valid = $this->validStory();
		$invalid = [
			'no-header' => "Just a body without a header.\n",
			'unclosed-header' => "---\ntitle: A title\nsummary: A summary.\nsource: A source | https://example.com/a\nBody text.\n",
			'missing-title' => str_replace("title: Why Example Plugin was removed\n", '', $valid),
			'missing-summary' => str_replace("summary: One or two sentences shown on cards and in the archive.\n", '', $valid),
			'empty-title' => str_replace('title: Why Example Plugin was removed', 'title:   ', $valid),
			'duplicate-title' => str_replace("title: Why Example Plugin was removed\n", "title: One\ntitle: Two\n", $valid),
			'no-source' => "---\ntitle: A title\nsummary: A summary.\n---\nBody text.\n",
			'source-without-url' => str_replace('source: Plugin Hub pull request | https://github.com/runelite/plugin-hub/pull/1234', 'source: Plugin Hub pull request', $valid),
			'source-without-label' => str_replace('source: Plugin Hub pull request |', 'source:  |', $valid),
			'source-with-two-pipes' => str_replace('source: Plugin Hub pull request |', 'source: Plugin | Hub |', $valid),
			'source-over-http' => str_replace('https://example.com/guidelines', 'http://example.com/guidelines', $valid),
			'source-with-javascript' => str_replace('https://example.com/guidelines', 'javascript:alert(1)', $valid),
			'source-not-a-url' => str_replace('https://example.com/guidelines', 'https://', $valid),
			'unknown-key' => str_replace("---\ntitle:", "---\nauthor: Someone\ntitle:", $valid),
			'indented-key' => str_replace("\ntitle:", "\n  title:", $valid),
			'empty-body' => "---\ntitle: A title\nsummary: A summary.\nsource: A source | https://example.com/a\n---\n\n   \n",
			'Not_A_Hub_Name' => $valid,
		];

		$this->story('valid-plugin', $valid);

		foreach ($invalid as $name => $contents) {
			$this->story($name, $contents);
		}

		$this->assertSame(['valid-plugin'], array_column(app(StoryRepository::class)->all(), 'name'));

		foreach (array_keys($invalid) as $name) {
			$this->assertNull(app(StoryRepository::class)->find($name));
			Log::shouldHaveReceived('warning')
				->withArgs(fn (string $message): bool => str_contains($message, "/{$name}.md skipped: "))
				->once();
		}

		Log::shouldHaveReceived('warning')->times(count($invalid));
	}

	public function test_raw_html_and_unsafe_links_in_the_body_do_not_survive(): void
	{
		$this->story('example-plugin', implode("\n", [
			'---',
			'title: A title',
			'summary: A summary.',
			'source: A source | https://example.com/source',
			'---',
			'Before <script>alert("x")</script> after.',
			'',
			'<div onclick="alert(1)">Raw block</div>',
			'',
			'[Click me](javascript:alert(1)) and <a href="javascript:alert(2)">raw link</a>.',
			'',
			'![Image](javascript:alert(3))',
			'',
			'[Data](data:text/html;base64,PHNjcmlwdD4=)',
		]));

		$html = app(StoryRepository::class)->find('example-plugin')['html'];

		$this->assertStringNotContainsStringIgnoringCase('<script', $html);
		$this->assertStringNotContainsStringIgnoringCase('<div', $html);
		$this->assertStringNotContainsStringIgnoringCase('onclick', $html);
		$this->assertStringNotContainsStringIgnoringCase('javascript:', $html);
		$this->assertStringNotContainsStringIgnoringCase('data:text/html', $html);
		$this->assertStringContainsString('Click me', $html);
	}

	public function test_a_missing_folder_has_no_stories(): void
	{
		config(['stories.path' => $this->storiesPath.'/does-not-exist']);

		$this->assertSame([], app(StoryRepository::class)->all());
		$this->assertNull(app(StoryRepository::class)->find('example-plugin'));
	}

	public function test_the_parsed_stories_are_cached_until_the_cache_is_cleared(): void
	{
		$this->assertSame([], app(StoryRepository::class)->all());

		$this->story('example-plugin', $this->validStory());

		$this->assertSame([], app(StoryRepository::class)->all());

		Cache::flush();

		$this->assertSame(['example-plugin'], array_column(app(StoryRepository::class)->all(), 'name'));
	}

	private function story(string $name, string $contents): void
	{
		File::put("{$this->storiesPath}/{$name}.md", $contents);
	}

	private function validStory(): string
	{
		return implode("\n", [
			'---',
			'title: Why Example Plugin was removed',
			'summary: One or two sentences shown on cards and in the archive.',
			'source: Plugin Hub pull request | https://github.com/runelite/plugin-hub/pull/1234',
			'source: Jagex third-party client guidelines | https://example.com/guidelines',
			'---',
			'The body, in **Markdown**.',
			'',
			'- A list item',
			'',
			'[A safe link](https://example.com/more)',
			'',
		]);
	}
}
