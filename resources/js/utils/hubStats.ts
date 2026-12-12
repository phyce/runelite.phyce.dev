import { dayTitle } from '@/utils/history';
import { formatDay, FULL_DAY_READINGS, parseDay, PRESETS } from '@/utils/installChart';
import type { DailyEntry, PresetId } from '@/utils/installChart';

export const WEEK_DAYS = 7;
export const DAILY_RANGE: PresetId = '7d';
const DAILY_RANGE_DAYS = PRESETS.find((preset) => preset.id === DAILY_RANGE)?.days ?? WEEK_DAYS;

export interface StatsLatest {
	value: number;
	from: string;
	to: string;
}

export type StatsSparklinePoint = readonly [string, number | null];

export interface StatsMetric {
	key: string;
	column: string;
	label: string;
	description: string;
	unit: string;
	unitOne: string;
	noun: string | null;
	nounOne: string | null;
	weekly: boolean;
	firstDay: string | null;
	gaps: StatsGap[];
	latest: StatsLatest | null;
	sparkline: StatsSparklinePoint[];
}

export interface StatsGap {
	from: string;
	to: string;
}

export interface HubStatsFile {
	columns: ReadonlyMap<string, number>;
	days: number[];
	rows: unknown[][];
	first: number;
	last: number;
	dayStartHourUtc: number;
}

export interface StatsPeriod {
	from: number;
	to: number;
	collected: number;
}

export interface MetricChart {
	entries: DailyEntry[];
	periods: ReadonlyMap<number, StatsPeriod>;
}

const requests = new Map<string, Promise<HubStatsFile | null>>();

export function parseHubStats(payload: unknown): HubStatsFile | null {
	if (typeof payload !== 'object' || payload === null) {
		return null;
	}

	const { success, data } = payload as { success?: unknown; data?: unknown };

	if (success !== true || typeof data !== 'object' || data === null) {
		return null;
	}

	const {
		columns: names,
		rows: list,
		day_start_hour_utc: dayStartHourUtc,
	} = data as {
		columns?: unknown;
		rows?: unknown;
		day_start_hour_utc?: unknown;
	};

	if (!Array.isArray(names) || !Array.isArray(list)) {
		return null;
	}

	const columns = new Map<string, number>();

	names.forEach((name, index) => {
		if (typeof name === 'string' && name !== '' && !columns.has(name)) {
			columns.set(name, index);
		}
	});

	const dateIndex = columns.get('date');

	if (dateIndex === undefined) {
		return null;
	}

	const byDay = new Map<number, unknown[]>();

	for (const row of list) {
		if (!Array.isArray(row)) {
			continue;
		}

		const day = parseDay(row[dateIndex]);

		if (day !== null) {
			byDay.set(day, row);
		}
	}

	if (byDay.size === 0) {
		return null;
	}

	const days = [...byDay.keys()].sort((left, right) => left - right);

	return {
		columns,
		days,
		rows: days.map((day) => byDay.get(day)!),
		first: days[0],
		last: days[days.length - 1],
		dayStartHourUtc:
			typeof dayStartHourUtc === 'number' &&
			Number.isFinite(dayStartHourUtc)
				? dayStartHourUtc
				: 0,
	};
}

export function loadHubStats(apiUrl: string): Promise<HubStatsFile | null> {
	let request = requests.get(apiUrl);

	if (!request) {
		request = fetch(`${apiUrl}/hub/stats`)
			.then((response) => (response.ok ? response.json() : null))
			.then((payload) => parseHubStats(payload))
			.catch(() => null)
			.then((file) => {
				if (file === null) {
					requests.delete(apiUrl);
				}

				return file;
			});
		requests.set(apiUrl, request);
	}

	return request;
}

function numericValue(value: unknown): number | null {
	return typeof value === 'number' && Number.isFinite(value) ? value : null;
}

export function weekStart(day: number): number {
	return day - ((day + 3) % WEEK_DAYS);
}

export function plotsWeekly(
	metric: Pick<StatsMetric, 'weekly'>,
	range: PresetId | null,
): boolean {
	return metric.weekly && range !== DAILY_RANGE;
}

export function plotsWeeklyForDays(
	metric: Pick<StatsMetric, 'weekly'>,
	shownDays: number,
): boolean {
	return metric.weekly && shownDays > DAILY_RANGE_DAYS;
}

