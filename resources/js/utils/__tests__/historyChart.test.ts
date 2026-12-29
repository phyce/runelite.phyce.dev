import { describe, expect, it } from 'vitest';
import { chartFrame, chartLabels, pointerLeadsDrag, pointerMayStartDrag } from '@/utils/historyChart';
import type { ChartLabel } from '@/utils/historyChart';
import { buildWeeks } from '@/utils/historyWeeks';
import { parseDay } from '@/utils/installChart';

const YEAR_LABEL_PIXELS = 30;
const QUARTER_LABEL_PIXELS = 18;
const CHART_HEIGHT = 160;

const hubWeeks = buildWeeks('2019-12-13', '2026-12-12');
const hubFrom = hubWeeks[0].monday;
const hubTo = hubWeeks[hubWeeks.length - 1].monday + 7;

function labelEnd(label: ChartLabel): number {
	return label.x + (label.year ? YEAR_LABEL_PIXELS : QUARTER_LABEL_PIXELS);
}

function overlaps(labels: readonly ChartLabel[]): string[] {
	return labels.slice(1).flatMap((label, index) => (label.x < labelEnd(labels[index]) ? [`${labels[index].text} and ${label.text}`] : []));
}

describe('the pointer that leads a History chart drag', () => {
	it('lets a first finger start a drag and keeps a second finger out of it', () => {
		expect(pointerMayStartDrag(null, 1)).toBe(true);
		expect(pointerMayStartDrag(1, 2)).toBe(false);
	});

	it('lets the leading pointer press again when its lift was lost', () => {
		expect(pointerMayStartDrag(1, 1)).toBe(true);
	});

	it('keeps a two-finger touch on the first finger until that finger lifts', () => {
		let leader: number | null = null;
		const followed: number[] = [];
		const press = (pointerId: number): void => {
			if (pointerMayStartDrag(leader, pointerId)) {
				leader = pointerId;
			}
		};
		const move = (pointerId: number): void => {
			if (pointerLeadsDrag(leader, pointerId)) {
				followed.push(pointerId);
			}
		};
		const lift = (pointerId: number): void => {
			if (pointerLeadsDrag(leader, pointerId)) {
				leader = null;
			}
		};

		press(1);
		move(1);
		press(2);
		move(2);
		move(1);
		lift(2);

		expect(leader).toBe(1);

		move(1);
		lift(1);
		move(2);

		expect(leader).toBeNull();
		expect(followed).toEqual([1, 1, 1]);
	});

	it('follows and ends the drag only for the pointer that started it', () => {
		expect(pointerLeadsDrag(1, 1)).toBe(true);
		expect(pointerLeadsDrag(1, 2)).toBe(false);
		expect(pointerLeadsDrag(null, 1)).toBe(false);
	});
});

describe('the labels under the History chart', () => {
	it.each([330, 640, 1085])('never overlap over the hub history from December 2019 on a chart %i pixels wide', (width) => {
		const labels = chartLabels(chartFrame(width, CHART_HEIGHT, hubFrom, hubTo));

		expect(labels.map((label) => label.x)).toEqual([...labels.map((label) => label.x)].sort((left, right) => left - right));
		expect(overlaps(labels)).toEqual([]);
		expect(labels.every((label) => label.x >= 0 && labelEnd(label) <= width)).toBe(true);
		expect(labels.filter((label) => label.year).map((label) => label.text)).toEqual(['2020', '2021', '2022', '2023', '2024', '2025', '2026']);
	});

	it('leave out the start year when the first year tick is too close to the left edge', () => {
		for (const width of [330, 640, 1085]) {
			expect(chartLabels(chartFrame(width, CHART_HEIGHT, hubFrom, hubTo))[0].text).toBe('2020');
		}
	});

	it('show only years when the quarters have no room, and the quarters when they have', () => {
		const quarterTexts = (width: number): string[] =>
			chartLabels(chartFrame(width, CHART_HEIGHT, hubFrom, hubTo))
				.filter((label) => !label.year)
				.map((label) => label.text);

		expect(quarterTexts(330)).toEqual([]);
		expect(quarterTexts(640)).toEqual([]);
		expect(quarterTexts(1378)).toContain('Apr');
		expect(overlaps(chartLabels(chartFrame(1378, CHART_HEIGHT, hubFrom, hubTo)))).toEqual([]);
	});

	it.each([330, 640, 1085])('still show the start year on a chart %i pixels wide that begins on 22 April 2024', (width) => {
		const labels = chartLabels(chartFrame(width, CHART_HEIGHT, parseDay('2024-04-22')!, hubTo));

		expect(labels[0]).toEqual({ x: 6, text: '2024', year: true });
		expect(overlaps(labels)).toEqual([]);
	});
});
