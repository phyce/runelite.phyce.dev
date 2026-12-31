import { fitStage } from '@/utils/rewindFleet/camera';
import type { FleetFit } from '@/utils/rewindFleet/camera';
import { knownFleet, loadFleet } from '@/utils/rewindFleet/cargo';
import type { FleetCargo } from '@/utils/rewindFleet/cargo';
import { createFleetPainter } from '@/utils/rewindFleet/painter';
import type { FleetPainter } from '@/utils/rewindFleet/painter';
import cargoAddress from '@/utils/rewindFleet/rewindFleet.bin?url';
import { createFleetScene } from '@/utils/rewindFleet/scene';
import type { FleetScene, ShownCard } from '@/utils/rewindFleet/scene';
import {
	OPENING,
	advanceFleet,
	createFleetMotion,
	holdAt,
	isResting,
	restAt,
	sailTo,
} from '@/utils/rewindFleet/timeline';
import type { RewindSceneProps } from '@/utils/rewindOpening';
import { clamp } from '@/utils/rewindScene/easing';
import type { SceneEngine } from '@/utils/rewindScene/engine';

interface Hold {
	place: number;
	time: number;
	moved: number;
}

const REST_MILLISECONDS = 44;
const LONGEST_FRAME_MILLISECONDS = 100;
const DRAG_START_MILLISECONDS = 16;
const END_RESISTANCE = 0.3;
const FASTEST_RELEASE = 0.004;
const UNMOVED_CARD = [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1];

function isUnmoved(matrix: number[]): boolean {
	return matrix.every(
		(value, index) =>
			Math.abs(value - UNMOVED_CARD[index]) <
			(index < 12 ? 0.00001 : 0.01),
	);
}

export function createVoyage({
	slots,
	current,
	closed,
}: Pick<RewindSceneProps, 'slots' | 'current' | 'closed'>): SceneEngine {
	const motion = createFleetMotion(slots.length);
	const last = slots.length - 1;
	let cargo: FleetCargo | null = null;
	let painter: FleetPainter | null = null;
	let paint: FleetScene | null = null;
	let fit: FleetFit | null = null;
	let held: Hold | null = null;

	if (!closed) {
		restAt(motion, current);
	}

	function placeCards(shown: ShownCard[]): void {
		const matrices = new Map(
			shown.map(({ index, matrix }) => [index, matrix]),
		);

		slots.forEach(({ style }, index) => {
			const matrix = matrices.get(index);
			const moved = matrix !== undefined && !isUnmoved(matrix);

			style.opacity = matrix ? '1' : '0';
			style.willChange = moved ? 'transform' : 'auto';
			style.transform = moved
				? `matrix3d(${matrix.map((value) => value.toFixed(7)).join()})`
				: 'none';
		});
	}

	return {
		restMilliseconds: REST_MILLISECONDS,
		longestFrameMilliseconds: LONGEST_FRAME_MILLISECONDS,
		load: async (signal) => {
			cargo = knownFleet() ?? (await loadFleet(cargoAddress, signal));
		},
		prepare: (canvas) => {
			painter = cargo && createFleetPainter(canvas, cargo);
			paint =
				cargo &&
				painter &&
				createFleetScene(painter, cargo.plan, slots.length);

			return paint !== null;
		},
		fit: (stage, density) => {
			fit = fitStage(
				{
					...stage,
					radius: Number.parseFloat(
						getComputedStyle(slots[0]).borderTopLeftRadius,
					),
				},
				density,
				cargo?.plan.boat.depth ?? 0,
			);

			return fit;
		},
		draw: () => {
			if (paint && fit) {
				placeCards(paint(fit, motion));
			}
		},
		advance: (milliseconds, opening) => {
			motion.opened ||= opening;
			advanceFleet(motion, milliseconds);

			return motion.opening === OPENING.end;
		},
		finish: () => {
			if (motion.opening < OPENING.end) {
				restAt(motion, motion.target);
			}
		},
		isResting: () => !motion.opened || isResting(motion),
		aim: (index) => {
			if (held) {
				const spent =
					performance.now() - held.time + DRAG_START_MILLISECONDS;

				motion.speed = clamp(
					held.moved / spent,
					-FASTEST_RELEASE,
					FASTEST_RELEASE,
				);
				held = null;
			}

			sailTo(motion, index);
		},
		place: (index) => {
			held = null;
			restAt(motion, index);
		},
		drag: (distance) => {
			if (!fit) {
				return;
			}

			held ??= {
				place: motion.place,
				time: performance.now(),
				moved: 0,
			};
			held.moved = clamp(-distance / fit.card.width, -1, 1);

			const place = held.place + held.moved;

			holdAt(
				motion,
				place > last ? last + (place - last) * END_RESISTANCE : place,
			);
		},
		free: () => painter?.free(),
	};
}
