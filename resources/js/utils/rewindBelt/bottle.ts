import type { BottleShape, PotionColors, Ring } from '@/utils/rewindBelt/cargo';
import { clamp, mix, shareOf } from '@/utils/rewindScene/easing';
import type { Vector } from '@/utils/rewindScene/matrix';
import { gameColor } from '@/utils/rewindScene/packed';

export interface BottlePart {
	corners: number;
	places: Float32Array;
	first: Uint8Array;
	second: Uint8Array;
}

export interface ShellLook {
	color: Vector;
	opacity: number;
	response?: number;
	glint?: number;
	shining?: boolean;
}

export type Flat = readonly [x: number, z: number];
type Reach = readonly [near: number, far: number];
type Round = readonly [y: number, reach: Reach];
type LidFaces = readonly (readonly [one: number, two: number, three: number])[];
type Patch = readonly [from: number, to: number, low: number, high: number, slant: number];

export interface GlassShell {
	panels: Float32Array;
	body: Float32Array;
	lines: Float32Array;
}

export const BOTTLE_HEIGHT = 38;
export const FRONT = 9;
export const FACET = 3;
export const SURFACE = 19;
export const SIDES = 8;
export const SHELL_FIELDS = 12;
export const TOWARDS: Flat = [0, 1];
export const CORNERS = [
	[0, 0],
	[0, 1],
	[1, 1],
	[0, 0],
	[1, 1],
	[1, 0],
] as const;

const QUARTERS: Flat[] = [
	[1, 1],
	[1, -1],
	[-1, -1],
	[-1, 1],
];
const LID = 255;
const INSIDE = 0.965;
const LIQUID_LID: LidFaces = [
	[6, 7, 0],
	[6, 0, 1],
	[6, 1, 5],
	[5, 1, 2],
	[5, 2, 4],
	[4, 2, 3],
];
const CORK_LID: LidFaces = [
	[7, 0, 1],
	[7, 1, 6],
	[6, 1, 2],
	[6, 2, 5],
	[5, 2, 3],
	[5, 3, 4],
];
const BEAM_LIGHT = 150;
const BEAM_SOFT = 0.75;

const BODY_FOOT: Round = [0, [2, 7]];
const BODY_LOW: Round = [4, [3, 9]];
const BODY_HIGH: Round = [21, [3, 9]];
const SHOULDER_BEND: Round = [23, [3, 8]];
const NECK_LOW: Round = [26, [2, 4]];
const NECK_HIGH: Round = [32, [2, 4]];
const LIP_LOW: Round = [32, [3, 6]];
const LIP_HIGH: Round = [35, [3, 6]];
const LIP_INSIDE: Round = [35, [2, 4]];
const OUTLINE: Round[] = [BODY_FOOT, BODY_LOW, BODY_HIGH, SHOULDER_BEND, NECK_LOW, NECK_HIGH, [32.01, [3, 6]], LIP_HIGH, [35.01, [2, 4]], [38, [3, 6]]];

const CLEAR: Vector = [0.86, 0.92, 0.92];
const WHITE: Vector = [1, 1, 0.98];
const EDGE_WIDTH = 0.2;
const PANEL = { color: CLEAR, opacity: 0.12, response: 0.35 };
const NECK_PANEL = { color: CLEAR, opacity: 0.24, response: 0.4 };
const EDGE = { color: WHITE, opacity: 0.4 };
const SHINE = { color: WHITE, opacity: 0.5, glint: 1 };
const CONTACT = { color: [0.1, 0.06, 0.03] as Vector, opacity: 0.4 };
const CONTACT_EDGE: Round = [0.05, [4.4, 10.2]];
const CONTACT_MIDDLE: Round = [0.05, [0, 0]];

function lightOn(packed: number, light: number): number {
	return Math.min(126, Math.max(2, ((packed & 127) * light) >> 7));
}

function toneOf(packed: number, light: number): Vector {
	return [packed >> 10, (packed >> 7) & 7, lightOn(packed, light)];
}

function lit(packed: number, light: number): Vector {
	return gameColor((packed & 0xff80) | lightOn(packed, light));
}

