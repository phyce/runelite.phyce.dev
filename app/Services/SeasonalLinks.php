<?php

namespace App\Services;

use Illuminate\Container\Attributes\Tag;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

class SeasonalLinks implements ProvidesInertiaProperties
{
	public const SOURCES = 'seasonal-links.sources';

	public function __construct(#[Tag(self::SOURCES)] private iterable $sources) {}

	public function toInertiaProperties(RenderContext $context): iterable
	{
		$links = [];

		foreach ($this->sources as $source) {
			$link = $source->handle();

			if ($link !== null) {
				$links[] = $link;
			}
		}

		return $links === [] ? [] : ['seasonalLinks' => $links];
	}
}
