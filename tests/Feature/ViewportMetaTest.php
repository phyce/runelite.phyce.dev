<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ViewportMetaTest extends TestCase
{
	public function test_the_viewport_meta_lets_the_layout_reach_into_the_phone_safe_areas(): void
	{
		Http::fake(['*' => Http::response(['success' => true, 'data' => []])]);

		$document = new DOMDocument;
		$document->loadHTML($this->get('/about')->assertSuccessful()->getContent(), LIBXML_NOERROR);
		$head = new DOMXPath($document);

		$this->assertSame(1, $head->query('//meta[@name="viewport"]')->length);
		$this->assertSame(
			'width=device-width, initial-scale=1, viewport-fit=cover',
			$head->evaluate('string(//meta[@name="viewport"]/@content)'),
		);
	}
}
