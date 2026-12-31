import { readFileSync } from 'node:fs';
import { inflateRawSync } from 'node:zlib';
import { describe, expect, it } from 'vitest';
import { REMOVALS_KEY } from '@/utils/rewind';
import { BOTTLE_HEIGHT, FACET, FRONT, SURFACE, liquidPart, stripeAt, wrap } from '@/utils/rewindBelt/bottle';
import { HERO, SCREEN_Z, fitBelt, viewBelt } from '@/utils/rewindBelt/camera';
import type { BeltFit } from '@/utils/rewindBelt/camera';
import { readBelt } from '@/utils/rewindBelt/cargo';
import {
	DARK_MILLISECONDS,
	FADE_MILLISECONDS,
	SCAN_MILLISECONDS,
	STEP_MILLISECONDS,
	advanceBelt,
	aimBelt,
	createBeltMotion,
	holdBelt,
	hurryBelt,
	isCalm,
	isReadable,
	openBelt,
	placeBelt,
	scanShare,
} from '@/utils/rewindBelt/motion';
import type { BeltMotion } from '@/utils/rewindBelt/motion';
import type { BeltPainter } from '@/utils/rewindBelt/painter';
import { POTIONS, potionsFor } from '@/utils/rewindBelt/potions';
import { paintBelt } from '@/utils/rewindBelt/scene';
import type { CardPicture } from '@/utils/rewindBelt/scene';
import { televisionOf } from '@/utils/rewindBelt/television';
import { carry } from '@/utils/rewindScene/matrix';
import type { Vector } from '@/utils/rewindScene/matrix';

const FILE = new Uint8Array(inflateRawSync(readFileSync(new URL('../rewindBelt/rewindBelt.bin', import.meta.url))));
const FRAME = 16;
const READABLE_MILLISECONDS = 1100;
const KNOWN_MILLISECONDS = 600;
const OPENED_MILLISECONDS = 2600;
const PHONES = [
	{ width: 288, height: 376, density: 3, card: { left: 8, top: 16, width: 272, height: 342 } },
	{ width: 344, height: 370, density: 3, card: { left: 10, top: 16, width: 324, height: 336 } },
	{ width: 344, height: 486, density: 3, card: { left: 10, top: 18, width: 324, height: 443 } },
	{ width: 398, height: 590, density: 2.6, card: { left: 10, top: 20, width: 378, height: 540 } },
];
const LARGE = [
	{ width: 448, height: 656, density: 2, card: { left: 12, top: 18, width: 424, height: 424 } },
	{ width: 736, height: 656, density: 2, card: { left: 12, top: 26, width: 712, height: 312 } },
	{ width: 1150, height: 480, density: 1, card: { left: 210, top: 14, width: 730, height: 312 } },
	{ width: 1150, height: 540, density: 1.25, card: { left: 210, top: 14, width: 730, height: 312 } },
	{ width: 1150, height: 596, density: 1, card: { left: 210, top: 24, width: 730, height: 312 } },
];
const STAGES = [...PHONES, ...LARGE];
const SLACK = 0.02;
const BRIGHTEST = 166 / 128;
const CARGO = readBelt(FILE);
const POTION_ROW = potionsFor(Array.from({ length: 11 }, (_, index) => (index === 10 ? REMOVALS_KEY : `card-${index}`)));

function silentPainter(): BeltPainter {
	return { begin: () => {}, drawMesh: () => {}, drawBottle: () => {}, drawPatches: () => {}, free: () => {} };
}

function fitOf({ width, height, card, density }: (typeof STAGES)[number]): BeltFit {
	return fitBelt({ width, height, card }, density);
}

function pictureAt(fit: BeltFit, motion: BeltMotion): CardPicture {
	return paintBelt(silentPainter(), CARGO, fit, motion, POTION_ROW);
}

function pixelOf(fit: BeltFit, motion: BeltMotion, spot: Vector): [x: number, y: number] {
	const { matrix, focal, centerX, centerY } = viewBelt(fit, motion);
	const [x, y, away] = carry(matrix, spot);

	return [(centerX + (x / away) * focal) * fit.grain, (centerY - (y / away) * focal) * fit.grain];
}

