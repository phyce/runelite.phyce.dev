import {
	dateTimeText,
	dayText,
	sameDay,
	SHORT_MONTH_NAMES,
	timeText,
	wallTimeToInstant,
	zonedParts,
	zoneOffset,
} from '@/utils/dates';

export const HOUR_MILLISECONDS = 3_600_000;
export const DAY_MILLISECONDS = 86_400_000;
export const HOURLY_MAXIMUM_DAYS = 14;
export const HOURLY_GAP_MINIMUM_MISSING = 4;
export const TAIL_READINGS = 24;
export const FULL_DAY_READINGS = 24;

export type DailyEntry = readonly [string, number, number];

export interface DailySeries {
	days: number[];
	values: number[];
	readings: number[];
	first: number;
	last: number;
	dayStartHourUtc: number;
}

export interface ChartWindow {
	from: number;
	to: number;
	tail: number | null;
}

export interface SeriesSample {
	x: number;
	y: number;
	day: number;
	readings: number | null;
}

export interface ChartPoint {
	x: number;
	y: number | null;
}

export interface TimeSpan {
	start: number;
	end: number;
}

export interface RawReading {
	at: number;
	value: number;
}

export type PresetId = '24h' | '7d' | '30d' | '180d' | '1y' | 'all';

export interface PresetDefinition {
	id: PresetId;
	label: string;
	days: number | null;
}

export const PRESETS: readonly PresetDefinition[] = [
	{ id: '24h', label: '24h', days: null },
	{ id: '7d', label: '7d', days: 7 },
	{ id: '30d', label: '30d', days: 30 },
	{ id: '180d', label: '180d', days: 180 },
	{ id: '1y', label: '1y', days: 365 },
	{ id: 'all', label: 'All', days: null },
];

export const DEFAULT_PRESET: PresetId = '30d';

export type MarkerStyle = 'line' | 'tick' | 'secondary';
export type MarkerTone = 'positive' | 'negative' | 'neutral';

export interface ChartMarker {
	at: number;
	style: MarkerStyle;
	tone: MarkerTone;
	label: string;
	title: string;
	priority: number;
	dateOnly: boolean;
	movable: boolean;
}

export interface PlacedMarker {
	marker: ChartMarker;
	at: number;
}

export const MARKER_EDGE_TOLERANCE_MILLISECONDS = 7 * DAY_MILLISECONDS;

export interface PluginEvent {
	type: string;
	at: string;
	detail: string | null;
}

export interface JoinedName {
	name: string;
	until: string;
}

export interface GameUpdate {
	at: number;
	label: string;
	kind: string | null;
	dateOnly: boolean;
}

const DATE_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;
const WINDOW_PARAMETERS = ['from', 'to', 'range', 'fromdate', 'todate'];
const LEGACY_RANGES: Record<string, PresetId> = {
	day: '24h',
	week: '7d',
	month: '30d',
	all: 'all',
};

export function parseDay(value: unknown): number | null {
	if (typeof value !== 'string') {
		return null;
	}

	const match = DATE_PATTERN.exec(value);

	if (!match) {
		return null;
	}

	const year = Number(match[1]);
	const month = Number(match[2]);
	const date = Number(match[3]);
	const timestamp = Date.UTC(year, month - 1, date);
	const parsed = new Date(timestamp);

	if (
		parsed.getUTCFullYear() !== year ||
		parsed.getUTCMonth() !== month - 1 ||
		parsed.getUTCDate() !== date
	) {
		return null;
	}

	return Math.round(timestamp / DAY_MILLISECONDS);
}

export function formatDay(day: number): string {
	return new Date(day * DAY_MILLISECONDS).toISOString().slice(0, 10);
}

export function dayStart(day: number, dayStartHourUtc: number): number {
	return day * DAY_MILLISECONDS + dayStartHourUtc * HOUR_MILLISECONDS;
}

export function dayOfTime(timestamp: number, dayStartHourUtc: number): number {
	return Math.floor((timestamp - dayStartHourUtc * HOUR_MILLISECONDS) / DAY_MILLISECONDS);
}

export function calendarDate(timestamp: number): string {
	return new Date(timestamp).toISOString().slice(0, 10);
}

export function yearOfDay(day: number): number {
	return new Date(day * DAY_MILLISECONDS).getUTCFullYear();
}

export function buildDailySeries(
	entries: readonly DailyEntry[],
	dayStartHourUtc = 0,
): DailySeries | null {
	const byDay = new Map<number, [number, number]>();

	for (const entry of entries) {
		if (!Array.isArray(entry)) {
			continue;
		}

		const day = parseDay(entry[0]);
		const value = Number(entry[1]);
		const readings = Number(entry[2]);

		if (day === null || !Number.isFinite(value)) {
			continue;
		}

		byDay.set(day, [
			value,
			Number.isFinite(readings) && readings > 0
				? Math.round(readings)
				: 0,
		]);
	}

	if (byDay.size === 0) {
		return null;
	}

	const days = [...byDay.keys()].sort((left, right) => left - right);

	return {
		days,
		values: days.map((day) => byDay.get(day)![0]),
		readings: days.map((day) => byDay.get(day)![1]),
		first: days[0],
		last: days[days.length - 1],
		dayStartHourUtc: Number.isFinite(dayStartHourUtc) ? dayStartHourUtc : 0,
	};
}

