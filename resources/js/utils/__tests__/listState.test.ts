import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { deferWrites, readListState, restoresOnFirstPage, sameListState, windowScrollChanged } from '@/utils/listState';
import type { ListState } from '@/utils/listState';

vi.mock('@inertiajs/vue3', () => ({ router: {}, usePage: () => ({}) }));

type Sort = { sortField: 'name' | 'installs' | 'updated'; sortDirection: 'asc' | 'desc'; searchInput: string };

const defaults: Sort = { sortField: 'installs', sortDirection: 'desc', searchInput: '' };
const choices = { sortField: ['name', 'installs', 'updated'], sortDirection: ['asc', 'desc'] } as const;

const fakeTimers = {
	set: (callback: () => void, delay: number) => setTimeout(callback, delay),
	clear: (handle: unknown) => clearTimeout(handle as ReturnType<typeof setTimeout>),
};

describe('readListState', () => {
	it('finds nothing remembered when the entry holds no object', () => {
		expect(readListState(undefined, defaults, choices)).toBeNull();
		expect(readListState(null, defaults, choices)).toBeNull();
		expect(readListState('name:asc', defaults, choices)).toBeNull();
		expect(readListState(['name', 'asc'], defaults, choices)).toBeNull();
	});

	it('takes every remembered value that fits', () => {
		expect(readListState({ sortField: 'name', sortDirection: 'asc', searchInput: 'quest' }, defaults, choices)).toEqual({
			sortField: 'name',
			sortDirection: 'asc',
			searchInput: 'quest',
		});
	});

	it('keeps the default for a value that is missing, of another type or not one of the choices', () => {
		expect(readListState({ sortField: 'author', sortDirection: 1, extra: 'x' }, defaults, choices)).toEqual(defaults);
		expect(readListState({ sortDirection: 'asc' }, defaults, choices)).toEqual({ ...defaults, sortDirection: 'asc' });
	});

	it('accepts any text for a value without choices, including an empty one', () => {
		expect(readListState({ searchInput: ' Zoinkwiz ' }, defaults, choices)?.searchInput).toBe(' Zoinkwiz ');
		expect(readListState({ ...defaults, searchInput: '' }, { ...defaults, searchInput: 'x' })?.searchInput).toBe('');
	});

	it('never hands back the defaults object itself', () => {
		const state = readListState({}, defaults, choices);

		expect(state).toEqual(defaults);
		expect(state).not.toBe(defaults);
	});
});

describe('sameListState', () => {
	it('compares every value', () => {
		expect(sameListState(defaults, { ...defaults })).toBe(true);
		expect(sameListState(defaults, { ...defaults, searchInput: 'a' })).toBe(false);
		expect(sameListState<ListState>({ first: 'x' }, { first: 'x', second: 'y' })).toBe(false);
	});
});

describe('windowScrollChanged', () => {
	it('treats an entry without a saved position as the top of the page', () => {
		expect(windowScrollChanged(undefined, { top: 0, left: 0 })).toBe(false);
		expect(windowScrollChanged(null, { top: 1200, left: 0 })).toBe(true);
	});

	it('compares both offsets with the saved position', () => {
		expect(windowScrollChanged({ top: 1200, left: 0 }, { top: 1200, left: 0 })).toBe(false);
		expect(windowScrollChanged({ top: 0, left: 0 }, { top: 1200, left: 0 })).toBe(true);
		expect(windowScrollChanged({ top: 1200, left: 0 }, { top: 1200, left: 30 })).toBe(true);
	});
});

describe('restoresOnFirstPage', () => {
	it('restores on a document loaded by Back or Forward only', () => {
		expect(restoresOnFirstPage('back_forward')).toBe(true);
		expect(restoresOnFirstPage('navigate')).toBe(false);
		expect(restoresOnFirstPage('reload')).toBe(false);
		expect(restoresOnFirstPage(undefined)).toBe(false);
	});
});

describe('deferWrites', () => {
	beforeEach(() => {
		vi.useFakeTimers();
	});

	afterEach(() => {
		vi.useRealTimers();
	});

	it('writes once, after the delay, and only the latest of a burst', () => {
		const writes: string[] = [];
		const writer = deferWrites(500, fakeTimers);

		writer.schedule(() => writes.push('q'));
		vi.advanceTimersByTime(300);
		writer.schedule(() => writes.push('qu'));
		vi.advanceTimersByTime(499);

		expect(writes).toEqual([]);
		expect(writer.pending()).toBe(true);

		vi.advanceTimersByTime(1);

		expect(writes).toEqual(['qu']);
		expect(writer.pending()).toBe(false);
	});

	it('writes at once on flush and not again when the delay ends', () => {
		const write = vi.fn();
		const writer = deferWrites(500, fakeTimers);

		writer.schedule(write);
		writer.flush();
		vi.advanceTimersByTime(1000);

		expect(write).toHaveBeenCalledTimes(1);
		expect(writer.pending()).toBe(false);
	});

	it('drops a pending write on cancel', () => {
		const write = vi.fn();
		const writer = deferWrites(500, fakeTimers);

		writer.schedule(write);
		writer.cancel();
		writer.flush();
		vi.advanceTimersByTime(1000);

		expect(write).not.toHaveBeenCalled();
	});

	it('does nothing on flush when no write waits', () => {
		const writer = deferWrites(500, fakeTimers);

		expect(() => writer.flush()).not.toThrow();
		expect(writer.pending()).toBe(false);
	});
});