function run(motion: BeltMotion, milliseconds: number, opening = false): void {
	for (let passed = 0; passed < milliseconds; passed += FRAME) {
		advanceBelt(motion, FRAME, opening);
	}
}

describe('which potion a card gets', () => {
	it('starts with the Mixalot and uses every potion once before one comes back', () => {
		const names = potionsFor(Array.from({ length: 12 }, (_, index) => `card-${index}`));

		expect(names[0]).toBe('mal');
		expect(new Set(names.slice(0, POTIONS.length)).size).toBe(POTIONS.length);
		expect(names.slice(POTIONS.length)).toEqual(POTIONS.slice(0, 2));
	});

	it.each([0, 3, 10, 11])('leaves the bottle of the removals empty at place %i and never puts two alike side by side', (place) => {
		const keys = Array.from({ length: 12 }, (_, index) => (index === place ? REMOVALS_KEY : `card-${index}`));
		const names = potionsFor(keys);

		expect(names.map((name) => name === null)).toEqual(keys.map((key) => key === REMOVALS_KEY));
		names.slice(1).forEach((name, index) => expect(name).not.toBe(names[index]));
	});
});

describe('the belt', () => {
	it('runs one potion further in the promised time and lies still exactly there', () => {
		const motion = createBeltMotion(3, false);

		aimBelt(motion, 4);
		run(motion, STEP_MILLISECONDS);
		expect(motion.position).toBe(4);
	});

	it.each([1, -1])('shows the next card in time when it runs %i further', (way) => {
		const motion = createBeltMotion(5, false);

		aimBelt(motion, 5 + way);
		run(motion, READABLE_MILLISECONDS);
		expect(motion.shown).toBe(5 + way);
		expect(isReadable(motion)).toBe(true);
	});

	it('adds up quick taps, scans only the last potion and gives back no more than its slack on the way', () => {
		const motion = createBeltMotion(0, false);
		const scanned = new Set<number>();
		let previous = 0;

		for (let goal = 1; goal <= 10; goal += 1) {
			aimBelt(motion, goal);

			for (let frame = 0; frame < 4; frame += 1) {
				advanceBelt(motion, FRAME, false);
				scanned.add(motion.shown);
				expect(motion.position).toBeGreaterThanOrEqual(previous - SLACK);
				previous = motion.position;
			}
		}

		for (let passed = 0; passed < 2400; passed += FRAME) {
			advanceBelt(motion, FRAME, false);
			scanned.add(motion.shown);
		}

		expect(motion.position).toBe(10);
		expect([...scanned]).toEqual([0, 10]);
		expect(isReadable(motion)).toBe(true);
	});

	it('gives a little beyond the potion it stops at, and everything is calm soon after', () => {
		const motion = createBeltMotion(3, false);
		let furthest = 0;

		aimBelt(motion, 4);

		while (motion.travel) {
			advanceBelt(motion, FRAME, false);
			furthest = Math.max(furthest, motion.position);
		}

		expect(furthest).toBeGreaterThan(4.005);
		expect(furthest).toBeLessThan(4 + SLACK * 2);
		expect(isCalm(motion)).toBe(false);

		run(motion, 3000);
		expect(isCalm(motion)).toBe(true);
	});

	it('turns round in the middle without a jump and gives the same card back without a new scan', () => {
		const motion = createBeltMotion(2, false);

		aimBelt(motion, 3);
		run(motion, 100);
		aimBelt(motion, 2);

		for (let previous = motion.position; motion.travel; previous = motion.position) {
			advanceBelt(motion, FRAME, false);
			expect(Math.abs(motion.position - previous)).toBeLessThan(0.08);
			expect(motion.scan).toBe(1);
		}

		run(motion, 400);
		expect(motion.position).toBe(2);
		expect(motion.shown).toBe(2);
		expect(isReadable(motion)).toBe(true);
	});

	it('follows a finger at once and comes to the chosen potion when it lets go', () => {
		const motion = createBeltMotion(5, false);

		holdBelt(motion, 5.4, FRAME);
		expect(motion.position).toBe(5.4);
		expect(isReadable(motion)).toBe(false);

		aimBelt(motion, 5);
		run(motion, 1000);
		expect(motion.position).toBe(5);
		expect(isReadable(motion)).toBe(true);
	});

	it('stirs the potions while it runs and lets them calm down after', () => {
		const motion = createBeltMotion(0, false);
		const calm = motion.stir;

		aimBelt(motion, 1);
		run(motion, 400);
		expect(motion.stir).toBeGreaterThan(calm * 3);

		run(motion, 6000);
		expect(motion.stir).toBeCloseTo(calm, 2);
	});

	it('is at rest at once when it is put somewhere', () => {
		const motion = createBeltMotion(0, false);

		aimBelt(motion, 1);
		run(motion, 100);
		placeBelt(motion, 7);
		expect(motion.position).toBe(7);
		expect(isReadable(motion)).toBe(true);
	});
});

