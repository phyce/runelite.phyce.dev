import { readFileSync } from 'node:fs';
import { inflateRawSync } from 'node:zlib';
import { describe, expect, it } from 'vitest';
import { RIG_SINK, fitStage, mastSpot, viewAt } from '@/utils/rewindFleet/camera';
import type { FleetFit } from '@/utils/rewindFleet/camera';
import { readFleet } from '@/utils/rewindFleet/cargo';
import { coverColors, moodAt } from '@/utils/rewindFleet/mood';
import { CARD, EDGE, createClothMaker } from '@/utils/rewindFleet/sail';
import { rigPlace } from '@/utils/rewindFleet/scene';
import { OPENING, STEP_MILLISECONDS, advanceFleet, createFleetMotion, framesAt, holdAt, isReadable, isResting, nearness, restAt, sailAt, sailTo } from '@/utils/rewindFleet/timeline';
import type { FleetMotion } from '@/utils/rewindFleet/timeline';
import { berth, bystanders, sideOf, sights } from '@/utils/rewindFleet/waters';
import { carry, chain, move } from '@/utils/rewindScene/matrix';
import type { Matrix, Vector } from '@/utils/rewindScene/matrix';
import { pointOnCard, projectCard } from '@/utils/rewindScene/projection';
import type { CardProjection, View } from '@/utils/rewindScene/projection';

const FILE = readFileSync(new URL('../rewindFleet/rewindFleet.bin', import.meta.url));
const { plan, meshes, pattern } = readFleet(new Uint8Array(inflateRawSync(FILE)));
const FRAME = 16;
const COUNT = 11;
const COUNTS = [1, 11, 12];
const MESHES = ['hull', 'mast', 'boom', 'sheet', 'yard', 'ties', 'lantern', 'foam', 'lid', 'bow', 'gull', 'leaving', 'circling', 'year', 'ring'];
const STAGES = [
	{ width: 304, height: 370, card: { left: 8, top: 16, width: 288, height: 336 }, radius: 12 },
	{ width: 344, height: 370, card: { left: 10, top: 16, width: 324, height: 336 }, radius: 12 },
	{ width: 448, height: 656, card: { left: 12, top: 22, width: 424, height: 598 }, radius: 12 },
	{ width: 1120, height: 536, card: { left: 336, top: 22, width: 448, height: 426 }, radius: 16 },
];

interface Seen {
	view: View;
	cloth: Matrix;
	card: CardProjection;
}

function sail(motion: FleetMotion, milliseconds: number, watch: () => void = () => undefined): void {
	for (let spent = 0; spent < milliseconds; spent += FRAME) {
		advanceFleet(motion, FRAME);
		watch();
	}
}

function openedAt(index: number, count = COUNT): FleetMotion {
	const motion = createFleetMotion(count);

	restAt(motion, index);

	return motion;
}

function rigOf(fit: FleetFit, motion: FleetMotion, index: number): Matrix {
	const { at } = berth(index);

	return rigPlace(plan, { key: index, index, at: [mastSpot(fit, index), at[1], at[2]], turn: 0, near: nearness(motion, index), sail: sailAt(motion, index), away: 0 }, motion.clock);
}

function seenAt(fit: FleetFit, motion: FleetMotion, index: number): Seen {
	const { view } = viewAt(fit, motion, plan.boat.depth);
	const cloth = chain(rigOf(fit, motion, index), move(CARD.left + fit.sheet.wide / 2, CARD.top, CARD.front));

	return { view, cloth, card: projectCard(fit, view, cloth) };
}

function clothPoints({ sheet: { wide, tall } }: FleetFit): Vector[] {
	return [0, 0.25, 0.5, 0.75, 1].flatMap((across) => Array.from({ length: 13 }, (_, row): Vector => [CARD.left - EDGE + (wide + EDGE * 2) * across, CARD.top - (tall * row) / 12, CARD.front]));
}

