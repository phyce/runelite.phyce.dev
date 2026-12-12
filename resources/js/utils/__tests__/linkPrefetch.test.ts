import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installLinkPrefetch, restOnLink, TOUCH_PREFETCH_DELAY } from '@/utils/linkPrefetch';
import { PERIOD_CACHE_TAG } from '@/utils/prefetch';

const router = vi.hoisted(() => ({ prefetch: vi.fn(), on: vi.fn(), flushByCacheTags: vi.fn() }));

vi.mock('@inertiajs/vue3', () => ({
	router,
	config: { get: (key: string) => (key === 'prefetch.hoverDelay' ? 75 : undefined) },
}));

const ORIGIN = 'https://runelite.phyce.net';
const HOVER_DELAY = 75;

type Handler = (event: unknown) => void;

class FakeElement {
	anchor: FakeAnchor | null = null;

	closest(): FakeAnchor | null {
		return this.anchor;
	}
}

class FakeAnchor extends FakeElement {
	isConnected = true;
	href: string;

	constructor(href: string) {
		super();
		this.href = href;
		this.anchor = this;
	}

	getAttribute(name: string): string | null {
		return name === 'href' ? this.href : null;
	}

	hasAttribute(): boolean {
		return false;
	}
}

const documentListeners = new Map<string, { handler: Handler; options: unknown }>();
const routerListeners = new Map<string, Handler>();
let visitCount = 0;
let uninstall: VoidFunction;

function fire(type: string, event: Record<string, unknown>): void {
	documentListeners.get(type)?.handler(event);
}

function pointer(type: string, target: FakeElement, x: number, y: number): void {
	fire(type, { pointerType: 'mouse', target, relatedTarget: target, clientX: x, clientY: y, button: 0, altKey: false, ctrlKey: false, metaKey: false, shiftKey: false });
}

function moveOnto(target: FakeElement, x: number, y: number): void {
	pointer('pointerover', target, x, y);
	pointer('pointermove', target, x, y);
}

function touch(target: FakeElement): void {
	fire('touchstart', { target, touches: [{ clientX: 20, clientY: 20 }] });
}

function startVisit(url: string, prefetch = false): string {
	visitCount += 1;
	const id = `visit-${visitCount}`;
	routerListeners.get('start')?.({ detail: { visit: { id, prefetch, url: new URL(url, ORIGIN) } } });

	return id;
}

function finishVisit(id: string): void {
	routerListeners.get('finish')?.({ detail: { visit: { id } } });
}

function prefetchedHrefs(): string[] {
	return router.prefetch.mock.calls.map((call) => call[0]);
}

function sendPrefetch(index: number): { cancel: ReturnType<typeof vi.fn>; finish: () => void } {
	const options = router.prefetch.mock.calls[index][1];
	const token = { cancel: vi.fn() };

	options.onCancelToken(token);

	return { cancel: token.cancel, finish: () => options.onFinish() };
}

beforeEach(() => {
	vi.useFakeTimers();
	documentListeners.clear();
	routerListeners.clear();
	router.prefetch.mockReset();
	router.flushByCacheTags.mockReset();
	router.on.mockImplementation((type: string, handler: Handler) => {
		routerListeners.set(type, handler);

		return () => routerListeners.delete(type);
	});
	vi.stubGlobal('Element', FakeElement);
	vi.stubGlobal('HTMLAnchorElement', FakeAnchor);
	vi.stubGlobal('window', { location: { href: `${ORIGIN}/plugins/top` } });
	vi.stubGlobal('navigator', {});
	vi.stubGlobal('document', {
		addEventListener: (type: string, handler: Handler, options: unknown) => documentListeners.set(type, { handler, options }),
		removeEventListener: (type: string, handler: Handler) => {
			if (documentListeners.get(type)?.handler === handler) {
				documentListeners.delete(type);
			}
		},
	});
	uninstall = installLinkPrefetch();
});

afterEach(() => {
	uninstall();
	vi.useRealTimers();
	vi.unstubAllGlobals();
});

