import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { Plugin } from '@/types';
import type * as PluginList from '@/utils/pluginList';

type PluginListModule = typeof PluginList;

const API = 'https://api.example.test';

function plugin(name: string): Plugin {
	return {
		id: name.length,
		name,
		git_repo: '',
		display: name,
		author: 'Someone',
		support: '',
		description: '',
		tags: '',
		warning: '',
		created_on: '',
		updated_on: '',
		all_time_high: 0,
		current_installs: 0,
	};
}

function answer(body: unknown, succeeded = true): Response {
	return { ok: succeeded, json: () => Promise.resolve(body) } as Response;
}

async function freshModule(): Promise<PluginListModule> {
	vi.resetModules();

	return import('@/utils/pluginList');
}

let fetchMock: ReturnType<typeof vi.fn>;

beforeEach(() => {
	vi.useFakeTimers();
	vi.setSystemTime(new Date('2026-11-21T12:00:00Z'));
	fetchMock = vi.fn();
	vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
	vi.useRealTimers();
	vi.unstubAllGlobals();
});

describe('parsePluginList', () => {
	it('reads the plugins out of a successful envelope', async () => {
		const { parsePluginList } = await freshModule();

		expect(parsePluginList({ success: true, data: [plugin('a')] })).toEqual([plugin('a')]);
	});

	it('refuses anything that is not a successful envelope holding a list', async () => {
		const { parsePluginList } = await freshModule();

		for (const payload of [null, 'x', [], { success: false, data: [] }, { success: true, data: {} }, { data: [] }]) {
			expect(parsePluginList(payload)).toBeNull();
		}
	});
});

describe('loadPluginList', () => {
	it('holds nothing until something asks for the list', async () => {
		const { heldPluginList, pluginListIsFresh } = await freshModule();

		expect(heldPluginList()).toBeNull();
		expect(pluginListIsFresh()).toBe(false);
		expect(fetchMock).not.toHaveBeenCalled();
	});

	it('fetches the public list once and serves every later call from memory', async () => {
		const { heldPluginList, loadPluginList } = await freshModule();

		fetchMock.mockResolvedValue(answer({ success: true, data: [plugin('a'), plugin('b')] }));

		const [first, second] = await Promise.all([loadPluginList(API), loadPluginList(API)]);

		vi.setSystemTime(new Date('2026-11-21T12:59:00Z'));
		const later = await loadPluginList(API);

		expect(fetchMock).toHaveBeenCalledTimes(1);
		expect(fetchMock).toHaveBeenCalledWith(`${API}/plugins`);
		expect(first?.map((plugin) => plugin.name)).toEqual(['a', 'b']);
		expect(second).toBe(first);
		expect(later).toBe(first);
		expect(heldPluginList()).toBe(first);
	});

	it('fetches again once the copy is an hour old and keeps serving the old copy meanwhile', async () => {
		const { heldPluginList, loadPluginList, pluginListIsFresh } = await freshModule();

		fetchMock.mockResolvedValueOnce(answer({ success: true, data: [plugin('old')] }));
		const old = await loadPluginList(API);

		vi.setSystemTime(new Date('2026-11-21T13:00:00Z'));
		expect(pluginListIsFresh()).toBe(false);

		let release: (value: Response) => void = () => {};
		fetchMock.mockReturnValueOnce(new Promise<Response>((resolve) => (release = resolve)));
		const refresh = loadPluginList(API);

		expect(heldPluginList()).toBe(old);

		release(answer({ success: true, data: [plugin('new')] }));
		const fresh = await refresh;

		expect(fetchMock).toHaveBeenCalledTimes(2);
		expect(fresh?.map((plugin) => plugin.name)).toEqual(['new']);
		expect(heldPluginList()).toBe(fresh);
		expect(pluginListIsFresh()).toBe(true);
	});

	it('answers null when the request fails and tries again on the next call', async () => {
		const { heldPluginList, loadPluginList } = await freshModule();

		fetchMock.mockRejectedValueOnce(new TypeError('blocked'));
		expect(await loadPluginList(API)).toBeNull();

		fetchMock.mockResolvedValueOnce(answer({}, false));
		expect(await loadPluginList(API)).toBeNull();
		expect(heldPluginList()).toBeNull();

		fetchMock.mockResolvedValueOnce(answer({ success: true, data: [plugin('a')] }));
		expect((await loadPluginList(API))?.map((plugin) => plugin.name)).toEqual(['a']);
		expect(fetchMock).toHaveBeenCalledTimes(3);
	});

	it('keeps the old copy when a refresh fails', async () => {
		const { heldPluginList, loadPluginList } = await freshModule();

		fetchMock.mockResolvedValueOnce(answer({ success: true, data: [plugin('old')] }));
		const old = await loadPluginList(API);

		vi.setSystemTime(new Date('2026-11-21T14:00:00Z'));
		fetchMock.mockRejectedValueOnce(new TypeError('blocked'));

		expect(await loadPluginList(API)).toBeNull();
		expect(heldPluginList()).toBe(old);
	});

	it('never fetches when the page already handed over its rows', async () => {
		const { heldPluginList, holdPluginList, loadPluginList } = await freshModule();
		const rows = [plugin('row')];

		holdPluginList(rows);

		expect(await loadPluginList(API)).toBe(rows);
		expect(heldPluginList()).toBe(rows);
		expect(fetchMock).not.toHaveBeenCalled();
	});
});
