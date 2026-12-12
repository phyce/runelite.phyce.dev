import { afterEach, describe, expect, it, vi } from 'vitest';
import { formatAxisValue } from '@/utils/historyChart';
import {
	AXIS_EASE_MILLISECONDS,
	axisBetween,
	axisLabels,
	axisTarget,
	axisTicks,
	buildDailySeries,
	calendarDate,
	changeText,
	dailyGapSpans,
	DAY_MILLISECONDS,
	dayOfTime,
	dayStart,
	easeAxisTo,
	easedAxis,
	easeOutProgress,
	formatCount,
	formatDay,
	formatDayLabel,
	formatDayRange,
	formatHour,
	formatInstantLabel,
	formatSinceLabel,
	HOUR_MILLISECONDS,
	installsRange,
	loadGameUpdates,
	niceAxis,
	parseDay,
	placeLabels,
	sliceParts,
	sliceReadout,
	startAxisHold,
	stepAxisHold,
	summarise,
	timeTicks,
	yearOfDay,
} from '@/utils/installChart';
import type {
	AxisRange,
	DailyEntry,
	WindowSummary,
} from '@/utils/installChart';

function day(date: string): number {
	const parsed = parseDay(date);

	if (parsed === null) {
		throw new Error(`Not a day: ${date}`);
	}

	return parsed;
}

function at(isoDate: string): number {
	return Date.parse(isoDate);
}

describe('days', () => {
	it('parses a calendar day into a day number and back', () => {
		expect(parseDay('1970-01-01')).toBe(0);
		expect(parseDay('2026-10-05')).toBe(Date.UTC(2026, 9, 5) / DAY_MILLISECONDS);
		expect(formatDay(day('2026-10-05'))).toBe('2026-10-05');
		expect(formatDay(day('2024-02-29') + 1)).toBe('2024-03-01');
		expect(formatDay(day('2026-12-31') + 1)).toBe('2027-01-01');
	});

	it('refuses days that do not exist or are not written as YYYY-MM-DD', () => {
		expect(parseDay('2026-02-29')).toBeNull();
		expect(parseDay('2026-13-01')).toBeNull();
		expect(parseDay('2026-10-5')).toBeNull();
		expect(parseDay('2026-10-05T00:00:00Z')).toBeNull();
		expect(parseDay(20260101)).toBeNull();
		expect(parseDay(null)).toBeNull();
	});

	it('starts a day at its UTC start hour and maps every instant back to the right day', () => {
		const october5 = day('2026-10-05');

		expect(dayStart(october5, 0)).toBe(at('2026-10-05T00:00:00Z'));
		expect(dayStart(october5, 5)).toBe(at('2026-10-05T05:00:00Z'));
		expect(dayOfTime(dayStart(october5, 5), 5)).toBe(october5);
		expect(dayOfTime(dayStart(october5, 5) - 1, 5)).toBe(october5 - 1);
		expect(dayOfTime(dayStart(october5 + 1, 5) - 1, 5)).toBe(october5);
		expect(dayOfTime(at('2026-10-05T23:59:59Z'), 0)).toBe(october5);
		expect(dayOfTime(at('2026-10-06T00:00:00Z'), 0)).toBe(october5 + 1);
	});

	it('gives the UTC calendar date and year of an instant, whatever zone the process runs in', () => {
		expect(calendarDate(at('2026-10-05T23:59:59.999Z'))).toBe('2026-10-05');
		expect(calendarDate(at('2026-10-06T00:00:00Z'))).toBe('2026-10-06');
		expect(yearOfDay(day('2026-12-31'))).toBe(2026);
		expect(yearOfDay(day('2027-01-01'))).toBe(2027);
	});
});

describe('the install history download address', () => {
	it('says full when the chart shows every day and names the first and last day otherwise', () => {
		expect(
			installsRange({ from: '2024-04-19', to: '2024-04-22', full: true }),
		).toBe('full');
		expect(
			installsRange({
				from: '2024-04-20',
				to: '2024-04-22',
				full: false,
			}),
		).toBe('2024-04-20-to-2024-04-22');
		expect(
			installsRange({
				from: '2024-04-19',
				to: '2024-04-19',
				full: false,
			}),
		).toBe('2024-04-19-to-2024-04-19');
	});
});

