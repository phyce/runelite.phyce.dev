import { describe, expect, it } from 'vitest';
import { parseUpdate, typicalLine, typicalShare } from '@/utils/history';

function update(impact: Record<string, unknown>): unknown {
	return { slug: 'sailing', label: 'Sailing', title: 'Sailing is here', impact };
}

const PLAYERS = { before: 141338, after: 161969, change_pct: 14.6, basis: 'samples' };
const INSTALLS = { before: 25131665, after: 27049987, change_pct: 7.6 };

function cardLine(typical: Record<string, unknown>) {
	return typicalLine(parseUpdate(update({ players: PLAYERS, installs: INSTALLS, typical }), 0)?.impact?.typical ?? null);
}

describe('the typical plugin line of a game update card', () => {
	it('shows a rise with one decimal, the up tone and the whole share that grew', () => {
		expect(cardLine({ change_pct: 6.4, grew_pct: 98.4, plugins: 955 })).toEqual({
			change: '+6.4%',
			tone: 'up',
			note: '98% of plugins grew',
		});
	});

	it('shows a fall with one decimal and the down tone', () => {
		expect(cardLine({ change_pct: -4.5, grew_pct: 4.1, plugins: 1079 })).toEqual({
			change: '-4.5%',
			tone: 'down',
			note: '4% of plugins grew',
		});
	});

	it('shows a share just under 100 as 99', () => {
		expect(cardLine({ change_pct: 9.2, grew_pct: 99.6, plugins: 900 })?.note).toBe('99% of plugins grew');
		expect(typicalShare(99.96)).toBe(99);
	});

	it('shows a share just over 0 as 1', () => {
		expect(cardLine({ change_pct: -8.1, grew_pct: 0.4, plugins: 900 })?.note).toBe('1% of plugins grew');
		expect(typicalShare(0.04)).toBe(1);
	});

	it('shows 100 and 0 only when they are exact', () => {
		expect(cardLine({ change_pct: 12, grew_pct: 100, plugins: 900 })?.note).toBe('100% of plugins grew');
		expect(cardLine({ change_pct: -12, grew_pct: 0, plugins: 900 })?.note).toBe('0% of plugins grew');
		expect(typicalShare(98.5)).toBe(99);
		expect(typicalShare(1.4)).toBe(1);
	});

	it('rounds the change to one decimal and shows no sign when it rounds to nothing', () => {
		expect(cardLine({ change_pct: 6.44, grew_pct: 60, plugins: 900 })?.change).toBe('+6.4%');
		expect(cardLine({ change_pct: 12, grew_pct: 60, plugins: 900 })?.change).toBe('+12.0%');
		expect(cardLine({ change_pct: -0.04, grew_pct: 50, plugins: 900 })).toEqual({
			change: '0.0%',
			tone: 'flat',
			note: '50% of plugins grew',
		});
	});

	it('leaves the note out when the share is missing or out of range', () => {
		expect(cardLine({ change_pct: 3.1, plugins: 900 })?.note).toBeNull();
		expect(cardLine({ change_pct: 3.1, grew_pct: 140, plugins: 900 })?.note).toBeNull();
	});

	it('keeps the parsed numbers, the installs included', () => {
		const impact = parseUpdate(update({ players: PLAYERS, installs: INSTALLS, typical: { change_pct: 6.4, grew_pct: 98.4, plugins: 955 } }), 0)?.impact;

		expect(impact?.typical).toEqual({ changePercent: 6.4, grewPercent: 98.4, plugins: 955 });
		expect(impact?.installs).toEqual({ before: 25131665, after: 27049987, changePercent: 7.6 });
	});
});

describe('a game update card without the typical plugin', () => {
	it('has no typical line when the API sends none', () => {
		const impact = parseUpdate(update({ players: PLAYERS, installs: INSTALLS }), 0)?.impact;

		expect(impact?.typical).toBeNull();
		expect(typicalLine(impact?.typical ?? null)).toBeNull();
		expect(impact?.players).not.toBeNull();
	});

	it('has no typical line when the change is not a number', () => {
		expect(cardLine({ change_pct: null, grew_pct: 98.4, plugins: 955 })).toBeNull();
		expect(cardLine({ grew_pct: 98.4 })).toBeNull();
	});

	it('shows the impact block for the typical line alone', () => {
		const impact = parseUpdate(update({ typical: { change_pct: 2.5, grew_pct: 70, plugins: 955 } }), 0)?.impact;

		expect(impact).not.toBeNull();
		expect(impact?.players).toBeNull();
	});

	it('shows no impact block for the hub total alone', () => {
		expect(parseUpdate(update({ installs: INSTALLS }), 0)?.impact).toBeNull();
	});
});
