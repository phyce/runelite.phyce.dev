<?php

return [
	'unlocked' => env('APP_ENV') !== 'testing' && (bool) env('REWIND_UNLOCKED', false),
	'first_year' => 2024,
];