describe('the percentage in a change summary', () => {
	function summary(change: number, percent: number | null): WindowSummary {
		return { startX: 0, startValue: 100, endX: 1, endValue: 100 + change, change, percent, peakX: 1, peakValue: 100 + change, count: 2 };
	}

	it('is shown as today below 10,000%', () => {
		expect(changeText(summary(2529, 252.9), 'installs')).toBe('+2,529 installs (+252.9%)');
		expect(changeText(summary(-489, -8.2), 'installs')).toBe('-489 installs (-8.2%)');
		expect(changeText(summary(99999, 9999.9), 'installs')).toBe('+99,999 installs (+9999.9%)');
		expect(changeText(summary(-99999, -9999.9), 'installs')).toBe('-99,999 installs (-9999.9%)');
	});

	it('is left out from 10,000% in either direction, keeping the signed change and its label', () => {
		expect(changeText(summary(100, 10000), 'installs')).toBe('+100 installs');
		expect(changeText(summary(17941, 1794100), 'pull requests')).toBe('+17,941 pull requests');
		expect(changeText(summary(-250, -25000), 'installs')).toBe('-250 installs');
		expect(changeText(summary(-100, -10000), 'installs')).toBe('-100 installs');
	});

	it('is left out when it would round to 10,000.0%', () => {
		expect(changeText(summary(100, 9999.95), 'installs')).toBe('+100 installs');
		expect(changeText(summary(100, 9999.94), 'installs')).toBe('+100 installs (+9999.9%)');
	});

	it('is still left out when there is none', () => {
		expect(changeText(summary(5, null), 'installs')).toBe('+5 installs');
	});

	it('applies to a series that starts at 1, as on the hub statistics', () => {
		const window = summarise(
			[
				{ x: 0, y: 1 },
				{ x: DAY_MILLISECONDS, y: 17942 },
			],
			0,
			DAY_MILLISECONDS,
		);

		expect(window?.percent).toBe(1794100);
		expect(changeText(window!, 'pull requests')).toBe('+17,941 pull requests');
		expect(sliceReadout(0, 2532, window, 2026, 'pull requests')).toMatch(/: \+17,941 pull requests$/);
	});
});

describe('the readout of a selected slice', () => {
	const from = day('2026-11-01');
	const to = day('2026-11-08');

	function summary(count: number): WindowSummary {
		return { startX: 0, startValue: 1200, endX: 1, endValue: 1500, change: 300, percent: 25, peakX: 1, peakValue: 1500, count };
	}

	it('splits into the range and the figure, with the same text as the one-line readout', () => {
		const cases: [WindowSummary | null, string][] = [
			[summary(8), '+300 installs (+25.0%)'],
			[summary(1), '1,200 installs'],
			[null, 'no data'],
		];

		for (const [window, figure] of cases) {
			const parts = sliceParts(from, to, window, 2026, 'installs');

			expect(parts).toEqual({ range: '1 Nov to 8 Nov', figure });
			expect(sliceReadout(from, to, window, 2026, 'installs')).toBe(`${parts.range}: ${parts.figure}`);
		}
	});

	it('names the years when the slice is not in the current year', () => {
		expect(sliceParts(day('2025-12-28'), day('2026-01-03'), summary(7), 2026, 'installs', formatCount).range).toBe('28 Dec 2025 to 3 Jan 2026');
	});
});

describe('gaps in a daily series', () => {
	function series(days: string[], dayStartHourUtc = 0) {
		const entries: DailyEntry[] = days.map((date) => [date, 100, 24]);
		const built = buildDailySeries(entries, dayStartHourUtc);

		if (built === null) {
			throw new Error('Empty series');
		}

		return built;
	}

	it('marks each run of missing days, from the start of the first to the start of the next present day', () => {
		const spans = dailyGapSpans(
			series([
				'2026-10-01',
				'2026-10-02',
				'2026-10-05',
				'2026-10-06',
				'2026-10-08',
			]),
		);

		expect(spans).toEqual([
			{
				start: at('2026-10-03T00:00:00Z'),
				end: at('2026-10-05T00:00:00Z'),
			},
			{
				start: at('2026-10-07T00:00:00Z'),
				end: at('2026-10-08T00:00:00Z'),
			},
		]);
	});

	it('shifts the spans by the day start hour', () => {
		expect(dailyGapSpans(series(['2026-10-01', '2026-10-03'], 5))).toEqual([
			{
				start: at('2026-10-02T05:00:00Z'),
				end: at('2026-10-03T05:00:00Z'),
			},
		]);
	});

	it('finds no gap in consecutive days, and none in weekly points a week apart', () => {
		expect(
			dailyGapSpans(series(['2026-10-01', '2026-10-02', '2026-10-03'])),
		).toEqual([]);
		expect(
			dailyGapSpans(
				series(['2026-10-05', '2026-10-12', '2026-10-19']),
				7,
			),
		).toEqual([]);
		expect(dailyGapSpans(series(['2026-10-05', '2026-10-19']), 7)).toEqual([
			{
				start: at('2026-10-06T00:00:00Z'),
				end: at('2026-10-19T00:00:00Z'),
			},
		]);
	});
});

