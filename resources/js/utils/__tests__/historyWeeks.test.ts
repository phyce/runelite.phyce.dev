import { describe, expect, it } from 'vitest';
import { buildWeeks, groupWeeks, monthStartScroll, nearestWeekScroll, parseSavedTrack, restoredScroll } from '@/utils/historyWeeks';
import type { TrackGeometry } from '@/utils/historyWeeks';

const GEOMETRY: TrackGeometry = { start: 16, pitch: 330, width: 318, count: 135 };
const MAXIMUM_SCROLL = 44180;

describe('the saved place of the History timeline', () => {
	it('keeps a left, a width and a week', () => {
		expect(parseSavedTrack({ left: 14727, width: 390, anchor: 45 }, 135)).toEqual({ left: 14727, width: 390, anchor: 45 });
		expect(parseSavedTrack({ left: 44180, width: 390, anchor: null }, 135)).toEqual({ left: 44180, width: 390, anchor: null });
	});

	it('drops a week that is not on the timeline', () => {
		expect(parseSavedTrack({ left: 14727, width: 390, anchor: 135 }, 135)?.anchor).toBeNull();
		expect(parseSavedTrack({ left: 14727, width: 390, anchor: 4.5 }, 135)?.anchor).toBeNull();
		expect(parseSavedTrack({ left: 14727, width: 390, anchor: -1 }, 135)?.anchor).toBeNull();
	});

	it('is nothing when the entry holds nothing usable', () => {
		expect(parseSavedTrack(undefined, 135)).toBeNull();
		expect(parseSavedTrack(null, 135)).toBeNull();
		expect(parseSavedTrack([14727, 390, 45], 135)).toBeNull();
		expect(parseSavedTrack({ left: '14727', width: 390, anchor: 45 }, 135)).toBeNull();
		expect(parseSavedTrack({ left: -5, width: 390, anchor: 45 }, 135)).toBeNull();
		expect(parseSavedTrack({ left: 14727, width: 0, anchor: 45 }, 135)).toBeNull();
		expect(parseSavedTrack({ left: Number.NaN, width: 390, anchor: 45 }, 135)).toBeNull();
	});
});

describe('where the History timeline starts', () => {
	it('starts at the newest week when nothing was saved', () => {
		expect(restoredScroll(null, GEOMETRY, 390, MAXIMUM_SCROLL)).toBe(MAXIMUM_SCROLL);
	});

	it('goes back to the same pixel on a screen of the same width', () => {
		expect(restoredScroll({ left: 14727, width: 390, anchor: 45 }, GEOMETRY, 390, MAXIMUM_SCROLL)).toBe(14727);
		expect(restoredScroll({ left: 14727, width: 390.5, anchor: 45 }, GEOMETRY, 390, MAXIMUM_SCROLL)).toBe(14727);
	});

	it('never goes past the end', () => {
		expect(restoredScroll({ left: 50000, width: 390, anchor: null }, GEOMETRY, 390, MAXIMUM_SCROLL)).toBe(MAXIMUM_SCROLL);
	});

	it('goes back to the same week when the width changed', () => {
		expect(restoredScroll({ left: 14727, width: 390, anchor: 45 }, GEOMETRY, 360, 40000)).toBe(45 * 330);
	});

	it('goes to the newest week when the width changed and the newest week was showing', () => {
		expect(restoredScroll({ left: 44180, width: 390, anchor: null }, GEOMETRY, 360, 40000)).toBe(40000);
	});
});

describe('where the History timeline comes to rest on a phone', () => {
	const geometry: TrackGeometry = { start: 36, pitch: 300, width: 288, count: 135 };
	const maximumScroll = 134 * 300;

	it('rests on the week whose centre is nearest', () => {
		expect(nearestWeekScroll(geometry, 45 * 300, maximumScroll)).toBe(45 * 300);
		expect(nearestWeekScroll(geometry, 45 * 300 + 149, maximumScroll)).toBe(45 * 300);
		expect(nearestWeekScroll(geometry, 45 * 300 + 151, maximumScroll)).toBe(46 * 300);
		expect(nearestWeekScroll(geometry, 45 * 300 - 140, maximumScroll)).toBe(45 * 300);
	});

	it('rests on the first and the newest week at the two ends', () => {
		expect(nearestWeekScroll(geometry, 0, maximumScroll)).toBe(0);
		expect(nearestWeekScroll(geometry, 90, maximumScroll)).toBe(0);
		expect(nearestWeekScroll(geometry, maximumScroll, maximumScroll)).toBe(maximumScroll);
		expect(nearestWeekScroll(geometry, maximumScroll - 90, maximumScroll)).toBe(maximumScroll);
	});

	it('never goes past either end', () => {
		expect(nearestWeekScroll(geometry, -400, maximumScroll)).toBe(0);
		expect(nearestWeekScroll(geometry, maximumScroll + 400, maximumScroll)).toBe(maximumScroll);
		expect(nearestWeekScroll(geometry, maximumScroll, maximumScroll - 10)).toBe(maximumScroll - 10);
	});
});

describe('the month buttons of the History timeline', () => {
	const weeks = buildWeeks('2025-01-06', '2025-04-20');
	const groups = groupWeeks(weeks);
	const pitch = 300;
	const geometry: TrackGeometry = { start: 0, pitch, width: 290, count: weeks.length };
	const maximumScroll = (weeks.length - 3.5) * pitch;
	const firstWeek = (month: string): number => groups.find((group) => group.month === month)!.weeks[0].index;

	it('builds the months the cases below rely on', () => {
		expect(groups.map((group) => group.month)).toEqual(['2025-01', '2025-02', '2025-03', '2025-04']);
		expect([firstWeek('2025-02'), firstWeek('2025-03'), firstWeek('2025-04')]).toEqual([4, 8, 12]);
	});

	it('goes from the first week of a month to the first week of the next and the previous month', () => {
		expect(monthStartScroll('next', 4 * pitch, geometry, groups, maximumScroll)).toBe(8 * pitch);
		expect(monthStartScroll('previous', 4 * pitch, geometry, groups, maximumScroll)).toBe(0);
	});

	it('goes back to the start of the month that is open at the left edge', () => {
		expect(monthStartScroll('previous', 6.4 * pitch, geometry, groups, maximumScroll)).toBe(4 * pitch);
		expect(monthStartScroll('next', 6.4 * pitch, geometry, groups, maximumScroll)).toBe(8 * pitch);
	});

	it('stops at the newest end when the next month cannot reach the left edge', () => {
		expect(maximumScroll).toBeLessThan(12 * pitch);
		expect(monthStartScroll('next', 8 * pitch, geometry, groups, maximumScroll)).toBe(maximumScroll);
		expect(monthStartScroll('next', maximumScroll, geometry, groups, maximumScroll)).toBe(maximumScroll);
		expect(monthStartScroll('previous', maximumScroll, geometry, groups, maximumScroll)).toBe(8 * pitch);
	});

	it('has nowhere to go before the oldest week', () => {
		expect(monthStartScroll('previous', 0, geometry, groups, maximumScroll)).toBe(0);
		expect(monthStartScroll('previous', 1, geometry, groups, maximumScroll)).toBe(1);
	});

	it('ignores a left edge within two pixels of a month start', () => {
		expect(monthStartScroll('next', 8 * pitch - 1.5, geometry, groups, maximumScroll)).toBe(maximumScroll);
		expect(monthStartScroll('previous', 8 * pitch + 1.5, geometry, groups, maximumScroll)).toBe(4 * pitch);
	});
});
