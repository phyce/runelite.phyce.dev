import { describe, expect, it } from 'vitest';
import {
	detectTimeZone,
	visitorTimeZone,
	wallTimeToInstant,
	zonedParts,
	zoneOffset,
} from '@/utils/dates';
import {
	formatChartDate,
	formatDate,
	formatDateTime,
} from '@/utils/formatting';

const HOUR_MILLISECONDS = 3_600_000;
const ZONES = [
	'UTC',
	'America/Los_Angeles',
	'Asia/Tokyo',
	'Europe/London',
] as const;

describe('the one date format', () => {
	it('writes a date day first with the long month', () => {
		expect(formatDate('2026-10-05T12:00:00Z', 'UTC')).toBe(
			'5 October 2026',
		);
	});

	it('writes the short form with three letter months, September included', () => {
		expect(formatDate('2026-10-05T12:00:00Z', 'UTC', 'short')).toBe(
			'5 Oct 2026',
		);
		expect(formatDate('2026-09-05T12:00:00Z', 'UTC', 'short')).toBe(
			'5 Sep 2026',
		);
		expect(formatChartDate('2026-09-05T12:00:00Z', false, 'UTC')).toBe(
			'5 Sep 2026',
		);
	});

	it('adds a 24-hour time after a comma', () => {
		expect(formatDateTime('2026-10-05T14:05:00Z', 'UTC')).toBe(
			'5 Oct 2026, 14:05',
		);
		expect(formatDateTime('2026-10-05T14:05:00Z', 'UTC', 'long')).toBe(
			'5 October 2026, 14:05',
		);
		expect(formatDateTime('2026-10-05T00:00:00Z', 'UTC')).toBe(
			'5 Oct 2026, 00:00',
		);
		expect(formatChartDate('2026-10-05T21:40:00Z', true, 'UTC')).toBe(
			'21:40',
		);
	});

	it('prints nothing for a value that is not a date', () => {
		expect(formatDate('soon', 'UTC')).toBe('');
		expect(formatDateTime('', 'UTC')).toBe('');
		expect(formatDate('2026-02-30', 'UTC')).toBe('');
	});
});

describe('an instant', () => {
	const lateInTheUtcDay = '2026-10-05T23:30:00Z';
	const earlyInTheUtcDay = '2026-10-05T03:30:00Z';

	it('is written in the zone it is given, so the zones disagree about the day', () => {
		expect(
			ZONES.map((zone) => formatDateTime(lateInTheUtcDay, zone)),
		).toEqual([
			'5 Oct 2026, 23:30',
			'5 Oct 2026, 16:30',
			'6 Oct 2026, 08:30',
			'6 Oct 2026, 00:30',
		]);
		expect(ZONES.map((zone) => formatDate(earlyInTheUtcDay, zone))).toEqual(
			[
				'5 October 2026',
				'4 October 2026',
				'5 October 2026',
				'5 October 2026',
			],
		);
	});

	it('is shown nine hours ahead in Tokyo and never carries a zone label', () => {
		const tokyo = formatDateTime('2026-11-20T18:00:00Z', 'Asia/Tokyo');

		expect(tokyo).toBe('21 Nov 2026, 03:00');
		expect(tokyo).not.toMatch(/UTC|GMT|JST/);
	});

	it('follows London across the end of summer time', () => {
		expect(formatDateTime('2026-10-25T00:30:00Z', 'Europe/London')).toBe(
			'25 Oct 2026, 01:30',
		);
		expect(formatDateTime('2026-10-25T01:30:00Z', 'Europe/London')).toBe(
			'25 Oct 2026, 01:30',
		);
		expect(formatDateTime('2026-10-25T12:00:00Z', 'Europe/London')).toBe(
			'25 Oct 2026, 12:00',
		);
		expect(formatDateTime('2026-10-24T12:00:00Z', 'Europe/London')).toBe(
			'24 Oct 2026, 13:00',
		);
	});

	it('follows Los Angeles across the start and end of daylight saving time', () => {
		expect(
			formatDateTime('2026-03-08T09:30:00Z', 'America/Los_Angeles'),
		).toBe('8 Mar 2026, 01:30');
		expect(
			formatDateTime('2026-03-08T10:30:00Z', 'America/Los_Angeles'),
		).toBe('8 Mar 2026, 03:30');
		expect(
			formatDateTime('2026-11-01T08:30:00Z', 'America/Los_Angeles'),
		).toBe('1 Nov 2026, 01:30');
		expect(
			formatDateTime('2026-11-01T09:30:00Z', 'America/Los_Angeles'),
		).toBe('1 Nov 2026, 01:30');
	});

	it('accepts timestamps with an offset or fractional seconds', () => {
		expect(formatDateTime('2026-10-05T23:30:00+02:00', 'UTC')).toBe(
			'5 Oct 2026, 21:30',
		);
		expect(formatDateTime('2020-01-01T00:00:00.000Z', 'Asia/Tokyo')).toBe(
			'1 Jan 2020, 09:00',
		);
	});

	it('falls back to UTC for a zone the browser does not know', () => {
		expect(formatDateTime(lateInTheUtcDay, 'Not/AZone')).toBe(
			'5 Oct 2026, 23:30',
		);
	});
});