export function metricChart(
	file: HubStatsFile,
	metric: Pick<StatsMetric, 'column' | 'weekly'>,
): MetricChart | null {
	const index = file.columns.get(metric.column);

	if (index === undefined) {
		return null;
	}

	if (!metric.weekly) {
		const entries: DailyEntry[] = [];

		file.days.forEach((day, position) => {
			const value = numericValue(file.rows[position][index]);

			if (value !== null) {
				entries.push([formatDay(day), value, FULL_DAY_READINGS]);
			}
		});

		return { entries, periods: new Map() };
	}

	const weeks = new Map<number, { sum: number; collected: number }>();
	const first =
		file.days.find(
			(day, position) =>
				numericValue(file.rows[position][index]) !== null,
		) ?? file.first;

	file.days.forEach((day, position) => {
		const value = numericValue(file.rows[position][index]);

		if (value === null) {
			return;
		}

		const monday = weekStart(day);
		const week = weeks.get(monday) ?? { sum: 0, collected: 0 };

		week.sum += value;
		week.collected += 1;
		weeks.set(monday, week);
	});

	const entries: DailyEntry[] = [];
	const periods = new Map<number, StatsPeriod>();

	for (const [monday, week] of weeks) {
		const sunday = monday + WEEK_DAYS - 1;

		if (sunday >= file.last) {
			continue;
		}

		const from = Math.max(monday, first);
		const sample = Math.floor((from + sunday) / 2);

		entries.push([formatDay(sample), week.sum, FULL_DAY_READINGS]);
		periods.set(sample, { from, to: sunday, collected: week.collected });
	}

	return { entries, periods };
}

export function formatStatisticValue(value: number): string {
	return Math.round(value).toLocaleString('en-US');
}

export function rangeTitle(from: string, to: string): string {
	if (from === to) {
		return dayTitle(from, true);
	}

	if (from.slice(0, 7) === to.slice(0, 7)) {
		return `${Number(from.slice(8, 10))} to ${dayTitle(to, true)}`;
	}

	const sameYear = from.slice(0, 4) === to.slice(0, 4);

	return `${dayTitle(from, !sameYear)} to ${dayTitle(to, true)}`;
}

export function periodSpan(
	periods: ReadonlyMap<number, StatsPeriod>,
	from: number,
	to: number,
): { from: number; to: number } | null {
	let first: StatsPeriod | null = null;
	let last: StatsPeriod | null = null;

	for (const [day, period] of periods) {
		if (day < from || day > to) {
			continue;
		}

		if (first === null || period.from < first.from) {
			first = period;
		}

		if (last === null || period.to > last.to) {
			last = period;
		}
	}

	return first && last ? { from: first.from, to: last.to } : null;
}

export function weekNote(period: StatsPeriod | undefined): string | null {
	if (!period || period.collected >= WEEK_DAYS) {
		return null;
	}

	return `From ${period.collected} of the week's ${WEEK_DAYS} days`;
}

export interface SparklineShape {
	line: string;
	area: string;
	dots: { x: number; y: number }[];
}

export function sparklineShape(
	points: readonly StatsSparklinePoint[],
	width: number,
	height: number,
	inset = 2,
): SparklineShape | null {
	const parsed = points
		.map(([date, value]) => ({ day: parseDay(date), value }))
		.filter(
			(point): point is { day: number; value: number | null } =>
				point.day !== null,
		);
	const values = parsed
		.map((point) => point.value)
		.filter((value): value is number => value !== null);

	if (values.length === 0) {
		return null;
	}

	const firstDay = parsed[0].day;
	const lastDay = parsed[parsed.length - 1].day;
	const low = Math.min(...values);
	const high = Math.max(...values);
	const round = (value: number): number => Math.round(value * 100) / 100;
	const xOf = (day: number): number =>
		round(
			lastDay === firstDay
				? width / 2
				: ((day - firstDay) / (lastDay - firstDay)) * width,
		);
	const yOf = (value: number): number =>
		round(
			high === low
				? height / 2
				: inset +
					  (1 - (value - low) / (high - low)) * (height - inset * 2),
		);
	const segments: { x: number; y: number }[][] = [];
	let segment: { x: number; y: number }[] = [];

	for (const point of parsed) {
		if (point.value === null) {
			if (segment.length > 0) {
				segments.push(segment);
			}

			segment = [];
			continue;
		}

		segment.push({ x: xOf(point.day), y: yOf(point.value) });
	}

	if (segment.length > 0) {
		segments.push(segment);
	}

	const lines = segments.filter((line) => line.length > 1);

	return {
		line: lines
			.map((line) =>
				line
					.map(
						(point, index) =>
							`${index === 0 ? 'M' : 'L'}${point.x} ${point.y}`,
					)
					.join(' '),
			)
			.join(' '),
		area: lines
			.map(
				(line) =>
					`M${line[0].x} ${height} ${line.map((point) => `L${point.x} ${point.y}`).join(' ')} L${line[line.length - 1].x} ${height} Z`,
			)
			.join(' '),
		dots: segments
			.filter((line) => line.length === 1)
			.map((line) => line[0]),
	};
}
