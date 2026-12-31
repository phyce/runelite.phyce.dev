<?php

use App\Services\SeasonalLinks;

function withoutSeasonalLinks(): void
{
	app()->instance(SeasonalLinks::class, new SeasonalLinks([]));
}