export function clampWindow(
	from: number,
	to: number,
	series: DailySeries,
	tail: number | null = null,
): ChartWindow {
	const low = Math.min(from, to);
	const high = Math.max(from, to);
	const clampedFrom = Math.min(Math.max(low, series.first), series.last);
	const clampedTo = Math.min(Math.max(high, series.first), series.last);

	return { from: clampedFrom, to: Math.max(clampedFrom, clampedTo), tail };
}

export function windowLength(window: ChartWindow): number {
	return window.to - window.from + 1;
}

export function windowsEqual(
	left: ChartWindow | null,
	right: ChartWindow | null,
): boolean {
	if (left === null || right === null) {
		return left === right;
	}

	return (
		left.from === right.from &&
		left.to === right.to &&
		left.tail === right.tail
	);
}

export function isPresetId(value: unknown): value is PresetId {
	return PRESETS.some((preset) => preset.id === value);
}

export function presetWindow(
	preset: PresetId,
	series: DailySeries,
): ChartWindow {
	if (preset === 'all') {
		return { from: series.first, to: series.last, tail: null };
	}

	if (preset === '24h') {
		let index = series.days.length - 1;
		let counted = 0;

		while (index > 0 && counted + series.readings[index] < TAIL_READINGS) {
			counted += series.readings[index];
			index--;
		}

		return {
			from: series.days[index],
			to: series.last,
			tail: TAIL_READINGS,
		};
	}

	const days =
		PRESETS.find((definition) => definition.id === preset)?.days ?? 1;

	return {
		from: Math.max(series.first, series.last - (days - 1)),
		to: series.last,
		tail: null,
	};
}

export function activePreset(
	window: ChartWindow | null,
	series: DailySeries | null,
	preferred: PresetId | null,
): PresetId | null {
	if (window === null || series === null) {
		return null;
	}

	const matches = PRESETS.filter((preset) =>
		windowsEqual(presetWindow(preset.id, series), window),
	).map((preset) => preset.id);

	if (matches.length === 0) {
		return null;
	}

	if (preferred !== null && matches.includes(preferred)) {
		return preferred;
	}

	return matches.includes('all') ? 'all' : matches[0];
}

export function isDefaultView(
	window: ChartWindow,
	series: DailySeries,
): boolean {
	return (
		windowsEqual(window, presetWindow('all', series)) ||
		windowsEqual(window, presetWindow(DEFAULT_PRESET, series))
	);
}

export function findDailyGaps(
	days: readonly number[],
	stepDays = 1,
): { from: number; to: number }[] {
	const gaps: { from: number; to: number }[] = [];

	for (let index = 1; index < days.length; index++) {
		if (days[index] - days[index - 1] > stepDays) {
			gaps.push({ from: days[index - 1] + 1, to: days[index] - 1 });
		}
	}

	return gaps;
}

export function dailyGapSpans(series: DailySeries, stepDays = 1): TimeSpan[] {
	return findDailyGaps(series.days, stepDays).map((gap) => ({
		start: dayStart(gap.from, series.dayStartHourUtc),
		end: dayStart(gap.to + 1, series.dayStartHourUtc),
	}));
}

export function dailySamples(series: DailySeries): SeriesSample[] {
	return series.days.map((day, index) => ({
		x: dayStart(day, series.dayStartHourUtc) + DAY_MILLISECONDS / 2,
		y: series.values[index],
		day,
		readings: series.readings[index],
	}));
}

export function snapReadings(raw: readonly RawReading[]): RawReading[] {
	const byHour = new Map<number, number>();
	const ordered = raw
		.filter(
			(reading) =>
				Number.isFinite(reading.at) && Number.isFinite(reading.value),
		)
		.sort((left, right) => left.at - right.at);

	for (const reading of ordered) {
		byHour.set(Math.round(reading.at / HOUR_MILLISECONDS) * HOUR_MILLISECONDS, reading.value);
	}

	return [...byHour.entries()]
		.sort((left, right) => left[0] - right[0])
		.map(([at, value]) => ({ at, value }));
}

export function findHourlyGaps(
	hours: readonly number[],
	start: number,
	end: number,
	dataBefore: boolean,
	dataAfter: boolean,
	minimumMissing = HOURLY_GAP_MINIMUM_MISSING,
): TimeSpan[] {
	const gaps: TimeSpan[] = [];
	let previous: number | null = dataBefore ? start - HOUR_MILLISECONDS : null;

	for (const hour of hours) {
		if (hour < start || hour >= end) {
			continue;
		}

		if (
			previous !== null &&
			Math.round((hour - previous) / HOUR_MILLISECONDS) - 1 >= minimumMissing
		) {
			gaps.push({ start: previous + HOUR_MILLISECONDS, end: hour });
		}

		previous = hour;
	}

	if (
		dataAfter &&
		previous !== null &&
		Math.round((end - previous) / HOUR_MILLISECONDS) - 1 >= minimumMissing
	) {
		gaps.push({ start: previous + HOUR_MILLISECONDS, end });
	}

	return gaps;
}

