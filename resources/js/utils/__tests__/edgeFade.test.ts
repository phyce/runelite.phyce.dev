import { describe, expect, it, vi } from 'vitest';
import { edgeFades, edgeFadeWriter, fadeStrength } from '@/utils/edgeFade';

const RAMP = 96;

describe('the strength of an edge fade', () => {
	it('is nothing at the end itself', () => {
		expect(fadeStrength(0, RAMP)).toBe(0);
	});

	it('grows in a straight line across the ramp', () => {
		expect(fadeStrength(RAMP * 0.25, RAMP)).toBe(0.25);
		expect(fadeStrength(RAMP * 0.5, RAMP)).toBe(0.5);
		expect(fadeStrength(RAMP * 0.75, RAMP)).toBe(0.75);
	});

	it('is full a ramp or more away', () => {
		expect(fadeStrength(RAMP, RAMP)).toBe(1);
		expect(fadeStrength(RAMP * 1.5, RAMP)).toBe(1);
		expect(fadeStrength(10000, RAMP)).toBe(1);
	});

	it('never goes below nothing', () => {
		expect(fadeStrength(-20, RAMP)).toBe(0);
	});

	it('switches at the end when there is no ramp', () => {
		expect(fadeStrength(0, 0)).toBe(0);
		expect(fadeStrength(3, 0)).toBe(1);
	});
});

describe('the fades at both edges of a scroller', () => {
	const box = (scrollLeft: number) => ({ scrollLeft, scrollWidth: 1500, clientWidth: 1000 });

	it('shows only the end fade at the start', () => {
		expect(edgeFades(box(0), RAMP)).toEqual({ start: 0, end: 1 });
	});

	it('shows only the start fade at the end', () => {
		expect(edgeFades(box(500), RAMP)).toEqual({ start: 1, end: 0 });
	});

	it('weakens the end fade over the last ramp before the end', () => {
		expect(edgeFades(box(500 - RAMP * 1.5), RAMP).end).toBe(1);
		expect(edgeFades(box(500 - RAMP), RAMP).end).toBe(1);
		expect(edgeFades(box(500 - RAMP * 0.5), RAMP).end).toBe(0.5);
		expect(edgeFades(box(500 - RAMP * 0.25), RAMP).end).toBe(0.25);
	});

	it('weakens the start fade over the first ramp after the start', () => {
		expect(edgeFades(box(RAMP * 1.5), RAMP).start).toBe(1);
		expect(edgeFades(box(RAMP), RAMP).start).toBe(1);
		expect(edgeFades(box(RAMP * 0.5), RAMP).start).toBe(0.5);
		expect(edgeFades(box(RAMP * 0.25), RAMP).start).toBe(0.25);
	});

	it('shows no fade on a scroller with nothing to scroll', () => {
		expect(edgeFades({ scrollLeft: 0, scrollWidth: 1000, clientWidth: 1000 }, RAMP)).toEqual({ start: 0, end: 0 });
		expect(edgeFades({ scrollLeft: 0, scrollWidth: 990, clientWidth: 1000 }, RAMP)).toEqual({ start: 0, end: 0 });
	});

	it('keeps an offset past either end on the scroller', () => {
		expect(edgeFades(box(-30), RAMP)).toEqual({ start: 0, end: 1 });
		expect(edgeFades(box(530), RAMP)).toEqual({ start: 1, end: 0 });
	});
});

describe('writing the fades onto an element', () => {
	function fakeElement() {
		const setProperty = vi.fn();

		return { element: { style: { setProperty } } as unknown as HTMLElement, setProperty };
	}

	it('writes both strengths the first time', () => {
		const { element, setProperty } = fakeElement();

		edgeFadeWriter(element, '--start', '--end')({ start: 0, end: 1 });

		expect(setProperty.mock.calls).toEqual([
			['--start', '0'],
			['--end', '1'],
		]);
	});

	it('writes only a strength that changed, rounded to a thousandth', () => {
		const { element, setProperty } = fakeElement();
		const write = edgeFadeWriter(element, '--start', '--end');

		write({ start: 0, end: 1 });
		write({ start: 0, end: 1 });
		write({ start: 0.12341, end: 1 });
		write({ start: 0.12339, end: 0.5 });

		expect(setProperty.mock.calls).toEqual([
			['--start', '0'],
			['--end', '1'],
			['--start', '0.123'],
			['--end', '0.5'],
		]);
	});
});
