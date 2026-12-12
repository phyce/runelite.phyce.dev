import type { CancelToken } from '@inertiajs/core';
import { config, router } from '@inertiajs/vue3';
import { warmPageAt } from '@/utils/instantVisit';
import { PERIOD_CACHE_TAG, prefetchCacheTags, prefetchMode } from '@/utils/prefetch';
import type { PrefetchMode } from '@/utils/prefetch';

export const TOUCH_PREFETCH_DELAY = 60;
export const TOUCH_SLOP = 10;

const LISTENER_OPTIONS: AddEventListenerOptions = { passive: true };

let restOn: ((anchor: HTMLAnchorElement | null) => void) | null = null;

export function restOnLink(anchor: HTMLAnchorElement | null): void {
	restOn?.(anchor);
}

function anchorOf(target: EventTarget | null): HTMLAnchorElement | null {
	const anchor = target instanceof Element ? target.closest('a[href]') : null;

	return anchor instanceof HTMLAnchorElement ? anchor : null;
}

function modeOf(anchor: HTMLAnchorElement): PrefetchMode {
	return prefetchMode(
		{ href: anchor.getAttribute('href') ?? '', target: anchor.getAttribute('target'), download: anchor.hasAttribute('download') },
		window.location.href,
	);
}

function savesData(): boolean {
	return (navigator as Navigator & { connection?: { saveData?: boolean } }).connection?.saveData === true;
}

function isPlainPress(event: PointerEvent): boolean {
	return event.button === 0 && !event.altKey && !event.ctrlKey && !event.metaKey && !event.shiftKey;
}