export function withBreaks(
	samples: readonly { x: number; y: number }[],
	gaps: readonly TimeSpan[],
): ChartPoint[] {
	const points: ChartPoint[] = [];
	let gapIndex = 0;

	for (let index = 0; index < samples.length; index++) {
		const sample = samples[index];

		if (index > 0) {
			const previous = samples[index - 1];

			while (gapIndex < gaps.length && gaps[gapIndex].end <= previous.x) {
				gapIndex++;
			}

			if (
				gapIndex < gaps.length &&
				gaps[gapIndex].start >= previous.x &&
				gaps[gapIndex].end <= sample.x
			) {
				points.push({ x: (previous.x + sample.x) / 2, y: null });
			}
		}

		points.push({ x: sample.x, y: sample.y });
	}

	return points;
}

export function isolatedIndexes(points: readonly ChartPoint[]): number[] {
	const isolated: number[] = [];

	for (let index = 0; index < points.length; index++) {
		if (points[index].y === null) {
			continue;
		}

		const before = index === 0 || points[index - 1].y === null;
		const after =
			index === points.length - 1 || points[index + 1].y === null;

		if (before && after) {
			isolated.push(index);
		}
	}

	return isolated;
}

export function lowerBound(
	values: readonly { x: number }[],
	x: number,
): number {
	let low = 0;
	let high = values.length;

	while (low < high) {
		const middle = (low + high) >> 1;

		if (values[middle].x < x) {
			low = middle + 1;
		} else {
			high = middle;
		}
	}

	return low;
}

export function upperBound(
	values: readonly { x: number }[],
	x: number,
): number {
	let low = 0;
	let high = values.length;

	while (low < high) {
		const middle = (low + high) >> 1;

		if (values[middle].x <= x) {
			low = middle + 1;
		} else {
			high = middle;
		}
	}

	return low;
}

export function nearestIndex(
	values: readonly { x: number }[],
	x: number,
	start = -Infinity,
	end = Infinity,
): number {
	const first = lowerBound(values, start);
	const last = upperBound(values, end) - 1;

	if (first > last) {
		return -1;
	}

	const index = Math.min(Math.max(lowerBound(values, x), first), last);

	if (
		index > first &&
		Math.abs(values[index - 1].x - x) <= Math.abs(values[index].x - x)
	) {
		return index - 1;
	}

	return index;
}

export interface WindowSummary {
	startX: number;
	startValue: number;
	endX: number;
	endValue: number;
	change: number;
	percent: number | null;
	peakX: number;
	peakValue: number;
	count: number;
}

export function summarise(
	samples: readonly { x: number; y: number }[],
	start: number,
	end: number,
): WindowSummary | null {
	const first = lowerBound(samples, start);
	const last = upperBound(samples, end) - 1;

	if (last < first) {
		return null;
	}

	let peak = first;

	for (let index = first + 1; index <= last; index++) {
		if (samples[index].y > samples[peak].y) {
			peak = index;
		}
	}

	const startValue = samples[first].y;
	const endValue = samples[last].y;
	const change = endValue - startValue;

	return {
		startX: samples[first].x,
		startValue,
		endX: samples[last].x,
		endValue,
		change,
		percent: startValue === 0 ? null : (change / startValue) * 100,
		peakX: samples[peak].x,
		peakValue: samples[peak].y,
		count: last - first + 1,
	};
}

export function formatCount(value: number): string {
	return Math.round(value).toLocaleString('en-US');
}

export function formatSigned(
	value: number,
	format: (value: number) => string = formatCount,
): string {
	const rounded = Math.round(value);

	if (rounded > 0) {
		return `+${format(rounded)}`;
	}

	if (rounded < 0) {
		return `-${format(-rounded)}`;
	}

	return format(0);
}

export function formatPercent(percent: number): string {
	const rounded =
		(Math.sign(percent) * Math.round(Math.abs(percent) * 10)) / 10;
	const sign = rounded > 0 ? '+' : rounded < 0 ? '-' : '';

	return `${sign}${Math.abs(rounded).toFixed(1)}%`;
}

export function formatDayLabel(day: number, withYear: boolean): string {
	const date = new Date(day * DAY_MILLISECONDS);
	const label = `${date.getUTCDate()} ${SHORT_MONTH_NAMES[date.getUTCMonth()]}`;

	return withYear ? `${label} ${date.getUTCFullYear()}` : label;
}

export function formatHour(timestamp: number, timeZone = 'UTC'): string {
	return timeText(zonedParts(timestamp, timeZone));
}

export function formatInstantLabel(
	timestamp: number,
	withYear: boolean,
	timeZone = 'UTC',
): string {
	return dateTimeText(zonedParts(timestamp, timeZone), 'short', withYear);
}

export function formatSinceLabel(
	previous: number,
	current: number,
	timeZone = 'UTC',
): string {
	const before = zonedParts(previous, timeZone);
	const after = zonedParts(current, timeZone);

	if (sameDay(before, after)) {
		return timeText(before);
	}

	return dateTimeText(before, 'short', before.year !== after.year);
}

export function rangeNeedsYear(
	from: number,
	to: number,
	currentYear: number,
): boolean {
	const fromYear = yearOfDay(from);
	const toYear = yearOfDay(to);

	return fromYear !== toYear || fromYear !== currentYear;
}

