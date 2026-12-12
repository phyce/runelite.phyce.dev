import { onMounted, readonly, shallowRef } from 'vue';
import type { Ref } from 'vue';

export type MonthStyle = 'long' | 'short';

export interface CalendarParts {
	year: number;
	month: number;
	day: number;
}

export interface DateParts extends CalendarParts {
	hour: number;
	minute: number;
}

export const LONG_MONTH_NAMES = [
	'January',
	'February',
	'March',
	'April',
	'May',
	'June',
	'July',
	'August',
	'September',
	'October',
	'November',
	'December',
];

export const SHORT_MONTH_NAMES = [
	'Jan',
	'Feb',
	'Mar',
	'Apr',
	'May',
	'Jun',
	'Jul',
	'Aug',
	'Sep',
	'Oct',
	'Nov',
	'Dec',
];

const CALENDAR_DAY_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;
const MINUTE_MILLISECONDS = 60_000;

const zoneFormatters = new Map<string, Intl.DateTimeFormat | null>();
const visitorZone = shallowRef('UTC');

function zoneFormatter(timeZone: string): Intl.DateTimeFormat | null {
	if (!zoneFormatters.has(timeZone)) {
		let formatter: Intl.DateTimeFormat | null;

		try {
			formatter = new Intl.DateTimeFormat('en-GB', {
				timeZone,
				year: 'numeric',
				month: 'numeric',
				day: 'numeric',
				hour: 'numeric',
				minute: 'numeric',
				hourCycle: 'h23',
			});
		} catch {
			formatter = null;
		}

		zoneFormatters.set(timeZone, formatter);
	}

	return zoneFormatters.get(timeZone) ?? null;
}

export function zonedParts(timestamp: number, timeZone: string): DateParts {
	const formatter = timeZone === 'UTC' ? null : zoneFormatter(timeZone);

	if (formatter === null) {
		const date = new Date(timestamp);

		return {
			year: date.getUTCFullYear(),
			month: date.getUTCMonth() + 1,
			day: date.getUTCDate(),
			hour: date.getUTCHours(),
			minute: date.getUTCMinutes(),
		};
	}

	const values: Partial<Record<Intl.DateTimeFormatPartTypes, number>> = {};

	for (const part of formatter.formatToParts(timestamp)) {
		if (part.type !== 'literal') {
			values[part.type] = Number(part.value);
		}
	}

	return {
		year: values.year ?? 0,
		month: values.month ?? 1,
		day: values.day ?? 1,
		hour: (values.hour ?? 0) % 24,
		minute: values.minute ?? 0,
	};
}

export function zoneOffset(timestamp: number, timeZone: string): number {
	const parts = zonedParts(timestamp, timeZone);
	const wall = Date.UTC(
		parts.year,
		parts.month - 1,
		parts.day,
		parts.hour,
		parts.minute,
	);

	return wall - Math.floor(timestamp / MINUTE_MILLISECONDS) * MINUTE_MILLISECONDS;
}

export function wallTimeToInstant(wall: number, timeZone: string): number {
	const guess = wall - zoneOffset(wall, timeZone);

	return wall - zoneOffset(guess, timeZone);
}

export function isCalendarDay(value: string): boolean {
	return CALENDAR_DAY_PATTERN.test(value);
}

export function calendarParts(value: string): CalendarParts | null {
	const match = CALENDAR_DAY_PATTERN.exec(value);

	if (!match) {
		return null;
	}

	const year = Number(match[1]);
	const month = Number(match[2]);
	const day = Number(match[3]);
	const check = new Date(Date.UTC(year, month - 1, day));

	if (
		check.getUTCFullYear() !== year ||
		check.getUTCMonth() !== month - 1 ||
		check.getUTCDate() !== day
	) {
		return null;
	}

	return { year, month, day };
}

export function instantParts(
	value: string | number,
	timeZone: string,
): DateParts | null {
	const timestamp = typeof value === 'number' ? value : Date.parse(value);

	return Number.isFinite(timestamp) ? zonedParts(timestamp, timeZone) : null;
}

export function sameDay(left: CalendarParts, right: CalendarParts): boolean {
	return (
		left.year === right.year &&
		left.month === right.month &&
		left.day === right.day
	);
}

export function dayText(
	parts: CalendarParts,
	month: MonthStyle = 'long',
	withYear = true,
): string {
	const names = month === 'long' ? LONG_MONTH_NAMES : SHORT_MONTH_NAMES;
	const label = `${parts.day} ${names[parts.month - 1] ?? ''}`;

	return withYear ? `${label} ${parts.year}` : label;
}

export function timeText(parts: Pick<DateParts, 'hour' | 'minute'>): string {
	return `${String(parts.hour).padStart(2, '0')}:${String(parts.minute).padStart(2, '0')}`;
}

export function dateTimeText(
	parts: DateParts,
	month: MonthStyle = 'long',
	withYear = true,
): string {
	return `${dayText(parts, month, withYear)}, ${timeText(parts)}`;
}

export function detectTimeZone(): string {
	try {
		const zone = new Intl.DateTimeFormat().resolvedOptions().timeZone;

		return zone && zoneFormatter(zone) !== null ? zone : 'UTC';
	} catch {
		return 'UTC';
	}
}

export function visitorTimeZone(): string {
	return visitorZone.value;
}

export function useVisitorTimeZone(): Readonly<Ref<string>> {
	onMounted(() => {
		visitorZone.value = detectTimeZone();
	});

	return readonly(visitorZone);
}
