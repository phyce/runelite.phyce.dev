import { describe, expect, it } from 'vitest';
import { chosenResult, movedHighlight, startingHighlight } from '@/utils/searchHighlight';

describe('the highlight when results first show', () => {
	it('is on the top result when the list keeps a highlight', () => {
		expect(startingHighlight(5, true)).toBe(0);
		expect(startingHighlight(1, true)).toBe(0);
	});

	it('is nothing on phones and touch-only screens, as before', () => {
		expect(startingHighlight(5, false)).toBeNull();
	});

	it('is nothing when there are no results', () => {
		expect(startingHighlight(0, true)).toBeNull();
		expect(startingHighlight(0, false)).toBeNull();
	});
});

describe('moving the highlight down the search results', () => {
	it('highlights the first result when nothing is highlighted', () => {
		expect(movedHighlight(null, 'down', 5)).toBe(0);
	});

	it('goes from the first result to the second', () => {
		expect(movedHighlight(0, 'down', 5)).toBe(1);
	});

	it('goes from a middle result to the next one', () => {
		expect(movedHighlight(2, 'down', 5)).toBe(3);
	});

	it('stays on the last result', () => {
		expect(movedHighlight(4, 'down', 5)).toBe(4);
		expect(movedHighlight(0, 'down', 1)).toBe(0);
		expect(movedHighlight(4, 'down', 5, true)).toBe(4);
	});

	it('moves the same way when the list keeps a highlight', () => {
		expect(movedHighlight(0, 'down', 5, true)).toBe(1);
		expect(movedHighlight(2, 'down', 5, true)).toBe(3);
	});
});

describe('moving the highlight up when the list keeps no highlight, on touch-only screens', () => {
	it('highlights nothing when nothing is highlighted', () => {
		expect(movedHighlight(null, 'up', 5)).toBeNull();
	});

	it('clears the highlight from the first result', () => {
		expect(movedHighlight(0, 'up', 5)).toBeNull();
	});

	it('goes from a middle result to the one before it', () => {
		expect(movedHighlight(2, 'up', 5)).toBe(1);
	});

	it('goes from the last result to the one before it', () => {
		expect(movedHighlight(4, 'up', 5)).toBe(3);
		expect(movedHighlight(4, 'up', 5, true)).toBe(3);
	});
});

describe('moving the highlight up when the list keeps a highlight', () => {
	it('stays on the top result', () => {
		expect(movedHighlight(0, 'up', 5, true)).toBe(0);
		expect(movedHighlight(0, 'up', 1, true)).toBe(0);
	});

	it('lands on the top result when nothing is highlighted', () => {
		expect(movedHighlight(null, 'up', 5, true)).toBe(0);
	});

	it('never wraps to the other end', () => {
		expect(movedHighlight(0, 'up', 5, true)).not.toBe(4);
		expect(movedHighlight(4, 'down', 5, true)).not.toBe(0);
	});
});

describe('the highlight of an empty result list', () => {
	it('is nothing whichever way it moves', () => {
		expect(movedHighlight(null, 'down', 0)).toBeNull();
		expect(movedHighlight(null, 'up', 0)).toBeNull();
		expect(movedHighlight(3, 'down', 0)).toBeNull();
		expect(movedHighlight(3, 'up', 0)).toBeNull();
		expect(movedHighlight(0, 'up', 0, true)).toBeNull();
	});
});

describe('a highlight left past the end of a shorter list', () => {
	it('comes back onto the list', () => {
		expect(movedHighlight(7, 'down', 3)).toBe(2);
		expect(movedHighlight(7, 'up', 3)).toBe(2);
	});
});

describe('the result that Enter opens', () => {
	it('is the highlighted one', () => {
		expect(chosenResult(0, 5)).toBe(0);
		expect(chosenResult(3, 5)).toBe(3);
		expect(chosenResult(4, 5)).toBe(4);
	});

	it('is the first one when nothing is highlighted', () => {
		expect(chosenResult(null, 5)).toBe(0);
		expect(chosenResult(null, 1)).toBe(0);
	});

	it('is the first one when the highlight is not on the list', () => {
		expect(chosenResult(5, 5)).toBe(0);
		expect(chosenResult(-1, 5)).toBe(0);
	});

	it('is nothing when there are no results', () => {
		expect(chosenResult(null, 0)).toBeNull();
		expect(chosenResult(2, 0)).toBeNull();
	});
});
