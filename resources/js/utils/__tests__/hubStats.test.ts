import { describe, expect, it } from 'vitest';
import {
	DAILY_RANGE,
	metricChart,
	parseHubStats,
	plotsWeekly,
	plotsWeeklyForDays,
	weekNote,
	weekStart,
	WEEK_DAYS,
} from '@/utils/hubStats';
import type { HubStatsFile } from '@/utils/hubStats';
import {
	buildDailySeries,
	formatDay,
	FULL_DAY_READINGS,
	parseDay,
	PRESETS,
	presetWindow,
} from '@/utils/installChart';

function weekOf(date: string): string {
	const day = parseDay(date);

	if (day === null) {
		throw new Error(`Not a day: ${date}`);
	}

	return formatDay(weekStart(day));
}

function statsFile(columns: string[], rows: unknown[][]): HubStatsFile {
	const file = parseHubStats({ success: true, data: { columns, rows } });

	if (file === null) {
		throw new Error('Not a stats file');
	}

	return file;
}

describe('metricChart', () => {
	const file = statsFile(
		['date', 'plugins', 'prs_merged', 'empty'],
		[
			['2026-11-20', 2700, null, null],
			['2026-11-21', 2701, null, null],
			['2026-11-22', 2702, 18000, null],
			['2026-11-23', 2703, 'lots', null],
			['2026-11-24', 2704, 18004, null],
		],
	);

	it('starts a daily column at its first number and leaves out the days without one', () => {
		expect(
			metricChart(file, { column: 'prs_merged', weekly: false }),
		).toEqual({
			entries: [
				['2026-11-22', 18000, FULL_DAY_READINGS],
				['2026-11-24', 18004, FULL_DAY_READINGS],
			],
			periods: new Map(),
		});
	});

	it('gives no entries for a column with no number and no chart for a column the file lacks', () => {
		expect(metricChart(file, { column: 'empty', weekly: false })).toEqual({
			entries: [],
			periods: new Map(),
		});
		expect(
			metricChart(file, { column: 'developers', weekly: false }),
		).toBeNull();
	});
});

function daysFrom(date: string, count: number): string[] {
	const start = parseDay(date) ?? 0;

	return Array.from({ length: count }, (_, index) => formatDay(start + index));
}

describe('a file with a row for every day since the hub opened', () => {
	const installGap = ['2026-08-02', '2026-08-03', '2026-08-04'];
	const dates = daysFrom('2019-12-13', 2533);
	const rows = dates.map((date, index) => {
		const hasInstalls = date >= '2024-04-19' && !installGap.includes(date);

		return [date, 100 + index, hasInstalls ? 5000 + index : null, date === '2026-08-03' ? 4 : 1, 2];
	});
	const file = statsFile(['date', 'plugins', 'installs', 'releases', 'prs_merged'], rows);

	it('runs every daily measure over its own days', () => {
		const plugins = metricChart(file, { column: 'plugins', weekly: false })!.entries;
		const installs = metricChart(file, { column: 'installs', weekly: false })!.entries;
		const merged = metricChart(file, { column: 'prs_merged', weekly: false })!.entries;

		expect(dates[dates.length - 1]).toBe('2026-11-18');
		expect(plugins).toHaveLength(dates.length);
		expect(plugins[0]).toEqual(['2019-12-13', 100, FULL_DAY_READINGS]);
		expect(buildDailySeries(plugins)!.days.every((day, index, all) => index === 0 || day - all[index - 1] === 1)).toBe(true);
		expect(merged[0][0]).toBe('2019-12-13');
		expect(installs[0][0]).toBe('2024-04-19');
		expect(installs.map(([date]) => date)).not.toContain('2026-08-03');
		expect(installs).toHaveLength(dates.filter((date) => date >= '2024-04-19').length - installGap.length);
	});

	it('starts the weekly sums on the Friday the hub opened, with the days that week had', () => {
		const chart = metricChart(file, { column: 'releases', weekly: true })!;
		const [firstSample, firstSum] = chart.entries[0];
		const firstPeriod = chart.periods.get(parseDay(firstSample)!);

		expect(new Date(Date.UTC(2019, 11, 13)).getUTCDay()).toBe(5);
		expect(firstSum).toBe(3);
		expect(firstPeriod && [formatDay(firstPeriod.from), formatDay(firstPeriod.to), firstPeriod.collected]).toEqual(['2019-12-13', '2019-12-15', 3]);
		expect(weekNote(firstPeriod)).toBe("From 3 of the week's 7 days");
	});

	it('counts the events of a day that has no installs in its week', () => {
		const chart = metricChart(file, { column: 'releases', weekly: true })!;
		const week = [...chart.periods.entries()].find(([, period]) => formatDay(period.from) === '2026-08-03');

		expect(week).toBeDefined();
		expect(week![1].collected).toBe(WEEK_DAYS);
		expect(chart.entries.find(([date]) => date === formatDay(week![0]))?.[1]).toBe(6 + 4);
		expect(weekNote(week![1])).toBeNull();
	});
});