export function formatDayRange(
	from: number,
	to: number,
	currentYear: number,
): string {
	const withYear = rangeNeedsYear(from, to, currentYear);

	if (from === to) {
		return formatDayLabel(from, withYear);
	}

	return `${formatDayLabel(from, withYear)} to ${formatDayLabel(to, withYear)}`;
}

export interface DownloadRange {
	from: string;
	to: string;
	full: boolean;
}

export function installsRange(range: DownloadRange): string {
	return range.full ? 'full' : `${range.from}-to-${range.to}`;
}

const PERCENT_SHOWN_BELOW = 10_000;

function isPercentShown(percent: number | null): percent is number {
	return (
		percent !== null &&
		Math.round(Math.abs(percent) * 10) / 10 < PERCENT_SHOWN_BELOW
	);
}

export function changeText(
	summary: WindowSummary,
	valueLabel: string,
	format: (value: number) => string = formatCount,
): string {
	const percent = isPercentShown(summary.percent)
		? ` (${formatPercent(summary.percent)})`
		: '';

	return `${formatSigned(summary.change, format)} ${valueLabel}${percent}`;
}

export function singleValueText(
	summary: WindowSummary,
	valueLabel: string,
	format: (value: number) => string = formatCount,
): string {
	return `${format(summary.startValue)} ${valueLabel}`;
}

export interface SliceParts {
	range: string;
	figure: string;
}

export function sliceParts(
	from: number,
	to: number,
	summary: WindowSummary | null,
	currentYear: number,
	valueLabel: string,
	format: (value: number) => string = formatCount,
): SliceParts {
	const range = formatDayRange(from, to, currentYear);

	if (summary === null) {
		return { range, figure: 'no data' };
	}

	if (summary.count === 1) {
		return {
			range,
			figure: singleValueText(summary, valueLabel, format),
		};
	}

	return { range, figure: changeText(summary, valueLabel, format) };
}

export function sliceReadout(
	from: number,
	to: number,
	summary: WindowSummary | null,
	currentYear: number,
	valueLabel: string,
	format: (value: number) => string = formatCount,
): string {
	const parts = sliceParts(
		from,
		to,
		summary,
		currentYear,
		valueLabel,
		format,
	);

	return `${parts.range}: ${parts.figure}`;
}

export interface WindowParameters {
	window: ChartWindow | null;
	rewrite: boolean;
}

function windowFromDates(
	fromValue: string | null,
	toValue: string | null,
	series: DailySeries,
): ChartWindow | null {
	const from = parseDay(fromValue);
	const to = parseDay(toValue);

	if (from === null && to === null) {
		return null;
	}

	return clampWindow(from ?? series.first, to ?? series.last, series);
}

export function legacyRangeWindow(
	range: string | null,
	series: DailySeries,
): ChartWindow | null {
	if (range === null) {
		return null;
	}

	if (range === 'month-to-date') {
		const lastDate = new Date(series.last * DAY_MILLISECONDS);
		const monthStart = Math.round(
			Date.UTC(lastDate.getUTCFullYear(), lastDate.getUTCMonth(), 1) /
				DAY_MILLISECONDS,
		);

		return clampWindow(monthStart, series.last, series);
	}

	const preset = LEGACY_RANGES[range];

	return preset === undefined ? null : presetWindow(preset, series);
}

export function parseWindowParameters(
	search: string,
	series: DailySeries,
): WindowParameters {
	const searchParameters = new URLSearchParams(search);
	const rewrite = WINDOW_PARAMETERS.some((name) => searchParameters.has(name));
	let window: ChartWindow | null = null;

	if (searchParameters.has('from') || searchParameters.has('to')) {
		window = windowFromDates(searchParameters.get('from'), searchParameters.get('to'), series);
	}

	if (window === null && (searchParameters.has('fromdate') || searchParameters.has('todate'))) {
		window = windowFromDates(
			searchParameters.get('fromdate'),
			searchParameters.get('todate'),
			series,
		);
	}

	if (window === null) {
		window = legacyRangeWindow(searchParameters.get('range'), series);
	}

	return { window, rewrite };
}

export function windowSearch(
	search: string,
	window: ChartWindow | null,
): string {
	const searchParameters = new URLSearchParams(search);

	for (const name of WINDOW_PARAMETERS) {
		searchParameters.delete(name);
	}

	if (window !== null) {
		searchParameters.set('from', formatDay(window.from));
		searchParameters.set('to', formatDay(window.to));
	}

	const query = searchParameters.toString();

	return query === '' ? '' : `?${query}`;
}

export function daysToFetch(
	window: ChartWindow,
	cached: { has(day: number): boolean },
): { from: number; to: number } | null {
	let from: number | null = null;
	let to: number | null = null;

	for (let day = window.from; day <= window.to; day++) {
		if (!cached.has(day)) {
			from ??= day;
			to = day;
		}
	}

	return from === null || to === null ? null : { from, to };
}

export function readingsRequestDates(
	from: number,
	to: number,
	dayStartHourUtc: number,
): { fromDate: string; toDate: string } {
	return {
		fromDate: calendarDate(dayStart(from, dayStartHourUtc)),
		toDate: calendarDate(dayStart(to + 1, dayStartHourUtc) - 1),
	};
}

