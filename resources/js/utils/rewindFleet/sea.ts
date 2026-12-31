import type { Vector } from '@/utils/rewindScene/matrix';

const TILE = 256;
const TURN = 0.42;
const NEAREST = -300;
const FARTHEST = 9200;
const SKIRT = 80000;
const HALVES = [
	[
		[0, 0, 0, 1, 1, 1],
		[0, 0, 1, 1, 1, 0],
	],
	[
		[0, 0, 0, 1, 1, 0],
		[1, 0, 0, 1, 1, 1],
	],
];

export const SEA_FIELDS = 8;

export interface SeaShift {
	x: number;
	z: number;
	column: number;
	row: number;
}

function placeOf(row: number, column: number): [x: number, z: number] {
	const x = column * TILE;
	const z = row * TILE;

	return [
		x * Math.cos(TURN) + z * Math.sin(TURN),
		z * Math.cos(TURN) - x * Math.sin(TURN),
	];
}

function isInSight(row: number, column: number): boolean {
	const [x, z] = placeOf(row + 0.5, column + 0.5);

	return -z > NEAREST && -z < FARTHEST && Math.abs(x) < 900 - z * 0.72;
}

export function seaShift([x, , z]: Vector): SeaShift {
	const column =
		Math.round((x * Math.cos(TURN) - z * Math.sin(TURN)) / TILE / 2) * 2;
	const row =
		Math.round((x * Math.sin(TURN) + z * Math.cos(TURN)) / TILE / 2) * 2;
	const [shiftX, shiftZ] = placeOf(row, column);

	return { x: shiftX, z: shiftZ, column, row };
}

export function seaTiles(): Float32Array {
	const values: number[] = [];
	const reach = Math.ceil((FARTHEST * 1.5) / TILE);

	for (let row = -reach; row <= reach; row += 1) {
		for (let column = -reach; column <= reach; column += 1) {
			if (!isInSight(row, column)) {
				continue;
			}

			for (const half of HALVES[(row + column) & 1]) {
				const middle = placeOf(
					row + (half[1] + half[3] + half[5]) / 3,
					column + (half[0] + half[2] + half[4]) / 3,
				);

				for (let corner = 0; corner < 6; corner += 2) {
					values.push(
						...placeOf(
							row + half[corner + 1],
							column + half[corner],
						),
						...middle,
						half[corner] * 2,
						half[corner + 1] * 2,
						column,
						row,
					);
				}
			}
		}
	}

	const edge = -FARTHEST + TILE * 2;
	const skirt = [
		[-SKIRT, -SKIRT],
		[-SKIRT, edge],
		[SKIRT, edge],
		[-SKIRT, -SKIRT],
		[SKIRT, edge],
		[SKIRT, -SKIRT],
	];

	skirt.forEach(([x, z]) => values.push(x, z, 0, -SKIRT, 0, 0, 0, 0));

	return Float32Array.from(values);
}