describe('day labels', () => {
	it('writes a calendar day day first with the short month', () => {
		expect(formatDayLabel(day('2026-10-05'), false)).toBe('5 Oct');
		expect(formatDayLabel(day('2026-10-05'), true)).toBe('5 Oct 2026');
		expect(formatDayLabel(day('2026-09-30'), true)).toBe('30 Sep 2026');
		expect(formatDayLabel(day('2027-01-01'), true)).toBe('1 Jan 2027');
	});

	it('writes a range with the year only when it is needed', () => {
		expect(formatDayRange(day('2026-10-05'), day('2026-10-05'), 2026)).toBe(
			'5 Oct',
		);
		expect(formatDayRange(day('2026-10-01'), day('2026-10-30'), 2026)).toBe(
			'1 Oct to 30 Oct',
		);
		expect(formatDayRange(day('2025-10-01'), day('2025-10-30'), 2026)).toBe(
			'1 Oct 2025 to 30 Oct 2025',
		);
		expect(formatDayRange(day('2025-12-29'), day('2026-01-04'), 2026)).toBe(
			'29 Dec 2025 to 4 Jan 2026',
		);
	});
});

describe('hourly labels', () => {
	const reading = at('2026-11-20T18:00:00Z');

	it('writes the time of a reading in the zone it is given', () => {
		expect(formatHour(reading)).toBe('18:00');
		expect(formatHour(reading, 'Asia/Tokyo')).toBe('03:00');
		expect(formatHour(reading, 'America/Los_Angeles')).toBe('10:00');
		expect(formatInstantLabel(reading, true, 'UTC')).toBe(
			'20 Nov 2026, 18:00',
		);
		expect(formatInstantLabel(reading, true, 'Asia/Tokyo')).toBe(
			'21 Nov 2026, 03:00',
		);
		expect(formatInstantLabel(reading, false, 'Asia/Tokyo')).toBe(
			'21 Nov, 03:00',
		);
	});

	it('writes only the hour since a reading on the same local day, and the date when the day differs', () => {
		const earlier = at('2026-11-20T13:00:00Z');

		expect(formatSinceLabel(earlier, reading, 'UTC')).toBe('13:00');
		expect(formatSinceLabel(earlier, reading, 'Asia/Tokyo')).toBe(
			'20 Nov, 22:00',
		);
		expect(
			formatSinceLabel(
				at('2026-12-31T23:00:00Z'),
				at('2027-01-01T01:00:00Z'),
				'UTC',
			),
		).toBe('31 Dec 2026, 23:00');
	});
});