function niceSteps(rough: number): number[] {
	const magnitude = Math.pow(10, Math.floor(Math.log10(Math.max(rough, 1))));
	const steps: number[] = [];

	for (const scale of [magnitude / 10, magnitude, magnitude * 10]) {
		for (const factor of [1, 2, 2.5, 5]) {
			const step = factor * scale;

			if (step >= 1 && Number.isInteger(step)) {
				steps.push(step);
			}
		}
	}

	return [...new Set(steps)].sort((left, right) => left - right);
}

export function niceAxis(
	minimum: number,
	maximum: number,
	fromZero: boolean,
	targetTicks = 5,
): { minimum: number; maximum: number; step: number } {
	let low = fromZero ? Math.min(0, minimum) : minimum;
	let high = Math.max(maximum, low);

	if (high === low) {
		const pad = Math.max(1, Math.abs(high) * 0.01);
		high += pad;
		low = fromZero && low === 0 ? 0 : low - pad;
	}

	const span = high - low;
	high += span * 0.05;

	if (!fromZero) {
		const lowered = low - span * 0.03;
		low = minimum >= 0 ? Math.max(0, lowered) : lowered;
	}

	const limit = targetTicks + 2;
	const candidates = niceSteps((high - low) / targetTicks);
	const step =
		candidates.find(
			(candidate) =>
				Math.ceil(high / candidate) - Math.floor(low / candidate) <=
				limit,
		) ?? Math.max(1, Math.ceil((high - low) / targetTicks));

	return {
		minimum: Math.floor(low / step) * step,
		maximum: Math.ceil(high / step) * step,
		step,
	};
}

export interface AxisRange {
	minimum: number;
	maximum: number;
	step: number;
}

const MAXIMUM_AXIS_TICKS = 1000;

function decimalPlaces(value: number): number {
	let scale = 1;
	let places = 0;

	while (places < 20 && Math.round(value * scale) / scale !== value) {
		scale *= 10;
		places++;
	}

	return places;
}

function onAxisGrid(axis: AxisRange): boolean {
	const spaces = (axis.maximum - axis.minimum) / axis.step;

	return Math.abs(spaces - Math.round(spaces)) < 1e-6;
}

export function axisTicks(axis: AxisRange): number[] {
	const { minimum, maximum, step } = axis;

	if (!Number.isFinite(minimum) || !Number.isFinite(maximum)) {
		return [];
	}

	if (!Number.isFinite(step) || step <= 0 || maximum <= minimum) {
		return [maximum];
	}

	const values: number[] = [];

	if (!onAxisGrid(axis)) {
		const factor = Math.pow(10, decimalPlaces(step));
		const first = Math.ceil(minimum / step);
		const last = Math.min(Math.floor(maximum / step), first + MAXIMUM_AXIS_TICKS);

		for (let index = first; index <= last; index++) {
			values.push(Math.round(index * step * factor) / factor);
		}

		return values;
	}

	const count = Math.min(
		MAXIMUM_AXIS_TICKS,
		Math.max(1, Math.round((maximum - minimum) / step)),
	);
	const factor = Math.pow(
		10,
		Math.max(decimalPlaces(step), decimalPlaces(minimum)),
	);

	for (let index = 0; index < count; index++) {
		const value = Math.round((minimum + index * step) * factor) / factor;

		if (value >= maximum) {
			break;
		}

		values.push(value);
	}

	values.push(maximum);

	return values;
}

export function axisLabels(
	axis: AxisRange,
	format: (value: number) => string,
): string[] {
	return axisTicks(axis).map(format);
}

export function axesEqual(
	left: AxisRange | null,
	right: AxisRange | null,
): boolean {
	if (left === null || right === null) {
		return left === right;
	}

	return (
		left.minimum === right.minimum &&
		left.maximum === right.maximum &&
		left.step === right.step
	);
}

export function stepAxisHold(
	held: AxisRange,
	fit: AxisRange,
	fromZero: boolean,
): AxisRange {
	const below = fit.minimum < held.minimum;
	const above = fit.maximum > held.maximum;

	if (!below && !above) {
		return held;
	}

	const grown = niceAxis(
		Math.min(held.minimum, fit.minimum),
		Math.max(held.maximum, fit.maximum),
		fromZero,
	);

	return {
		minimum: below ? grown.minimum : held.minimum,
		maximum: above ? grown.maximum : held.maximum,
		step: grown.step,
	};
}

export function startAxisHold(
	onScreen: AxisRange | null,
	fit: AxisRange,
	fromZero: boolean,
): AxisRange {
	return onScreen ? stepAxisHold(onScreen, fit, fromZero) : fit;
}

export function axisTarget(held: AxisRange | null, fit: AxisRange): AxisRange {
	return held ?? fit;
}

export const AXIS_EASE_MILLISECONDS = 200;

const AXIS_MAXIMUM_SPACES = 7;

export interface AxisEase {
	from: AxisRange;
	to: AxisRange;
	start: number;
}

export function easeOutProgress(
	elapsed: number,
	duration = AXIS_EASE_MILLISECONDS,
): number {
	if (duration <= 0 || elapsed >= duration) {
		return 1;
	}

	if (elapsed <= 0) {
		return 0;
	}

	const remaining = 1 - elapsed / duration;

	return 1 - remaining * remaining * remaining;
}

function fitsAxisSpaces(minimum: number, maximum: number, step: number): boolean {
	return (
		Number.isFinite(step) &&
		step > 0 &&
		Math.floor(maximum / step) - Math.ceil(minimum / step) <= AXIS_MAXIMUM_SPACES
	);
}

