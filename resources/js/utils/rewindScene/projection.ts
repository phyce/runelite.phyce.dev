import { chain, crossProduct } from '@/utils/rewindScene/matrix';
import type { Matrix, Vector } from '@/utils/rewindScene/matrix';

export interface CardBox {
	left: number;
	top: number;
	width: number;
	height: number;
}

export interface CardSheet {
	grain: number;
	rows: number;
	card: CardBox;
	sheet: { wide: number };
}

export interface View {
	matrix: Matrix;
	focal: number;
	centerX: number;
	centerY: number;
	near: number;
	far: number;
}

export interface CardProjection {
	matrix: number[];
	fromPicture: number[];
	pixel: number;
}

const PIXEL_SHARE = 0.6;

export function pictureGrain(density: number): number {
	return Math.max(1, Math.ceil(density * PIXEL_SHARE)) / density;
}

export function projectCard({ card, grain, rows, sheet }: CardSheet, view: View, cloth: Matrix): CardProjection {
	const whole = chain(view.matrix, cloth);
	const focal = view.focal * grain;
	const centerX = view.centerX * grain - card.left;
	const centerY = view.centerY * grain - card.top;
	const size = sheet.wide / card.width;
	const project = (x: number, y: number, share: number): Vector => {
		const [across, upward, away] = [0, 4, 8].map((row) => whole[row] * x + whole[row + 1] * y + whole[row + 3] * share);

		return [across * focal + away * centerX, away * centerY - upward * focal, away];
	};
	const corner = project(-sheet.wide / 2, 0, 1);
	const divide = ([x, y, away]: Vector): Vector => [x / corner[2], y / corner[2], away / corner[2]];
	const across = divide(project(size, 0, 0));
	const down = divide(project(0, -size, 0));
	const start = divide(corner);
	const inverse = [crossProduct(down, start), crossProduct(start, across), crossProduct(across, down)];

	return {
		matrix: [across[0], across[1], 0, across[2], down[0], down[1], 0, down[2], 0, 0, 1, 0, start[0], start[1], 0, start[2]],
		fromPicture: [
			...inverse.map((row) => row[0] * grain),
			...inverse.map((row) => -row[1] * grain),
			...inverse.map((row) => row[1] * (rows * grain - card.top) - row[0] * card.left + row[2]),
		],
		pixel: grain / Math.hypot(across[0], across[1]),
	};
}

export function pointOnCard({ matrix }: CardProjection, x: number, y: number): [x: number, y: number] {
	const away = matrix[3] * x + matrix[7] * y + matrix[15];

	return [(matrix[0] * x + matrix[4] * y + matrix[12]) / away, (matrix[1] * x + matrix[5] * y + matrix[13]) / away];
}
