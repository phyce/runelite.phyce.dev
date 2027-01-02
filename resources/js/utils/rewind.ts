import { formatNumber } from '@/utils/formatting';
import { dayTitle, monthTitle, pluralise } from '@/utils/history';
import type { StatsSparklinePoint } from '@/utils/hubStats';

export const NUMBERS_KEY = 'year-in-numbers';
export const REMOVALS_KEY = 'notable-removals';

const SERIES_STEP_DAYS = 7;
const SLOW_START_SHARE = 0.05;
const LONGEST_IN_WEEKS_DAYS = 60;
const AVERAGE_MONTH_DAYS = 365.25 / 12;
const DAY_MILLISECONDS = 86_400_000;
const DATE_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;
const MINUS = '\u2212';
const FIXED_LINES: Record<string, string> = {
	'biggest-comeback': 'Dropped in install count and came back with a boom.',
	'plugin-of-the-year': 'Most Valuable Plugin',
	'developer-of-the-year': 'Most Valuable Player',
};

export interface RewindPoint {
	date: string;
	value: number;
}

export interface RewindRise {
	from: RewindPoint;
	to: RewindPoint;
	days: number;
}

export interface RewindPlugin {
	name: string;
	display: string;
	author: string | null;
	released_on: string | null;
	removed_on: string | null;
}

export interface RewindDeveloper {
	slug: string;
	name: string;
	plugins: number | null;
	profile: boolean;
}

export interface RewindMonthPoint {
	month: string;
	value: number;
}

export interface RewindPart {
	key: string;
	label: string;
	value: number;
	rank: number;
}

export interface RewindMetric {
	label: string;
	value: number;
	date?: string;
	from?: string;
	to?: string;
	released_on?: string;
	reached_on?: string;
	first_release?: string;
	first_week?: string;
	last_week?: string;
	high_month?: RewindMonthPoint;
	low_month?: RewindMonthPoint;
	recovery_month?: RewindMonthPoint;
	installs?: number;
	share?: number;
	updates?: number;
	kept?: number;
	parts?: RewindPart[];
}

interface RewindCardBase {
	key: string;
	title: string;
	foil: boolean;
	metric: RewindMetric;
	series: [string, number][];
}

export interface RewindPluginCard extends RewindCardBase {
	kind: 'plugin';
	winner: RewindPlugin;
	runners_up: (RewindPlugin & { value?: number; share?: number })[];
}

export interface RewindDeveloperCard extends RewindCardBase {
	kind: 'developer';
	winner: RewindDeveloper;
	runners_up: (RewindDeveloper & { value?: number })[];
}

export type RewindCard = RewindPluginCard | RewindDeveloperCard;

export interface RewindNumbers {
	plugins_start?: RewindPoint;
	plugins_end?: RewindPoint;
	developers_end?: RewindPoint;
	new_developers?: number;
	players_peak?: RewindPoint;
	players_avg_start?: RewindPoint;
	players_avg_end?: RewindPoint;
	released?: number;
	removed?: number;
	updates_published?: number;
}

export interface RewindStoryRemoval {
	name: string;
	display: string;
	removed_on: string | null;
	story: { title: string; summary: string };
}

export interface RewindPeakRemoval {
	name: string;
	display: string;
	removed_on: string | null;
	reason: string;
	peak: number;
}

export type RewindRemovals =
	| { count: number; by: 'story'; entries: RewindStoryRemoval[] }
	| { count: number; by: 'peak'; entries: RewindPeakRemoval[] };

export interface RewindUpdate {
	slug: string | null;
	label: string | null;
	kind: string | null;
	date: string | null;
	title: string | null;
	url: string | null;
}

export interface RewindMonthSummary {
	month: string;
	released: number;
	removed: number;
	top_gainer: { name: string; display: string; gain: number | null } | null;
	updates: string[];
}

export interface RewindChange {
	by: number;
	percent: number | null;
}

export type RewindChanges = Partial<
	Record<'plugins_end' | 'released' | 'removed' | 'updates_published' | 'developers_end' | 'new_developers' | 'players_peak' | 'players_avg_end', RewindChange>
>;