describe('installLinkPrefetch: hover needs a real movement of the pointer', () => {
	it('does not prefetch a link that the page scrolls under a pointer that has not moved, but a press still does', () => {
		const row = new FakeAnchor('/plugin/quest-helper');

		moveOnto(new FakeElement(), 400, 300);
		pointer('pointerover', row, 400, 300);
		pointer('pointermove', row, 400, 300);
		vi.advanceTimersByTime(1000);

		expect(router.prefetch).not.toHaveBeenCalled();

		pointer('pointerdown', row, 400, 300);

		expect(prefetchedHrefs()).toEqual(['/plugin/quest-helper']);
	});

	it('starts the usual wait on the first real movement after that, and prefetches the link once', () => {
		const row = new FakeAnchor('/plugin/quest-helper');

		moveOnto(new FakeElement(), 400, 300);
		pointer('pointerover', row, 400, 300);
		vi.advanceTimersByTime(500);
		pointer('pointermove', row, 403, 300);
		vi.advanceTimersByTime(HOVER_DELAY - 1);

		expect(router.prefetch).not.toHaveBeenCalled();

		vi.advanceTimersByTime(1);
		pointer('pointermove', row, 405, 301);
		vi.advanceTimersByTime(1000);

		expect(prefetchedHrefs()).toEqual(['/plugin/quest-helper']);
	});

	it('does not prefetch the link that a page change puts under a motionless pointer', () => {
		const clicked = new FakeAnchor('/plugin/quest-helper');
		const next = new FakeAnchor('/plugin/gpu');

		moveOnto(clicked, 400, 300);
		vi.advanceTimersByTime(HOVER_DELAY);
		pointer('pointerover', next, 400, 300);
		vi.advanceTimersByTime(1000);

		expect(prefetchedHrefs()).toEqual(['/plugin/quest-helper']);

		pointer('pointermove', next, 401, 300);
		vi.advanceTimersByTime(HOVER_DELAY);

		expect(prefetchedHrefs()).toEqual(['/plugin/quest-helper', '/plugin/gpu']);
	});
});

describe('installLinkPrefetch: data saver', () => {
	it('turns hover, press and finger prefetch off', () => {
		vi.stubGlobal('navigator', { connection: { saveData: true } });
		const row = new FakeAnchor('/plugin/quest-helper');

		moveOnto(row, 400, 300);
		vi.advanceTimersByTime(1000);
		pointer('pointerdown', row, 400, 300);
		pointer('pointerdown', new FakeAnchor('/plugins'), 400, 300);
		touch(row);
		vi.advanceTimersByTime(1000);

		expect(router.prefetch).not.toHaveBeenCalled();
	});
});

describe('installLinkPrefetch: a visit to an address with a query string', () => {
	it('cancels every prefetch in flight when it starts, not only those of period pages', () => {
		moveOnto(new FakeAnchor('/plugin/quest-helper'), 100, 100);
		vi.advanceTimersByTime(HOVER_DELAY);
		moveOnto(new FakeAnchor('/tags/growing'), 200, 100);
		vi.advanceTimersByTime(HOVER_DELAY);
		pointer('pointerdown', new FakeAnchor('/plugins'), 300, 100);

		expect(prefetchedHrefs()).toEqual(['/plugin/quest-helper', '/tags/growing', '/plugins']);

		const sent = [0, 1, 2].map(sendPrefetch);

		finishVisit(startVisit('/about'));
		startVisit('/developers/zoinkwiz', true);

		expect(sent.map((prefetch) => prefetch.cancel.mock.calls.length)).toEqual([0, 0, 0]);
		expect(router.flushByCacheTags).not.toHaveBeenCalled();

		startVisit('/tags/popular?period=week');

		expect(sent.map((prefetch) => prefetch.cancel.mock.calls.length)).toEqual([1, 1, 1]);
	});

	it('starts no prefetch until it has finished, a waiting link does not fire late, then drops the period tag', () => {
		const row = new FakeAnchor('/plugin/quest-helper');
		const other = new FakeAnchor('/plugin/gpu');

		moveOnto(row, 100, 100);
		vi.advanceTimersByTime(HOVER_DELAY - 30);
		touch(other);
		const visit = startVisit('/plugins/top/absolute?period=7d');
		vi.advanceTimersByTime(1000);
		moveOnto(other, 200, 200);
		vi.advanceTimersByTime(1000);
		pointer('pointerdown', other, 200, 200);
		touch(other);
		vi.advanceTimersByTime(TOUCH_PREFETCH_DELAY + 1000);

		expect(router.prefetch).not.toHaveBeenCalled();
		expect(router.flushByCacheTags).not.toHaveBeenCalled();

		finishVisit(visit);
		vi.advanceTimersByTime(1000);

		expect(router.flushByCacheTags).toHaveBeenCalledExactlyOnceWith([PERIOD_CACHE_TAG]);
		expect(router.prefetch).not.toHaveBeenCalled();

		pointer('pointermove', other, 201, 200);
		vi.advanceTimersByTime(HOVER_DELAY);

		expect(prefetchedHrefs()).toEqual(['/plugin/gpu']);
	});

	it('drops the token of each prefetch when its request ends', () => {
		pointer('pointerdown', new FakeAnchor('/plugin/quest-helper'), 100, 100);
		const finished = sendPrefetch(0);

		finished.finish();
		startVisit('/tags/popular?period=week');

		expect(finished.cancel).not.toHaveBeenCalled();
	});
});

