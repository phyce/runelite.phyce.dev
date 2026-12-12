export const KEYBOARD_MINIMUM_PIXELS = 150;

export interface TabBarKeyboardState {
	typingFocused: boolean;
	visibleHeight: number;
	restingHeight: number | null;
	shrinkSeen: boolean;
}

export interface KeyboardWatch extends TabBarKeyboardState {
	restingWidth: number | null;
	keptShrink: boolean;
}

export interface ViewportReading {
	typingFocused: boolean;
	layoutWidth: number;
	visibleHeight: number;
}

export const UNWATCHED_KEYBOARD: KeyboardWatch = {
	typingFocused: false,
	visibleHeight: 0,
	restingWidth: null,
	restingHeight: null,
	shrinkSeen: false,
	keptShrink: false,
};

export function keyboardShrinks(visibleHeight: number, restingHeight: number | null): boolean {
	return restingHeight !== null && restingHeight - visibleHeight > KEYBOARD_MINIMUM_PIXELS;
}

export function watchedKeyboard(previous: KeyboardWatch, { typingFocused, layoutWidth, visibleHeight }: ViewportReading): KeyboardWatch {
	const sameWidth = layoutWidth === previous.restingWidth;

	if (!typingFocused) {
		const keyboardStillUp = sameWidth && (previous.typingFocused || previous.keptShrink) && keyboardShrinks(visibleHeight, previous.restingHeight);

		return {
			typingFocused,
			visibleHeight,
			restingWidth: layoutWidth,
			restingHeight: keyboardStillUp ? previous.restingHeight : visibleHeight,
			shrinkSeen: false,
			keptShrink: keyboardStillUp,
		};
	}

	const restingHeight = sameWidth ? previous.restingHeight : null;

	return {
		typingFocused,
		visibleHeight,
		restingWidth: layoutWidth,
		restingHeight,
		shrinkSeen: previous.shrinkSeen || keyboardShrinks(visibleHeight, restingHeight),
		keptShrink: false,
	};
}

export function tabBarHidden({ typingFocused, visibleHeight, restingHeight, shrinkSeen }: TabBarKeyboardState): boolean {
	if (!typingFocused) {
		return false;
	}

	if (!shrinkSeen || restingHeight === null) {
		return true;
	}

	return keyboardShrinks(visibleHeight, restingHeight);
}
