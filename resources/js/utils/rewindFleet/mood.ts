import { mix } from '@/utils/rewindScene/easing';
import type { Vector } from '@/utils/rewindScene/matrix';

export interface FleetMood {
	sky: Vector;
	haze: Vector;
	hazeRange: readonly [start: number, end: number];
	seaTint: Vector;
	boatTint: Vector;
	clothTint: Vector;
	farTint: Vector;
	gullTint: Vector;
	stars: number;
	lantern: number;
}

type MoodStop = readonly [share: number, mood: FleetMood];

const DAY: FleetMood = {
	sky: [0.592, 0.694, 0.769],
	haze: [0.541, 0.639, 0.722],
	hazeRange: [3500, 11000],
	seaTint: [1.45, 1.5, 1.5],
	boatTint: [1, 1, 1],
	clothTint: [1, 1, 1],
	farTint: [1, 1, 1],
	gullTint: [1.45, 1.45, 1.45],
	stars: 0,
	lantern: 0,
};

const EVENING: FleetMood = {
	sky: [0.882, 0.608, 0.42],
	haze: [0.784, 0.533, 0.447],
	hazeRange: [3200, 10500],
	seaTint: [1.75, 1.22, 1.13],
	boatTint: [1.06, 0.86, 0.72],
	clothTint: [1, 0.82, 0.68],
	farTint: [0.98, 0.76, 0.68],
	gullTint: [1.4, 1.15, 1],
	stars: 0,
	lantern: 0.25,
};

const DUSK: FleetMood = {
	sky: [0.33, 0.28, 0.42],
	haze: [0.34, 0.3, 0.45],
	hazeRange: [2900, 9700],
	seaTint: [1.25, 1.1, 1.28],
	boatTint: [0.74, 0.68, 0.84],
	clothTint: [0.5, 0.43, 0.54],
	farTint: [0.6, 0.52, 0.68],
	gullTint: [1.1, 1, 1.15],
	stars: 0.45,
	lantern: 0.85,
};

const NIGHT: FleetMood = {
	sky: [0.086, 0.106, 0.165],
	haze: [0.118, 0.165, 0.267],
	hazeRange: [2600, 9000],
	seaTint: [0.78, 0.88, 1.05],
	boatTint: [0.44, 0.48, 0.68],
	clothTint: [0.22, 0.25, 0.36],
	farTint: [0.36, 0.41, 0.6],
	gullTint: [1, 1, 1.1],
	stars: 1,
	lantern: 1,
};

const STOPS: MoodStop[] = [
	[0, DAY],
	[0.12, DAY],
	[0.5, EVENING],
	[0.76, DUSK],
	[1, NIGHT],
];

function mixAll<Values extends readonly number[]>(
	from: Values,
	to: Values,
	amount: number,
): Values {
	return from.map((value, index) =>
		mix(value, to[index], amount),
	) as unknown as Values;
}

export function moodAt(share: number): FleetMood {
	const next = Math.max(
		1,
		STOPS.findIndex(([stop]) => stop >= share),
	);
	const [start, from] = STOPS[next - 1];
	const [end, to] = STOPS[next];
	const amount = Math.min(1, Math.max(0, (share - start) / (end - start)));

	return {
		sky: mixAll(from.sky, to.sky, amount),
		haze: mixAll(from.haze, to.haze, amount),
		hazeRange: mixAll(from.hazeRange, to.hazeRange, amount),
		seaTint: mixAll(from.seaTint, to.seaTint, amount),
		boatTint: mixAll(from.boatTint, to.boatTint, amount),
		clothTint: mixAll(from.clothTint, to.clothTint, amount),
		farTint: mixAll(from.farTint, to.farTint, amount),
		gullTint: mixAll(from.gullTint, to.gullTint, amount),
		stars: mix(from.stars, to.stars, amount),
		lantern: mix(from.lantern, to.lantern, amount),
	};
}

function cssColor(color: Vector): string {
	return `rgb(${color.map((channel) => Math.round(Math.min(1, channel) * 255)).join(' ')})`;
}

export function coverColors(share: number): { sky: string; sea: string } {
	const { sky, seaTint } = moodAt(share);

	return {
		sky: cssColor(sky),
		sea: cssColor([
			seaTint[0] * 0.2,
			seaTint[1] * 0.232,
			seaTint[2] * 0.31,
		]),
	};
}