describe('restOnLink: a link highlighted without the pointer', () => {
	it('prefetches it after the hover wait with the cache tags a hover uses', () => {
		restOnLink(new FakeAnchor('/plugin/quest-helper') as unknown as HTMLAnchorElement);
		vi.advanceTimersByTime(HOVER_DELAY - 1);

		expect(router.prefetch).not.toHaveBeenCalled();

		vi.advanceTimersByTime(1);

		expect(prefetchedHrefs()).toEqual(['/plugin/quest-helper']);

		const hovered = new FakeAnchor('/plugin/gpu');

		moveOnto(hovered, 400, 300);
		vi.advanceTimersByTime(HOVER_DELAY);

		expect(router.prefetch.mock.calls[0][2]).toEqual(router.prefetch.mock.calls[1][2]);
	});

	it('prefetches only the link where the highlight comes to rest', () => {
		restOnLink(new FakeAnchor('/plugin/quest-helper') as unknown as HTMLAnchorElement);
		vi.advanceTimersByTime(HOVER_DELAY - 30);
		restOnLink(new FakeAnchor('/plugin/gpu') as unknown as HTMLAnchorElement);
		vi.advanceTimersByTime(HOVER_DELAY - 30);
		restOnLink(new FakeAnchor('/plugin/117-hd') as unknown as HTMLAnchorElement);
		vi.advanceTimersByTime(1000);

		expect(prefetchedHrefs()).toEqual(['/plugin/117-hd']);
	});

	it('prefetches nothing when the highlight is cleared before the wait ends', () => {
		restOnLink(new FakeAnchor('/plugin/quest-helper') as unknown as HTMLAnchorElement);
		vi.advanceTimersByTime(HOVER_DELAY - 1);
		restOnLink(null);
		vi.advanceTimersByTime(1000);

		expect(router.prefetch).not.toHaveBeenCalled();
	});

	it('waits for a visit to an address with a query string like a hover does', () => {
		restOnLink(new FakeAnchor('/plugin/quest-helper') as unknown as HTMLAnchorElement);
		startVisit('/plugins/top/absolute?period=7d');
		vi.advanceTimersByTime(1000);
		restOnLink(new FakeAnchor('/plugin/gpu') as unknown as HTMLAnchorElement);
		vi.advanceTimersByTime(1000);

		expect(router.prefetch).not.toHaveBeenCalled();
	});

	it('prefetches nothing with the data saver on or once the prefetch is removed', () => {
		vi.stubGlobal('navigator', { connection: { saveData: true } });
		restOnLink(new FakeAnchor('/plugin/quest-helper') as unknown as HTMLAnchorElement);
		vi.advanceTimersByTime(1000);
		vi.stubGlobal('navigator', {});
		restOnLink(new FakeAnchor('/plugin/gpu') as unknown as HTMLAnchorElement);
		uninstall();
		vi.advanceTimersByTime(1000);
		restOnLink(new FakeAnchor('/plugin/117-hd') as unknown as HTMLAnchorElement);
		vi.advanceTimersByTime(1000);

		expect(router.prefetch).not.toHaveBeenCalled();
	});
});

describe('installLinkPrefetch: listeners', () => {
	it('listens to pointermove passively and removes every listener it added', () => {
		expect(documentListeners.get('pointermove')?.options).toEqual({ passive: true });
		expect([...documentListeners.keys()].sort()).toEqual(['pointerdown', 'pointermove', 'pointerout', 'pointerover', 'touchcancel', 'touchend', 'touchmove', 'touchstart']);
		expect([...routerListeners.keys()].sort()).toEqual(['finish', 'start']);

		uninstall();

		expect(documentListeners.size).toBe(0);
		expect(routerListeners.size).toBe(0);
	});
});