function isInPicture(fit: FleetFit, motion: FleetMotion, index: number): boolean {
	const { view } = viewAt(fit, motion, plan.boat.depth);
	const matrix = chain(view.matrix, rigOf(fit, motion, index));

	return clothPoints(fit).some((point) => {
		const [x, y, away] = carry(matrix, point);
		const left = ((x / away) * view.focal + view.centerX) * fit.grain;
		const top = (view.centerY - (y / away) * view.focal) * fit.grain;

		return away > view.near && left > 0 && left < fit.width && top > 0 && top < fit.height;
	});
}

describe('the packed fleet', () => {
	it('holds every mesh the scene draws', () => {
		const wanted = [...MESHES, ...sights(COUNT).map(({ mesh }) => mesh)];

		expect(wanted.filter((name) => !meshes.has(name))).toEqual([]);
		expect(pattern.pixels).toHaveLength(pattern.size ** 2);
	});
});

describe('the card on the sail', () => {
	it.each(STAGES)('lies exactly on its own box at rest on a stage of $width x $height', (stage) => {
		for (const density of [1, 3]) {
			for (const index of [0, 1, 7, 10]) {
				const { card } = seenAt(fitStage(stage, density, plan.boat.depth), openedAt(index), index);

				card.matrix.forEach((value, part) => expect(value).toBeCloseTo(part % 5 === 0 ? 1 : 0, 4));
			}
		}
	});

	it('lies on the page where the sail is painted, and the picture finds the same spot of it', () => {
		const fit = fitStage(STAGES[1], 3, plan.boat.depth);
		const motion = openedAt(3);

		sailTo(motion, 4);
		sail(motion, 700);

		const { view, cloth, card } = seenAt(fit, motion, 4);
		const { width, height } = fit.card;

		for (const [shareAcross, shareDown] of [
			[0, 0],
			[1, 0.2],
			[0.3, 1],
			[0.75, 0.5],
		]) {
			const [x, y, away] = carry(chain(view.matrix, cloth), [(shareAcross - 0.5) * fit.sheet.wide, -shareDown * fit.sheet.tall, 0]);
			const column = (x / away) * view.focal + view.centerX;
			const row = view.centerY - (y / away) * view.focal;
			const [left, top] = pointOnCard(card, shareAcross * width, shareDown * height);
			const [first, second, divisor] = [0, 1, 2].map((part) => card.fromPicture[part] * column + card.fromPicture[part + 3] * (fit.rows - row) + card.fromPicture[part + 6]);

			expect(left + fit.card.left).toBeCloseTo(column * fit.grain, 6);
			expect(top + fit.card.top).toBeCloseTo(row * fit.grain, 6);
			expect(first / divisor).toBeCloseTo(shareAcross * width, 6);
			expect(second / divisor).toBeCloseTo(shareDown * height, 6);
		}
	});

	it('hangs between the spar and the boom', () => {
		const { places, sheet } = createClothMaker(plan.boat)({ wide: 480, tall: 492 }, { amount: 1, past: 5000 }, 0);
		const heights = Array.from({ length: sheet }, (_, corner) => places[corner * 4 + 1]);

		expect(Math.max(...heights)).toBeGreaterThan(CARD.top);
		expect(Math.min(...heights)).toBeLessThan(CARD.bottom);
		expect(RIG_SINK).toBeGreaterThan(0);
	});

	it.each(STAGES)('is the only open one in the picture at any place on $width x $height', (stage) => {
		const fit = fitStage(stage, 3, plan.boat.depth);
		const motion = openedAt(2);

		for (let place = 2; place <= 4; place += 0.01) {
			holdAt(motion, place);
			motion.sails.forEach((state) => {
				state.amount = 1;
			});

			const open = motion.sails.filter((_, index) => Math.abs(index - place) < 1.5 && sailAt(motion, index).amount > 0 && isInPicture(fit, motion, index));

			expect(open.length).toBeLessThan(2);
		}
	});
});

