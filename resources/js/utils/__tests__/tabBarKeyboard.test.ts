import { describe, expect, it } from 'vitest';
import { KEYBOARD_MINIMUM_PIXELS, keyboardShrinks, tabBarHidden, UNWATCHED_KEYBOARD, watchedKeyboard } from '@/utils/tabBarKeyboard';
import type { KeyboardWatch, ViewportReading } from '@/utils/tabBarKeyboard';

const PORTRAIT = 390;
const LANDSCAPE = 844;

function reading(typingFocused: boolean, visibleHeight: number, layoutWidth: number = PORTRAIT): ViewportReading {
	return { typingFocused, layoutWidth, visibleHeight };
}

function play(readings: ViewportReading[], start: KeyboardWatch = UNWATCHED_KEYBOARD): boolean[] {
	let watch = start;

	return readings.map((next) => {
		watch = watchedKeyboard(watch, next);

		return tabBarHidden(watch);
	});
}

function watchAfter(readings: ViewportReading[], start: KeyboardWatch = UNWATCHED_KEYBOARD): KeyboardWatch {
	return readings.reduce(watchedKeyboard, start);
}

describe('when the keyboard counts as up', () => {
	it('keeps the 150 px threshold', () => {
		expect(KEYBOARD_MINIMUM_PIXELS).toBe(150);
	});

	it('needs the visible height more than 150 px under the resting height', () => {
		expect(keyboardShrinks(544, 844)).toBe(true);
		expect(keyboardShrinks(693, 844)).toBe(true);
		expect(keyboardShrinks(694, 844)).toBe(false);
		expect(keyboardShrinks(844, 844)).toBe(false);
	});

	it('never counts without a resting height', () => {
		expect(keyboardShrinks(100, null)).toBe(false);
	});
});

describe('the tab bar while a typing field has focus', () => {
	it('hides at once when the field gets focus, before any shrink is seen', () => {
		expect(tabBarHidden({ typingFocused: true, visibleHeight: 844, restingHeight: 844, shrinkSeen: false })).toBe(true);
	});

	it('stays hidden while the keyboard is still rising', () => {
		expect(tabBarHidden({ typingFocused: true, visibleHeight: 760, restingHeight: 844, shrinkSeen: false })).toBe(true);
	});

	it('stays hidden while the keyboard is up', () => {
		expect(tabBarHidden({ typingFocused: true, visibleHeight: 544, restingHeight: 844, shrinkSeen: true })).toBe(true);
	});

	it('comes back once the keyboard was seen up and is down again', () => {
		expect(tabBarHidden({ typingFocused: true, visibleHeight: 844, restingHeight: 844, shrinkSeen: true })).toBe(false);
		expect(tabBarHidden({ typingFocused: true, visibleHeight: 788, restingHeight: 844, shrinkSeen: true })).toBe(false);
	});

	it('stays hidden when the resting height is not known', () => {
		expect(tabBarHidden({ typingFocused: true, visibleHeight: 844, restingHeight: null, shrinkSeen: true })).toBe(true);
	});

	it('shows whenever no typing field has focus', () => {
		expect(tabBarHidden({ typingFocused: false, visibleHeight: 844, restingHeight: 844, shrinkSeen: false })).toBe(false);
		expect(tabBarHidden({ typingFocused: false, visibleHeight: 544, restingHeight: 844, shrinkSeen: true })).toBe(false);
	});
});

