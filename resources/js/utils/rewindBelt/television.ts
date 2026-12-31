import { SCREEN_Z } from '@/utils/rewindBelt/camera';
import type { Board } from '@/utils/rewindBelt/camera';
import { PICTURE_MILLISECONDS } from '@/utils/rewindBelt/motion';
import type { BeltMotion } from '@/utils/rewindBelt/motion';
import { glow, panel } from '@/utils/rewindBelt/spots';
import { brake, mix, shareOf } from '@/utils/rewindScene/easing';
import type { Span } from '@/utils/rewindScene/easing';
import type { Vector } from '@/utils/rewindScene/matrix';

export interface Television {
	strength: number;
	line: number;
	open: boolean;
	opacity: number;
	wide: number;
	tall: number;
	bright: number;
	light: number;
}

export const COOL: Vector = [0.8, 0.92, 1];

const WHITE: Vector = [1, 1, 1];
const POINT: Span = [0, 20];
const LINE: Span = [50, 125];
const OPEN: Span = [165, PICTURE_MILLISECONDS];
const LINE_WIDE = 0.94;
const THICK = 0.006;
const POINT_WIDE = 0.01;
const OVERBRIGHT = 12;
const FADE = 4;
const LINE_LIGHT = 0.3;
const AHEAD = 0.1;
const HALO = 0.09;

function sizeOf({ half, top, bottom }: Board): number {
	return Math.sqrt(half * 2 * (top - bottom));
}

export function televisionOf(board: Board, { tube, switchedOn, picture, out }: BeltMotion): Television {
	if (!tube) {
		const opacity = switchedOn ? picture * (1 - out) : 0;

		return { strength: 0, line: 0, open: switchedOn && picture > 0, opacity, wide: 1, tall: 1, bright: 1, light: 0 };
	}

	const passed = switchedOn ? picture * PICTURE_MILLISECONDS : 0;
	const opening = shareOf(passed, OPEN);
	const opened = brake(opening);
	const line = brake(shareOf(passed, LINE));
	const left = (1 - opening) ** FADE;

	return {
		strength: shareOf(passed, POINT) * (1 - opening) ** 2 * (1 - out),
		line,
		open: opening > 0,
		opacity: opening > 0 ? 1 - out : 0,
		wide: mix(LINE_WIDE, 1, opened),
		tall: mix((sizeOf(board) * THICK * 2) / (board.top - board.bottom), 1, opened),
		bright: 1 + (OVERBRIGHT - 1) * left,
		light: (opening > 0 ? left : LINE_LIGHT * line) * (1 - out),
	};
}

export function television(board: Board, { strength, line, open, wide, tall }: Television): number[] {
	const { half, top, bottom } = board;
	const size = sizeOf(board);
	const middle = (top + bottom) / 2;
	const across = mix(size * POINT_WIDE, half * wide, line);
	const thick = size * THICK;
	const heart: Vector = [0, middle, SCREEN_Z + AHEAD];
	const halo = size * HALO * mix(0.7, 1, line) + (open ? ((top - bottom) * tall) / 2 : 0);

	return [
		...glow([heart, [across + size * HALO, 0, 0], [0, halo, 0]], COOL, 0.65 * strength),
		...glow([heart, [across * 1.04 + thick, 0, 0], [0, thick * 3, 0]], WHITE, strength),
		...panel([-across, middle - thick, across, middle + thick], SCREEN_Z + AHEAD, WHITE, strength),
	];
}