describe('the scan', () => {
	it('waits for the tap, then opens on the first card in time', () => {
		const motion = createBeltMotion(0, true);

		run(motion, 3000);
		expect(motion.shown).toBe(-1);
		expect(isCalm(motion)).toBe(true);

		run(motion, OPENED_MILLISECONDS, true);
		expect(motion.shown).toBe(0);
		expect(isReadable(motion)).toBe(true);
	});

	it('starts gently, runs evenly and never goes back', () => {
		const shares = Array.from({ length: 101 }, (_, index) => scanShare({ ...createBeltMotion(0, false), scan: index / 100 }));
		const strides = shares.slice(1).map((share, index) => share - shares[index]);

		expect(shares[0]).toBe(0);
		expect(shares[100]).toBe(1);
		expect(strides[0]).toBeLessThan(0.002);
		strides.forEach((stride) => expect(stride).toBeGreaterThan(0));
		strides.slice(24, 85).forEach((stride) => expect(stride).toBeCloseTo(strides[50], 10));
	});

	it.each([PHONES[2], LARGE[4]])('is through before the screen comes on, after a short dark beat and with the camera there, on a stage of $width x $height', (stage) => {
		const fit = fitOf(stage);
		const motion = createBeltMotion(0, true);
		let dark = 0;

		motion.trips = fit.trips;

		while (!motion.switchedOn) {
			advanceBelt(motion, FRAME, true);
			expect(pictureAt(fit, motion).opacity).toBe(0);
			dark += motion.scan === 1 ? FRAME : 0;
		}

		expect(dark).toBeGreaterThan(DARK_MILLISECONDS - FRAME * 2);
		expect(dark).toBeLessThan(DARK_MILLISECONDS + FRAME * 2);
		expect(motion.look).toBe(1);
	});

	it('brings a new card right after it where the camera stays, and with the camera there where it moves', () => {
		for (const trips of [false, true]) {
			const motion = createBeltMotion(0, false);

			motion.trips = trips;
			aimBelt(motion, 1);

			while (motion.shown === 0 || !motion.switchedOn) {
				advanceBelt(motion, FRAME, false);
				expect(motion.shown === 1 && motion.switchedOn && motion.scan < 1).toBe(false);
				expect(!trips && motion.shown === 1 && motion.scan === 1 && !motion.switchedOn).toBe(false);
			}

			expect(motion.look === 1).toBe(trips);
		}
	});

	it.each([1, -1])('gives a card it has shown before without a scan, on the way %i', (way) => {
		const motion = createBeltMotion(5, false);

		aimBelt(motion, 5 + way);
		run(motion, READABLE_MILLISECONDS);
		aimBelt(motion, 5);

		const onTheWay: number[] = [];

		for (let passed = 0; passed < KNOWN_MILLISECONDS; passed += FRAME) {
			advanceBelt(motion, FRAME, false);
			expect(motion.scan).toBe(1);
			expect(motion.switchedOn && motion.look < 1 && motion.shown === 5).toBe(false);
			onTheWay.push(motion.shown === 5 ? motion.picture : 0);
		}

		expect(onTheWay.filter((picture) => picture > 0 && picture < 1).length * FRAME).toBeGreaterThan(FADE_MILLISECONDS - FRAME * 2);

		expect(isReadable(motion)).toBe(true);
	});

	it('shows the card at once when somebody taps in the scan or while the card fades in, and not on the way there', () => {
		const scanned = STEP_MILLISECONDS + SCAN_MILLISECONDS - 80;

		for (const wait of [STEP_MILLISECONDS + 60, scanned, scanned + FADE_MILLISECONDS]) {
			const motion = createBeltMotion(0, false);

			aimBelt(motion, 1);
			run(motion, 160);
			expect(hurryBelt(motion)).toBe(false);

			run(motion, wait - 160);
			expect(isReadable(motion)).toBe(false);
			expect(hurryBelt(motion)).toBe(true);
			expect(motion.picture).toBe(1);
			expect(hurryBelt(motion)).toBe(false);

			run(motion, 240);
			expect(isReadable(motion)).toBe(true);
		}
	});

	it('goes straight on when the next arrow comes while the potion is scanned, and scans the skipped card later', () => {
		const motion = createBeltMotion(0, false);

		aimBelt(motion, 1);
		run(motion, STEP_MILLISECONDS + SCAN_MILLISECONDS / 2);
		aimBelt(motion, 2);
		run(motion, READABLE_MILLISECONDS);
		expect(motion.shown).toBe(2);
		expect(isReadable(motion)).toBe(true);

		aimBelt(motion, 1);
		run(motion, STEP_MILLISECONDS + 60);
		expect(motion.scan).toBeLessThan(1);
	});

	it.each([200, 700, 1300, 1500])('gives the first card at once when somebody taps in the opening after %i ms', (wait) => {
		const motion = createBeltMotion(0, true);

		run(motion, wait, true);
		expect(isReadable(motion)).toBe(false);
		openBelt(motion);
		expect(isReadable(motion)).toBe(true);
	});
});