describe('time axis ticks', () => {
	function expectLabelsToMatchTheirInstants(
		ticks: { value: number; label: string }[],
		zone: string,
	) {
		for (const tick of ticks) {
			const hour = formatHour(tick.value, zone);

			expect(tick.label === hour || hour === '00:00').toBe(true);
		}
	}

	it('keeps UTC ticks on whole UTC hours and puts the date at midnight', () => {
		const ticks = timeTicks(
			at('2026-10-05T00:00:00Z'),
			at('2026-10-07T00:00:00Z'),
			10,
		);

		expect(ticks.map((tick) => tick.label)).toEqual([
			'5 Oct',
			'06:00',
			'12:00',
			'18:00',
			'6 Oct',
			'06:00',
			'12:00',
			'18:00',
			'7 Oct',
		]);
		expect(ticks[1].value).toBe(at('2026-10-05T06:00:00Z'));
	});

	it('moves the ticks to local hours in Tokyo, nine hours ahead of UTC', () => {
		const ticks = timeTicks(
			at('2026-10-05T00:00:00Z'),
			at('2026-10-07T00:00:00Z'),
			10,
			'Asia/Tokyo',
		);

		expect(ticks.map((tick) => tick.label)).toEqual([
			'12:00',
			'18:00',
			'6 Oct',
			'06:00',
			'12:00',
			'18:00',
			'7 Oct',
			'06:00',
		]);
		expect(ticks[2].value).toBe(at('2026-10-05T15:00:00Z'));
		expectLabelsToMatchTheirInstants(ticks, 'Asia/Tokyo');
	});

	it('aligns ticks to whole local hours in a zone with a half-hour offset', () => {
		const ticks = timeTicks(
			at('2026-10-05T00:00:00Z'),
			at('2026-10-05T12:00:00Z'),
			7,
			'Asia/Kolkata',
		);

		expect(ticks.map((tick) => tick.label)).toEqual([
			'06:00',
			'08:00',
			'10:00',
			'12:00',
			'14:00',
			'16:00',
		]);
		expect(ticks[0].value).toBe(at('2026-10-05T00:30:00Z'));
	});

	it('skips the hour that does not exist when the clocks go forward', () => {
		const ticks = timeTicks(
			at('2026-03-08T06:00:00Z'),
			at('2026-03-08T14:00:00Z'),
			12,
			'America/Los_Angeles',
		);
		const labels = ticks.map((tick) => tick.label);

		expect(labels).not.toContain('02:00');
		expect(labels).toContain('01:00');
		expect(labels).toContain('03:00');
		expectLabelsToMatchTheirInstants(ticks, 'America/Los_Angeles');
		expect(new Set(ticks.map((tick) => tick.value)).size).toBe(
			ticks.length,
		);
	});

	it('labels every tick with its real local time when the clocks go back', () => {
		const ticks = timeTicks(
			at('2026-11-01T06:00:00Z'),
			at('2026-11-01T14:00:00Z'),
			12,
			'America/Los_Angeles',
		);

		expectLabelsToMatchTheirInstants(ticks, 'America/Los_Angeles');
		expect(
			ticks.every(
				(tick, index) =>
					index === 0 || tick.value > ticks[index - 1].value,
			),
		).toBe(true);
	});

	it('keeps daily ticks on UTC days when no zone is given', () => {
		const ticks = timeTicks(
			at('2026-09-28T00:00:00Z'),
			at('2026-10-12T00:00:00Z'),
			4,
		);

		expect(ticks.map((tick) => tick.label)).toEqual([
			'28 Sep',
			'5 Oct',
			'12 Oct',
		]);
		expect(ticks.every((tick) => tick.value % DAY_MILLISECONDS === 0)).toBe(true);
	});

	it('shows the year on the first tick of a new year', () => {
		const ticks = timeTicks(
			at('2026-12-30T00:00:00Z'),
			at('2027-01-02T00:00:00Z'),
			5,
		);

		expect(ticks.map((tick) => tick.label)).toEqual([
			'30 Dec',
			'31 Dec',
			'1 Jan 2027',
			'2 Jan',
		]);
		expect(
			timeTicks(
				at('2026-12-31T00:00:00Z'),
				at('2026-12-31T00:00:00Z'),
				5,
			),
		).toEqual([]);
		expect(HOUR_MILLISECONDS * 24).toBe(DAY_MILLISECONDS);
	});
});

describe('label placement', () => {
	it('puts a label to the right of its anchor when there is room', () => {
		expect(
			placeLabels([{ anchor: 100, width: 50, priority: 1 }], 0, 300),
		).toEqual([104]);
	});

	it('flips a label to the left of its anchor at the right edge', () => {
		expect(
			placeLabels([{ anchor: 290, width: 50, priority: 1 }], 0, 300),
		).toEqual([236]);
	});

	it('places the most important label first when labels crowd, flips the next and drops the rest', () => {
		const positions = placeLabels(
			[
				{ anchor: 100, width: 50, priority: 1 },
				{ anchor: 110, width: 50, priority: 2 },
				{ anchor: 120, width: 50, priority: 0 },
			],
			0,
			300,
		);

		expect(positions).toEqual([46, 114, null]);
	});

	it('keeps placed labels apart by at least the gap', () => {
		const requests = [10, 70, 130, 190, 250].map((anchor) => ({
			anchor,
			width: 50,
			priority: 1,
		}));
		const positions = placeLabels(requests, 0, 400);
		const placed = positions
			.map((start, index) =>
				start === null
					? null
					: { start, end: start + requests[index].width },
			)
			.filter(
				(span): span is { start: number; end: number } => span !== null,
			)
			.sort((left, right) => left.start - right.start);

		expect(placed.length).toBeGreaterThan(1);

		for (let index = 1; index < placed.length; index++) {
			expect(
				placed[index].start - placed[index - 1].end,
			).toBeGreaterThanOrEqual(6);
		}
	});

	it('does not put a label to the left over a line it must avoid', () => {
		expect(
			placeLabels(
				[{ anchor: 200, width: 50, priority: 1 }],
				0,
				220,
				4,
				6,
				[150],
			),
		).toEqual([null]);
		expect(
			placeLabels(
				[{ anchor: 200, width: 50, priority: 1 }],
				0,
				220,
				4,
				6,
				[100],
			),
		).toEqual([146]);
	});
});

