<?php

use App\Actions\RemoveExpiredCacheFiles;
use Illuminate\Cache\FileStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
	$this->cacheFolder = sys_get_temp_dir().'/expired-cache-files-'.uniqid();
	$this->outsideFolder = sys_get_temp_dir().'/expired-cache-files-outside-'.uniqid();

	File::ensureDirectoryExists($this->cacheFolder);
	File::ensureDirectoryExists($this->outsideFolder);

	config([
		'cache.stores.file.path' => $this->cacheFolder,
		'cache.stores.file.lock_path' => $this->cacheFolder,
	]);
});

afterEach(function (): void {
	File::deleteDirectory($this->cacheFolder);
	File::deleteDirectory($this->outsideFolder);
});

function expiredCacheFilesUseFileStore(): void
{
	config(['cache.default' => 'file']);
	Cache::purge('file');
}

function expiredCacheFilesPlant(string $path, string $contents): string
{
	File::ensureDirectoryExists(dirname($path));
	File::put($path, $contents);

	return $path;
}

function expiredCacheFilesStamp(int $offsetSeconds): string
{
	return (string) (now()->getTimestamp() + $offsetSeconds);
}

test('the walk removes expired files and leaves live files, files without a timestamp and folders in place', function (): void {
	expiredCacheFilesUseFileStore();

	$expired = expiredCacheFilesPlant("{$this->cacheFolder}/expired", expiredCacheFilesStamp(-60).serialize('old'));
	$nestedExpired = expiredCacheFilesPlant("{$this->cacheFolder}/ab/cd/nested-expired", expiredCacheFilesStamp(-1).serialize('old'));
	$live = expiredCacheFilesPlant("{$this->cacheFolder}/ab/cd/live", expiredCacheFilesStamp(3600).serialize('new'));
	$forever = expiredCacheFilesPlant("{$this->cacheFolder}/forever", '9999999999'.serialize('kept'));
	$noTimestamp = expiredCacheFilesPlant("{$this->cacheFolder}/.gitignore", "*\n!.gitignore\n");
	$shortTimestamp = expiredCacheFilesPlant("{$this->cacheFolder}/ab/short", '12345');

	$counts = app(RemoveExpiredCacheFiles::class)->handle();

	expect($counts)->toBe(['checked' => 6, 'removed' => 2])
		->and($expired)->not->toBeFile()
		->and($nestedExpired)->not->toBeFile()
		->and($live)->toBeFile()
		->and($forever)->toBeFile()
		->and($noTimestamp)->toBeFile()
		->and($shortTimestamp)->toBeFile()
		->and("{$this->cacheFolder}/ab/cd")->toBeDirectory()
		->and($this->cacheFolder)->toBeDirectory();
});

test('the walk does not follow symlinks and leaves their targets untouched', function (): void {
	expiredCacheFilesUseFileStore();

	$targetContents = expiredCacheFilesStamp(-60).serialize('outside');
	$outsideFile = expiredCacheFilesPlant("{$this->outsideFolder}/target", $targetContents);
	$outsideNestedFile = expiredCacheFilesPlant("{$this->outsideFolder}/inner/target", $targetContents);
	$expired = expiredCacheFilesPlant("{$this->cacheFolder}/ab/expired", expiredCacheFilesStamp(-60).serialize('old'));

	symlink($this->outsideFolder, "{$this->cacheFolder}/linked-folder");
	symlink($outsideFile, "{$this->cacheFolder}/ab/linked-file");

	$counts = app(RemoveExpiredCacheFiles::class)->handle();

	expect($counts)->toBe(['checked' => 1, 'removed' => 1])
		->and($expired)->not->toBeFile()
		->and(is_link("{$this->cacheFolder}/linked-folder"))->toBeTrue()
		->and(is_link("{$this->cacheFolder}/ab/linked-file"))->toBeTrue()
		->and(file_get_contents($outsideFile))->toBe($targetContents)
		->and(file_get_contents($outsideNestedFile))->toBe($targetContents);
});

