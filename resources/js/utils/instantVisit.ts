import type { ActiveVisit, HttpClient, HttpRequestConfig, Page, PageProps, VisitOptions } from '@inertiajs/core';
import { http, router, usePage } from '@inertiajs/vue3';
import { pageRouteOf } from '@/utils/pageRoutes';
import type { PageRoute, PageSection, PlaceholderShape } from '@/utils/pageRoutes';
import type { PeriodSet } from '@/utils/periods';

export const PLACEHOLDER_COMPONENT = 'Skeleton';
export const BLOCKS_DELAY = 100;
export const BLOCKS_MINIMUM = 100;

export interface Placeholder {
	shape: PlaceholderShape;
	section: PageSection | null;
	periods: PeriodSet | null;
	token: string;
}

type PlaceholderEnding = 'network' | 'lost';

interface MountedPlaceholder {
	token: string;
	shownAt: number | null;
	answered: boolean;
	reloaded: boolean;
	cancelReload: VoidFunction | null;
}

interface InFlightAnswer {
	response: Promise<unknown>;
}

const CALLER_OPTIONS = ['component', 'only', 'except', 'preserveState', 'replace', 'preserveUrl'] as const;

const live = new Set<string>();
const started = new Set<string>();
const tokens = new WeakMap<object, string>();

let mounted: MountedPlaceholder | null = null;
let networkFailed = false;
let tokenCount = 0;

function parseUrl(href: string, base?: string | URL): URL | null {
	try {
		return new URL(href, base);
	} catch {
		return null;
	}
}

function isSet(value: unknown): boolean {
	return Array.isArray(value) ? value.length > 0 : Boolean(value);
}

function isGetVisit(options: VisitOptions): boolean {
	return options.prefetch !== true && String(options.method ?? 'get').toLowerCase() === 'get';
}

function targetOf(href: string, pageHref: string): { url: URL; page: URL; route: PageRoute } | null {
	const page = parseUrl(pageHref);
	const url = page === null ? null : parseUrl(href, page);

	if (page === null || url === null || url.origin !== page.origin) {
		return null;
	}

	const route = pageRouteOf(url.pathname);

	return route === null ? null : { url, page, route };
}

export function instantTarget(href: string, options: VisitOptions, pageHref: string, hasAnswer: () => boolean): PageRoute | null {
	if (!isGetVisit(options) || CALLER_OPTIONS.some((key) => isSet(options[key]))) {
		return null;
	}

	const target = targetOf(href, pageHref);

	if (target === null || target.url.pathname === target.page.pathname) {
		return null;
	}

	return hasAnswer() ? null : target.route;
}

export function warmPage(component: string): void {
	try {
		router.resolveComponent(component).catch(() => undefined);
	} catch {
		return;
	}
}

export function warmPageAt(href: string, pageHref: string): void {
	const target = targetOf(href, pageHref);

	if (target !== null) {
		warmPage(target.route.component);
	}
}

function placeholderOf(props: Record<string, unknown> | undefined): Placeholder | null {
	const placeholder = props?.placeholder;

	return typeof placeholder === 'object' && placeholder !== null && 'token' in placeholder ? (placeholder as Placeholder) : null;
}

function isShowing(token: string): boolean {
	const page = usePage();

	return page.component === PLACEHOLDER_COMPONENT && placeholderOf(page.props)?.token === token;
}

function tokenOfVisit(visit: Pick<ActiveVisit, 'pageProps'>): string | null {
	return typeof visit.pageProps === 'function' ? (tokens.get(visit.pageProps) ?? null) : null;
}

function recover(entry: MountedPlaceholder, ending: PlaceholderEnding): void {
	if (ending === 'network' || entry.reloaded) {
		window.history.back();

		return;
	}

	entry.reloaded = true;
	router.reload({
		onCancelToken: (cancelToken) => {
			entry.cancelReload = () => cancelToken.cancel();
		},
		onFinish: (visit) => {
			entry.cancelReload = null;

			if (!visit.cancelled && !visit.interrupted && mounted === entry && isShowing(entry.token)) {
				window.history.back();
			}
		},
	});
}

function end(token: string, ending: PlaceholderEnding): void {
	started.delete(token);

	if (live.delete(token) && mounted?.token === token && isShowing(token)) {
		recover(mounted, ending);
	}
}

function watchAnswer(token: string, answer: InFlightAnswer | null): void {
	answer?.response.catch((error: unknown) => {
		const cancelled = typeof error === 'object' && error !== null && 'code' in error && error.code === 'ERR_CANCELLED';

		if (live.has(token) && !started.has(token)) {
			end(token, cancelled ? 'lost' : 'network');
		}
	});
}