describe('value axis labels', () => {
	it('lists every label of an axis that holds both full numbers and thousands', () => {
		const axis = niceAxis(5_084, 17_942, false);

		expect(axis).toEqual({ minimum: 2_500, maximum: 20_000, step: 2_500 });
		expect(axisLabels(axis, formatAxisValue)).toEqual([
			'2,500',
			'5,000',
			'7,500',
			'10K',
			'12.5K',
			'15K',
			'17.5K',
			'20K',
		]);
	});

	it('starts an axis from zero at zero', () => {
		const axis = niceAxis(5_084, 17_942, true);

		expect(axis).toEqual({ minimum: 0, maximum: 20_000, step: 5_000 });
		expect(axisLabels(axis, formatAxisValue)).toEqual([
			'0',
			'5,000',
			'10K',
			'15K',
			'20K',
		]);
	});

	it('lists the fractional thousands of a zoomed axis', () => {
		expect(
			axisLabels(
				{ minimum: 16_750, maximum: 18_000, step: 250 },
				formatAxisValue,
			),
		).toEqual(['16.75K', '17K', '17.25K', '17.5K', '17.75K', '18K']);
	});

	it('formats plain numbers in full', () => {
		const axis = niceAxis(0, 1_024_438, true);

		expect(axis).toEqual({ minimum: 0, maximum: 1_200_000, step: 200_000 });
		expect(axisLabels(axis, formatCount)).toEqual([
			'0',
			'200,000',
			'400,000',
			'600,000',
			'800,000',
			'1,000,000',
			'1,200,000',
		]);
		expect(
			axisLabels({ minimum: 400, maximum: 700, step: 50 }, formatCount),
		).toEqual(['400', '450', '500', '550', '600', '650', '700']);
	});

	it('hands the formatter the values the scale draws, without floating point drift', () => {
		const seen: number[] = [];
		const labels = axisLabels({ minimum: 0, maximum: 1, step: 0.1 }, (value) => {
			seen.push(value);

			return String(value);
		});

		expect(seen).toEqual([
			0, 0.1, 0.2, 0.3, 0.4, 0.5, 0.6, 0.7, 0.8, 0.9, 1,
		]);
		expect(labels).toContain('0.3');
		expect(labels.some((label) => label.length > 3)).toBe(false);
		expect(axisLabels({ minimum: 0.7, maximum: 1.5, step: 0.2 }, String)).toEqual([
			'0.7',
			'0.9',
			'1.1',
			'1.3',
			'1.5',
		]);
	});

	it('gives one label for an axis without a usable step', () => {
		expect(axisLabels({ minimum: 5, maximum: 5, step: 1 }, formatCount)).toEqual([
			'5',
		]);
		expect(axisLabels({ minimum: 0, maximum: 10, step: 0 }, formatCount)).toEqual([
			'10',
		]);
	});

	it('labels only whole steps when the ends of the axis are off the grid', () => {
		expect(axisTicks({ minimum: 1_234.5, maximum: 9_876.5, step: 2_000 })).toEqual([
			2_000, 4_000, 6_000, 8_000,
		]);
		expect(
			axisLabels({ minimum: 2_500, maximum: 30_000, step: 5_000 }, formatCount),
		).toEqual(['5,000', '10,000', '15,000', '20,000', '25,000', '30,000']);
	});
});

