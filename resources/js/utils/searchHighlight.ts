export type HighlightMove = 'down' | 'up';

export function startingHighlight(count: number, keepOnList: boolean): number | null {
	return keepOnList && count > 0 ? 0 : null;
}

export function movedHighlight(current: number | null, move: HighlightMove, count: number, keepOnList = false): number | null {
	if (count <= 0) {
		return null;
	}

	if (move === 'down') {
		return current === null ? 0 : Math.min(current + 1, count - 1);
	}

	if (current === null || current <= 0) {
		return keepOnList ? 0 : null;
	}

	return Math.min(current - 1, count - 1);
}

export function chosenResult(current: number | null, count: number): number | null {
	if (count <= 0) {
		return null;
	}

	return current !== null && current >= 0 && current < count ? current : 0;
}
