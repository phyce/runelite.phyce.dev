import { beamColors } from '@/utils/rewindBelt/bottle';
import { FLOOR, HERO, SCREEN_Z, STEP, viewBelt } from '@/utils/rewindBelt/camera';
import type { BeltFit } from '@/utils/rewindBelt/camera';
import type { BeltCargo } from '@/utils/rewindBelt/cargo';
import { lightLeft, scanShare, yearLeft } from '@/utils/rewindBelt/motion';
import type { BeltMotion } from '@/utils/rewindBelt/motion';
import type { BeltPainter, ScanLight, Shade } from '@/utils/rewindBelt/painter';
import type { PotionName } from '@/utils/rewindBelt/potions';
import { bubbles, glow, lightRing, lightSheet, panel, shaft, steam } from '@/utils/rewindBelt/spots';
import { COOL, television, televisionOf } from '@/utils/rewindBelt/television';
import { clamp, glide, mix, shareOf } from '@/utils/rewindScene/easing';
import type { Span } from '@/utils/rewindScene/easing';
import { chain, move, stretch, turnZ } from '@/utils/rewindScene/matrix';
import type { Matrix, Vector } from '@/utils/rewindScene/matrix';
import { projectCard } from '@/utils/rewindScene/projection';

export interface CardPicture {
	matrix: number[] | null;
	shown: number;
	open: boolean;
	opacity: number;
	wide: number;
	tall: number;
	bright: number;
}

const HAZE: Vector = [0.86, 0.77, 0.62];
const ROOM_HAZY = 0.42;
const AIR = [30, 230] as const;
const BOTTLES_AWAY = 6;
const TILES = [-4, -3, -2, -1, 0, 1, 2, 3, 4];
const TILE = 48;
const BAND_TILE = 24;
const WHEELS_DOWN = -7;
const ROLLERS = [-17.25, -10, 10, 17.25];
const ROLLER_FRONT = 11.5;
const ROLLER_REACH = 2.75;
const COG_FRONT = 13.2;
const COG_REACH = 5.7;
const STEAM_FROM: Vector = [-147, 20, -80];
const DAY_COLOR: Vector = [1, 0.95, 0.8];
const DAY_STRENGTH = 0.22;
const DAYLIGHT: [from: Vector[], to: Vector[]][] = [
	[[[-188, 112, -132], [-156, 112, -132]], [[-122, -33, -70], [-66, -33, -70]]],
	[[[-88, 112, -132], [-56, 112, -132]], [[-28, -33, -70], [28, -33, -70]]],
	[[[156, 112, -132], [188, 112, -132]], [[218, -33, -70], [274, -33, -70]]],
];

const SURFACE_COLOR: Vector = [22 / 255, 22 / 255, 22 / 255];
const FRAME_SIZE = 1.1;
const BEAM_REACH = 10;
const SHAFT_REACH = 10;

const DIGITS = [0, 1, 2, 3];
const DIGIT_WIDTH = 284;
const DIGIT_TALL = 420;
const YEAR_WIDE = 0.8;
const YEAR_TALL = 0.44;
const YEAR_MIDDLE = 0.54;
const YEAR_DEEP = 0.5;
const YEAR_AHEAD = 1.2;

const LINE_MILLISECONDS = 5200;
const LINE_COLOR: Vector = [1, 0.62, 0.36];

const STAND_ASIDE = 17;
const STAND_AWAY = -14.5;
const STAND_TALL = 1.02;
const LENS_SIZE = 0.62;
const SCAN_HEIGHTS = [35.5, 0.6] as const;
const SHEET_REACH = 14.4;
const SHEET_AWAY = -9.6;
const VIAL_BEAM: Vector[] = [
	[0.78, 0.95, 0.94],
	[0.78, 0.95, 0.94],
];
const RING_HALF = 1.5;
const HERO_GLASS_LIGHT = 1.12;
const GLINT: Span = [0.1, 1];
const SCREEN_LIGHT = 0.13;
const FLASH = { belt: 0.62, across: 30, reach: 58, bottle: 0.34, frame: 0.4, height: 19, even: 1000 };
const GLINT_PLACE: Vector = [-6.3, 20.6, 6.6];

