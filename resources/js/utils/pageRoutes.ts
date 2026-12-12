import table from '@/utils/pageRoutes.json';
import { PERIOD_SET_NAMES } from '@/utils/periods';
import type { PeriodSet } from '@/utils/periods';

export const PLACEHOLDER_SHAPES = ['table', 'detail', 'cards', 'text', 'history'] as const;

export type PlaceholderShape = (typeof PLACEHOLDER_SHAPES)[number];

export const PAGE_SECTIONS = ['plugins', 'developers', 'tags'] as const;

export type PageSection = (typeof PAGE_SECTIONS)[number];

export interface PageRoute {
	url: string;
	component: string;
	shape: PlaceholderShape;
	section: PageSection | null;
	periods: PeriodSet | null;
}

interface PageRoutePattern extends PageRoute {
	pattern: RegExp;
}

interface PageRouteEntry {
	component: string;
	shape: string;
	section?: string;
	periods?: string;
}

export function routePattern(url: string): RegExp {
	return new RegExp(`^${url.split(/\{[^}]+\}/).map((part) => part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('[^/]+')}$`);
}

function shapeOf(shape: string): PlaceholderShape {
	return PLACEHOLDER_SHAPES.find((known) => known === shape) ?? 'table';
}

function sectionOf(section: string | undefined): PageSection | null {
	return PAGE_SECTIONS.find((known) => known === section) ?? null;
}

function periodSetOf(periods: string | undefined): PeriodSet | null {
	return PERIOD_SET_NAMES.find((known) => known === periods) ?? null;
}

function withoutPattern({ url, component, shape, section, periods }: PageRoutePattern): PageRoute {
	return { url, component, shape, section, periods };
}

const ROUTES: PageRoutePattern[] = Object.entries(table as Record<string, PageRouteEntry>).map(([url, entry]) => ({
	url,
	component: entry.component,
	shape: shapeOf(entry.shape),
	section: sectionOf(entry.section),
	periods: periodSetOf(entry.periods),
	pattern: routePattern(url),
}));

export const PAGE_ROUTES: readonly PageRoute[] = ROUTES.map(withoutPattern);

export const PAGE_PATTERNS: readonly RegExp[] = ROUTES.map((route) => route.pattern);

export function pageRouteOf(pathname: string): PageRoute | null {
	const route = ROUTES.find((candidate) => candidate.pattern.test(pathname));

	return route === undefined ? null : withoutPattern(route);
}
