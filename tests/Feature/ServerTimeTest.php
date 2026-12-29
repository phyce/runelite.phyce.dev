<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

test('a page carries the server time of its answer as a utc instant the browser can read', function (): void {
	Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);

	$this->travelTo(Carbon::parse('2026-12-15 17:30:45', 'UTC'));

	$serverTime = $this->get(route('about'))->assertSuccessful()->inertiaProps('serverTime');

	expect($serverTime)->toBe('2026-12-15T17:30:45Z')
		->and(Carbon::parse($serverTime)->equalTo(now()))->toBeTrue();
});