function paintScreen(painter: BeltPainter, inView: (matrix: Matrix) => Matrix, view: Matrix, { board }: BeltFit, motion: BeltMotion, shade: Shade, small: Matrix): void {
	const { half, top, bottom, thick } = board;
	const size = thick / FRAME_SIZE;
	const wide = (half + thick) / BEAM_REACH;
	const plain: Shade = { ...shade, light: [1, 1, 1], hazy: 0 };

	painter.drawPatches(panel([-half - thick / 2, bottom - thick / 2, half + thick / 2, top + thick / 2], SCREEN_Z - 0.05, SURFACE_COLOR, 1), view, plain);

	for (const post of [-1, 1]) {
		const x = post * (half + thick / 2);

		painter.drawMesh('board', inView(chain(move(x, FLOOR, SCREEN_Z), stretch(size, (top + thick - FLOOR) / SHAFT_REACH, size), small)), shade, { group: 'shaft' });
		painter.drawMesh('board', inView(chain(move(x, FLOOR, SCREEN_Z), stretch(size, size, size), small)), shade, { group: 'foot' });
	}

	painter.drawMesh('board', inView(chain(move(0, top, SCREEN_Z), stretch(wide, size, size), small)), shade, { group: 'top' });
	painter.drawMesh('board', inView(chain(move(0, bottom, SCREEN_Z), stretch(wide, size, size), small)), shade, { group: 'bottom' });

	for (const [side, across] of [['left', -1], ['right', 1]] as const) {
		for (const [end, up] of [['high', top + thick * 1.1], ['low', bottom - thick * 1.1]] as const) {
			painter.drawMesh('board', inView(chain(move(across * (half + thick * 1.1), up, SCREEN_Z), stretch(size, size, size), small)), shade, { group: `${end}-${side}` });
		}
	}

	const left = yearLeft(motion);

	if (motion.shown < 0 && left > 0) {
		const line = top - ((motion.clock % LINE_MILLISECONDS) / LINE_MILLISECONDS) * (top - bottom);
		const tall = Math.min((top - bottom) * YEAR_TALL, (half * 2 * YEAR_WIDE * DIGIT_TALL) / (DIGIT_WIDTH * DIGITS.length));
		const grown = tall / DIGIT_TALL;
		const middle = mix(bottom, top, YEAR_MIDDLE);

		painter.drawPatches(lightSheet([-half, half], line, SCREEN_Z + 0.1, 1.1, LINE_COLOR, 0.13 * left), view, plain);

		for (const digit of DIGITS) {
			painter.drawMesh(
				'year',
				inView(chain(move((digit - 1.5) * DIGIT_WIDTH * grown, middle - (tall / 2) * left, SCREEN_Z + YEAR_AHEAD), stretch(grown, grown * left, grown * YEAR_DEEP))),
				plain,
				{ group: String(digit) },
			);
		}
	}
}

function thrownOn(light: Vector, color: Vector, strength: number): Vector {
	return [light[0] + color[0] * strength, light[1] + color[1] * strength, light[2] + color[2] * strength];
}