export function axisBetween(
	from: AxisRange,
	to: AxisRange,
	progress: number,
): AxisRange {
	if (progress <= 0) {
		return from;
	}

	if (progress >= 1) {
		return to;
	}

	const minimum = from.minimum + (to.minimum - from.minimum) * progress;
	const maximum = from.maximum + (to.maximum - from.maximum) * progress;
	const step =
		[to.step, from.step].find((candidate) =>
			fitsAxisSpaces(minimum, maximum, candidate),
		) ?? Math.max(to.step, from.step);

	return { minimum, maximum, step };
}

export function easedAxis(
	ease: AxisEase,
	now: number,
	duration = AXIS_EASE_MILLISECONDS,
): AxisRange {
	return axisBetween(
		ease.from,
		ease.to,
		easeOutProgress(now - ease.start, duration),
	);
}

export function easeAxisTo(
	running: AxisEase | null,
	shown: AxisRange,
	to: AxisRange,
	now: number,
): AxisEase {
	return {
		from: running ? easedAxis(running, now) : shown,
		to,
		start: now,
	};
}

type TickUnit = 'hour' | 'day' | 'month' | 'year';

const TICK_STEPS: readonly { unit: TickUnit; size: number; approximateDuration: number }[] =
	[
		{ unit: 'hour', size: 1, approximateDuration: HOUR_MILLISECONDS },
		{ unit: 'hour', size: 2, approximateDuration: 2 * HOUR_MILLISECONDS },
		{ unit: 'hour', size: 3, approximateDuration: 3 * HOUR_MILLISECONDS },
		{ unit: 'hour', size: 6, approximateDuration: 6 * HOUR_MILLISECONDS },
		{ unit: 'hour', size: 12, approximateDuration: 12 * HOUR_MILLISECONDS },
		{ unit: 'day', size: 1, approximateDuration: DAY_MILLISECONDS },
		{ unit: 'day', size: 2, approximateDuration: 2 * DAY_MILLISECONDS },
		{ unit: 'day', size: 3, approximateDuration: 3 * DAY_MILLISECONDS },
		{ unit: 'day', size: 7, approximateDuration: 7 * DAY_MILLISECONDS },
		{ unit: 'day', size: 14, approximateDuration: 14 * DAY_MILLISECONDS },
		{ unit: 'month', size: 1, approximateDuration: 30.44 * DAY_MILLISECONDS },
		{ unit: 'month', size: 2, approximateDuration: 60.88 * DAY_MILLISECONDS },
		{ unit: 'month', size: 3, approximateDuration: 91.31 * DAY_MILLISECONDS },
		{ unit: 'month', size: 6, approximateDuration: 182.62 * DAY_MILLISECONDS },
		{ unit: 'year', size: 1, approximateDuration: 365.25 * DAY_MILLISECONDS },
		{ unit: 'year', size: 2, approximateDuration: 730.5 * DAY_MILLISECONDS },
		{ unit: 'year', size: 5, approximateDuration: 1826.25 * DAY_MILLISECONDS },
	];

const MONDAY_OFFSET = 4 * DAY_MILLISECONDS;

export function timeTicks(
	start: number,
	end: number,
	maximumTicks: number,
	timeZone = 'UTC',
): { value: number; label: string }[] {
	if (!(end > start)) {
		return [];
	}

	const limit = Math.max(2, maximumTicks);
	const step =
		TICK_STEPS.find(
			(candidate) =>
				Math.floor((end - start) / candidate.approximateDuration) + 1 <= limit,
		) ?? TICK_STEPS[TICK_STEPS.length - 1];
	const values: number[] = [];

	if (step.unit === 'hour' || step.unit === 'day') {
		const interval =
			step.unit === 'hour' ? step.size * HOUR_MILLISECONDS : step.size * DAY_MILLISECONDS;
		const offset =
			step.unit === 'day' && step.size >= 7 ? MONDAY_OFFSET : 0;
		const wallStart = start + zoneOffset(start, timeZone);
		const wallEnd = end + zoneOffset(end, timeZone);

		for (
			let wall =
				Math.ceil((wallStart - offset) / interval) * interval + offset;
			wall <= wallEnd;
			wall += interval
		) {
			const value = wallTimeToInstant(wall, timeZone);

			if (
				value >= start &&
				value <= end &&
				value + zoneOffset(value, timeZone) === wall &&
				value !== values[values.length - 1]
			) {
				values.push(value);
			}
		}
	} else {
		const startDate = new Date(start);
		let year = startDate.getUTCFullYear();
		let month = step.unit === 'year' ? 0 : startDate.getUTCMonth();

		for (let guard = 0; guard < 1000; guard++) {
			const value = Date.UTC(year, month, 1);

			if (value > end) {
				break;
			}

			const aligned =
				step.unit === 'year'
					? year % step.size === 0
					: month % step.size === 0;

			if (value >= start && aligned) {
				values.push(value);
			}

			if (step.unit === 'year') {
				year++;
			} else {
				month++;

				if (month === 12) {
					month = 0;
					year++;
				}
			}
		}
	}

	return values.map((value, index) => ({
		value,
		label: tickLabel(
			value,
			step.unit,
			index === 0 ? null : values[index - 1],
			timeZone,
		),
	}));
}

