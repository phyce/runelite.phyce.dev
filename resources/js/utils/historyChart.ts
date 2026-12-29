import { DAY_MILLISECONDS, formatCount, parseDay } from '@/utils/installChart';

export type DayValue = readonly [number, number];

export interface ChartFrame {
	width: number;
	height: number;
	left: number;
	right: number;
	top: number;
	bottom: number;
	from: number;
	to: number;
}

export interface ChartTick {
	x: number;
	year: boolean;
}

export interface ChartLabel {
	x: number;
	text: string;
	year: boolean;
}

export interface HistoryChartShape {
	ticks: ChartTick[];
	labels: ChartLabel[];
	area: string;
	players: string;
	flags: number[];
}

const SHORT_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const PLOT_INSET = 4;
const PLOT_TOP = 14;
const PLOT_AXIS = 20;

const YEAR_LABEL_WIDTH = 30;
const QUARTER_LABEL_WIDTH = 18;
const YEAR_LABEL_OFFSET = 4;
const QUARTER_LABEL_OFFSET = 3;
const START_LABEL_OFFSET = 2;
const LABEL_GAP = 6;

interface MonthStart {
	day: number;
	year: number;
	month: number;
}

function isRecord(value: unknown): value is Record<string, unknown> {
	return value !== null && typeof value === 'object' && !Array.isArray(value);
}

function finite(value: unknown): number | null {
	return typeof value === 'number' && Number.isFinite(value) ? value : null;
}

function dailyValues(payload: unknown, field: string): DayValue[] | null {
	if (!isRecord(payload) || payload.success !== true || !isRecord(payload.data) || !Array.isArray(payload.data.days)) {
		return null;
	}

	const values = new Map<number, number>();

	for (const entry of payload.data.days) {
		const day = isRecord(entry) ? parseDay(entry.date) : null;
		const value = isRecord(entry) ? finite(entry[field]) : null;

		if (day !== null && value !== null) {
			values.set(day, value);
		}
	}

	return [...values.entries()].sort((left, right) => left[0] - right[0]);
}

export function pointerMayStartDrag(dragPointerId: number | null, pointerId: number): boolean {
	return dragPointerId === null || dragPointerId === pointerId;
}

export function pointerLeadsDrag(dragPointerId: number | null, pointerId: number): boolean {
	return dragPointerId !== null && dragPointerId === pointerId;
}

export function parsePlayersDaily(payload: unknown): DayValue[] | null {
	return dailyValues(payload, 'avg');
}

export function valueOn(series: readonly DayValue[], day: number): number | null {
	let low = 0;
	let high = series.length - 1;

	while (low <= high) {
		const middle = (low + high) >> 1;
		const current = series[middle][0];

		if (current === day) {
			return series[middle][1];
		}

		if (current < day) {
			low = middle + 1;
		} else {
			high = middle - 1;
		}
	}

	return null;
}

export function chartFrame(width: number, height: number, from: number, to: number): ChartFrame {
	return {
		width,
		height,
		left: PLOT_INSET,
		right: Math.max(PLOT_INSET + 1, width - PLOT_INSET),
		top: PLOT_TOP,
		bottom: Math.max(PLOT_TOP + 1, height - PLOT_AXIS),
		from,
		to: Math.max(from + 1, to),
	};
}

export function chartX(frame: ChartFrame, day: number): number {
	return frame.left + ((day - frame.from) / (frame.to - frame.from)) * (frame.right - frame.left);
}

export function chartDay(frame: ChartFrame, x: number): number {
	return frame.from + ((x - frame.left) / (frame.right - frame.left)) * (frame.to - frame.from);
}

function inFrame(series: readonly DayValue[], frame: ChartFrame): DayValue[] {
	return series.filter(([day]) => day >= frame.from && day < frame.to);
}

function linePath(points: readonly (readonly [number, number])[]): string {
	return points.map(([x, y], index) => `${index ? 'L' : 'M'}${x.toFixed(1)} ${y.toFixed(1)}`).join('');
}

function segments(series: readonly DayValue[]): DayValue[][] {
	const runs: DayValue[][] = [];
	let run: DayValue[] = [];

	for (const entry of series) {
		if (run.length && entry[0] !== run[run.length - 1][0] + 1) {
			runs.push(run);
			run = [];
		}

		run.push(entry);
	}

	if (run.length) {
		runs.push(run);
	}

	return runs;
}

