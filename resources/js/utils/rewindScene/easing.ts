export type Span = readonly [start: number, end: number];

export function clamp(value: number, low = 0, high = 1): number {
	return Math.min(high, Math.max(low, value));
}

export function mix(from: number, to: number, amount: number): number {
	return from + (to - from) * amount;
}

export function shareOf(value: number, [start, end]: Span): number {
	return clamp((value - start) / (end - start));
}

export function glide(amount: number): number {
	return amount * amount * (3 - 2 * amount);
}

export function brake(amount: number): number {
	return 1 - (1 - amount) ** 3;
}

export function chance(seed: number): number {
	const value = Math.sin(seed * 127.1 + 311.7) * 43758.5453;

	return value - Math.floor(value);
}
