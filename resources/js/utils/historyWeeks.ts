import { dayTitle } from '@/utils/history';
import type { HistoryDay, HistoryMonthCount } from '@/utils/history';
import { WEEK_DAYS, weekStart } from '@/utils/hubStats';
import { formatDay, parseDay } from '@/utils/installChart';

export interface HistoryWeek {
	index: number;
	monday: number;
	start: string;
	end: string;
	month: string;
	months: readonly string[];
	label: string;
}

export interface HistoryWeekGroup {
	month: string;
	weeks: HistoryWeek[];
}

export interface HistoryWeekTotals {
	releases: number;
	restored: number;
	removals: number;
	updates: number;
}

export interface TrackGeometry {
	start: number;
	pitch: number;
	width: number;
	count: number;
}

export interface WeekSpan {
	first: number;
	last: number;
}

export interface SavedTrack {
	left: number;
	width: number;
	anchor: number | null;
}

export type HistoryNavigation = 'previous-week' | 'next-week' | 'previous-month' | 'next-month' | 'first' | 'latest';

const SHORT_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const WEEKDAY_NAMES = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const DATE_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;
const EDGE_TOLERANCE = 2;
const SAME_WIDTH_TOLERANCE = 1;
const LEAST_SHARE_OF_VIEW = 1 / 5;
const LEAST_SHARE_OF_WEEK = 1 / 2;

const NAVIGATION_KEYS: Record<string, HistoryNavigation> = {
	ArrowLeft: 'previous-week',
	ArrowRight: 'next-week',
	PageUp: 'previous-month',
	PageDown: 'next-month',
	Home: 'first',
	End: 'latest',
};

function clamp(value: number, low: number, high: number): number {
	return Math.min(Math.max(value, low), high);
}

function shortDay(date: string): string {
	const match = DATE_PATTERN.exec(date);

	return match ? `${Number(match[3])} ${SHORT_MONTHS[Number(match[2]) - 1] ?? ''}` : date;
}

export function weekLabel(start: string, end: string): string {
	if (start.slice(0, 4) !== end.slice(0, 4)) {
		return `${shortDay(start)} ${start.slice(0, 4)} to ${shortDay(end)} ${end.slice(0, 4)}`;
	}

	if (start.slice(5, 7) !== end.slice(5, 7)) {
		return `${shortDay(start)} to ${shortDay(end)}`;
	}

	return `${Number(start.slice(8, 10))} to ${shortDay(end)}`;
}

export function rangeLabel(first: string, last: string): string {
	if (first === last) {
		return dayTitle(first, true);
	}

	const sameYear = first.slice(0, 4) === last.slice(0, 4);

	if (sameYear && first.slice(5, 7) === last.slice(5, 7)) {
		return `${Number(first.slice(8, 10))}–${dayTitle(last, true)}`;
	}

	if (sameYear) {
		return `${shortDay(first)} – ${shortDay(last)} ${last.slice(0, 4)}`;
	}

	return `${shortDay(first)} ${first.slice(0, 4)} – ${shortDay(last)} ${last.slice(0, 4)}`;
}

export function dayOfMonth(date: string): number {
	return Number(date.slice(8, 10));
}

export function weekdayName(date: string): string {
	const day = parseDay(date);

	return day === null ? '' : WEEKDAY_NAMES[(((day + 3) % WEEK_DAYS) + WEEK_DAYS) % WEEK_DAYS];
}

export function buildWeeks(firstDay: string | null, lastDay: string | null): HistoryWeek[] {
	const first = parseDay(firstDay);
	const last = parseDay(lastDay);

	if (first === null || last === null || first > last) {
		return [];
	}

	const weeks: HistoryWeek[] = [];

	for (let monday = weekStart(first), index = 0; monday <= weekStart(last); monday += WEEK_DAYS, index++) {
		const start = formatDay(monday);
		const end = formatDay(monday + WEEK_DAYS - 1);
		const months = start.slice(0, 7) === end.slice(0, 7) ? [start.slice(0, 7)] : [start.slice(0, 7), end.slice(0, 7)];

		weeks.push({
			index,
			monday,
			start,
			end,
			month: formatDay(monday + 3).slice(0, 7),
			months,
			label: weekLabel(start, end),
		});
	}

	return weeks;
}