describe('the value axis held during a gesture', () => {
	const held = niceAxis(5_084, 17_942, false);

	it('starts as the axis on screen and holds while the fit stays inside it', () => {
		const inside = niceAxis(6_000, 16_000, false);

		expect(held).toEqual({ minimum: 2_500, maximum: 20_000, step: 2_500 });
		expect(inside).toEqual({ minimum: 4_000, maximum: 18_000, step: 2_000 });
		expect(startAxisHold(held, inside, false)).toBe(held);
		expect(stepAxisHold(held, inside, false)).toBe(held);
		expect(startAxisHold(null, inside, false)).toBe(inside);
	});

	it('grows only on the side the fit passed, with round ticks', () => {
		const above = stepAxisHold(held, niceAxis(9_000, 24_000, false), false);
		const below = stepAxisHold(held, niceAxis(1_200, 15_000, false), false);

		expect(above).toEqual({ minimum: 2_500, maximum: 30_000, step: 5_000 });
		expect(axisTicks(above)).toEqual([
			5_000, 10_000, 15_000, 20_000, 25_000, 30_000,
		]);
		expect(below).toEqual({ minimum: 0, maximum: 20_000, step: 5_000 });
		expect(axisTicks(below)).toEqual([0, 5_000, 10_000, 15_000, 20_000]);
	});

	it('never shrinks over a whole drag and always covers the window', () => {
		const windows: [number, number][] = [
			[6_000, 16_000],
			[9_000, 24_000],
			[3_000, 12_000],
			[1_200, 15_000],
			[8_000, 9_000],
			[20_000, 41_000],
			[500, 2_000],
		];
		let axis: AxisRange = held;

		for (const [low, high] of windows) {
			const fit = niceAxis(low, high, false);
			const next = stepAxisHold(axis, fit, false);

			expect(next.minimum).toBeLessThanOrEqual(axis.minimum);
			expect(next.maximum).toBeGreaterThanOrEqual(axis.maximum);
			expect(next.minimum).toBeLessThanOrEqual(fit.minimum);
			expect(next.maximum).toBeGreaterThanOrEqual(fit.maximum);
			axis = next;
		}

		expect(axis.minimum).toBe(0);
		expect(axis.maximum).toBeGreaterThanOrEqual(41_000);
	});

	it('keeps zero at the bottom in Absolute', () => {
		const start = niceAxis(5_084, 17_942, true);
		const grown = stepAxisHold(start, niceAxis(6_000, 31_000, true), true);

		expect(start).toEqual({ minimum: 0, maximum: 20_000, step: 5_000 });
		expect(grown).toEqual({ minimum: 0, maximum: 40_000, step: 10_000 });
		expect(stepAxisHold(grown, niceAxis(200, 3_000, true), true)).toBe(
			grown,
		);
	});

	it('fits the final window once the gesture ends', () => {
		const finalFit = niceAxis(8_000, 9_000, false);
		const grown = stepAxisHold(held, niceAxis(9_000, 24_000, false), false);

		expect(axisTarget(grown, finalFit)).toBe(grown);
		expect(axisTarget(null, finalFit)).toBe(finalFit);
	});
});

describe('easing between two value axes', () => {
	const from: AxisRange = { minimum: 0, maximum: 20_000, step: 5_000 };
	const to: AxisRange = { minimum: 0, maximum: 40_000, step: 10_000 };

	it('eases out over 200 ms', () => {
		expect(AXIS_EASE_MILLISECONDS).toBe(200);
		expect(easeOutProgress(-5)).toBe(0);
		expect(easeOutProgress(0)).toBe(0);
		expect(easeOutProgress(100)).toBeCloseTo(0.875, 10);
		expect(easeOutProgress(200)).toBe(1);
		expect(easeOutProgress(250)).toBe(1);
	});

	it('starts on the old axis, is most of the way half way and ends on the new one', () => {
		const ease = { from, to, start: 1_000 };

		expect(easedAxis(ease, 1_000)).toEqual(from);
		expect(easedAxis(ease, 1_100)).toEqual({
			minimum: 0,
			maximum: 37_500,
			step: 10_000,
		});
		expect(easedAxis(ease, 1_200)).toEqual(to);
		expect(easedAxis(ease, 1_500)).toEqual(to);
		expect(axisBetween(from, to, 0.5)).toEqual({
			minimum: 0,
			maximum: 30_000,
			step: 10_000,
		});
	});

	it('never crowds the labels while it runs', () => {
		const wide: AxisRange = { minimum: 0, maximum: 1_200_000, step: 200_000 };
		const narrow: AxisRange = { minimum: 16_750, maximum: 18_000, step: 250 };

		for (const [start, end] of [
			[wide, narrow],
			[narrow, wide],
		]) {
			for (let elapsed = 0; elapsed <= AXIS_EASE_MILLISECONDS; elapsed += 8) {
				const axis = easedAxis(
					{ from: start, to: end, start: 0 },
					elapsed,
				);
				const ticks = axisTicks(axis);

				expect(ticks.length).toBeLessThanOrEqual(8);
				expect([start.step, end.step]).toContain(axis.step);
				expect(
					ticks.every(
						(value) =>
							value % axis.step === 0 &&
							value >= axis.minimum &&
							value <= axis.maximum,
					),
				).toBe(true);
			}
		}
	});

	it('takes over half way from wherever the running ease had got to', () => {
		const running = { from, to, start: 0 };
		const next: AxisRange = { minimum: 0, maximum: 10_000, step: 2_000 };
		const halfWay = easedAxis(running, 100);
		const takeOver = easeAxisTo(running, from, next, 100);

		expect(halfWay).toEqual({ minimum: 0, maximum: 37_500, step: 10_000 });
		expect(takeOver).toEqual({ from: halfWay, to: next, start: 100 });
		expect(easedAxis(takeOver, 100)).toEqual(halfWay);
		expect(easedAxis(takeOver, 200)).toEqual({
			minimum: 0,
			maximum: 13_437.5,
			step: 2_000,
		});
		expect(easedAxis(takeOver, 300)).toEqual(next);
		expect(easeAxisTo(null, from, next, 100).from).toBe(from);
	});
});

