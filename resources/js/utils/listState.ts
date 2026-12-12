import { router, usePage } from '@inertiajs/vue3';
import { getCurrentInstance, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { Ref } from 'vue';

export const LIST_STATE_WRITE_DELAY_MILLISECONDS = 500;

export type ListState = Record<string, string>;

export type ListStateChoices<State extends ListState> = { [Key in keyof State]?: readonly State[Key][] };

export type ListStateRefs<State extends ListState> = { [Key in keyof State]: Ref<State[Key]> };

export interface WindowScroll {
	top: number;
	left: number;
}

export interface DeferredWrite {
	schedule(write: () => void): void;
	flush(): void;
	cancel(): void;
	pending(): boolean;
}

interface Timers {
	set(callback: () => void, delay: number): unknown;
	clear(handle: unknown): void;
}

interface FrameTimer {
	frame: number;
	timeout: number;
}

const afterNextFrame: Timers = {
	set(callback, delay) {
		const handle: FrameTimer = { frame: 0, timeout: 0 };

		handle.frame = window.requestAnimationFrame(() => {
			handle.frame = 0;
			handle.timeout = window.setTimeout(callback, delay);
		});

		return handle;
	},
	clear(handle) {
		const { frame, timeout } = handle as FrameTimer;

		window.cancelAnimationFrame(frame);
		window.clearTimeout(timeout);
	},
};

export function readListState<State extends ListState>(value: unknown, defaults: State, choices: ListStateChoices<State> = {}): State | null {
	if (typeof value !== 'object' || value === null || Array.isArray(value)) {
		return null;
	}

	const stored = value as Record<string, unknown>;
	const state: State = { ...defaults };

	for (const name of Object.keys(defaults) as (keyof State & string)[]) {
		const candidate = stored[name];
		const allowed = choices[name];

		if (typeof candidate === 'string' && (allowed === undefined || allowed.includes(candidate as State[typeof name]))) {
			state[name] = candidate as State[typeof name];
		}
	}

	return state;
}

export function sameListState<State extends ListState>(first: State, second: State): boolean {
	const names = Object.keys(first);

	return names.length === Object.keys(second).length && names.every((name) => first[name] === second[name]);
}

export function windowScrollChanged(saved: unknown, current: WindowScroll): boolean {
	if (typeof saved !== 'object' || saved === null) {
		return current.top !== 0 || current.left !== 0;
	}

	const { top, left } = saved as Partial<WindowScroll>;

	return top !== current.top || left !== current.left;
}

export function deferWrites(delay: number, timers: Timers = afterNextFrame): DeferredWrite {
	let handle: unknown = null;
	let waiting: (() => void) | null = null;

	function cancel(): void {
		if (handle !== null) {
			timers.clear(handle);
		}

		handle = null;
		waiting = null;
	}

	function flush(): void {
		const write = waiting;

		cancel();
		write?.();
	}

	return {
		schedule(write: () => void): void {
			cancel();
			waiting = write;
			handle = timers.set(flush, delay);
		},
		flush,
		cancel,
		pending: () => waiting !== null,
	};
}

function keepWindowScroll(): void {
	const entry = window.history.state;

	if (typeof entry !== 'object' || entry === null || !entry.page) {
		return;
	}

	const current: WindowScroll = { top: window.scrollY, left: window.scrollX };

	if (windowScrollChanged(entry.documentScrollPosition, current)) {
		window.history.replaceState({ ...entry, documentScrollPosition: current }, '');
	}
}

export function restoresOnFirstPage(navigationType: string | undefined): boolean {
	return navigationType === 'back_forward';
}

function documentNavigationType(): string | undefined {
	return (window.performance?.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined)?.type;
}

export function useListState<State extends ListState>(key: string, defaults: State, choices: ListStateChoices<State> = {}): ListStateRefs<State> {
	const names = Object.keys(defaults) as (keyof State & string)[];
	const refs = Object.fromEntries(names.map((name) => [name, ref(defaults[name])])) as unknown as ListStateRefs<State>;

	if (typeof window === 'undefined') {
		return refs;
	}

	const firstPage = getCurrentInstance()?.root.isMounted === false;
	const writer = deferWrites(LIST_STATE_WRITE_DELAY_MILLISECONDS);

	let written: State = { ...defaults };
	let mounted = false;
	let stopBefore: VoidFunction | null = null;

	function current(): State {
		const snapshot = { ...defaults };

		for (const name of names) {
			snapshot[name] = refs[name].value;
		}

		return snapshot;
	}

	function apply(remembered: State | null): void {
		if (remembered === null) {
			return;
		}

		written = remembered;

		for (const name of names) {
			refs[name].value = remembered[name];
		}
	}

	function write(): void {
		const snapshot = current();

		if (sameListState(snapshot, written)) {
			return;
		}

		written = snapshot;
		router.remember(snapshot, key);
	}

	if (!firstPage) {
		apply(readListState(usePage().rememberedState?.[key], defaults, choices));
	}

	watch(
		names.map((name) => refs[name]),
		() => writer.schedule(write),
	);

	onMounted(() => {
		mounted = true;

		if (firstPage && restoresOnFirstPage(documentNavigationType())) {
			router
				.decryptHistory()
				.then(() => {
					if (mounted && sameListState(current(), written)) {
						apply(readListState(router.restore(key), defaults, choices));
					}
				})
				.catch(() => undefined);
		}

		stopBefore = router.on('before', (event) => {
			if (event.detail.visit.prefetch) {
				return;
			}

			writer.flush();
			keepWindowScroll();
		});
		window.addEventListener('popstate', writer.cancel);
		window.addEventListener('pagehide', writer.flush);
	});

	onBeforeUnmount(() => {
		mounted = false;
		writer.cancel();
		stopBefore?.();
		stopBefore = null;
		window.removeEventListener('popstate', writer.cancel);
		window.removeEventListener('pagehide', writer.flush);
	});

	return refs;
}