export function groupWeeks(weeks: readonly HistoryWeek[]): HistoryWeekGroup[] {
	const groups: HistoryWeekGroup[] = [];

	for (const week of weeks) {
		const current = groups[groups.length - 1];

		if (current && current.month === week.month) {
			current.weeks.push(week);
		} else {
			groups.push({ month: week.month, weeks: [week] });
		}
	}

	return groups;
}

export function weekDays(week: HistoryWeek, days: ReadonlyMap<string, HistoryDay>): HistoryDay[] {
	const found: HistoryDay[] = [];

	for (let offset = 0; offset < WEEK_DAYS; offset++) {
		const day = days.get(formatDay(week.monday + offset));

		if (day) {
			found.push(day);
		}
	}

	return found;
}

export function weekTotals(days: readonly HistoryDay[]): HistoryWeekTotals {
	const totals: HistoryWeekTotals = { releases: 0, restored: 0, removals: 0, updates: 0 };

	for (const day of days) {
		totals.releases += day.releases.length;
		totals.restored += day.restored.length;
		totals.removals += day.removals.length;
		totals.updates += day.updates.length;
	}

	return totals;
}

export function isQuietMonth(counts: ReadonlyMap<string, HistoryMonthCount>, month: string): boolean {
	const count = counts.get(month);

	return count === undefined || count.releases + count.restored + count.removals + count.updates === 0;
}

export function visibleWeeks(geometry: TrackGeometry, left: number, view: number): WeekSpan {
	const last = geometry.count - 1;
	const first = clamp(Math.floor((left + EDGE_TOLERANCE - geometry.start - geometry.width) / geometry.pitch) + 1, 0, last);
	const end = clamp(Math.ceil((left + view - EDGE_TOLERANCE - geometry.start) / geometry.pitch) - 1, first, last);

	return { first, last: end };
}

export function shownShare(geometry: TrackGeometry, index: number, left: number, view: number): number {
	const start = geometry.start + index * geometry.pitch;
	const shown = Math.min(left + view, start + geometry.width) - Math.max(left, start);

	return Math.max(0, shown) / geometry.width;
}

export function anchorWeek(geometry: TrackGeometry, left: number): number {
	return clamp(Math.round(left / geometry.pitch), 0, geometry.count - 1);
}

export function scrollForWeek(geometry: TrackGeometry, index: number, maximumScroll: number): number {
	return clamp(clamp(index, 0, geometry.count - 1) * geometry.pitch, 0, maximumScroll);
}

export function nearestWeekScroll(geometry: TrackGeometry, left: number, maximumScroll: number): number {
	return scrollForWeek(geometry, anchorWeek(geometry, left), maximumScroll);
}

export function monthStartScroll(direction: 'previous' | 'next', left: number, geometry: TrackGeometry, groups: readonly HistoryWeekGroup[], maximumScroll: number): number {
	const starts = groups.map((group) => scrollForWeek(geometry, group.weeks[0]?.index ?? 0, maximumScroll));
	const target = direction === 'next' ? starts.find((start) => start > left + EDGE_TOLERANCE) : starts.findLast((start) => start < left - EDGE_TOLERANCE);

	return target ?? left;
}

export function monthSteps(anchor: number, weeks: readonly HistoryWeek[], groups: readonly HistoryWeekGroup[]): { previous: boolean; next: boolean } {
	const month = weeks[anchor]?.month;

	return {
		previous: month !== undefined && month !== groups[0]?.month,
		next: month !== undefined && month !== groups[groups.length - 1]?.month,
	};
}