describe('the picture on the screen', () => {
	const { board } = fitOf(LARGE[4]);
	const states = Array.from({ length: 101 }, (_, index) => televisionOf(board, { ...createBeltMotion(0, false), tube: true, picture: index / 100 }));
	const opening = states.filter(({ open }) => open);

	it('starts as a point, shoots out into a line and holds it before it opens', () => {
		const lines = states.filter(({ open }) => !open).map(({ line }) => line);

		expect(lines[0]).toBe(0);
		expect(lines[lines.length - 1]).toBe(1);
		expect(lines.filter((line) => line === 0).length).toBeGreaterThan(5);
		expect(lines.filter((line) => line === 1).length).toBeGreaterThan(5);
	});

	it('opens out of the line without ever growing beyond the card', () => {
		expect(opening[0].tall).toBeLessThan(0.15);
		opening.slice(1).forEach(({ wide, tall, bright }, index) => {
			expect(wide).toBeGreaterThan(opening[index].wide);
			expect(tall).toBeGreaterThan(opening[index].tall);
			expect(bright).toBeLessThan(opening[index].bright);
		});
		expect(opening[opening.length - 1]).toMatchObject({ wide: 1, tall: 1, bright: 1, light: 0, strength: 0 });
	});

	it('throws a faint light with the line, the strongest when it opens and none when the card stands', () => {
		const lights = states.map(({ light }) => light);
		const strongest = lights.indexOf(Math.max(...lights));

		expect(states[strongest - 1].open).toBe(false);
		expect(states[strongest].open).toBe(true);
		expect(lights[strongest - 1]).toBeLessThan(lights[strongest] / 2);
		lights.slice(1).forEach((light, index) => expect(Math.sign(light - lights[index]) * (index < strongest ? 1 : -1)).toBeGreaterThanOrEqual(0));
	});

	it('comes with the whole first card at once and leaves nothing on it', () => {
		const fit = fitOf(PHONES[2]);
		const motion = createBeltMotion(0, true);
		let bright = 1;

		while (!isReadable(motion)) {
			const picture = pictureAt(fit, motion);

			expect(picture.opacity).toBe(picture.open ? 1 : 0);
			bright = Math.max(bright, picture.open ? picture.bright : 1);
			advanceBelt(motion, FRAME, true);
		}

		expect(bright).toBeGreaterThan(5);
		expect(pictureAt(fit, motion)).toMatchObject({ shown: 0, open: true, opacity: 1, wide: 1, tall: 1, bright: 1 });
	});
});

