<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectIndexPhpAddresses
{
	public function handle(Request $request, Closure $next): Response
	{
		if ($request->getBaseUrl() === '') {
			return $next($request);
		}

		$target = $request->getSchemeAndHttpHost().'/'.ltrim($request->getPathInfo(), '/');
		$queryString = (string) $request->server->get('QUERY_STRING', '');

		return redirect()->away($queryString === '' ? $target : "{$target}?{$queryString}", 301);
	}
}