describe('the shared game update request', () => {
	const goodAnswer = {
		success: true,
		data: [{ date: '2026-11-04', label: 'Varlamore', major: true, kind: 'release' }],
	};

	function answer(status: number, body: unknown): Response {
		return { ok: status >= 200 && status < 300, status, json: () => Promise.resolve(body) } as Response;
	}

	afterEach(() => {
		vi.unstubAllGlobals();
	});

	it('asks again after a failed request instead of keeping an empty list', async () => {
		const fetchMock = vi.fn()
			.mockRejectedValueOnce(new TypeError('Failed to fetch'))
			.mockResolvedValueOnce(answer(200, goodAnswer));
		vi.stubGlobal('fetch', fetchMock);

		expect(await loadGameUpdates('https://api.one.test')).toEqual([]);

		const second = await loadGameUpdates('https://api.one.test');

		expect(fetchMock).toHaveBeenCalledTimes(2);
		expect(second.map((update) => update.label)).toEqual(['Varlamore']);
	});

	it('asks again after an answer that is not OK or not a success', async () => {
		const fetchMock = vi.fn()
			.mockResolvedValueOnce(answer(503, null))
			.mockResolvedValueOnce(answer(200, { success: false }))
			.mockResolvedValueOnce(answer(200, goodAnswer));
		vi.stubGlobal('fetch', fetchMock);

		expect(await loadGameUpdates('https://api.two.test')).toEqual([]);
		expect(await loadGameUpdates('https://api.two.test')).toEqual([]);
		expect(await loadGameUpdates('https://api.two.test')).toHaveLength(1);
		expect(fetchMock).toHaveBeenCalledTimes(3);
	});

	it('shares one successful answer, even an empty one, between every later chart', async () => {
		const fetchMock = vi.fn().mockResolvedValue(answer(200, { success: true, data: [] }));
		vi.stubGlobal('fetch', fetchMock);

		const first = loadGameUpdates('https://api.three.test');
		const second = loadGameUpdates('https://api.three.test');

		expect(second).toBe(first);
		expect(await first).toEqual([]);
		expect(await loadGameUpdates('https://api.three.test')).toEqual([]);
		expect(fetchMock).toHaveBeenCalledTimes(1);
	});

	it('lets charts that asked during a failed request share it, then asks once more', async () => {
		let failRequest: (reason: Error) => void = () => undefined;
		const fetchMock = vi.fn()
			.mockReturnValueOnce(new Promise((_, reject) => {
				failRequest = reject;
			}))
			.mockResolvedValueOnce(answer(200, goodAnswer));
		vi.stubGlobal('fetch', fetchMock);

		const first = loadGameUpdates('https://api.four.test');
		const second = loadGameUpdates('https://api.four.test');

		failRequest(new TypeError('Failed to fetch'));

		expect(await first).toEqual([]);
		expect(await second).toEqual([]);
		expect(await loadGameUpdates('https://api.four.test')).toHaveLength(1);
		expect(fetchMock).toHaveBeenCalledTimes(2);
	});
});