export function weekOutOfSight(viewTop: number, viewBottom: number, weekTop: number, weekBottom: number): boolean {
	const shown = Math.max(0, Math.min(viewBottom, weekBottom) - Math.max(viewTop, weekTop));

	return shown < (viewBottom - viewTop) * LEAST_SHARE_OF_VIEW && shown < (weekBottom - weekTop) * LEAST_SHARE_OF_WEEK;
}

export function scrollBelowCover(contentTop: number, scroll: number, coverHeight: number, headerHeight: number, headerHidden: boolean): number {
	const withoutHeader = contentTop - coverHeight;
	const withHeader = withoutHeader - headerHeight;
	const hiddenAfterwards = withoutHeader >= headerHeight && (headerHidden || withHeader > scroll);

	return Math.max(0, hiddenAfterwards ? withoutHeader : withHeader);
}

export function parseSavedTrack(value: unknown, count: number): SavedTrack | null {
	if (value === null || typeof value !== 'object' || Array.isArray(value)) {
		return null;
	}

	const { left, width, anchor } = value as Record<string, unknown>;

	if (typeof left !== 'number' || !Number.isFinite(left) || left < 0 || typeof width !== 'number' || !Number.isFinite(width) || width <= 0) {
		return null;
	}

	return { left, width, anchor: typeof anchor === 'number' && Number.isInteger(anchor) && anchor >= 0 && anchor < count ? anchor : null };
}

export function restoredScroll(saved: SavedTrack | null, geometry: TrackGeometry, view: number, maximumScroll: number): number {
	if (saved === null) {
		return maximumScroll;
	}

	if (Math.abs(saved.width - view) <= SAME_WIDTH_TOLERANCE) {
		return clamp(saved.left, 0, maximumScroll);
	}

	return saved.anchor === null ? maximumScroll : scrollForWeek(geometry, saved.anchor, maximumScroll);
}

export function dayAtScroll(geometry: TrackGeometry, firstMonday: number, x: number): number {
	return firstMonday + ((x - geometry.start) / geometry.pitch) * WEEK_DAYS;
}

export function scrollForDay(geometry: TrackGeometry, firstMonday: number, day: number, maximumScroll: number): number {
	return clamp(geometry.start + ((day - firstMonday) / WEEK_DAYS) * geometry.pitch, 0, maximumScroll);
}

export function nearbyWeeks(geometry: TrackGeometry, span: WeekSpan, view: number, reach: number): WeekSpan {
	const extra = Math.ceil((reach * view) / geometry.pitch);

	return { first: Math.max(0, span.first - extra), last: Math.min(geometry.count - 1, span.last + extra) };
}

export function monthsOfWeeks(weeks: readonly HistoryWeek[], span: WeekSpan): string[] {
	const months = new Set<string>();

	for (let index = span.first; index <= span.last; index++) {
		weeks[index]?.months.forEach((month) => months.add(month));
	}

	return [...months];
}

export function navigationFor(event: Pick<KeyboardEvent, 'key' | 'altKey' | 'ctrlKey' | 'metaKey' | 'shiftKey'>): HistoryNavigation | null {
	if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
		return null;
	}

	return NAVIGATION_KEYS[event.key] ?? null;
}

export function navigationTarget(
	action: HistoryNavigation,
	anchor: number,
	weeks: readonly HistoryWeek[],
	groups: readonly HistoryWeekGroup[],
): number {
	const last = weeks.length - 1;

	if (action === 'first') {
		return 0;
	}

	if (action === 'latest') {
		return last;
	}

	if (action === 'previous-week' || action === 'next-week') {
		return clamp(anchor + (action === 'next-week' ? 1 : -1), 0, last);
	}

	const current = Math.max(0, groups.findIndex((group) => group.month === weeks[anchor]?.month));
	const target = groups[clamp(current + (action === 'next-month' ? 1 : -1), 0, groups.length - 1)];

	return target?.weeks[0]?.index ?? anchor;
}