describe('the tab bar through a keyboard on a phone', () => {
	it('hides on focus, comes back when the keyboard goes down, hides when it rises again and shows when focus leaves', () => {
		expect(
			play([
				reading(false, 844),
				reading(true, 844),
				reading(true, 760),
				reading(true, 544),
				reading(true, 700),
				reading(true, 844),
				reading(true, 680),
				reading(true, 544),
				reading(false, 544),
				reading(false, 844),
			]),
		).toEqual([false, true, true, true, false, false, true, true, false, false]);
	});

	it('works where the keyboard shrinks the layout viewport too, as it compares with the resting height alone', () => {
		expect(play([reading(false, 844), reading(true, 844), reading(true, 544), reading(true, 844)])).toEqual([false, true, true, false]);
	});

	it('does not take a collapsing or returning address bar for a keyboard', () => {
		expect(play([reading(false, 788), reading(true, 788), reading(true, 844), reading(true, 788)])).toEqual([false, true, true, true]);
		expect(play([reading(false, 844), reading(true, 844), reading(true, 788), reading(true, 844)])).toEqual([false, true, true, true]);
		expect(play([reading(false, 844), reading(true, 844), reading(true, 488), reading(true, 788), reading(true, 844), reading(true, 788)])).toEqual([
			false,
			true,
			true,
			false,
			false,
			false,
		]);
	});

	it('measures the resting height again after a rotation without focus', () => {
		expect(
			play([reading(false, 844, PORTRAIT), reading(false, 390, LANDSCAPE), reading(true, 390, LANDSCAPE), reading(true, 190, LANDSCAPE), reading(true, 390, LANDSCAPE)]),
		).toEqual([false, false, true, true, false]);
	});

	it('stays hidden after a rotation during focus until focus leaves, then measures again', () => {
		expect(
			play([
				reading(false, 844, PORTRAIT),
				reading(true, 844, PORTRAIT),
				reading(true, 544, PORTRAIT),
				reading(true, 190, LANDSCAPE),
				reading(true, 390, LANDSCAPE),
				reading(false, 390, LANDSCAPE),
				reading(true, 390, LANDSCAPE),
				reading(true, 190, LANDSCAPE),
				reading(true, 390, LANDSCAPE),
			]),
		).toEqual([false, true, true, true, true, false, true, true, false]);
	});

	it('stays hidden for the whole focus when no shrink is ever seen', () => {
		expect(play([reading(false, 844), reading(true, 844), reading(true, 820), reading(true, 844), reading(true, 800), reading(false, 844)])).toEqual([
			false,
			true,
			true,
			true,
			true,
			false,
		]);
	});

	it('stays hidden when the first reading already has focus', () => {
		expect(play([reading(true, 844), reading(true, 544), reading(true, 844)])).toEqual([true, true, true]);
	});

	it('starts each focus without the shrink seen in the one before', () => {
		expect(play([reading(false, 844), reading(true, 544), reading(true, 844), reading(false, 844), reading(true, 844), reading(true, 844)])).toEqual([
			false,
			true,
			false,
			false,
			true,
			true,
		]);
	});

	it('keeps the shrink seen while focus moves from one typing field to another', () => {
		expect(play([reading(false, 844), reading(true, 844), reading(true, 544), reading(true, 544), reading(true, 844)])).toEqual([false, true, true, true, false]);
	});

	it('measures the resting height again as the keyboard goes down after focus left', () => {
		expect(
			play([reading(false, 844), reading(true, 544), reading(false, 544), reading(false, 700), reading(false, 844), reading(true, 844), reading(true, 544), reading(true, 844)]),
		).toEqual([false, true, false, false, false, true, true, false]);
	});
});

describe('the tab bar when focus leaves while the keyboard is still up', () => {
	it('keeps the resting height through a clear button that takes focus and gives it back', () => {
		const readings = [reading(false, 844), reading(true, 844), reading(true, 544), reading(false, 544), reading(true, 544), reading(true, 844), reading(true, 544)];

		expect(play(readings)).toEqual([false, true, true, false, true, false, true]);
		expect(watchAfter(readings.slice(0, 4))).toMatchObject({ restingHeight: 844, keptShrink: true });
		expect(watchAfter(readings.slice(0, 5))).toMatchObject({ restingHeight: 844, shrinkSeen: true, keptShrink: false });
	});

	it('keeps the resting height for every reading the keyboard stays up after focus left', () => {
		expect(play([reading(false, 844), reading(true, 544), reading(false, 544), reading(false, 560), reading(false, 544), reading(true, 544), reading(true, 844)])).toEqual([
			false,
			true,
			false,
			false,
			false,
			true,
			false,
		]);
	});

	it('measures the full height again once the keyboard goes down without focus, then works as before', () => {
		const leftWithKeyboardUp = [reading(false, 844), reading(true, 844), reading(true, 544), reading(false, 544), reading(false, 844)];

		expect(watchAfter(leftWithKeyboardUp)).toMatchObject({ restingHeight: 844, keptShrink: false, shrinkSeen: false });
		expect(play([...leftWithKeyboardUp, reading(true, 844), reading(true, 544), reading(true, 844)])).toEqual([false, true, true, false, false, true, true, false]);
	});

	it('measures again when the width changes while the resting height is kept', () => {
		const rotated = [reading(false, 844, PORTRAIT), reading(true, 544, PORTRAIT), reading(false, 544, PORTRAIT), reading(false, 390, LANDSCAPE)];

		expect(watchAfter(rotated)).toMatchObject({ restingWidth: LANDSCAPE, restingHeight: 390, keptShrink: false });
		expect(play([...rotated, reading(true, 390, LANDSCAPE), reading(true, 190, LANDSCAPE), reading(true, 390, LANDSCAPE)])).toEqual([
			false,
			true,
			false,
			false,
			true,
			true,
			false,
		]);
	});

	it('takes a shrink as the new resting height when nothing is or was focused', () => {
		const shrunkWithoutFocus = [reading(false, 844), reading(false, 544)];

		expect(watchAfter(shrunkWithoutFocus)).toMatchObject({ restingHeight: 544, keptShrink: false });
		expect(play([...shrunkWithoutFocus, reading(true, 544), reading(true, 244), reading(true, 544)])).toEqual([false, false, true, true, false]);
	});

	it('never hides the bar while nothing is focused', () => {
		expect(play([reading(false, 844), reading(true, 544), reading(false, 544), reading(false, 300), reading(false, 544), reading(false, 844)])).toEqual([
			false,
			true,
			false,
			false,
			false,
			false,
		]);
	});
});