export function wrap(along: number): Flat {
	const side = Math.sign(along);
	const beyond = Math.max(0, Math.abs(along) - FACET);
	const slant = Math.min(beyond / Math.SQRT2, FRONT - FACET);
	const back = beyond - slant * Math.SQRT2;

	return [beyond > 0 ? side * (FACET + slant) : along, FRONT - slant - back];
}

export function cornerAt([near, far]: Reach, corner: number): Flat {
	const [x, z] = QUARTERS[Math.floor((corner % SIDES) / 2)];
	const slim = corner % 4 === 0 || corner % 4 === 3;

	return [x * (slim ? near : far), z * (slim ? far : near)];
}

export function outlineAt(y: number): Reach {
	const above = Math.max(
		1,
		OUTLINE.findIndex(([height]) => height >= y),
	);
	const [low, high] = [OUTLINE[above - 1], OUTLINE[above]];
	const share = shareOf(y, [low[0], high[0]]);

	return [mix(low[1][0], high[1][0], share), mix(low[1][1], high[1][1], share)];
}

export function stripeAt(strands: BottleShape['strands'], corner: number, y: number): number {
	let deepest = -SURFACE;

	for (const strand of strands) {
		for (const round of [-SIDES, 0, SIDES]) {
			const at = (corner % SIDES) + round;
			const next = strand.findIndex(([column]) => column >= at);

			if (next > 0) {
				const [from, to] = [strand[next - 1], strand[next]];
				const share = shareOf(at, [from[0], to[0]]);

				deepest = Math.max(deepest, Math.min(y - mix(from[1], to[1], share), mix(from[2], to[2], share) - y));
			}
		}
	}

	return deepest;
}

export function stripePicture(strands: BottleShape['strands'], columns: number, rows: number, reach: number): Uint8Array {
	return Uint8Array.from({ length: columns * rows }, (_, index) => {
		const corner = (((index % columns) + 0.5) / columns) * SIDES;
		const y = ((Math.floor(index / columns) + 0.5) / rows) * SURFACE;

		return Math.round(clamp(0.5 + stripeAt(strands, corner, y) / reach / 2) * 255);
	});
}

interface PartTones {
	first: number[];
	second: number[];
	top: number;
}

function buildPart(rings: Ring[], { first, second, top }: PartTones, lid: LidFaces, size: number): BottlePart {
	const places: number[] = [];
	const firstTones: number[] = [];
	const secondTones: number[] = [];

	for (let row = 0; row < rings.length - 1; row += 1) {
		const { tone = 0 } = rings[row + 1];

		for (let side = 0; side < SIDES; side += 1) {
			for (const [up, next] of CORNERS) {
				const ring = rings[row + up];
				const corner = side + next;
				const [x, z] = cornerAt(ring.reach, corner);
				const light = ring.lights[corner % SIDES];

				places.push(x * size, ring.heights?.[corner % SIDES] ?? ring.y, z * size, corner);
				firstTones.push(...toneOf(first[tone], light), 0);
				secondTones.push(...toneOf(second[tone], light), 0);
			}
		}
	}

	const { y, reach, lights, tone = 0 } = rings[rings.length - 1];
	const [one, other] = [first, second].map((rows) => toneOf(rows[tone], Math.max(...lights)));

	for (const corner of lid.flat()) {
		const [x, z] = cornerAt(reach, corner);
		const [hue, saturation, light] = toneOf(top, lights[corner]);

		places.push(x * size, y, z * size, hue * 65536 + saturation * 256 + light);
		firstTones.push(...one, 0);
		secondTones.push(...other, LID);
	}

	return {
		corners: places.length / 4,
		places: Float32Array.from(places),
		first: Uint8Array.from(firstTones),
		second: Uint8Array.from(secondTones),
	};
}

export function liquidPart({ liquid }: BottleShape, colors: PotionColors): BottlePart {
	return buildPart(liquid, colors, LIQUID_LID, INSIDE);
}

export function corkPart({ cork, stopper: [side, top] }: BottleShape): BottlePart {
	return buildPart(cork, { first: [side], second: [side], top }, CORK_LID, 1);
}

