import type { VisitOptions } from '@inertiajs/core';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { show as aboutShow } from '@/actions/App/Http/Controllers/AboutController';
import { show as apiDocumentationShow } from '@/actions/App/Http/Controllers/ApiDocumentationController';
import { index as archiveIndex } from '@/actions/App/Http/Controllers/ArchiveController';
import {
	growing as developersGrowing,
	index as developersIndex,
	popular as developersPopular,
	show as developerShow,
	top as developersTop,
} from '@/actions/App/Http/Controllers/DeveloperController';
import { index as historyIndex } from '@/actions/App/Http/Controllers/HistoryController';
import { index as homeIndex } from '@/actions/App/Http/Controllers/HomeController';
import { top100, topAbsolute, topRelative } from '@/actions/App/Http/Controllers/MetricsController';
import { index as pluginsIndex, show as pluginShow } from '@/actions/App/Http/Controllers/PluginController';
import { show as statsShow } from '@/actions/App/Http/Controllers/StatsController';
import {
	cloud as tagsCloud,
	growing as tagsGrowing,
	index as tagsIndex,
	popular as tagsPopular,
	show as tagShow,
	top as tagsTop,
} from '@/actions/App/Http/Controllers/TagController';
import { instantTarget, instantVisitOptions, PLACEHOLDER_COMPONENT, warmPageAt } from '@/utils/instantVisit';
import type { Placeholder } from '@/utils/instantVisit';
import { PAGE_ROUTES, PAGE_SECTIONS, PLACEHOLDER_SHAPES, pageRouteOf } from '@/utils/pageRoutes';
import { PERIOD_SETS, PLUGIN_PERIODS, RANKING_PERIODS, RANKING_PERIODS_WITH_ALL_TIME } from '@/utils/periods';

const router = vi.hoisted(() => ({
	resolveComponent: vi.fn(),
	getCached: vi.fn(),
	getPrefetching: vi.fn(),
	on: vi.fn(),
	reload: vi.fn(),
}));

vi.mock('@inertiajs/vue3', () => ({
	router,
	http: { getClient: vi.fn(), setClient: vi.fn() },
	usePage: vi.fn(),
}));

const ORIGIN = 'https://runelite.phyce.net';
const ON_ABOUT = `${ORIGIN}/about`;

function target(href: string, options: VisitOptions = {}, page = ON_ABOUT, hasAnswer = false): string | null {
	return instantTarget(href, options, page, () => hasAnswer)?.component ?? null;
}

