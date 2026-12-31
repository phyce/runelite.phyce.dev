import type { FleetBoat } from '@/utils/rewindFleet/cargo';
import type { SailState } from '@/utils/rewindFleet/timeline';
import { clamp, glide, mix } from '@/utils/rewindScene/easing';
import { crossProduct } from '@/utils/rewindScene/matrix';
import type { Vector } from '@/utils/rewindScene/matrix';
import { gameColor } from '@/utils/rewindScene/packed';

export interface SailFit {
	wide: number;
	tall: number;
}

export interface HungCloth {
	places: Float32Array;
	tones: Uint8Array;
	sheet: number;
	roll: number;
}

export const SPAR = { height: 742, front: 17, before: 52, after: 34 };
export const CARD = { top: 721, bottom: 229, left: 30, front: 20 };
export const EDGE = 17;
export const LANTERN = { x: -36, y: 726, z: 17, size: 1.5 };

const HEAD = 736;
const HEM = 212;
const COLUMNS = 14;
const ROWS = 12;
const ROLL_SIDES = 8;
const ROLL_RADIUS = 23;
const HEM_RADIUS = 5;
const SAGS = 5;
const CORNERS = [
	[0, 0],
	[0, 1],
	[1, 1],
	[0, 0],
	[1, 1],
	[1, 0],
];
const SHEET_CORNERS = COLUMNS * ROWS * CORNERS.length;
const ROLL_CORNERS = COLUMNS * ROLL_SIDES * CORNERS.length;
const FULL_CIRCLE = Math.PI * 2;

type Grid = Vector[][];

function subtract(first: Vector, second: Vector): Vector {
	return [first[0] - second[0], first[1] - second[1], first[2] - second[2]];
}

function clothColors(boat: FleetBoat): Vector[] {
	return Array.from({ length: 128 }, (_, light) =>
		gameColor((boat.cloth.color & 0xff80) | light),
	);
}

function lightOf(normal: Vector, { lamp, cloth }: FleetBoat): number {
	const length = Math.hypot(...normal) || 1;
	const light =
		((normal[0] * lamp[0] + normal[1] * lamp[1] + normal[2] * lamp[2]) /
			length) *
			cloth.strength +
		cloth.ambient;

	return clamp(((cloth.color & 127) * light) / 128, 2, 126);
}

function sheetGrid(
	left: number,
	wide: number,
	length: number,
	{ amount, past }: SailState,
	clock: number,
): Grid {
	const landed = amount === 1 ? Math.exp(-past / 260) : 0;
	const bounce = landed * Math.sin(past / 52) * 0.02;
	const breath = Math.sin(clock / 1300) * 3 + Math.sin(clock / 790) * 2;
	const belly =
		(16 + breath + landed * 46 * Math.cos(past / 120)) * glide(amount);
	const fallen = length * amount * (1 - bounce);

	return Array.from({ length: ROWS + 1 }, (_, row) => {
		const down = row / ROWS;

		return Array.from(
			{ length: COLUMNS + 1 },
			(_unused, column): Vector => {
				const across = column / COLUMNS;
				const round = Math.sin(Math.PI * across);
				const pull =
					(0.5 - across) * 14 * Math.sin(Math.PI * down) * amount;
				const pleat =
					Math.cos(across * FULL_CIRCLE * 7) * 3.4 * (1 - down) ** 2;
				const wave =
					Math.sin(across * 9 + down * 4 - clock / 420) * 1.6 * down;

				return [
					left + wide * across + pull,
					HEAD - fallen * down + round * 7 * down ** 4 * amount,
					SPAR.front +
						belly *
							round ** 0.7 *
							Math.sin(
								Math.PI * Math.min(1, down * 0.92 + 0.04),
							) +
						pleat +
						wave,
				];
			},
		);
	});
}

function rollGrid(foot: Vector[], { amount }: SailState): Grid {
	const radius = Math.sqrt(
		HEM_RADIUS ** 2 + (ROLL_RADIUS ** 2 - HEM_RADIUS ** 2) * (1 - amount),
	);
	const tied = 1 - clamp(amount * 6);
	const swing = Math.sin(Math.PI * amount);

	return Array.from({ length: ROLL_SIDES + 1 }, (_, side) => {
		const angle = (side / ROLL_SIDES) * FULL_CIRCLE;

		return foot.map(([x, y, z], column): Vector => {
			const across = column / COLUMNS;
			const sag = Math.abs(Math.sin(Math.PI * SAGS * across)) * tied;
			const slim =
				0.72 + 0.28 * Math.min(1, Math.min(across, 1 - across) * 8);
			const thick = radius * slim * (0.84 + sag * 0.3);
			const low =
				y -
				thick * mix(0.9, 0.3, amount) -
				sag * 7 -
				swing * 16 * (0.5 - across) * Math.cos(amount * 7);

			return [
				x,
				low + Math.cos(angle) * thick * (1 + sag * 0.18),
				z + Math.sin(angle) * thick + radius * 0.25,
			];
		});
	});
}

function paintGrid(
	grid: Grid,
	boat: FleetBoat,
	colors: Vector[],
	places: Float32Array,
	tones: Uint8Array,
	start: number,
	seamed: boolean,
): void {
	const rows = grid.length - 1;
	const columns = grid[0].length - 1;
	const closed = !seamed;
	const above = (row: number): number =>
		row > 0 ? row - 1 : closed ? rows - 1 : 0;
	const below = (row: number): number =>
		row < rows ? row + 1 : closed ? 1 : rows;
	const lights = grid.map((points, row) =>
		points.map((_, column) => {
			const across = subtract(
				points[Math.min(columns, column + 1)],
				points[Math.max(0, column - 1)],
			);
			const down = subtract(
				grid[below(row)][column],
				grid[above(row)][column],
			);

			return lightOf(crossProduct(down, across), boat);
		}),
	);
	let corner = start;

	for (let row = 0; row < rows; row += 1) {
		for (let column = 0; column < columns; column += 1) {
			const seam = seamed && Math.floor(column / 2) % 2 === 1 ? -3 : 0;

			for (const [across, down] of CORNERS) {
				const [x, y, z] = grid[row + down][column + across];

				places.set([x, y, z, 0], corner * 4);
				tones.set(
					[
						...colors[
							Math.round(
								clamp(
									lights[row + down][column + across] + seam,
									2,
									126,
								),
							)
						],
						255,
					],
					corner * 4,
				);
				corner += 1;
			}
		}
	}
}

export function flatBrightness(boat: FleetBoat): number {
	const [red, green, blue] =
		clothColors(boat)[Math.round(lightOf([0, 0, 1], boat))];

	return (red * 0.3 + green * 0.59 + blue * 0.11) / 255;
}

export function createClothMaker(
	boat: FleetBoat,
): (fit: SailFit, state: SailState, clock: number) => HungCloth {
	const colors = clothColors(boat);

	return (fit, state, clock) => {
		const places = new Float32Array((SHEET_CORNERS + ROLL_CORNERS) * 4);
		const tones = new Uint8Array((SHEET_CORNERS + ROLL_CORNERS) * 4);
		const sheet = sheetGrid(
			CARD.left - EDGE,
			fit.wide + EDGE * 2,
			HEAD - HEM,
			state,
			clock,
		);

		paintGrid(sheet, boat, colors, places, tones, 0, true);
		paintGrid(
			rollGrid(sheet[ROWS], state),
			boat,
			colors,
			places,
			tones,
			SHEET_CORNERS,
			false,
		);

		return { places, tones, sheet: SHEET_CORNERS, roll: ROLL_CORNERS };
	};
}