describe('a weekly measure whose column starts later than the file', () => {
	const file = statsFile(
		['date', 'plugins', 'releases'],
		daysFrom('2026-10-01', 30).map((date) => [date, 2000, date >= '2026-10-08' ? 1 : null]),
	);

	it('starts its first week on its own first day', () => {
		const chart = metricChart(file, { column: 'releases', weekly: true })!;
		const [first] = [...chart.periods.values()];

		expect(formatDay(first.from)).toBe('2026-10-08');
		expect(formatDay(first.to)).toBe('2026-10-11');
		expect(first.collected).toBe(4);
		expect(chart.entries[0][1]).toBe(4);
	});
});

describe('a file with rows only on install days, as before', () => {
	const file = statsFile(
		['date', 'plugins', 'installs', 'releases'],
		daysFrom('2026-07-27', 21)
			.filter((date) => !['2026-08-02', '2026-08-03', '2026-08-04'].includes(date))
			.map((date, index) => [date, 3000 + index, 30000000 + index, 2]),
	);

	it('still leaves the missing days out of every measure and sums the weeks from the days they have', () => {
		const plugins = metricChart(file, { column: 'plugins', weekly: false })!.entries.map(([date]) => date);
		const weekly = metricChart(file, { column: 'releases', weekly: true })!;

		expect(plugins[0]).toBe('2026-07-27');
		expect(plugins).not.toContain('2026-08-03');
		expect(weekly.entries.map(([date, sum]) => [date, sum])).toEqual([
			['2026-07-30', 12],
			['2026-08-06', 10],
		]);
		expect(weekNote(weekly.periods.get(parseDay('2026-07-30')!))).toBe("From 6 of the week's 7 days");
		expect(weekNote(weekly.periods.get(parseDay('2026-08-06')!))).toBe("From 5 of the week's 7 days");
	});
});

