<?php

namespace App\Http\Controllers;

use App\Actions\GenerateSitemap;
use App\Exceptions\RuneliteApiUnavailableException;
use App\Services\RuneliteApiService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
	public function __construct(private RuneliteApiService $runeliteApi) {}

	public function __invoke(): Response
	{
		$xml = Cache::remember('sitemap.xml', now()->addHour(), function (): string {
			$plugins = $this->runeliteApi->getPlugins();

			if ($plugins === []) {
				throw new RuneliteApiUnavailableException('plugins', 'the plugin list came back empty');
			}

			return app(GenerateSitemap::class)->handle($plugins);
		});

		return response($xml, 200, ['Content-Type' => 'application/xml']);
	}
}
