import { describe, expect, it } from 'vitest';
import { nearestCard, snapPositions } from '@/utils/cardStrip';

const OFFSETS = [0, 332, 664, 996];
const FARTHEST = 976;

describe('where the cards of a strip come to rest', () => {
	it('puts every card at the start of the row and the last one at its end', () => {
		expect(snapPositions(OFFSETS, FARTHEST)).toEqual([0, 332, 664, 976]);
	});

	it('counts from the first card', () => {
		expect(snapPositions([8, 340, 672], 644)).toEqual([0, 332, 644]);
	});

	it('has nothing to say about an empty row', () => {
		expect(snapPositions([], 0)).toEqual([]);
	});
});

describe('the card nearest to where the row is scrolled', () => {
	const positions = snapPositions(OFFSETS, FARTHEST);

	it('is the card that rests there', () => {
		expect(positions.map((position) => nearestCard(position, positions))).toEqual([0, 1, 2, 3]);
	});

	it('changes halfway between two cards', () => {
		expect(nearestCard(165, positions)).toBe(0);
		expect(nearestCard(167, positions)).toBe(1);
		expect(nearestCard(819, positions)).toBe(2);
		expect(nearestCard(821, positions)).toBe(3);
	});

	it('stays on the first and the last card past the ends', () => {
		expect(nearestCard(-60, positions)).toBe(0);
		expect(nearestCard(1040, positions)).toBe(3);
	});

	it('is the first card of an empty row', () => {
		expect(nearestCard(0, [])).toBe(0);
	});
});