export function installLinkPrefetch(): VoidFunction {
	const prefetches = new Set<CancelToken>();
	const queryVisits = new Set<string>();
	let hovered: HTMLAnchorElement | null = null;
	let waiting: HTMLAnchorElement | null = null;
	let lastMoveX = Number.NaN;
	let lastMoveY = Number.NaN;
	let hoverTimer: ReturnType<typeof setTimeout> | undefined;
	let restTimer: ReturnType<typeof setTimeout> | undefined;
	let touchTimer: ReturnType<typeof setTimeout> | undefined;
	let touchOrigin: { x: number; y: number } | null = null;

	const mayPrefetch = (): boolean => queryVisits.size === 0 && !savesData();

	const prefetchLink = (anchor: HTMLAnchorElement): void => {
		if (!mayPrefetch() || !anchor.isConnected || modeOf(anchor) === 'none') {
			return;
		}

		const href = anchor.getAttribute('href') ?? '';
		let token: CancelToken | null = null;

		router.prefetch(
			href,
			{
				onCancelToken: (cancelToken: CancelToken) => {
					token = cancelToken;
					prefetches.add(cancelToken);
				},
				onFinish: () => {
					if (token !== null) {
						prefetches.delete(token);
					}
				},
			},
			{ cacheTags: prefetchCacheTags(href, window.location.href) },
		);
		warmPageAt(href, window.location.href);
	};

	const stopHoverTimer = (): void => {
		clearTimeout(hoverTimer);
		hoverTimer = undefined;
	};

	const stopTouch = (): void => {
		clearTimeout(touchTimer);
		touchTimer = undefined;
		touchOrigin = null;
	};

	const stopRestTimer = (): void => {
		clearTimeout(restTimer);
		restTimer = undefined;
	};

	const rest = (anchor: HTMLAnchorElement | null): void => {
		stopRestTimer();

		if (anchor === null || !mayPrefetch() || modeOf(anchor) !== 'hover') {
			return;
		}

		restTimer = setTimeout(() => {
			restTimer = undefined;
			prefetchLink(anchor);
		}, config.get('prefetch.hoverDelay'));
	};

	restOn = rest;

	const onPointerOver = (event: PointerEvent): void => {
		if (event.pointerType !== 'mouse') {
			return;
		}

		const anchor = anchorOf(event.target);

		if (anchor === hovered) {
			return;
		}

		stopHoverTimer();
		hovered = anchor;
		waiting = anchor !== null && modeOf(anchor) === 'hover' ? anchor : null;
	};

	const onPointerMove = (event: PointerEvent): void => {
		if (event.pointerType !== 'mouse') {
			return;
		}

		const moved = event.clientX !== lastMoveX || event.clientY !== lastMoveY;

		lastMoveX = event.clientX;
		lastMoveY = event.clientY;

		if (waiting === null || !moved || !mayPrefetch()) {
			return;
		}

		const anchor = waiting;

		waiting = null;
		hoverTimer = setTimeout(() => {
			hoverTimer = undefined;
			prefetchLink(anchor);
		}, config.get('prefetch.hoverDelay'));
	};

	const onPointerOut = (event: PointerEvent): void => {
		if (event.pointerType === 'mouse' && event.relatedTarget === null) {
			stopHoverTimer();
			hovered = null;
			waiting = null;
		}
	};

	const onPointerDown = (event: PointerEvent): void => {
		if (event.pointerType !== 'mouse' || !mayPrefetch()) {
			return;
		}

		stopHoverTimer();
		waiting = null;

		const anchor = anchorOf(event.target);

		if (anchor !== null && isPlainPress(event)) {
			prefetchLink(anchor);
		}
	};

	const onTouchStart = (event: TouchEvent): void => {
		stopTouch();

		if (event.touches.length !== 1 || !mayPrefetch()) {
			return;
		}

		const anchor = anchorOf(event.target);

		if (anchor === null || modeOf(anchor) !== 'hover') {
			return;
		}

		touchOrigin = { x: event.touches[0].clientX, y: event.touches[0].clientY };
		touchTimer = setTimeout(() => {
			touchTimer = undefined;
			touchOrigin = null;
			prefetchLink(anchor);
		}, TOUCH_PREFETCH_DELAY);
	};

	const onTouchMove = (event: TouchEvent): void => {
		if (touchOrigin === null) {
			return;
		}

		const touch = event.touches[0];

		if (event.touches.length !== 1 || Math.hypot(touch.clientX - touchOrigin.x, touch.clientY - touchOrigin.y) > TOUCH_SLOP) {
			stopTouch();
		}
	};

	const stopStartWatch = router.on('start', (event) => {
		const { visit } = event.detail;

		if (visit.prefetch || visit.url.search === '') {
			return;
		}

		queryVisits.add(visit.id);
		stopHoverTimer();
		stopRestTimer();
		stopTouch();
		waiting = hovered !== null && modeOf(hovered) === 'hover' ? hovered : null;

		const inFlight = [...prefetches];

		prefetches.clear();
		inFlight.forEach((token) => token.cancel());
	});

	const stopFinishWatch = router.on('finish', (event) => {
		if (queryVisits.delete(event.detail.visit.id)) {
			router.flushByCacheTags([PERIOD_CACHE_TAG]);
		}
	});

	document.addEventListener('pointerover', onPointerOver, LISTENER_OPTIONS);
	document.addEventListener('pointermove', onPointerMove, LISTENER_OPTIONS);
	document.addEventListener('pointerout', onPointerOut, LISTENER_OPTIONS);
	document.addEventListener('pointerdown', onPointerDown, LISTENER_OPTIONS);
	document.addEventListener('touchstart', onTouchStart, LISTENER_OPTIONS);
	document.addEventListener('touchmove', onTouchMove, LISTENER_OPTIONS);
	document.addEventListener('touchend', stopTouch, LISTENER_OPTIONS);
	document.addEventListener('touchcancel', stopTouch, LISTENER_OPTIONS);

	return () => {
		document.removeEventListener('pointerover', onPointerOver);
		document.removeEventListener('pointermove', onPointerMove);
		document.removeEventListener('pointerout', onPointerOut);
		document.removeEventListener('pointerdown', onPointerDown);
		document.removeEventListener('touchstart', onTouchStart);
		document.removeEventListener('touchmove', onTouchMove);
		document.removeEventListener('touchend', stopTouch);
		document.removeEventListener('touchcancel', stopTouch);
		stopStartWatch();
		stopFinishWatch();
		stopHoverTimer();
		stopRestTimer();
		stopTouch();
		if (restOn === rest) {
			restOn = null;
		}
		prefetches.clear();
		queryVisits.clear();
		hovered = null;
		waiting = null;
	};
}