export interface RewindStatisticChange {
	text: string;
	direction: 'up' | 'down';
}

export interface RewindStatistic {
	key: string;
	label: string;
	value: string;
	note: string | null;
	change: RewindStatisticChange | null;
}

export function day(date: string | null | undefined): string {
	return date ? dayTitle(date, true) : '';
}

export function spanText(from: string | null, to: string | null): string | null {
	if (!from || !to || (from.endsWith('-01-01') && to.endsWith('-12-31'))) {
		return null;
	}

	return `${dayTitle(from)} to ${day(to)}`;
}

function shareText(share: number): string {
	return `${Number.isInteger(share) ? String(share) : share.toFixed(1)}%`;
}

export function runnerUpValue(entry: { value?: number; share?: number }): string | null {
	if (entry.value === undefined) {
		return null;
	}

	return entry.share === undefined ? formatNumber(entry.value) : `${formatNumber(entry.value)} · ${shareText(entry.share)}`;
}

export function keyNumber(card: RewindCard): string {
	return card.metric.share === undefined ? formatNumber(card.metric.value) : `${formatNumber(card.metric.value)} · ${shareText(card.metric.share)}`;
}

export function winnerName(card: RewindCard): string {
	return card.kind === 'developer' ? card.winner.name : card.winner.display;
}

function daysBetween(from: string, to: string): number | null {
	const start = parseDayMilliseconds(from);
	const end = parseDayMilliseconds(to);

	return start === null || end === null ? null : Math.round((end - start) / DAY_MILLISECONDS);
}

export function largestRise(series: readonly [string, number][], releasedOn: string | null): RewindRise | null {
	const points = series.map(([date, value]): RewindPoint => ({ date, value }));
	const daysAfterRelease = releasedOn !== null && points.length > 0 ? daysBetween(releasedOn, points[0].date) : null;

	if (releasedOn !== null && daysAfterRelease !== null && daysAfterRelease > 0 && daysAfterRelease <= SERIES_STEP_DAYS) {
		points.unshift({ date: releasedOn, value: 0 });
	}

	let runStart = 0;
	let riseStart = 0;
	let riseEnd = 0;
	let gain = 0;

	points.forEach((point, index) => {
		if (index > 0 && point.value < points[index - 1].value) {
			runStart = index;
		}

		if (point.value - points[runStart].value > gain) {
			gain = point.value - points[runStart].value;
			riseStart = runStart;
			riseEnd = index;
		}
	});

	if (gain === 0) {
		return null;
	}

	const slowStart = points[riseStart].value + gain * SLOW_START_SHARE;

	while (points[riseStart + 1].value <= slowStart) {
		riseStart += 1;
	}

	const from = points[riseStart];
	const to = points[riseEnd];
	const days = daysBetween(from.date, to.date);

	return days === null ? null : { from, to, days };
}

function durationText(days: number): string {
	const inWeeks = days <= LONGEST_IN_WEEKS_DAYS;
	const count = Math.max(1, Math.round(days / (inWeeks ? SERIES_STEP_DAYS : AVERAGE_MONTH_DAYS)));

	return `${count} ${pluralise(count, inWeeks ? 'week' : 'month')}`;
}

function riseText(card: RewindCard): string | null {
	const rise = largestRise(card.series, card.kind === 'plugin' ? card.winner.released_on : null);

	return rise === null ? null : `${formatNumber(rise.from.value)} to ${formatNumber(rise.to.value)} installs in ${durationText(rise.days)}`;
}

export function cardContext(card: RewindCard): string | null {
	const metric = card.metric;

	switch (card.key) {
		case 'most-popular-release':
			return metric.released_on ? `Released ${day(metric.released_on)}` : null;
		case 'fastest-growth':
			return riseText(card);
		case 'most-updated':
			return metric.installs !== undefined ? `${formatNumber(metric.installs)} installs` : null;
		case 'rising-star':
			return metric.first_release ? `First plugin released ${day(metric.first_release)}` : null;
	}

	if (metric.from && metric.to) {
		return `${dayTitle(metric.from)} to ${day(metric.to)}`;
	}

	return FIXED_LINES[card.key] ?? null;
}