describe('the cards after the first', () => {
	const PLAIN = { wide: 1, tall: 1, bright: 1 };
	const NO_TELEVISION = { strength: 0, light: 0, wide: 1, tall: 1, bright: 1 };

	function opened(): BeltMotion {
		const motion = createBeltMotion(0, true);

		run(motion, OPENED_MILLISECONDS, true);
		openBelt(motion);

		return motion;
	}

	it.each([
		{ name: 'after the opening', start: opened },
		{ name: 'on a page that starts on a card', start: () => createBeltMotion(0, false) },
	])('come and go by opacity alone $name, new or seen, on a phone and on a large screen', ({ start }) => {
		for (const stage of [PHONES[2], LARGE[4]]) {
			const fit = fitOf(stage);
			const motion = start();

			motion.trips = fit.trips;

			for (const [goal, limit] of [
				[1, READABLE_MILLISECONDS],
				[2, READABLE_MILLISECONDS],
				[1, KNOWN_MILLISECONDS],
				[0, KNOWN_MILLISECONDS],
				[1, KNOWN_MILLISECONDS],
			]) {
				let before = 0;
				let passed = 0;

				aimBelt(motion, goal);

				while (!isReadable(motion) && passed < limit) {
					advanceBelt(motion, FRAME, false);
					passed += FRAME;

					const picture = pictureAt(fit, motion);

					expect(picture).toMatchObject(PLAIN);
					expect(televisionOf(fit.board, motion)).toMatchObject(NO_TELEVISION);

					if (picture.shown === goal) {
						expect(picture.opacity).toBeGreaterThanOrEqual(before);
						expect(picture.opacity > 0 && fit.trips && motion.look < 1).toBe(false);
						before = picture.opacity;
					}
				}

				expect(isReadable(motion)).toBe(true);
				expect(before).toBe(1);
			}
		}
	});

	it('stand at once when somebody taps while they fade in', () => {
		const fit = fitOf(PHONES[2]);
		const motion = createBeltMotion(0, false);

		aimBelt(motion, 1);

		while (motion.shown === 0 || motion.picture === 0) {
			advanceBelt(motion, FRAME, false);
		}

		expect(pictureAt(fit, motion).opacity).toBeLessThan(1);
		expect(hurryBelt(motion)).toBe(true);
		expect(isReadable(motion)).toBe(true);
		expect(pictureAt(fit, motion)).toMatchObject({ ...PLAIN, shown: 1, opacity: 1 });
	});

	it('never show one that was passed over', () => {
		const fit = fitOf(LARGE[4]);
		const motion = createBeltMotion(0, false);
		const visible = new Set<number>();

		for (let goal = 1; goal <= 6; goal += 1) {
			aimBelt(motion, goal);

			for (let passed = 0; passed < (goal === 6 ? READABLE_MILLISECONDS * 2 : 160); passed += FRAME) {
				advanceBelt(motion, FRAME, false);

				const { shown, opacity } = pictureAt(fit, motion);

				if (opacity > 0) {
					visible.add(shown);
				}
			}
		}

		expect([...visible]).toEqual([0, 6]);
		expect(isReadable(motion)).toBe(true);
	});
});