describe('instantTarget', () => {
	it('gives the placeholder to a plain click on a page link with no answer ready', () => {
		expect(target('/plugins')).toBe('Index');
		expect(target(`${ORIGIN}/tag/overlay`)).toBe('Tags/Show');
		expect(target('/plugin/quest-helper#chart')).toBe('PluginDetail');
	});

	it('never gives it to a prefetch', () => {
		expect(target('/plugins', { prefetch: true })).toBeNull();
		expect(target('/plugins', { prefetch: false })).toBe('Index');
	});

	it('only gives it to a GET visit', () => {
		expect(target('/plugins', { method: 'post' })).toBeNull();
		expect(target('/plugins', { method: 'delete' })).toBeNull();
		expect(target('/plugins', { method: 'get' })).toBe('Index');
		expect(target('/plugins', { method: 'GET' as VisitOptions['method'] })).toBe('Index');
	});

	it('leaves a visit alone when the caller set component, only, except, preserveState, replace or preserveUrl', () => {
		expect(target('/plugins', { component: 'Index' })).toBeNull();
		expect(target('/plugins', { component: null })).toBe('Index');
		expect(target('/plugins', { only: ['plugins'] })).toBeNull();
		expect(target('/plugins', { only: [] })).toBe('Index');
		expect(target('/plugins', { except: ['plugins'] })).toBeNull();
		expect(target('/plugins', { except: [] })).toBe('Index');
		expect(target('/plugins', { preserveState: true })).toBeNull();
		expect(target('/plugins', { preserveState: 'errors' })).toBeNull();
		expect(target('/plugins', { preserveState: false })).toBe('Index');
		expect(target('/plugins', { replace: true })).toBeNull();
		expect(target('/plugins', { replace: false })).toBe('Index');
		expect(target('/plugins', { preserveUrl: true })).toBeNull();
		expect(target('/plugins', { preserveUrl: false })).toBe('Index');
	});

	it('only gives it to a page of this site that is in the route table', () => {
		expect(target('/random')).toBeNull();
		expect(target('/sitemap.xml')).toBeNull();
		expect(target('/og/quest-helper.png')).toBeNull();
		expect(target('/api/openapi.json')).toBeNull();
		expect(target('/quest-helper')).toBeNull();
		expect(target('https://runelite.net/plugins')).toBeNull();
		expect(target('/stats')).toBe('Stats');
	});

	it('never gives it to a visit that keeps the pathname', () => {
		expect(target('/tags/top?period=week', {}, `${ORIGIN}/tags/top`)).toBeNull();
		expect(target('/plugin/quest-helper?range=year', {}, `${ORIGIN}/plugin/quest-helper?range=week`)).toBeNull();
		expect(target('?sort=name', {}, `${ORIGIN}/plugins`)).toBeNull();
		expect(target('/plugins', {}, `${ORIGIN}/plugins?sort=name#top`)).toBeNull();
		expect(target('/tags/top', {}, `${ORIGIN}/tags`)).toBe('Tags/Top');
	});

	it('never gives it when an answer is ready, and asks about the answer last', () => {
		const hasAnswer = vi.fn(() => true);

		expect(instantTarget('/plugins', {}, ON_ABOUT, hasAnswer)).toBeNull();
		expect(hasAnswer).toHaveBeenCalledTimes(1);
		expect(target('/plugins', {}, ON_ABOUT, false)).toBe('Index');

		hasAnswer.mockClear();

		expect(instantTarget('/plugins', { prefetch: true }, ON_ABOUT, hasAnswer)).toBeNull();
		expect(instantTarget('/random', {}, ON_ABOUT, hasAnswer)).toBeNull();
		expect(instantTarget('/about', {}, ON_ABOUT, hasAnswer)).toBeNull();
		expect(hasAnswer).not.toHaveBeenCalled();
	});
});

