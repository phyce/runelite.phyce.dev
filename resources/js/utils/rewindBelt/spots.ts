import { BOTTLE_HEIGHT, CORNERS, FACET, FRONT, SIDES, SURFACE, TOWARDS, cornerAt, outlineAt, shellCorner, wrap } from '@/utils/rewindBelt/bottle';
import type { Flat, ShellLook } from '@/utils/rewindBelt/bottle';
import { chance, clamp, mix } from '@/utils/rewindScene/easing';
import type { Vector } from '@/utils/rewindScene/matrix';

type Spread = readonly [middle: Vector, across: Vector, along: Vector];

const SPOT_SIDES = 6;
const GLOW_SIDES = 16;
const BUBBLES = 5;
const BUBBLE_MILLISECONDS = 4200;
const BUBBLE_SPREAD = 2600;
const BUBBLE_REACH = [0.4, 5.6] as const;
const BUBBLE_DEPTH = 1.004;
const PUFFS = 7;
const PUFF_MILLISECONDS = 5200;
const PUFF_RISE = 34;
const PUFF_DRIFT = 8;
const RING_OUTSIDE = 0.14;
const SHAFT_BRIGHT = 0.68;

function spot([x, y, z]: Vector, [aside, ahead]: Flat, size: number, turn: number, look: ShellLook): number[] {
	const corner = (index: number): number[] => {
		const angle = turn + (index / SPOT_SIDES) * Math.PI * 2;
		const across = Math.cos(angle) * size;

		return shellCorner([x + ahead * across, y + Math.sin(angle) * size, z - aside * across], [aside, ahead], look);
	};

	return Array.from({ length: SPOT_SIDES - 2 }, (_, index) => [corner(0), corner(index + 1), corner(index + 2)].flat()).flat();
}

export function bubbles(clock: number, seed: number): number[] {
	return Array.from({ length: BUBBLES }, (_, index) => {
		const own = seed * 17 + index * 5;
		const share = (clock / (BUBBLE_MILLISECONDS + chance(own) * BUBBLE_SPREAD) + chance(own + 1)) % 1;
		const side = index % 2 ? 1 : -1;
		const along = side * (FACET + mix(BUBBLE_REACH[0], BUBBLE_REACH[1], chance(own + 2)) + Math.sin(share * 14 + own) * 0.12);
		const [x, z] = wrap(along);
		const size = mix(0.12, 0.3, chance(own + 3)) * mix(0.6, 1.1, share);

		return spot([x * BUBBLE_DEPTH, mix(4.4, SURFACE - 0.5, share), z * BUBBLE_DEPTH], [side * Math.SQRT1_2, Math.SQRT1_2], size, own, {
			color: [1, 1, 1],
			opacity: 0.34 * clamp(share * 8) * clamp((1 - share) * 14),
		});
	}).flat();
}

export function steam(clock: number, [x, y, z]: Vector): number[] {
	return Array.from({ length: PUFFS }, (_, index) => {
		const share = (clock / PUFF_MILLISECONDS + index / PUFFS) % 1;

		return spot(
			[x + Math.sin(share * 5 + index * 2) * PUFF_DRIFT * share, y + share * PUFF_RISE, z],
			TOWARDS,
			mix(1.6, 7, share),
			index * 2 + share,
			{ color: [1, 1, 1], opacity: 0.4 * clamp(share * 6) * (1 - share) },
		);
	}).flat();
}

export function glow([middle, across, along]: Spread, color: Vector, opacity: number): number[] {
	const heart = shellCorner(middle, TOWARDS, { color, opacity, shining: true });
	const rim = (index: number): number[] => {
		const angle = (index / GLOW_SIDES) * Math.PI * 2;
		const [x, y, z] = [0, 1, 2].map((axis) => middle[axis] + across[axis] * Math.cos(angle) + along[axis] * Math.sin(angle));

		return shellCorner([x, y, z], TOWARDS, { color, opacity: 0, shining: true });
	};

	return Array.from({ length: GLOW_SIDES }, (_, index) => [heart, rim(index), rim(index + 1)].flat()).flat();
}

function strip(spotAt: (along: number, up: number) => Vector, color: Vector, [bottom, top]: readonly [bottom: number, top: number]): number[] {
	return CORNERS.flatMap(([up, next]) => shellCorner(spotAt(next, up), TOWARDS, { color, opacity: up ? top : bottom, shining: true }));
}

export function lightSheet([left, right]: readonly [left: number, right: number], y: number, z: number, half: number, color: Vector, opacity: number): number[] {
	const spotAt = (low: number, high: number) => (along: number, up: number): Vector => [mix(left, right, along), up ? high : low, z];

	return [...strip(spotAt(y - half, y), color, [0, opacity]), ...strip(spotAt(y, y + half), color, [opacity, 0])];
}

export function lightRing(y: number, half: number, color: Vector, opacity: number): number[] {
	const heights = [y - half, y, y + half].map((height) => clamp(height, 0, BOTTLE_HEIGHT));
	const reaches = heights.map((height) => outlineAt(height));

	return [0, 1].flatMap((row) =>
		Array.from({ length: SIDES }, (_, side) =>
			strip(
				(along, up) => {
					const [x, z] = cornerAt(reaches[row + up], side + along);
					const outside = 1 + RING_OUTSIDE / FRONT;

					return [x * outside, heights[row + up], z * outside];
				},
				color,
				row === 0 ? [0, opacity] : [opacity, 0],
			),
		).flat(),
	);
}

export function shaft([startLeft, startRight]: Vector[], [endLeft, endRight]: Vector[], color: Vector, opacity: number): number[] {
	const spotAt = (along: number, up: number): Vector => {
		const [low, high] = [
			[endLeft, endRight],
			[startLeft, startRight],
		].map(([left, right]) => [0, 1, 2].map((axis) => mix(left[axis], right[axis], along)));
		const [x, y, z] = low.map((value, axis) => mix(value, high[axis], up));

		return [x, y, z];
	};

	const partAt = (low: number, high: number) => (along: number, up: number): Vector => spotAt(along, up ? high : low);

	return [...strip(partAt(0, SHAFT_BRIGHT), color, [0, opacity]), ...strip(partAt(SHAFT_BRIGHT, 1), color, [opacity, 0])];
}

export function panel([left, bottom, right, top]: readonly [left: number, bottom: number, right: number, top: number], z: number, color: Vector, opacity: number): number[] {
	return CORNERS.flatMap(([up, next]) => shellCorner([next ? right : left, up ? top : bottom, z], TOWARDS, { color, opacity }));
}
