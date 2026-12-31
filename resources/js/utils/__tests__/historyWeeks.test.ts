import { describe, expect, it } from 'vitest';
import { buildWeeks, groupWeeks, monthStartScroll, monthSteps, nearestWeekScroll, parseSavedTrack, restoredScroll, scrollBelowCover, weekOutOfSight } from '@/utils/historyWeeks';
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

describe('which way the month can change', () => {
	const weeks = buildWeeks('2026-10-01', '2026-12-28');
	const groups = groupWeeks(weeks);

	it('goes both ways from every week of a month in the middle', () => {
		for (const week of groups[1].weeks) {
			expect(monthSteps(week.index, weeks, groups)).toEqual({ previous: true, next: true });
		}
	});

	it('stops in every week of the first and the last month', () => {
		for (const week of groups[0].weeks) {
			expect(monthSteps(week.index, weeks, groups)).toEqual({ previous: false, next: true });
		}

		for (const week of groups[groups.length - 1].weeks) {
			expect(monthSteps(week.index, weeks, groups)).toEqual({ previous: true, next: false });
		}
	});

	it('goes nowhere without weeks', () => {
		expect(monthSteps(0, [], [])).toEqual({ previous: false, next: false });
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

describe('the weeks of the hub history from December 2019', () => {
	const weeks = buildWeeks('2019-12-13', '2026-12-12');
	const groups = groupWeeks(weeks);

	it('are 366 weeks, the first beginning on Monday 9 December 2019', () => {
		expect(weeks).toHaveLength(366);
		expect(weeks[0].start).toBe('2019-12-09');
		expect(weeks[weeks.length - 1].start).toBe('2026-12-07');
	});

	it('fall into 85 month groups from December 2019 to December 2026', () => {
		expect(groups).toHaveLength(85);
		expect(groups[0].month).toBe('2019-12');
		expect(groups[groups.length - 1].month).toBe('2026-12');
		expect(groups.reduce((total, group) => total + group.weeks.length, 0)).toBe(366);
	});
});

describe('a week the swipe landed on', () => {
	const viewTop = 186;
	const viewBottom = 501;
	const fifth = (viewBottom - viewTop) / 5;

	it('is in sight when a short week shows in full', () => {
		expect(weekOutOfSight(viewTop, viewBottom, 212, 232)).toBe(false);
		expect(weekOutOfSight(viewTop, viewBottom, viewTop, viewBottom)).toBe(false);
	});

	it('is out of sight just below a fifth of the view, not at a fifth or just above', () => {
		expect(weekOutOfSight(viewTop, viewBottom, -400, viewTop + fifth - 0.5)).toBe(true);
		expect(weekOutOfSight(viewTop, viewBottom, -400, viewTop + fifth)).toBe(false);
		expect(weekOutOfSight(viewTop, viewBottom, -400, viewTop + fifth + 0.5)).toBe(false);
	});

	it('stays in sight while half of a short week shows', () => {
		expect(weekOutOfSight(viewTop, viewBottom, viewTop - 45, viewTop + 45)).toBe(false);
		expect(weekOutOfSight(viewTop, viewBottom, viewTop - 46, viewTop + 44)).toBe(true);
	});

	it('is out of sight above and below the view', () => {
		expect(weekOutOfSight(viewTop, viewBottom, -300, -86)).toBe(true);
		expect(weekOutOfSight(viewTop, viewBottom, -28, viewTop)).toBe(true);
		expect(weekOutOfSight(viewTop, viewBottom, viewBottom, viewBottom + 214)).toBe(true);
	});

	it('follows the same fifth when the week is taller than the screen', () => {
		expect(weekOutOfSight(viewTop, viewBottom, -700, 1200)).toBe(false);
		expect(weekOutOfSight(viewTop, viewBottom, viewBottom - fifth - 1, 1900)).toBe(false);
		expect(weekOutOfSight(viewTop, viewBottom, viewBottom - fifth + 1, 1900)).toBe(true);
	});

	it('moves nothing when the screen has no room for weeks', () => {
		expect(weekOutOfSight(240, 240, 300, 500)).toBe(false);
		expect(weekOutOfSight(306, 240, 330, 500)).toBe(false);
	});
});

describe('where the slide to a week ends', () => {
	it('puts the weeks right under the chart while the header stays hidden', () => {
		expect(scrollBelowCover(328, 900, 186, 56, true)).toBe(142);
	});

	it('leaves room for a header that is showing', () => {
		expect(scrollBelowCover(328, 900, 186, 56, false)).toBe(86);
	});

	it('leaves room for the header that comes back near the top of the page', () => {
		expect(scrollBelowCover(230, 900, 186, 56, true)).toBe(0);
		expect(scrollBelowCover(242, 900, 186, 56, true)).toBe(56);
	});

	it('counts on the header hiding when the page moves down', () => {
		expect(scrollBelowCover(328, 0, 186, 56, false)).toBe(142);
	});
});