describe('the page route table', () => {
	it('lists the page routes in route order, with the URLs Wayfinder generates', () => {
		expect(PAGE_ROUTES.map((route) => route.url)).toEqual(
			[
				homeIndex,
				pluginsIndex,
				pluginShow,
				top100,
				topAbsolute,
				topRelative,
				developersIndex,
				developersTop,
				developersPopular,
				developersGrowing,
				developerShow,
				tagsIndex,
				tagsCloud,
				tagsTop,
				tagsPopular,
				tagsGrowing,
				tagShow,
				aboutShow,
				archiveIndex,
				historyIndex,
				apiDocumentationShow,
				statsShow,
			].map((route) => route.definition.url),
		);
	});

	it('gives every page one of at most five known shapes', () => {
		expect(PLACEHOLDER_SHAPES.length).toBeLessThanOrEqual(5);
		expect(new Set(PAGE_ROUTES.map((route) => route.shape))).toEqual(new Set(PLACEHOLDER_SHAPES));
	});

	it('matches the fixed developer and tag pages before their profile pages', () => {
		expect(pageRouteOf('/developers/top')?.component).toBe('Developers/Top');
		expect(pageRouteOf('/developers/zoinkwiz')?.component).toBe('Developers/Show');
		expect(pageRouteOf('/tags/cloud')?.component).toBe('Tags/Cloud');
		expect(pageRouteOf('/tag/overlay')?.component).toBe('Tags/Show');
		expect(pageRouteOf('/history')?.shape).toBe('history');
		expect(pageRouteOf('/plugin/a/b')).toBeNull();
	});

	it('opens the top plugin lists under /plugins with a placeholder, and none for their old addresses', () => {
		expect(pageRouteOf('/plugins/top')?.component).toBe('Top100');
		expect(pageRouteOf('/plugins/top/absolute')?.component).toBe('TopAbsolute');
		expect(pageRouteOf('/plugins/top/relative')?.component).toBe('TopRelative');
		expect(pageRouteOf('/top')).toBeNull();
		expect(pageRouteOf('/top/absolute')).toBeNull();
		expect(pageRouteOf('/top/relative')).toBeNull();
	});

	it('names the section of the twelve tab pages, in the order their tabs show, and of no other page', () => {
		const urlsOf = (section: string): string[] => PAGE_ROUTES.filter((route) => route.section === section).map((route) => route.url);

		expect(PAGE_SECTIONS).toEqual(['plugins', 'developers', 'tags']);
		expect(urlsOf('plugins')).toEqual([pluginsIndex, top100, topAbsolute, topRelative].map((route) => route.definition.url));
		expect(urlsOf('developers')).toEqual([developersIndex, developersTop, developersPopular, developersGrowing].map((route) => route.definition.url));
		expect(urlsOf('tags')).toEqual([tagsIndex, tagsTop, tagsPopular, tagsGrowing].map((route) => route.definition.url));
		expect(PAGE_ROUTES.filter((route) => route.section !== null)).toHaveLength(12);
		expect(PAGE_ROUTES.filter((route) => route.section !== null).every((route) => route.shape === 'table')).toBe(true);
	});

	it('gives the six pages with period buttons the period list those pages show, and no other page any', () => {
		const periodsOf = (url: string): readonly { value: string; label: string }[] | null => {
			const periods = pageRouteOf(url)?.periods ?? null;

			return periods === null ? null : PERIOD_SETS[periods];
		};

		expect(periodsOf(topAbsolute.url())).toBe(PLUGIN_PERIODS);
		expect(periodsOf(topRelative.url())).toBe(PLUGIN_PERIODS);
		expect(periodsOf(developersPopular.url())).toBe(RANKING_PERIODS_WITH_ALL_TIME);
		expect(periodsOf(developersGrowing.url())).toBe(RANKING_PERIODS);
		expect(periodsOf(tagsPopular.url())).toBe(RANKING_PERIODS_WITH_ALL_TIME);
		expect(periodsOf(tagsGrowing.url())).toBe(RANKING_PERIODS);
		expect(PAGE_ROUTES.filter((route) => route.periods !== null)).toHaveLength(6);
		expect(PLUGIN_PERIODS.map((period) => period.label)).toEqual(['24h', '7d', '30d', '180d', '1y']);
		expect(RANKING_PERIODS_WITH_ALL_TIME.map((period) => period.label)).toEqual(['Day', 'Week', 'Month', 'Year', 'All time']);
	});
});