test('a file the cache wrote is removed once it has expired', function (): void {
	expiredCacheFilesUseFileStore();

	Cache::put('expires-soon', 'value', 60);
	Cache::put('expires-later', 'value', 600);

	$store = Cache::getStore();

	expect($store->path('expires-soon'))->toBeFile();

	$this->travel(61)->seconds();

	expect(app(RemoveExpiredCacheFiles::class)->handle())->toBe(['checked' => 2, 'removed' => 1])
		->and($store->path('expires-soon'))->not->toBeFile()
		->and($store->path('expires-later'))->toBeFile();
});

test('a zero second budget removes nothing and does not fail', function (): void {
	expiredCacheFilesUseFileStore();

	$expired = expiredCacheFilesPlant("{$this->cacheFolder}/ab/cd/expired", expiredCacheFilesStamp(-60).serialize('old'));

	expect(app(RemoveExpiredCacheFiles::class)->handle(0))->toBe(['checked' => 0, 'removed' => 0])
		->and($expired)->toBeFile();
});

test('the walk runs at most once every five minutes', function (): void {
	expiredCacheFilesUseFileStore();

	$start = now()->startOfSecond();
	$this->travelTo($start);

	$action = app(RemoveExpiredCacheFiles::class);
	$first = expiredCacheFilesPlant("{$this->cacheFolder}/ab/first", expiredCacheFilesStamp(-60).serialize('old'));

	expect($action->handleIfDue())->toBe(['checked' => 2, 'removed' => 1])
		->and($first)->not->toBeFile();

	$second = expiredCacheFilesPlant("{$this->cacheFolder}/ab/second", expiredCacheFilesStamp(-60).serialize('old'));

	expect($action->handleIfDue())->toBeNull();

	$this->travelTo($start->addSeconds(RemoveExpiredCacheFiles::GATE_SECONDS - 1));

	expect($action->handleIfDue())->toBeNull()
		->and($second)->toBeFile();

	$this->travelTo($start->addSeconds(RemoveExpiredCacheFiles::GATE_SECONDS));

	expect($action->handleIfDue())->toBe(['checked' => 2, 'removed' => 1])
		->and($second)->not->toBeFile();
});

test('the gate file is removed like any other cache file once it has expired', function (): void {
	expiredCacheFilesUseFileStore();

	$action = app(RemoveExpiredCacheFiles::class);

	expect($action->handleIfDue())->toBe(['checked' => 1, 'removed' => 0]);

	$gateFile = Cache::getStore()->path(RemoveExpiredCacheFiles::GATE_KEY);

	expect($gateFile)->toBeFile();

	$this->travel(RemoveExpiredCacheFiles::GATE_SECONDS + 1)->seconds();

	expect($action->handle())->toBe(['checked' => 1, 'removed' => 1])
		->and($gateFile)->not->toBeFile();
});

test('nothing is walked when the default store is not the file store', function (): void {
	$expired = expiredCacheFilesPlant("{$this->cacheFolder}/ab/cd/expired", expiredCacheFilesStamp(-60).serialize('old'));

	$action = app(RemoveExpiredCacheFiles::class);

	expect(Cache::getStore())->not->toBeInstanceOf(FileStore::class)
		->and($action->handle())->toBe(['checked' => 0, 'removed' => 0])
		->and($action->handleIfDue())->toBeNull()
		->and(Cache::has(RemoveExpiredCacheFiles::GATE_KEY))->toBeFalse()
		->and($expired)->toBeFile();
});

test('a page request during tests does not walk the cache', function (): void {
	expiredCacheFilesUseFileStore();

	Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);

	$expired = expiredCacheFilesPlant("{$this->cacheFolder}/ab/cd/expired", expiredCacheFilesStamp(-60).serialize('old'));

	$this->get('/about')->assertSuccessful()->assertHeader('X-Cache', 'MISS');

	expect($expired)->toBeFile()
		->and(Cache::getStore()->path(RemoveExpiredCacheFiles::GATE_KEY))->not->toBeFile();
});
