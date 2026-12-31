import { chance } from '@/utils/rewindScene/easing';
import type { Vector } from '@/utils/rewindScene/matrix';

export interface OwnBoat {
	mesh: string;
	turn: number;
	size: number;
	tilt: number;
	tip: Vector;
	away: number;
	rise: { resting: number; sailing: number; closed: number };
}

export interface Mooring {
	at: Vector;
	turn: number;
}

export interface Sight {
	mesh: string;
	at: Vector;
	turn: number;
	size: number;
	lamp?: boolean;
	shallows?: number;
}

export const LANE = { step: 2400, side: 520, rest: 950 };

export const OWN_BOAT: OwnBoat = {
	mesh: 'bow',
	turn: Math.PI,
	size: 1,
	tilt: 0.2,
	tip: [0, 104, 149],
	away: 520,
	rise: { resting: 0.7744, sailing: 0.19, closed: 0.085 },
};

export const YEAR = { ahead: 660, turn: 0.08, size: 0.4 };
export const GULL_BOATS = [0, 4, 8];
export const CIRCLE = {
	at: [900, 1050, -2600] as Vector,
	reach: [420, 90, 700] as Vector,
	size: 2.6,
	time: 15000,
};

const WAITING_TURNS = [
	0, 0.72, -0.5, 0.85, -0.68, 0.6, -0.82, 0.5, -0.6, 0.8, -0.5,
];
const FURTHEST_ROW = 4;
const CLEAR_WATER = 1300;

export function sideOf(index: number): number {
	return index % 2 === 0 ? -1 : 1;
}

export function berth(index: number): Mooring {
	return {
		at: [sideOf(index) * LANE.side, 0, -index * LANE.step],
		turn: WAITING_TURNS[index % WAITING_TURNS.length],
	};
}

export function bystanders(count: number): Mooring[] {
	const around = sights(count);

	return Array.from({ length: count + FURTHEST_ROW }, (_, row) => {
		const side = -sideOf(row + 1);

		return [
			{
				at: [
					side * (1650 + chance(row) * 500),
					0,
					-(row + 0.75 + chance(row + 40) * 0.3) * LANE.step,
				] as Vector,
				turn: (chance(row + 80) - 0.5) * 1.7,
			},
			{
				at: [
					-side * (2500 + chance(row + 20) * 700),
					0,
					-(row + 1.3 + chance(row + 60) * 0.3) * LANE.step,
				] as Vector,
				turn: (chance(row + 90) - 0.5) * 1.7,
			},
		];
	})
		.flat()
		.filter(({ at: [x, , z] }) =>
			around.every(
				({ at }) => Math.hypot(at[0] - x, at[2] - z) > CLEAR_WATER,
			),
		);
}

export function sights(count: number): Sight[] {
	const last = -(count - 1) * LANE.step;

	return [
		{
			mesh: 'island',
			at: [2700, 0, -4700],
			turn: 0,
			size: 1.5,
			shallows: 950,
		},
		{ mesh: 'rocks', at: [-2100, 0, -4300], turn: 0.6, size: 1.7 },
		{ mesh: 'buoy', at: [-1150, 0, last * 0.24], turn: 0.4, size: 1.3 },
		{ mesh: 'rocks', at: [2300, 0, last * 0.42], turn: 2.1, size: 1.5 },
		{
			mesh: 'island',
			at: [-2900, 0, last * 0.56],
			turn: 1.1,
			size: 1.4,
			shallows: 900,
		},
		{ mesh: 'buoy', at: [1200, 0, last * 0.63], turn: 2.4, size: 1.3 },
		{ mesh: 'rocks', at: [-2000, 0, last * 0.84], turn: 1.2, size: 1.6 },
		{
			mesh: 'lighthouse',
			at: [1500, 0, last - 4300],
			turn: 0,
			size: 1.1,
			lamp: true,
			shallows: 850,
		},
	];
}
