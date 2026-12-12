<?php

namespace App\Services;

use Artesaos\SEOTools\JsonLd;

class ScriptSafeJsonLd extends JsonLd
{
	private const ENCODING = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;

	public function generate(mixed $minify = false): string
	{
		$generated = array_merge(['@context' => 'https://schema.org'], $this->convertToArray());

		return '<script type="application/ld+json">'.json_encode($generated, self::ENCODING).'</script>';
	}
}