export function winnerNote(card: RewindCard): string | null {
	if (card.kind === 'developer') {
		const count = card.winner.plugins;

		return count === null ? null : `${formatNumber(count)} ${pluralise(count, 'plugin')}`;
	}

	return card.winner.author ? `by ${card.winner.author}` : null;
}

function parseDayMilliseconds(date: string): number | null {
	const match = DATE_PATTERN.exec(date);

	return match ? Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])) : null;
}

export function seriesPoints(series: readonly [string, number][]): StatsSparklinePoint[] {
	const points: StatsSparklinePoint[] = [];
	let previous: number | null = null;

	for (const [date, value] of series) {
		const time = parseDayMilliseconds(date);

		if (time === null) {
			continue;
		}

		if (previous !== null && time - previous > SERIES_STEP_DAYS * DAY_MILLISECONDS) {
			points.push([date, null]);
		}

		points.push([date, value]);
		previous = time;
	}

	return points;
}

function signed(value: number): string {
	return `${value < 0 ? MINUS : '+'}${formatNumber(Math.abs(value))}`;
}

function statisticChange(change: RewindChange | undefined): RewindStatisticChange | null {
	if (!change || change.by === 0) {
		return null;
	}

	return {
		text: change.percent === null || change.percent === 0 ? signed(change.by) : `${signed(change.by)} (${signed(change.percent)}%)`,
		direction: change.by > 0 ? 'up' : 'down',
	};
}

function startNote(start: RewindPoint | undefined, change: RewindStatisticChange | null): string | null {
	return start && change === null ? `from ${formatNumber(start.value)}` : null;
}

export function yearStatistics(numbers: RewindNumbers, changes: RewindChanges = {}): RewindStatistic[] {
	const statistics: RewindStatistic[] = [];

	if (numbers.plugins_end) {
		const change = statisticChange(changes.plugins_end);

		statistics.push({
			key: 'plugins',
			label: 'Plugins on the hub',
			value: formatNumber(numbers.plugins_end.value),
			note: startNote(numbers.plugins_start, change),
			change,
		});
	}

	if (numbers.released !== undefined) {
		statistics.push({ key: 'released', label: 'Plugins released', value: formatNumber(numbers.released), note: null, change: statisticChange(changes.released) });
	}

	if (numbers.removed !== undefined) {
		statistics.push({ key: 'removed', label: 'Removals', value: formatNumber(numbers.removed), note: null, change: statisticChange(changes.removed) });
	}

	if (numbers.updates_published !== undefined) {
		statistics.push({ key: 'updates', label: 'Plugin updates published', value: formatNumber(numbers.updates_published), note: null, change: statisticChange(changes.updates_published) });
	}

	if (numbers.developers_end) {
		statistics.push({ key: 'developers', label: 'Developers with a listed plugin', value: formatNumber(numbers.developers_end.value), note: null, change: statisticChange(changes.developers_end) });
	}

	if (numbers.new_developers !== undefined) {
		statistics.push({ key: 'new-developers', label: 'New developers', value: formatNumber(numbers.new_developers), note: null, change: statisticChange(changes.new_developers) });
	}

	if (numbers.players_peak) {
		statistics.push({ key: 'players-peak', label: 'Peak OSRS player count', value: formatNumber(numbers.players_peak.value), note: day(numbers.players_peak.date), change: statisticChange(changes.players_peak) });
	}

	if (numbers.players_avg_end) {
		const change = statisticChange(changes.players_avg_end);

		statistics.push({
			key: 'players-average',
			label: 'Daily average players',
			value: formatNumber(numbers.players_avg_end.value),
			note: startNote(numbers.players_avg_start, change),
			change,
		});
	}

	return statistics;
}

export function monthName(month: string): string {
	return monthTitle(month).split(' ')[0] ?? month;
}

export function monthPart(month: string): string {
	return month.slice(5, 7);
}

export function monthLastDay(month: string): string {
	const last = new Date(Date.UTC(Number(month.slice(0, 4)), Number(monthPart(month)), 0)).getUTCDate();

	return `${month.slice(0, 7)}-${String(last).padStart(2, '0')}`;
}
