import { openApi } from '@/actions/App/Http/Controllers/ApiDocumentationController';
import { growing as developersGrowing, popular as developersPopular } from '@/actions/App/Http/Controllers/DeveloperController';
import { topAbsolute, topRelative } from '@/actions/App/Http/Controllers/MetricsController';
import OgImageController from '@/actions/App/Http/Controllers/OgImageController';
import { index as pluginsIndex, random } from '@/actions/App/Http/Controllers/PluginController';
import SitemapController from '@/actions/App/Http/Controllers/SitemapController';
import { growing as tagsGrowing, popular as tagsPopular } from '@/actions/App/Http/Controllers/TagController';
import { PAGE_PATTERNS, routePattern } from '@/utils/pageRoutes';

export type PrefetchMode = 'hover' | 'click' | 'none';

export interface PrefetchLink {
	href: string;
	target?: string | null;
	download?: boolean;
}

export const PERIOD_CACHE_TAG = 'period';

interface RouteWithDefinition {
	definition: { url: string };
}

interface PrefetchPatterns {
	notPages?: RouteWithDefinition[];
	pages?: RouteWithDefinition[];
}

function routePatterns(routes: RouteWithDefinition[]): RegExp[] {
	return routes.map((route) => routePattern(route.definition.url));
}

const EXTRA_PATTERNS = Object.values(import.meta.glob<PrefetchPatterns>('./prefetchPatterns/*.ts', { eager: true }));

const NOT_PAGES = routePatterns([random, OgImageController, SitemapController, openApi, ...EXTRA_PATTERNS.flatMap((patterns) => patterns.notPages ?? [])]);

const PAGES = [...PAGE_PATTERNS, ...routePatterns(EXTRA_PATTERNS.flatMap((patterns) => patterns.pages ?? []))];

const CLICK_PAGES = routePatterns([pluginsIndex, topAbsolute, topRelative]);

const PERIOD_PAGES = routePatterns([topAbsolute, topRelative, developersPopular, developersGrowing, tagsPopular, tagsGrowing]);

function matchesAny(patterns: RegExp[], path: string): boolean {
	return patterns.some((pattern) => pattern.test(path));
}

function parseUrl(href: string, base?: URL): URL | null {
	try {
		return new URL(href, base);
	} catch {
		return null;
	}
}

export function prefetchMode(link: PrefetchLink, pageHref: string): PrefetchMode {
	const target = link.target ?? '';

	if (link.download === true || (target !== '' && target !== '_self')) {
		return 'none';
	}

	const page = parseUrl(pageHref);
	const url = page === null ? null : parseUrl(link.href, page);

	if (page === null || url === null) {
		return 'none';
	}

	if (url.origin !== page.origin || url.search !== '' || url.pathname === page.pathname) {
		return 'none';
	}

	if (matchesAny(NOT_PAGES, url.pathname) || !matchesAny(PAGES, url.pathname)) {
		return 'none';
	}

	return matchesAny(CLICK_PAGES, url.pathname) ? 'click' : 'hover';
}

export function prefetchCacheTags(href: string, pageHref: string): string[] {
	return matchesAny(PERIOD_PAGES, new URL(href, pageHref).pathname) ? [PERIOD_CACHE_TAG] : [];
}