describe('sailing from boat to boat', () => {
	it('is readable at the end of the opening and not before', () => {
		const motion = createFleetMotion(COUNT);

		motion.opened = true;
		sail(motion, OPENING.end - 200);
		expect(isReadable(motion)).toBe(false);
		sail(motion, 200 + FRAME);
		expect(isReadable(motion)).toBe(true);
	});

	it.each([
		[0, 1],
		[3, 4],
		[4, 3],
		[10, 9],
	])('goes from card %i to card %i in one step without overshooting', (start, end) => {
		const motion = openedAt(start);
		const places: number[] = [start];

		sailTo(motion, end);
		sail(motion, STEP_MILLISECONDS - FRAME * 2, () => places.push(motion.place));
		expect(isReadable(motion)).toBe(false);
		sail(motion, FRAME * 3);
		expect(isReadable(motion)).toBe(true);
		places.slice(1).forEach((place, index) => expect((place - places[index]) * (end - start)).toBeGreaterThanOrEqual(0));
	});

	it('adds quick taps up and never lets a sail fall on the way', () => {
		const motion = openedAt(0);
		let dropped = 0;
		const watch = (): void => {
			dropped = Math.max(dropped, ...motion.sails.slice(1, 10).map((_, index) => sailAt(motion, index + 1).amount));
		};

		for (let tap = 1; tap <= 10; tap += 1) {
			sailTo(motion, tap);
			sail(motion, 90, watch);
		}

		sail(motion, 3200, watch);
		expect(motion.place).toBe(10);
		expect(isReadable(motion)).toBe(true);
		expect(dropped).toBeLessThan(0.05);
	});

	it('keeps its speed when a tap comes in the middle of a trip', () => {
		const motion = openedAt(2);

		sailTo(motion, 3);
		sail(motion, 320);

		const { place, speed } = motion;

		sailTo(motion, 4);
		advanceFleet(motion, 4);
		expect(motion.place).toBeGreaterThan(place);
		expect(motion.speed / speed).toBeGreaterThan(0.85);
		expect(motion.speed / speed).toBeLessThan(1.15);
	});

	it('gives a little and no more at both ends of the row', () => {
		const motion = openedAt(0);

		holdAt(motion, -1);
		expect(motion.place).toBeGreaterThan(-0.2);
		expect(motion.target).toBe(0);
		holdAt(motion, 12);
		expect(motion.place).toBeLessThan(10.2);
		expect(motion.target).toBe(10);
	});

	it.each(COUNTS)('comes to rest on every one of %i cards', (count) => {
		for (let index = 0; index < count; index += 1) {
			const motion = openedAt(0, count);

			sailTo(motion, index);
			sail(motion, 6000);
			expect(motion.place).toBe(index);
			expect(isResting(motion)).toBe(true);
		}
	});
});

describe('the waters around', () => {
	it.each(COUNTS)('keep the lane free for %i cards', (count) => {
		bystanders(count).forEach(({ at }) => expect(Math.abs(at[0])).toBeGreaterThan(1400));
		sights(count).forEach(({ at }) => expect(Math.abs(at[0])).toBeGreaterThan(1000));
	});

	it('put the boats left and right in turn', () => {
		expect([0, 1, 2, 11].map(sideOf)).toEqual([-1, 1, -1, 1]);
	});

	it('go from day to night without a jump', () => {
		expect([moodAt(0), moodAt(1)].map(({ stars, lantern }) => [stars, lantern])).toEqual([
			[0, 0],
			[1, 1],
		]);
		expect(coverColors(0)).not.toEqual(coverColors(1));

		for (let step = 1; step <= 200; step += 1) {
			const before = moodAt((step - 1) / 200).sky;

			moodAt(step / 200).sky.forEach((channel, index) => expect(Math.abs(channel - before[index])).toBeLessThan(0.02));
		}
	});
});

describe('the frames of a clip', () => {
	const clip = { first: 10, times: [0, 40, 100], length: 200 };

	it('blend, and the last one joins the first when it loops', () => {
		expect(framesAt(clip, 0, false)).toEqual([10, 11, 0]);
		expect(framesAt(clip, 70, false)).toEqual([11, 12, 0.5]);
		expect(framesAt(clip, 900, false)).toEqual([12, 12, 0]);
		expect(framesAt(clip, 150, true)).toEqual([12, 10, 0.5]);
		expect(framesAt(clip, 220, true)).toEqual([10, 11, 0.5]);
	});
});
