import { BOTTLE_HEIGHT } from '@/utils/rewindBelt/bottle';
import { WAITING } from '@/utils/rewindBelt/motion';
import type { BeltMotion } from '@/utils/rewindBelt/motion';
import { clamp, glide, mix } from '@/utils/rewindScene/easing';
import type { StageBox } from '@/utils/rewindScene/engine';
import { chain, move, stretch } from '@/utils/rewindScene/matrix';
import { pictureGrain } from '@/utils/rewindScene/projection';
import type { CardBox, View } from '@/utils/rewindScene/projection';

interface Stand {
	away: number;
	up: number;
	bottom: number;
}

export interface Board {
	half: number;
	top: number;
	bottom: number;
	thick: number;
}

export interface BeltFit {
	grain: number;
	columns: number;
	rows: number;
	focal: number;
	centerX: number;
	belt: Stand;
	screen: Stand;
	trips: boolean;
	card: CardBox;
	sheet: { wide: number };
	board: Board;
	hint: { left: number; top: number };
}

export const STEP = 34;
export const SCREEN_Z = -32;
export const FLOOR = -33;
export const HERO = { size: 1.2, ahead: 3 };

const LEAST_ROOM = 150;
const EYE = { away: 190, up: 50 };
const NEAR_EYE = { away: 160, up: 46 };
const BELT_SHARE = 0.082;
const BELT_ROOM = [34, 50] as const;
const FIXED_BELT = { from: 372, share: 0.214, least: 28 };
const HERO_TALL = BOTTLE_HEIGHT * HERO.size;
const CORK_UNDER = 4;
const HINT_OVER = 14;
const HINT_HALF = 64;
const MOST_POTION = 230;
const POTION_SHARE = 0.335;
const LEAST_POTION = 128;
const SCREEN_TOP = 14;
const SCREEN_GAP = 6;
const CORK_BELOW = 3;
const FRAME_SHARE = 0.03;
const FRAME_PIXELS = [9, 15] as const;

export function fitBelt({ width, height, card }: StageBox, density: number): BeltFit {
	const grain = pictureGrain(density);
	const cardBottom = card.top + card.height;
	const trips = height - cardBottom < LEAST_ROOM;
	const eye = trips ? NEAR_EYE : EYE;
	const beltRoom = trips ? clamp(height * BELT_SHARE, ...BELT_ROOM) : clamp((height - FIXED_BELT.from) * FIXED_BELT.share, FIXED_BELT.least, BELT_ROOM[1]);
	const foot = height - beltRoom;
	const potion = trips ? Math.max(LEAST_POTION, height * POTION_SHARE) : Math.min(MOST_POTION, foot - cardBottom - CORK_UNDER);
	const focal = (potion / HERO_TALL) * (eye.away - HERO.ahead);
	const deep = -SCREEN_Z;
	const beltSize = focal / (eye.away + deep);
	const shrink = trips ? (foot - potion - SCREEN_GAP - SCREEN_TOP) / card.height : 1;
	const screenSize = beltSize / shrink;
	const beltBottom = trips ? SCREEN_TOP + card.height * shrink : cardBottom;
	const horizon = foot - (focal * eye.up) / (eye.away - HERO.ahead);
	const bottom = eye.up + (horizon - beltBottom) / beltSize;
	const screenAway = focal / screenSize - deep;
	const closeSize = focal / (screenAway - HERO.ahead);
	const belt = { ...eye, bottom: beltBottom };
	const screen = trips ? { away: screenAway, up: (CORK_BELOW + HERO_TALL * closeSize - screenSize * bottom) / (closeSize - screenSize), bottom: cardBottom } : belt;
	const frame = clamp(card.width * FRAME_SHARE, ...FRAME_PIXELS) / screenSize;

	return {
		grain,
		columns: Math.ceil(width / grain),
		rows: Math.ceil(height / grain),
		focal: focal / grain,
		centerX: (card.left + card.width / 2) / grain,
		belt,
		screen,
		trips,
		card,
		sheet: { wide: card.width / screenSize },
		board: {
			half: card.width / screenSize / 2,
			top: bottom + card.height / screenSize,
			bottom,
			thick: frame,
		},
		hint: { left: card.left + card.width / 2 + Math.min(-(WAITING * STEP * focal) / eye.away, (card.width * shrink) / 2 - HINT_HALF), top: beltBottom - HINT_OVER },
	};
}

export function lookOf({ trips }: BeltFit, { look }: BeltMotion): number {
	return trips ? glide(look) : 0;
}

function awayAt({ belt, screen }: BeltFit, near: number): number {
	return Math.exp(mix(Math.log(belt.away - SCREEN_Z), Math.log(screen.away - SCREEN_Z), near)) + SCREEN_Z;
}

export function viewBelt(fit: BeltFit, motion: BeltMotion): View {
	const { focal, grain, belt, screen, board, centerX } = fit;
	const near = lookOf(fit, motion);
	const away = awayAt(fit, near);
	const up = mix(belt.up, screen.up, near);

	return {
		matrix: chain(move(0, 0, away), stretch(1, 1, -1), move(0, -up, 0)),
		focal,
		centerX,
		centerY: mix(belt.bottom, screen.bottom, near) / grain + (focal / (away - SCREEN_Z)) * (board.bottom - up),
		near: 4,
		far: 500,
	};
}

export function pixelsPerStep(fit: BeltFit, motion: BeltMotion): number {
	return (STEP * fit.focal * fit.grain) / awayAt(fit, lookOf(fit, motion));
}