function tickLabel(
	value: number,
	unit: TickUnit,
	previous: number | null,
	timeZone: string,
): string {
	const date = new Date(value);

	if (unit === 'year') {
		return String(date.getUTCFullYear());
	}

	if (unit === 'month') {
		return date.getUTCMonth() === 0
			? String(date.getUTCFullYear())
			: SHORT_MONTH_NAMES[date.getUTCMonth()];
	}

	const parts = zonedParts(value, timeZone);

	if (unit === 'hour' && (parts.hour !== 0 || parts.minute !== 0)) {
		return timeText(parts);
	}

	const yearChanged =
		previous !== null && zonedParts(previous, timeZone).year !== parts.year;

	return dayText(parts, 'short', yearChanged);
}

export interface LabelRequest {
	anchor: number;
	width: number;
	priority: number;
}

export function placeLabels(
	requests: readonly LabelRequest[],
	left: number,
	right: number,
	offset = 4,
	gap = 6,
	avoidOnLeft: readonly number[] = [],
): (number | null)[] {
	const order = requests
		.map((request, index) => ({ request, index }))
		.sort(
			(firstEntry, secondEntry) =>
				secondEntry.request.priority - firstEntry.request.priority ||
				firstEntry.request.anchor - secondEntry.request.anchor ||
				firstEntry.index - secondEntry.index,
		);
	const placed: [number, number][] = [];
	const positions: (number | null)[] = requests.map(() => null);

	for (const { request, index } of order) {
		const candidates = [
			request.anchor + offset,
			request.anchor - offset - request.width,
		];

		for (const start of candidates) {
			const end = start + request.width;

			if (start < left || end > right) {
				continue;
			}

			if (
				start < request.anchor &&
				avoidOnLeft.some(
					(line) => line >= start - gap && line < request.anchor - 1,
				)
			) {
				continue;
			}

			if (
				placed.some(
					([placedStart, placedEnd]) =>
						start < placedEnd + gap && end + gap > placedStart,
				)
			) {
				continue;
			}

			placed.push([start, end]);
			positions[index] = start;
			break;
		}
	}

	return positions;
}

export function placeMarkers(
	markers: readonly ChartMarker[],
	view: TimeSpan,
	window: ChartWindow,
	series: Pick<DailySeries, 'first' | 'last' | 'dayStartHourUtc'>,
	tolerance: number = MARKER_EDGE_TOLERANCE_MILLISECONDS,
): PlacedMarker[] {
	const dataStart = dayStart(series.first, series.dayStartHourUtc);
	const dataEnd = dayStart(series.last + 1, series.dayStartHourUtc);
	const showsDataStart =
		window.from === series.first && view.start <= dataStart;
	const showsDataEnd = window.to === series.last;
	const placed: PlacedMarker[] = [];

	for (const marker of markers) {
		if (marker.at >= view.start && marker.at <= view.end) {
			placed.push({ marker, at: marker.at });
		} else if (!marker.movable) {
			continue;
		} else if (
			showsDataStart &&
			marker.at < dataStart &&
			dataStart - marker.at <= tolerance
		) {
			placed.push({ marker, at: view.start });
		} else if (
			showsDataEnd &&
			marker.at > view.end &&
			marker.at - dataEnd <= tolerance
		) {
			placed.push({ marker, at: view.end });
		}
	}

	return placed;
}

export function labelPriority(placed: PlacedMarker): number {
	return placed.at === placed.marker.at
		? placed.marker.priority
		: placed.marker.priority - 0.5;
}

function parseTimestamp(
	value: unknown,
): { at: number; dateOnly: boolean } | null {
	if (typeof value !== 'string' || value.trim() === '') {
		return null;
	}

	const day = parseDay(value.trim());

	if (day !== null) {
		return { at: day * DAY_MILLISECONDS, dateOnly: true };
	}

	const at = Date.parse(value);

	return Number.isFinite(at) ? { at, dateOnly: false } : null;
}

export function parseGameUpdates(payload: unknown): GameUpdate[] {
	if (
		payload === null ||
		typeof payload !== 'object' ||
		(payload as { success?: unknown }).success !== true
	) {
		return [];
	}

	const data = (payload as { data?: unknown }).data;
	const entries = Array.isArray(data)
		? data
		: Array.isArray((data as { updates?: unknown } | null)?.updates)
		  ? (data as { updates: unknown[] }).updates
		  : [];
	const updates: GameUpdate[] = [];

	for (const entry of entries) {
		if (entry === null || typeof entry !== 'object') {
			continue;
		}

		const record = entry as Record<string, unknown>;

		if (
			record.major !== true ||
			typeof record.label !== 'string' ||
			record.label.trim() === ''
		) {
			continue;
		}

		const timestamp = parseTimestamp(record.date);

		if (timestamp === null) {
			continue;
		}

		updates.push({
			at: timestamp.at,
			label: record.label.trim(),
			kind:
				typeof record.kind === 'string' && record.kind !== ''
					? record.kind
					: null,
			dateOnly: timestamp.dateOnly,
		});
	}

	return updates.sort((left, right) => left.at - right.at);
}

const gameUpdateRequests = new Map<string, Promise<GameUpdate[]>>();