function monthStarts(frame: ChartFrame): MonthStart[] {
	const starts: MonthStart[] = [];
	const start = new Date(frame.from * DAY_MILLISECONDS);
	let year = start.getUTCFullYear();
	let month = start.getUTCMonth() + 1;

	for (;;) {
		if (month > 11) {
			month = 0;
			year++;
		}

		const day = Math.round(Date.UTC(year, month, 1) / DAY_MILLISECONDS);

		if (day >= frame.to) {
			break;
		}

		starts.push({ day, year, month });
		month++;
	}

	return starts;
}

function monthTicks(frame: ChartFrame): ChartTick[] {
	return monthStarts(frame).map((start) => ({ x: chartX(frame, start.day), year: start.month === 0 }));
}

function monthLabel(frame: ChartFrame, start: MonthStart): ChartLabel {
	const isYear = start.month === 0;

	return {
		x: chartX(frame, start.day) + (isYear ? YEAR_LABEL_OFFSET : QUARTER_LABEL_OFFSET),
		text: isYear ? String(start.year) : SHORT_MONTHS[start.month],
		year: isYear,
	};
}

function labelWidth(label: ChartLabel): number {
	return label.year ? YEAR_LABEL_WIDTH : QUARTER_LABEL_WIDTH;
}

function hasRoom(before: ChartLabel | undefined, after: ChartLabel): boolean {
	return before === undefined || after.x - (before.x + labelWidth(before)) >= LABEL_GAP;
}

function everyLabelHasRoom(labels: readonly ChartLabel[]): boolean {
	return labels.every((label, index) => hasRoom(labels[index - 1], label));
}

export function chartLabels(frame: ChartFrame): ChartLabel[] {
	const starts = monthStarts(frame);
	const years = starts.filter((start) => start.month === 0).map((start) => monthLabel(frame, start));
	const quarters = starts.filter((start) => start.month % 3 === 0).map((start) => monthLabel(frame, start));
	const startLabel: ChartLabel = {
		x: frame.left + START_LABEL_OFFSET,
		text: String(new Date(frame.from * DAY_MILLISECONDS).getUTCFullYear()),
		year: true,
	};
	const startHasRoom = years.length === 0 || hasRoom(startLabel, years[0]);
	const candidates = [...(startHasRoom ? [startLabel] : []), ...(everyLabelHasRoom(quarters) ? quarters : years)];
	const labels: ChartLabel[] = [];

	for (const label of candidates) {
		if (label.x + labelWidth(label) <= frame.width && hasRoom(labels[labels.length - 1], label)) {
			labels.push(label);
		}
	}

	return labels;
}

export function historyChartShape(
	frame: ChartFrame,
	players: readonly DayValue[],
	flagDays: readonly number[],
): HistoryChartShape {
	const shownPlayers = inFrame(players, frame);
	const plotHeight = frame.bottom - frame.top;
	let area = '';
	let playersPath = '';

	if (shownPlayers.length) {
		const values = shownPlayers.map(([, value]) => value);
		const low = Math.min(...values) * 0.9;
		const high = Math.max(...values) * 1.04;
		const y = (value: number): number => frame.bottom - ((value - low) / (high - low || 1)) * plotHeight;

		for (const run of segments(shownPlayers)) {
			const points = run.map(([day, value]) => [chartX(frame, day), y(value)] as const);

			playersPath += linePath(points);

			if (points.length > 1) {
				area += `M${points[0][0].toFixed(1)} ${frame.bottom}${points.map(([x, pointY]) => `L${x.toFixed(1)} ${pointY.toFixed(1)}`).join('')}L${points[points.length - 1][0].toFixed(1)} ${frame.bottom}Z`;
			}
		}
	}

	return {
		ticks: monthTicks(frame),
		labels: chartLabels(frame),
		area,
		players: playersPath,
		flags: flagDays.filter((day) => day >= frame.from && day < frame.to).map((day) => chartX(frame, day)),
	};
}

function trimmed(value: number): string {
	return String(Number(value.toFixed(2)));
}

export function formatAxisValue(value: number): string {
	const size = Math.abs(value);

	if (size >= 1_000_000) {
		return `${trimmed(value / 1_000_000)}M`;
	}

	if (size >= 10_000) {
		return `${trimmed(value / 1_000)}K`;
	}

	return formatCount(value);
}
