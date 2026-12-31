import { afterEach, beforeEach, expect, test, vi } from 'vitest';

function openTab(storage: Pick<Storage, 'getItem' | 'setItem'>): void {
	vi.stubGlobal('window', { sessionStorage: storage });
}

function workingStorage(): Pick<Storage, 'getItem' | 'setItem'> {
	const values = new Map<string, string>();

	return {
		getItem: (key) => values.get(key) ?? null,
		setItem: (key, value) => {
			values.set(key, value);
		},
	};
}

async function loadPage(): Promise<() => boolean> {
	vi.resetModules();

	return (await import('@/utils/seasonalShine')).takeSeasonalShine;
}

beforeEach(() => {
	openTab(workingStorage());
});

afterEach(() => {
	vi.unstubAllGlobals();
});

test('the shine is given once on a page and not again after a reload in the same tab', async () => {
	const take = await loadPage();

	expect([take(), take()]).toEqual([true, false]);

	const takeAfterReload = await loadPage();

	expect(takeAfterReload()).toBe(false);
});

test('a new visit gets its own shine', async () => {
	(await loadPage())();
	openTab(workingStorage());

	expect((await loadPage())()).toBe(true);
});

test('a browser that blocks storage still gets one shine per page load', async () => {
	const blocked = () => {
		throw new Error('blocked');
	};

	openTab({ getItem: blocked, setItem: blocked });

	const take = await loadPage();

	expect([take(), take()]).toEqual([true, false]);
});