export function paintBelt(painter: BeltPainter, { fine, potions: colors }: BeltCargo, fit: BeltFit, motion: BeltMotion, potions: (PotionName | null)[]): CardPicture {
	const { position, phase, lean, slosh, clock, shown, scan, arm, after, tube, switchedOn, picture, out } = motion;
	const view = viewBelt(fit, motion);
	const inView = (matrix: Matrix): Matrix => chain(view.matrix, matrix);
	const small = stretch(1 / fine, 1 / fine, 1 / fine);
	const focus = view.matrix[11];
	const room: Shade = { light: [0.95, 0.92, 0.87], hazy: ROOM_HAZY, haze: HAZE, air: [focus + AIR[0], focus + AIR[1]] };
	const belt: Shade = { ...room, light: [1.1, 1.06, 1], hazy: 0.4 };
	const glass: Shade = { ...room, light: [1, 1, 1], hazy: 0 };
	const bare: Shade = { ...room, light: [1, 1, 1], hazy: 0 };
	const potion = shown >= 0 ? potions[shown] : null;
	const [first, second] = potion ? beamColors(colors[potion]) : VIAL_BEAM;
	const share = scanShare(motion);
	const scanning = shown >= 0 && scan > 0 && scan < 1;
	const screen = televisionOf(fit.board, motion);
	const flash = screen.light;
	const strength = (scanning ? glide(clamp(scan * 5)) : scan === 1 ? lightLeft(motion) ** 2 : 0) * (1 - out);
	const ember = scanning ? glide(clamp(scan * 2)) : scan === 1 ? (1 - after) ** 2 : 0;
	const height = mix(...SCAN_HEIGHTS, scanning ? share : arm);
	const level = height * HERO.size;
	const lit = screen.opacity;
	const comingOn = tube && switchedOn && picture < 1;

	painter.begin(view, HAZE);
	painter.drawMesh('room', inView(small), room);
	painter.drawMesh('room', inView(small), room, { clear: true });
	painter.drawPatches(DAYLIGHT.flatMap(([from, to]) => shaft(from, to, DAY_COLOR, DAY_STRENGTH)), view.matrix, bare);
	painter.drawPatches(steam(clock, STEAM_FROM), view.matrix, bare);
	paintScreen(painter, inView, view.matrix, fit, motion, { ...belt, light: thrownOn(belt.light, COOL, FLASH.frame * flash), hazy: 0.1 }, small);

	if (comingOn) {
		painter.drawPatches(television(fit.board, screen), view.matrix, bare);
	}

	for (const tile of TILES) {
		const turned = (reach: number): Matrix => turnZ(((position * STEP) / reach) % (Math.PI * 2));

		painter.drawMesh('rail', inView(chain(move(tile * TILE, 0, 0), small)), belt);
		painter.drawMesh('cog', inView(chain(move(tile * TILE, WHEELS_DOWN, COG_FRONT), turned(COG_REACH), small)), belt);

		for (const roller of ROLLERS) {
			painter.drawMesh('roller', inView(chain(move(tile * TILE + roller, WHEELS_DOWN, ROLLER_FRONT), turned(ROLLER_REACH), small)), belt);
		}
	}

	for (let part = TILES[0] * 2; part <= TILES[TILES.length - 1] * 2; part += 1) {
		painter.drawMesh('band', inView(chain(move(part * BAND_TILE - ((position * STEP) % BAND_TILE), 0, 0), small)), belt);
	}

	for (const [group, side] of [['left', -1], ['right', 1]] as const) {
		painter.drawMesh('scanner', inView(chain(move(side * STAND_ASIDE, 0, STAND_AWAY), stretch(1, STAND_TALL, 1), small)), belt, { group: 'stand' });
		painter.drawMesh('scanner', inView(chain(move(side * STAND_ASIDE, level, STAND_AWAY), stretch(LENS_SIZE, LENS_SIZE, LENS_SIZE), small)), { ...belt, light: [1.3, 1.26, 1.2] }, { group });
	}

	const beams: number[] = [];

	if (lit > 0) {
		beams.push(...glow([[0, 0.1, -8], [fit.board.half * 0.9, 0, 0], [0, 0, -9]], [1, 0.86, 0.72], SCREEN_LIGHT * lit));
	}

	if (flash > 0) {
		beams.push(...[-1, 1].flatMap((side) => glow([[side * FLASH.across, 0.11, 0], [FLASH.reach, 0, 0], [0, 0, -11]], COOL, FLASH.belt * flash)));
	}

	if (strength > 0) {
		beams.push(
			...lightSheet([-SHEET_REACH, 0], level, SHEET_AWAY, 2.6, first, 0.6 * strength),
			...lightSheet([0, SHEET_REACH], level, SHEET_AWAY, 2.6, second, 0.6 * strength),
			...lightSheet([-SHEET_REACH, SHEET_REACH], level, SHEET_AWAY + 0.1, 0.45, [1, 1, 0.96], 0.8 * strength),
			...glow([[0, 0.12, 0], [24 - share * 6, 0, 0], [0, 0, -11]], second, mix(0.16, 0.5, share) * strength),
		);
	}

	painter.drawPatches(beams, view.matrix, bare);

	const bottles = potions
		.map((name, index) => ({ name, index, away: index - position }))
		.filter(({ away }) => Math.abs(away) < BOTTLES_AWAY)
		.sort((one, other) => Math.abs(other.away) - Math.abs(one.away));

	for (const { name, index, away } of bottles) {
		const hero = glide(clamp(1 - Math.abs(away)));
		const size = mix(1, HERO.size, hero);
		const place = inView(chain(move(away * STEP, 0, HERO.ahead * hero), turnZ(lean), stretch(size, size, size)));
		const scanned = index === shown && strength > 0;
		const glowing = index === shown && ember > 0;
		const thrown = (FLASH.bottle * flash) / Math.max(1, Math.abs(away));
		const light: ScanLight | null = glowing
			? { height, reach: 2.4, strength: 0.7 * strength, flood: 0.34 * ember + thrown, color: second }
			: thrown > 0
				? { height: FLASH.height, reach: FLASH.even, strength: thrown, flood: 0, color: COOL }
				: null;

		const bright = mix(1, HERO_GLASS_LIGHT, hero);

		painter.drawBottle(name, place, { ...glass, light: [bright, bright, bright] }, { phase: (phase + index * 0.37 + (index === shown ? share : 0)) % 1, slosh, scan: light });

		if (name) {
			painter.drawPatches(bubbles(clock, index), place, glass);
		}

		if (scanned) {
			painter.drawPatches([...lightRing(height, RING_HALF * 2.4, second, 0.5 * strength), ...lightRing(height, RING_HALF * 0.5, [1, 1, 0.95], 0.95 * strength)], place, bare);
		}

		if (index === shown && comingOn) {
			const shine = Math.sin(shareOf(picture, GLINT) * Math.PI) * (1 - out);

			painter.drawPatches([...glow([GLINT_PLACE, [1 + 4 * shine, 0, 0], [0, 0.45, 0]], [1, 1, 1], shine), ...glow([GLINT_PLACE, [0.45, 0, 0], [0, 1 + 5.4 * shine, 0]], [1, 1, 1], shine)], place, bare);
		}
	}

	return {
		matrix: fit.trips ? projectCard(fit, view, move(0, fit.board.top, SCREEN_Z)).matrix : null,
		shown,
		open: screen.open,
		opacity: lit,
		wide: screen.wide,
		tall: screen.tall,
		bright: screen.bright,
	};
}
