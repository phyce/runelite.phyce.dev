import { CARD, SPAR } from '@/utils/rewindFleet/sail';
import type { SailFit } from '@/utils/rewindFleet/sail';
import { closeness, openShare } from '@/utils/rewindFleet/timeline';
import type { FleetMotion } from '@/utils/rewindFleet/timeline';
import { LANE, OWN_BOAT, sideOf } from '@/utils/rewindFleet/waters';
import { clamp, mix } from '@/utils/rewindScene/easing';
import { chain, move, stretch, turnY, turnZ } from '@/utils/rewindScene/matrix';
import type { Vector } from '@/utils/rewindScene/matrix';
import { pictureGrain } from '@/utils/rewindScene/projection';
import type { CardBox, View } from '@/utils/rewindScene/projection';

export interface StageSize {
	width: number;
	height: number;
	card: CardBox;
	radius: number;
}

export interface FleetFit {
	grain: number;
	columns: number;
	rows: number;
	width: number;
	height: number;
	card: CardBox;
	radius: number;
	sheet: SailFit;
	scale: number;
	closed: { away: number; across: number; horizon: number };
}

export interface FleetView {
	view: View;
	eye: Vector;
	close: number;
	open: number;
	tip: number;
}

export const RIG_SINK = 60;

const EYES = { resting: 455, sailing: 420, closed: 400 };
const CLOSED_BOAT = {
	left: -330,
	right: 485,
	top: 858,
	tall: 1150,
	spare: 1.1,
};
const CLOSED_MARGIN = 10;
const HIDDEN_STRIP = 38;
const SAILING_HORIZON = 0.36;
const SAILING_WIDTH = 0.76;
const YAW = 0.075;
const ROLL = 0.05;

export function mastSpot({ sheet }: FleetFit, index: number): number {
	return sideOf(index) * LANE.side - CARD.left - sheet.wide / 2;
}

export function fitStage(
	{ width, height, card, radius }: StageSize,
	density: number,
	depth: number,
): FleetFit {
	const grain = pictureGrain(density);
	const tall = CARD.top - CARD.bottom;
	const wide = (tall * card.width) / card.height;
	const scale = card.height / tall;
	const right = Math.max(CLOSED_BOAT.right, CARD.left + wide + SPAR.after);
	const across = right - CLOSED_BOAT.left;
	const shown = Math.min(
		width / (across * CLOSED_BOAT.spare),
		height / CLOSED_BOAT.tall,
	);

	return {
		grain,
		columns: Math.ceil(width / grain),
		rows: Math.ceil(height / grain),
		width,
		height,
		card,
		radius,
		sheet: { wide, tall },
		scale,
		closed: {
			away: (LANE.rest * scale) / shown,
			across: (right + CLOSED_BOAT.left) / 2 - CARD.left - wide / 2,
			horizon:
				CLOSED_MARGIN + (CLOSED_BOAT.top - depth - EYES.closed) * shown,
		},
	};
}

export function viewAt(
	fit: FleetFit,
	motion: FleetMotion,
	depth: number,
): FleetView {
	const { card, scale, grain, width, height, closed } = fit;
	const { place, lean } = motion;
	const open = openShare(motion);
	const close = closeness(motion);
	const nearest = clamp(Math.round(place), 0, motion.count - 1);
	const restingFocal = scale * LANE.rest;
	const sailingFocal = Math.min(restingFocal, width / SAILING_WIDTH);
	const middle = (CARD.top + CARD.bottom) / 2 - depth - RIG_SINK;
	const restingHorizon =
		card.top + card.height / 2 - (EYES.resting - middle) * scale;
	const eye: Vector = [
		sideOf(nearest) * LANE.side * close + closed.across * (1 - open),
		mix(EYES.closed, mix(EYES.sailing, EYES.resting, close), open),
		-place * LANE.step +
			CARD.front +
			Math.exp(mix(Math.log(closed.away), Math.log(LANE.rest), open)),
	];
	const loose = 1 - close;
	const turned = chain(
		stretch(1, 1, -1),
		turnZ(-lean * ROLL * loose),
		turnY(lean * YAW * loose),
	);
	const cardMiddle = card.left + card.width / 2;
	const { resting, sailing, closed: waiting } = OWN_BOAT.rise;
	const focal = mix(sailingFocal, restingFocal, close);
	const horizon = mix(
		closed.horizon,
		mix(height * SAILING_HORIZON, restingHorizon, close),
		open,
	);
	const rise = mix(
		waiting * height,
		mix(
			resting * (height - card.top - card.height - HIDDEN_STRIP),
			sailing * height,
			loose ** 2,
		),
		open,
	);

	return {
		view: {
			matrix: chain(turned, move(-eye[0], -eye[1], -eye[2])),
			focal: focal / grain,
			centerX:
				mix(width / 2, mix(width / 2, cardMiddle, close), open) / grain,
			centerY: horizon / grain,
			near: 40,
			far: 90000,
		},
		eye,
		close,
		open,
		tip: ((horizon + rise - height) * OWN_BOAT.away) / focal,
	};
}
