import type { Plugin } from '@/types';

export const PLUGIN_LIST_LIFETIME_MILLISECONDS = 60 * 60 * 1000;

interface HeldPluginList {
	plugins: Plugin[];
	heldAt: number;
}

let held: HeldPluginList | null = null;
let request: Promise<Plugin[] | null> | null = null;

export function parsePluginList(payload: unknown): Plugin[] | null {
	if (typeof payload !== 'object' || payload === null) {
		return null;
	}

	const { success, data } = payload as { success?: unknown; data?: unknown };

	return success === true && Array.isArray(data) ? (data as Plugin[]) : null;
}

export function holdPluginList(plugins: Plugin[], now: number = Date.now()): void {
	held = { plugins, heldAt: now };
}

export function heldPluginList(): Plugin[] | null {
	return held?.plugins ?? null;
}

export function pluginListIsFresh(now: number = Date.now()): boolean {
	return held !== null && now - held.heldAt < PLUGIN_LIST_LIFETIME_MILLISECONDS;
}

export function loadPluginList(apiUrl: string): Promise<Plugin[] | null> {
	if (held !== null && pluginListIsFresh()) {
		return Promise.resolve(held.plugins);
	}

	if (!request) {
		request = fetch(`${apiUrl}/plugins`)
			.then((response) => (response.ok ? response.json() : null))
			.then((payload) => parsePluginList(payload))
			.catch(() => null)
			.then((plugins) => {
				request = null;

				if (plugins !== null) {
					holdPluginList(plugins);
				}

				return plugins;
			});
	}

	return request;
}