describe('a calendar day', () => {
	it('is the same date in every zone', () => {
		for (const zone of [
			...ZONES,
			'Pacific/Kiritimati',
			'Pacific/Pago_Pago',
		]) {
			expect(formatDate('2026-10-05', zone)).toBe('5 October 2026');
			expect(formatDate('2026-01-01', zone, 'short')).toBe('1 Jan 2026');
			expect(formatDateTime('2026-12-31', zone)).toBe('31 Dec 2026');
		}
	});

	it('differs from the same date written as a midnight instant west of UTC', () => {
		expect(formatDate('2026-10-05T00:00:00Z', 'America/Los_Angeles')).toBe(
			'4 October 2026',
		);
		expect(formatDate('2026-10-05', 'America/Los_Angeles')).toBe(
			'5 October 2026',
		);
	});
});

describe('time zone maths', () => {
	it('gives the offset of a zone at an instant, summer time and half hours included', () => {
		const summer = Date.parse('2026-07-01T12:00:00Z');
		const winter = Date.parse('2026-12-01T12:00:00Z');

		expect(zoneOffset(summer, 'Europe/London')).toBe(HOUR_MILLISECONDS);
		expect(zoneOffset(winter, 'Europe/London')).toBe(0);
		expect(zoneOffset(summer, 'America/Los_Angeles')).toBe(-7 * HOUR_MILLISECONDS);
		expect(zoneOffset(winter, 'America/Los_Angeles')).toBe(-8 * HOUR_MILLISECONDS);
		expect(zoneOffset(winter, 'Asia/Tokyo')).toBe(9 * HOUR_MILLISECONDS);
		expect(zoneOffset(winter, 'Asia/Kolkata')).toBe(5.5 * HOUR_MILLISECONDS);
		expect(zoneOffset(winter, 'UTC')).toBe(0);
	});

	it('turns a wall clock time back into the instant it names', () => {
		expect(
			wallTimeToInstant(Date.UTC(2026, 6, 1, 12), 'Europe/London'),
		).toBe(Date.parse('2026-07-01T11:00:00Z'));
		expect(
			wallTimeToInstant(Date.UTC(2026, 10, 1, 3), 'America/Los_Angeles'),
		).toBe(Date.parse('2026-11-01T11:00:00Z'));
		expect(wallTimeToInstant(Date.UTC(2026, 10, 21, 0), 'Asia/Tokyo')).toBe(
			Date.parse('2026-11-20T15:00:00Z'),
		);
	});

	it('reads the parts of an instant without the process zone leaking in', () => {
		expect(zonedParts(Date.parse('2026-10-05T23:30:00Z'), 'UTC')).toEqual({
			year: 2026,
			month: 10,
			day: 5,
			hour: 23,
			minute: 30,
		});
		expect(
			zonedParts(Date.parse('2026-12-31T15:00:00Z'), 'Asia/Tokyo'),
		).toEqual({ year: 2027, month: 1, day: 1, hour: 0, minute: 0 });
	});

	it('runs these tests in a zone west of UTC, so a stray local-time call would show', () => {
		expect(detectTimeZone()).toBe('America/Los_Angeles');
		expect(new Date('2026-10-05T03:30:00Z').getDate()).toBe(4);
	});

	it('starts in UTC, so the default formatter matches the server', () => {
		expect(visitorTimeZone()).toBe('UTC');
		expect(formatDateTime('2026-10-05T03:30:00Z')).toBe(
			'5 Oct 2026, 03:30',
		);
	});
});