describe('the 7d range', () => {
	const file = statsFile(
		['date', 'releases', 'plugins'],
		Array.from({ length: 30 }, (_, index) => [
			formatDay((parseDay('2026-10-20') ?? 0) + index),
			index + 1,
			2000 + index,
		]),
	);

	it('is the range that plots a weekly measure one day at a time, and a daily measure stays daily on every range', () => {
		expect(DAILY_RANGE).toBe('7d');
		expect(PRESETS.map((preset) => preset.id)).toContain(DAILY_RANGE);

		for (const range of ['30d', '180d', '1y', 'all', null] as const) {
			expect(plotsWeekly({ weekly: true }, range)).toBe(true);
		}

		expect(plotsWeekly({ weekly: true }, '7d')).toBe(false);

		for (const range of ['7d', '30d', 'all', null] as const) {
			expect(plotsWeekly({ weekly: false }, range)).toBe(false);
		}
	});

	it('plots a weekly measure daily on any shown range up to the 7d preset length, and weekly above it', () => {
		const dailyDays = PRESETS.find((preset) => preset.id === DAILY_RANGE)?.days ?? 0;

		expect(dailyDays).toBe(7);

		for (const shownDays of [1, 6, dailyDays]) {
			expect(plotsWeeklyForDays({ weekly: true }, shownDays)).toBe(false);
		}

		for (const shownDays of [dailyDays + 1, 30, 183, 2557]) {
			expect(plotsWeeklyForDays({ weekly: true }, shownDays)).toBe(true);
		}

		for (const shownDays of [1, 8, 2557]) {
			expect(plotsWeeklyForDays({ weekly: false }, shownDays)).toBe(false);
		}
	});

	it('gives every preset the same spacing from its shown length as from its button', () => {
		const chart = metricChart(file, { column: 'releases', weekly: false });
		const series = buildDailySeries(chart?.entries ?? []);

		expect(series).not.toBeNull();

		for (const preset of ['7d', '30d', 'all'] as const) {
			const window = presetWindow(preset, series!);

			expect(plotsWeeklyForDays({ weekly: true }, window.to - window.from + 1)).toBe(plotsWeekly({ weekly: true }, preset));
		}
	});

	it('gives a weekly measure seven daily points on 7d, ending on the newest day, with the same total as its card', () => {
		const chart = metricChart(file, {
			column: 'releases',
			weekly: plotsWeekly({ weekly: true }, '7d'),
		});
		const series = buildDailySeries(chart?.entries ?? []);

		expect(series).not.toBeNull();

		const window = presetWindow('7d', series!);
		const shown = series!.days
			.map((day, index) => ({ day, value: series!.values[index] }))
			.filter(({ day }) => day >= window.from && day <= window.to);

		expect(formatDay(window.from)).toBe('2026-11-12');
		expect(formatDay(window.to)).toBe('2026-11-18');
		expect(shown.map(({ day }) => formatDay(day))).toEqual([
			'2026-11-12',
			'2026-11-13',
			'2026-11-14',
			'2026-11-15',
			'2026-11-16',
			'2026-11-17',
			'2026-11-18',
		]);
		expect(shown.map(({ value }) => value)).toEqual([
			24, 25, 26, 27, 28, 29, 30,
		]);
		expect(shown.reduce((total, { value }) => total + value, 0)).toBe(189);
		expect(chart?.periods.size).toBe(0);
	});

	it('keeps a weekly measure weekly on the other ranges, with the unfinished week left out', () => {
		const chart = metricChart(file, {
			column: 'releases',
			weekly: plotsWeekly({ weekly: true }, '30d'),
		});

		expect(chart?.entries.map(([date]) => date)).toEqual([
			'2026-10-22',
			'2026-10-29',
			'2026-11-05',
			'2026-11-12',
		]);
		expect(chart?.periods.size).toBe(4);
	});
});

describe('weekStart', () => {
	it('puts every day of a week on its Monday', () => {
		for (const date of [
			'2026-11-16',
			'2026-11-17',
			'2026-11-18',
			'2026-11-19',
			'2026-11-20',
			'2026-11-21',
			'2026-11-22',
		]) {
			expect(weekOf(date)).toBe('2026-11-16');
		}
	});

	it('starts the next week on the following Monday', () => {
		expect(weekOf('2026-11-23')).toBe('2026-11-23');
		expect(weekOf('2026-11-22')).not.toBe(weekOf('2026-11-23'));
	});

	it('keeps weeks whole across the end of a month and a year', () => {
		expect(weekOf('2026-11-01')).toBe('2026-10-26');
		expect(weekOf('2027-01-03')).toBe('2026-12-28');
		expect(weekOf('2024-03-01')).toBe('2024-02-26');
	});

	it('counts from the epoch, which fell on a Thursday', () => {
		expect(weekStart(0)).toBe(-3);
		expect(weekStart(4)).toBe(4);
		expect(weekStart(10)).toBe(4);
		expect(weekStart(11)).toBe(11);
		expect(WEEK_DAYS).toBe(7);
	});
});