function blurInsidePage(): void {
	const active = document.activeElement;

	if (active?.closest('main') && (active instanceof HTMLElement || active instanceof SVGElement)) {
		active.blur();
	}
}

function sharedWithoutHead(shared: Partial<PageProps>): Record<string, unknown> {
	return Object.fromEntries(Object.entries(shared).filter(([key]) => key !== 'seoTags'));
}

export function instantVisitOptions(href: string, options: VisitOptions): VisitOptions {
	if (isGetVisit(options)) {
		warmPageAt(href, window.location.href);
	}

	const route = instantTarget(href, options, window.location.href, () => router.getCached(href, options) !== null);

	if (route === null) {
		return {};
	}

	tokenCount += 1;

	const token = `${Date.now().toString(36)}-${tokenCount}`;
	const pageProps = (current: PageProps, shared: Partial<PageProps>): Record<string, unknown> => {
		live.add(token);
		watchAnswer(token, router.getPrefetching(href, options));
		blurInsidePage();

		const placeholder: Placeholder = { shape: route.shape, section: route.section, periods: route.periods, token };

		return { ...sharedWithoutHead(shared), title: document.title, placeholder };
	};

	tokens.set(pageProps, token);

	return { component: PLACEHOLDER_COMPONENT, pageProps };
}

export function mountPlaceholder(token: string, show: VoidFunction): VoidFunction {
	const entry: MountedPlaceholder = { token, shownAt: null, answered: false, reloaded: false, cancelReload: null };
	const timer = window.setTimeout(() => {
		if (mounted === entry && !entry.answered) {
			entry.shownAt = performance.now();
			show();
		}
	}, BLOCKS_DELAY);

	mounted = entry;

	if (!live.has(token)) {
		recover(entry, 'lost');
	}

	return () => {
		window.clearTimeout(timer);
		entry.cancelReload?.();
		entry.cancelReload = null;

		if (mounted === entry) {
			mounted = null;
		}
	};
}

function addressOf(href: string): string | null {
	const url = parseUrl(href, window.location.href);

	return url === null ? null : url.origin + url.pathname + url.search;
}

export function holdAnswer(href: string): Promise<void> {
	const entry = mounted;

	if (entry === null || addressOf(href) !== addressOf(window.location.href)) {
		return Promise.resolve();
	}

	if (entry.shownAt === null) {
		entry.answered = true;

		return Promise.resolve();
	}

	const wait = BLOCKS_MINIMUM - (performance.now() - entry.shownAt);

	return wait > 0 ? new Promise((resolve) => window.setTimeout(resolve, wait)) : Promise.resolve();
}

function isCancelled(error: unknown): boolean {
	return typeof error === 'object' && error !== null && 'code' in error && error.code === 'ERR_CANCELLED';
}

function holdingClient(client: HttpClient): HttpClient {
	return {
		request: (config: HttpRequestConfig) =>
			client.request(config).then(
				async (response) => {
					await holdAnswer(config.url);

					return response;
				},
				async (error: unknown) => {
					if (!isCancelled(error)) {
						await holdAnswer(config.url);
					}

					throw error;
				},
			),
	};
}

function scrollToAnchor(): void {
	const hash = window.location.hash;

	if (hash.length > 1) {
		window.setTimeout(() => document.getElementById(decodeURIComponent(hash.slice(1)))?.scrollIntoView());
	}
}

export function onPlaceholderAnswered(callback: (page: Page) => void): VoidFunction {
	let placeholderShown = false;

	const stopNavigate = router.on('navigate', (event) => {
		placeholderShown = event.detail.page.component === PLACEHOLDER_COMPONENT;
	});
	const stopSuccess = router.on('success', (event) => {
		const { page } = event.detail;

		if (placeholderShown && page.component !== PLACEHOLDER_COMPONENT) {
			placeholderShown = false;
			callback(page);
		}
	});

	return () => {
		stopNavigate();
		stopSuccess();
	};
}

export function installInstantVisits(): void {
	http.setClient(holdingClient(http.getClient()));

	router.on('start', (event) => {
		const token = tokenOfVisit(event.detail.visit);

		if (token !== null) {
			started.add(token);
		}
	});

	router.on('networkError', () => {
		networkFailed = true;
	});

	router.on('finish', (event) => {
		const { visit } = event.detail;
		const failed = networkFailed;
		const token = tokenOfVisit(visit);

		networkFailed = false;

		if (token === null) {
			return;
		}

		if (visit.cancelled || visit.interrupted) {
			live.delete(token);
			started.delete(token);

			return;
		}

		end(token, failed ? 'network' : 'lost');
	});

	onPlaceholderAnswered(scrollToAnchor);

	window.addEventListener('popstate', (event) => {
		if (event.state !== null) {
			live.clear();
			started.clear();
		}
	});
}