describe('the screen', () => {
	it.each(STAGES)('has the card exactly on its face on a stage of $width x $height', (stage) => {
		const fit = fitOf(stage);
		const motion = createBeltMotion(4, false);
		const { half, top, bottom } = fit.board;
		const [left, high] = pixelOf(fit, motion, [-half, top, SCREEN_Z]);
		const [right, low] = pixelOf(fit, motion, [half, bottom, SCREEN_Z]);

		expect(left).toBeCloseTo(stage.card.left, 6);
		expect(high).toBeCloseTo(stage.card.top, 6);
		expect(right).toBeCloseTo(stage.card.left + stage.card.width, 6);
		expect(low).toBeCloseTo(stage.card.top + stage.card.height, 6);
		pictureAt(fit, motion).matrix?.forEach((value, part) => expect(value).toBeCloseTo(part % 5 === 0 ? 1 : 0, 6));
	});

	it.each(STAGES)('leaves the potion below the text on a stage of $width x $height', (stage) => {
		const fit = fitOf(stage);
		const [, cork] = pixelOf(fit, createBeltMotion(4, false), [0, BOTTLE_HEIGHT * HERO.size, HERO.ahead]);

		expect(cork).toBeGreaterThan(stage.card.top + stage.card.height);
	});

	it.each(STAGES)('is in the picture together with the potion before the tap on a stage of $width x $height', (stage) => {
		const fit = fitOf(stage);
		const motion = createBeltMotion(0, true);
		const [left, high] = pixelOf(fit, motion, [-fit.board.half, fit.board.top, SCREEN_Z]);
		const [right] = pixelOf(fit, motion, [fit.board.half, fit.board.top, SCREEN_Z]);
		const [, foot] = pixelOf(fit, motion, [0, 0, HERO.ahead + FRONT]);

		expect(Math.min(left, high, stage.width - right, stage.height - foot)).toBeGreaterThan(8);
	});

	it('is reached by the camera only where the card needs the whole stage', () => {
		PHONES.forEach((stage) => expect(fitOf(stage).trips).toBe(true));
		LARGE.forEach((stage) => expect(fitOf(stage).trips).toBe(false));
	});
});

describe('the bottle', () => {
	it('has its glass follow the front round the corner', () => {
		expect(wrap(0)).toEqual([0, FRONT]);
		expect(wrap(-FACET)).toEqual([-FACET, FRONT]);

		const [across, front] = wrap(FACET + Math.SQRT2);

		expect(across).toBeCloseTo(FACET + 1, 10);
		expect(front).toBeCloseTo(FRONT - 1, 10);
	});

	it('has stripes that close round the glass', () => {
		for (let y = 0.5; y < SURFACE; y += 1) {
			expect(stripeAt(CARGO.bottle.strands, 7.9999, y)).toBeCloseTo(stripeAt(CARGO.bottle.strands, 0, y), 2);
		}
	});
});

describe('the colors of the potions', () => {
	it.each(POTIONS)('are the packed colors of the game, never brighter than their own light allows: %s', (name) => {
		const { first, second } = CARGO.potions[name];
		const part = liquidPart(CARGO.bottle, CARGO.potions[name]);

		for (const [tones, rows] of [
			[part.first, first],
			[part.second, second],
		] as const) {
			const known = new Map(rows.map((packed) => [packed >> 7, packed & 127]));

			for (let corner = 0; corner < part.corners; corner += 1) {
				const [hue, saturation, light] = tones.subarray(corner * 4);
				const own = known.get((hue << 3) | saturation);

				expect(own).toBeDefined();
				expect(light).toBeLessThanOrEqual(Math.min(126, Math.max(...rows.map((packed) => packed & 127)) * BRIGHTEST));
			}
		}
	});
});

describe('the packed belt', () => {
	it('holds every mesh and the colors of all ten potions', () => {
		const { meshes, potions } = CARGO;

		expect([...meshes.keys()]).toEqual(['band', 'rail', 'roller', 'cog', 'board', 'scanner', 'room', 'year']);
		expect(Object.keys(potions).sort()).toEqual([...POTIONS].sort());
		meshes.forEach(({ corners, places, tones }) => {
			expect(places).toHaveLength(corners * 4);
			expect(tones).toHaveLength(corners * 4);
		});
	});

	it('refuses a file that ends too early', () => {
		expect(() => readBelt(FILE.subarray(0, FILE.length - 10))).toThrow(RangeError);
	});
});