function answeredWithSuccess(payload: unknown): boolean {
	return (
		payload !== null &&
		typeof payload === 'object' &&
		(payload as { success?: unknown }).success === true
	);
}

export function loadGameUpdates(apiUrl: string): Promise<GameUpdate[]> {
	const kept = gameUpdateRequests.get(apiUrl);

	if (kept) {
		return kept;
	}

	const request: Promise<GameUpdate[]> = fetch(`${apiUrl}/osrs/updates`)
		.then((response) => (response.ok ? response.json() : null))
		.catch(() => null)
		.then((payload: unknown) => {
			if (answeredWithSuccess(payload)) {
				return parseGameUpdates(payload);
			}

			if (gameUpdateRequests.get(apiUrl) === request) {
				gameUpdateRequests.delete(apiUrl);
			}

			return [];
		});

	gameUpdateRequests.set(apiUrl, request);

	return request;
}

export function eventMarkers(
	events: readonly PluginEvent[],
	currentName: string,
): ChartMarker[] {
	const markers: ChartMarker[] = [];
	const renames = events
		.filter((event) => event.type === 'renamed')
		.map((event) => ({ event, at: Date.parse(event.at) }))
		.filter((rename) => Number.isFinite(rename.at))
		.sort((left, right) => left.at - right.at);

	for (const event of events) {
		const at = Date.parse(event.at);

		if (!Number.isFinite(at)) {
			continue;
		}

		if (event.type === 'released') {
			markers.push({
				at,
				style: 'line',
				tone: 'positive',
				label: 'Released',
				title: 'Released',
				priority: 2,
				dateOnly: false,
				movable: true,
			});
		} else if (event.type === 'removed') {
			markers.push({
				at,
				style: 'line',
				tone: 'negative',
				label: 'Removed',
				title: 'Removed',
				priority: 2,
				dateOnly: false,
				movable: true,
			});
		} else if (event.type === 'restored') {
			markers.push({
				at,
				style: 'line',
				tone: 'positive',
				label: 'Restored',
				title: 'Restored',
				priority: 2,
				dateOnly: false,
				movable: true,
			});
		} else if (event.type === 'renamed') {
			const position = renames.findIndex(
				(rename) => rename.event === event,
			);
			const newName = renames[position + 1]?.event.detail || currentName;
			const title = event.detail
				? `Renamed from ${event.detail} to ${newName}`
				: 'Renamed';
			markers.push({
				at,
				style: 'line',
				tone: 'neutral',
				label: 'Renamed',
				title,
				priority: 2,
				dateOnly: false,
				movable: true,
			});
		} else if (event.type === 'updated') {
			markers.push({
				at,
				style: 'tick',
				tone: 'neutral',
				label: 'Updated',
				title: 'Updated',
				priority: 0,
				dateOnly: false,
				movable: false,
			});
		}
	}

	return markers.sort((left, right) => left.at - right.at);
}

export function gameUpdateMarkers(
	updates: readonly GameUpdate[],
): ChartMarker[] {
	return updates.map((update) => ({
		at: update.at,
		style: 'secondary',
		tone: 'neutral',
		label: update.label,
		title: update.kind ? `${update.label} (${update.kind})` : update.label,
		priority: 1,
		dateOnly: update.dateOnly,
		movable: false,
	}));
}

export function parseJoined(value: unknown): JoinedName[] {
	if (!Array.isArray(value)) {
		return [];
	}

	return value
		.filter(
			(entry): entry is JoinedName =>
				entry !== null &&
				typeof entry === 'object' &&
				typeof entry.name === 'string' &&
				parseDay(entry.until) !== null,
		)
		.map((entry) => ({ name: entry.name, until: entry.until }))
		.sort((left, right) => left.until.localeCompare(right.until));
}

export function joinedNameOn(
	joined: readonly JoinedName[],
	day: string,
): string | null {
	return joined.find((entry) => day <= entry.until)?.name ?? null;
}

export function parseDailyPayload(payload: unknown): {
	days: DailyEntry[];
	events: PluginEvent[];
	joined: JoinedName[];
	dayStartHourUtc: number;
} | null {
	if (
		payload === null ||
		typeof payload !== 'object' ||
		(payload as { success?: unknown }).success !== true
	) {
		return null;
	}

	const data = (payload as { data?: unknown }).data;

	if (data === null || typeof data !== 'object') {
		return null;
	}

	const record = data as Record<string, unknown>;
	const days = Array.isArray(record.days)
		? (record.days.filter(
			  (entry) => Array.isArray(entry) && entry.length >= 3,
		  ) as DailyEntry[])
		: [];
	const events = Array.isArray(record.events)
		? record.events
			  .filter(
				  (event): event is PluginEvent =>
					  event !== null &&
					  typeof event === 'object' &&
					  typeof event.type === 'string' &&
					  typeof event.at === 'string',
			  )
			  .map((event) => ({
				  type: event.type,
				  at: event.at,
				  detail:
					  typeof event.detail === 'string' ? event.detail : null,
			  }))
		: [];
	const hour = Number(record.day_start_hour_utc);

	return {
		days,
		events,
		joined: parseJoined(record.joined),
		dayStartHourUtc:
			Number.isInteger(hour) && hour >= 0 && hour < 24 ? hour : 0,
	};
}