describe('instantVisitOptions', () => {
	beforeEach(() => {
		vi.stubGlobal('window', { location: { href: ON_ABOUT } });
		vi.stubGlobal('document', { title: 'About | RuneLite Plugin Stats' });
		router.getCached.mockReturnValue(null);
		router.getPrefetching.mockReturnValue(null);
		router.resolveComponent.mockReturnValue(Promise.resolve({}));
	});

	afterEach(() => {
		vi.unstubAllGlobals();
		vi.clearAllMocks();
	});

	it('returns the placeholder and a pageProps function that keeps the shared props without the head tags', () => {
		const options = instantVisitOptions('/tag/overlay', {});

		expect(options.component).toBe(PLACEHOLDER_COMPONENT);
		expect(typeof options.pageProps).toBe('function');

		const pageProps = options.pageProps as (current: Record<string, unknown>, shared: Record<string, unknown>) => Record<string, unknown>;
		const props = pageProps({ apiUrl: 'x', seoTags: '<title>', plugins: [] }, { apiUrl: 'x', name: 'y', seoTags: '<meta>' });
		const placeholder = props.placeholder as Placeholder;

		expect(Object.keys(props).sort()).toEqual(['apiUrl', 'name', 'placeholder', 'title']);
		expect(Object.keys(placeholder).sort()).toEqual(['periods', 'section', 'shape', 'token']);
		expect(placeholder.shape).toBe('table');
		expect(placeholder.section).toBeNull();
		expect(placeholder.periods).toBeNull();
		expect(placeholder.token).not.toBe('');
	});

	it('tells the placeholder of a tab page its section and period list, so it can draw the same header', () => {
		const placeholderOf = (href: string): Placeholder => {
			const pageProps = instantVisitOptions(href, {}).pageProps as (current: Record<string, unknown>, shared: Record<string, unknown>) => Record<string, unknown>;

			return pageProps({}, {}).placeholder as Placeholder;
		};

		expect(placeholderOf('/developers/growing')).toMatchObject({ shape: 'table', section: 'developers', periods: 'rankings' });
		expect(placeholderOf('/plugins/top')).toMatchObject({ shape: 'table', section: 'plugins', periods: null });
		expect(placeholderOf('/tags/popular')).toMatchObject({ shape: 'table', section: 'tags', periods: 'rankingsWithAllTime' });
		expect(placeholderOf('/archive')).toMatchObject({ shape: 'table', section: null, periods: null });
	});

	it('gives the placeholder page the title the tab shows, so the layout keeps it until the real page lands', () => {
		const pageProps = instantVisitOptions('/tag/overlay', {}).pageProps as (current: Record<string, unknown>, shared: Record<string, unknown>) => Record<string, unknown>;

		expect(pageProps({}, { name: 'y' }).title).toBe('About | RuneLite Plugin Stats');
		expect(pageProps({ title: 'Stale' }, { name: 'y', title: 'Stale' }).title).toBe('About | RuneLite Plugin Stats');
	});

	it('lets go of the focus inside the page area it replaces, and only there', () => {
		class FakeElement {
			constructor(
				public inPage: boolean,
				public blur = vi.fn(),
			) {}

			closest(selector: string): object | null {
				return selector === 'main' && this.inPage ? {} : null;
			}
		}

		vi.stubGlobal('HTMLElement', FakeElement);
		vi.stubGlobal('SVGElement', class {});

		const inPage = new FakeElement(true);
		const inHeader = new FakeElement(false);
		const runPageProps = (): void => {
			const pageProps = instantVisitOptions('/tag/overlay', {}).pageProps as (current: Record<string, unknown>, shared: Record<string, unknown>) => unknown;

			pageProps({}, {});
		};

		vi.stubGlobal('document', { title: 'About | RuneLite Plugin Stats', activeElement: inPage });
		runPageProps();
		vi.stubGlobal('document', { title: 'About | RuneLite Plugin Stats', activeElement: inHeader });
		runPageProps();

		expect(inPage.blur).toHaveBeenCalledTimes(1);
		expect(inHeader.blur).not.toHaveBeenCalled();
	});

	it('returns nothing when the answer is cached, and never asks the cache for a prefetch', () => {
		router.getCached.mockReturnValue({});

		expect(instantVisitOptions('/tag/overlay', {})).toEqual({});

		router.getCached.mockClear();

		expect(instantVisitOptions('/tag/overlay', { prefetch: true })).toEqual({});
		expect(router.getCached).not.toHaveBeenCalled();
	});

	it('warms the chunk of the page a click leads to, but not for a prefetch', () => {
		instantVisitOptions('/tag/overlay', {});

		expect(router.resolveComponent).toHaveBeenCalledWith('Tags/Show');

		router.resolveComponent.mockClear();
		instantVisitOptions('/tag/overlay', { prefetch: true });

		expect(router.resolveComponent).not.toHaveBeenCalled();
	});
});

describe('warmPageAt', () => {
	afterEach(() => {
		vi.clearAllMocks();
	});

	it('resolves the component of a page in the table and nothing else', () => {
		router.resolveComponent.mockReturnValue(Promise.resolve({}));

		warmPageAt('/developers/top', ON_ABOUT);
		warmPageAt('/random', ON_ABOUT);
		warmPageAt('https://runelite.net/plugins', ON_ABOUT);

		expect(router.resolveComponent.mock.calls).toEqual([['Developers/Top']]);
	});

	it('changes nothing when the import fails', async () => {
		router.resolveComponent.mockReturnValueOnce(Promise.reject(new Error('chunk failed')));
		router.resolveComponent.mockImplementationOnce(() => {
			throw new Error('resolver failed');
		});

		expect(() => warmPageAt('/plugins', ON_ABOUT)).not.toThrow();
		expect(() => warmPageAt('/plugins', ON_ABOUT)).not.toThrow();

		await Promise.resolve();
	});
});
