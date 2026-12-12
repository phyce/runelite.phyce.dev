<?php

return [
	'enabled' => env('EDGE_CACHE_ENABLED', true),

	'drop_empty_cookies' => env('EDGE_CACHE_DROP_EMPTY_COOKIES', false),

	'max_age' => [
		'default' => 3600,
		'routes' => [
			'plugin.show' => 86400,
			'tag.show' => 86400,
			'developers.show' => 86400,
			'og.image' => 86400,
			'sitemap' => 3600,
		],
	],

	'stale_while_revalidate' => 86400,

	'stale_if_error' => 604800,
];