export function beamColors({ first, second }: PotionColors): Vector[] {
	return [first, second].map((rows) => {
		const [red, green, blue] = lit(rows[rows.length - 1], BEAM_LIGHT);
		const most = Math.max(red, green, blue);

		return [(red / most) ** BEAM_SOFT, (green / most) ** BEAM_SOFT, (blue / most) ** BEAM_SOFT];
	});
}

export function shellCorner([x, y, z]: Vector, [aside, ahead]: Flat, { color, opacity, response = 0, glint = 0, shining = false }: ShellLook): number[] {
	return [x, y, z, shining ? 0 : 1, aside, ahead, response, glint, ...color, opacity];
}

function patches(low: Round, high: Round, look: ShellLook, spots: (wide: number) => Patch[]): number[] {
	const values: number[] = [];

	for (let side = 0; side < SIDES; side += 1) {
		const feet = [cornerAt(low[1], side), cornerAt(low[1], side + 1)];
		const heads = [cornerAt(high[1], side), cornerAt(high[1], side + 1)];
		const aside: Flat = [feet[0][0] + feet[1][0], feet[0][1] + feet[1][1]];
		const length = Math.hypot(...aside);
		const facing: Flat = [aside[0] / length, aside[1] / length];
		const spotAt = (along: number, up: number): Vector => {
			const [foot, head] = [feet, heads].map(([from, to]) => [from[0] + (to[0] - from[0]) * along, from[1] + (to[1] - from[1]) * along]);

			return [foot[0] + (head[0] - foot[0]) * up, low[0] + (high[0] - low[0]) * up, foot[1] + (head[1] - foot[1]) * up];
		};

		for (const [from, to, start, end, slant] of spots(Math.hypot(feet[1][0] - feet[0][0], feet[1][1] - feet[0][1]))) {
			for (const [up, next] of CORNERS) {
				values.push(...shellCorner(spotAt(next ? to : from, up ? end - (next ? 0 : slant) : start + (next ? slant : 0)), facing, look));
			}
		}
	}

	return values;
}

function panel(low: Round, high: Round, look: ShellLook): number[] {
	return patches(low, high, look, () => [[0, 1, 0, 1, 0]]);
}

function edges(low: Round, high: Round): number[] {
	return patches(low, high, EDGE, (wide) => [
		[0, EDGE_WIDTH / wide, 0, 1, 0],
		[1 - EDGE_WIDTH / wide, 1, 0, 1, 0],
	]);
}

export function glassShell(): GlassShell {
	const body: [low: Round, high: Round][] = [
		[BODY_FOOT, BODY_LOW],
		[BODY_LOW, BODY_HIGH],
	];
	const neck: [low: Round, high: Round][] = [
		[BODY_HIGH, SHOULDER_BEND],
		[SHOULDER_BEND, NECK_LOW],
		[NECK_LOW, NECK_HIGH],
		[LIP_LOW, LIP_HIGH],
	];

	return {
		panels: Float32Array.from([
			...panel(CONTACT_EDGE, CONTACT_MIDDLE, CONTACT),
			...neck.flatMap(([low, high]) => panel(low, high, NECK_PANEL)),
			...panel(LIP_HIGH, LIP_INSIDE, { ...EDGE, opacity: 0.6 }),
		]),
		body: Float32Array.from(body.flatMap(([low, high]) => panel(low, high, PANEL))),
		lines: Float32Array.from([
			...[...body, ...neck].flatMap(([low, high]) => edges(low, high)),
			...patches(BODY_LOW, BODY_HIGH, SHINE, () => [[0.12, 0.26, 0.3, 0.97, 0.02]]),
			...patches(BODY_HIGH, SHOULDER_BEND, SHINE, () => [[0.12, 0.36, 0.1, 1, 0]]),
			...patches(SHOULDER_BEND, NECK_LOW, SHINE, () => [[0.12, 0.36, 0, 0.5, 0]]),
			...patches(LIP_LOW, LIP_HIGH, { ...SHINE, opacity: 0.7 }, () => [[0.14, 0.5, 0.2, 0.85, 0]]),
		]),
	};
}
