<?php

namespace App\Http\Controllers;

use App\Actions\BuildInstallsFile;
use App\Services\RuneliteApiService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PluginInstallsController extends Controller
{
	public function __construct(
		private RuneliteApiService $runeliteApi,
		private BuildInstallsFile $installsFile,
	) {}

	public function __invoke(Request $request, string $name, string $range): Response
	{
		if (! $this->installsFile->isRange($range)) {
			abort(404);
		}

		$plugin = $this->runeliteApi->getPlugin($name, []);

		if ($plugin === null || ! empty($plugin['renamed_to'])) {
			abort(404);
		}

		$pluginName = is_string($plugin['name'] ?? null) ? $plugin['name'] : $name;
		$daily = $this->runeliteApi->getPluginDaily($pluginName);

		if ($daily === null) {
			abort(404);
		}

		$display = $plugin['display'] ?? null;
		$file = $this->installsFile->handle(
			$pluginName,
			is_string($display) && $display !== '' ? $display : $pluginName,
			$daily,
			$range,
		);

		return response($file['text'], 200, [
			'Content-Type' => 'application/octet-stream',
			'Content-Disposition' => 'attachment; filename="'.$file['fileName'].'"',
			'Content-Length' => (string) strlen($file['text']),
			'X-Content-Type-Options' => 'nosniff',
			'X-Robots-Tag' => 'noindex',
		]);
	}
}
