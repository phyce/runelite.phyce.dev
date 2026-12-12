<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PermanentRedirectController extends Controller
{
	public function __invoke(Request $request, string $destination): RedirectResponse
	{
		$target = route($destination);
		$queryString = (string) $request->server->get('QUERY_STRING', '');

		return redirect()->to($queryString === '' ? $target : "{$target}?{$queryString}", 301);
	}
}
