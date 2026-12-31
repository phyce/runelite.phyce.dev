import type { FleetCargo } from '@/utils/rewindFleet/cargo';
import type { HungCloth } from '@/utils/rewindFleet/sail';
import { SEA_FIELDS, seaTiles } from '@/utils/rewindFleet/sea';
import type { SeaShift } from '@/utils/rewindFleet/sea';
import {
	DROP_FRAGMENT,
	DROP_VERTEX,
	MODEL_FRAGMENT,
	MODEL_VERTEX,
	SEA_FRAGMENT,
	SEA_VERTEX,
} from '@/utils/rewindFleet/shaders';
import type { FramePair } from '@/utils/rewindFleet/timeline';
import type { Matrix, Vector } from '@/utils/rewindScene/matrix';
import {
	FLOAT_BYTES,
	FROM_PLACE,
	TONE,
	TO_PLACE,
	createStage,
} from '@/utils/rewindScene/painter';
import type { PlaceOf } from '@/utils/rewindScene/painter';
import type { View } from '@/utils/rewindScene/projection';

export type Tint = readonly [
	red: number,
	green: number,
	blue: number,
	haze: number,
];

export interface CardWindow {
	fromPicture: number[];
	shape: number[];
	folds: number[];
}

export interface MeshLook {
	tint?: Tint;
	haze?: Vector;
	hazeRange?: readonly number[];
	frames?: FramePair;
	glow?: readonly number[];
	glowTone?: Vector;
	card?: CardWindow | null;
	clear?: boolean;
	unseen?: boolean;
}

export interface SeaLook {
	beat: number;
	shift: SeaShift;
	shadows: number[];
	shallows: number[];
	lamps: number[];
	lampTone: Vector;
	tint: Vector;
	haze: Vector;
	hazeRange: readonly number[];
}

export interface FleetPainter {
	begin: (view: View, sky: Vector) => void;
	drawSea: (look: SeaLook) => void;
	drawMesh: (
		name: string,
		group: string,
		place: Matrix,
		look?: MeshLook,
	) => void;
	hangCloth: (index: number, cloth: HungCloth) => void;
	drawCloth: (index: number, place: Matrix, look: MeshLook) => void;
	drawDrops: (values: number[], place?: Matrix) => void;
	free: () => void;
}

interface StoredCloth {
	places: WebGLBuffer;
	tones: WebGLBuffer;
	sheet: number;
	roll: number;
}

const DROP_FIELDS = 8;
const TONE_BYTES = 4;
const NO_CARD = [1, 0, 0, 0];
const NO_GLOW = [0, 0, 0, 1];

export function createFleetPainter(
	canvas: HTMLCanvasElement,
	{ meshes, pattern, plan }: FleetCargo,
): FleetPainter | null {
	const stage = createStage(canvas, [
		[MODEL_VERTEX, MODEL_FRAGMENT],
		[SEA_VERTEX, SEA_FRAGMENT],
		[DROP_VERTEX, DROP_FRAGMENT],
	]);

	if (!stage) {
		return null;
	}

	const { context, programs, store, storeMeshes, use, drawRange, free } =
		stage;
	const [modelProgram, seaProgram, dropProgram] = programs;
	const stored = storeMeshes(meshes);
	const cloths = new Map<number, StoredCloth>();
	const tiles = seaTiles();
	const sea = store(tiles);
	const drops = context.createBuffer();
	const darkZones = plan.zones.flatMap(([dark]) =>
		dark.map((channel) => channel / 255),
	);
	const lightZones = plan.zones.flatMap(([, light]) =>
		light.map((channel) => channel / 255),
	);

	context.bindTexture(context.TEXTURE_2D, context.createTexture());
	context.pixelStorei(context.UNPACK_ALIGNMENT, 1);
	context.texImage2D(
		context.TEXTURE_2D,
		0,
		context.LUMINANCE,
		pattern.size,
		pattern.size,
		0,
		context.LUMINANCE,
		context.UNSIGNED_BYTE,
		pattern.pixels,
	);
	context.generateMipmap(context.TEXTURE_2D);
	context.texParameteri(
		context.TEXTURE_2D,
		context.TEXTURE_MIN_FILTER,
		context.NEAREST_MIPMAP_NEAREST,
	);
	context.texParameteri(
		context.TEXTURE_2D,
		context.TEXTURE_MAG_FILTER,
		context.NEAREST,
	);

	let view: View | null = null;

	function begin(nextView: View, sky: Vector): void {
		view = nextView;
		stage?.begin(nextView, sky);
	}

	function drawSea({
		beat,
		shift,
		shadows,
		shallows,
		lamps,
		lampTone,
		tint,
		haze,
		hazeRange,
	}: SeaLook): void {
		if (!view) {
			return;
		}

		const placeOf = use(seaProgram, view.matrix);
		const stride = SEA_FIELDS * FLOAT_BYTES;

		context.uniform1f(placeOf('beat'), beat);
		context.uniform4f(
			placeOf('shift'),
			shift.x,
			shift.z,
			shift.column,
			shift.row,
		);
		context.uniform4fv(placeOf('shadows'), shadows);
		context.uniform3fv(placeOf('darkZones'), darkZones);
		context.uniform3fv(placeOf('lightZones'), lightZones);
		context.uniform4fv(placeOf('shallows'), shallows);
		context.uniform4fv(placeOf('lamps'), lamps);
		context.uniform3fv(placeOf('lampTone'), lampTone);
		context.uniform3fv(placeOf('tint'), tint);
		context.uniform3fv(placeOf('haze'), haze);
		context.uniform2fv(placeOf('hazeRange'), hazeRange);
		context.bindBuffer(context.ARRAY_BUFFER, sea);
		context.vertexAttribPointer(
			FROM_PLACE,
			4,
			context.FLOAT,
			false,
			stride,
			0,
		);
		context.vertexAttribPointer(
			TO_PLACE,
			4,
			context.FLOAT,
			false,
			stride,
			4 * FLOAT_BYTES,
		);
		context.vertexAttribPointer(TONE, 4, context.FLOAT, false, stride, 0);
		context.drawArrays(context.TRIANGLES, 0, tiles.length / SEA_FIELDS);
	}

	function dress(place: Matrix, look: MeshLook): PlaceOf {
		const {
			tint = [1, 1, 1, 0],
			haze = [0, 0, 0],
			hazeRange = [0, 1],
			frames = [0, 0, 0],
			glow = NO_GLOW,
			glowTone = [0, 0, 0],
		} = look;
		const placeOf = use(modelProgram, place);

		context.uniform1f(placeOf('blend'), frames[2]);
		context.uniform4fv(placeOf('tint'), tint);
		context.uniform3fv(placeOf('haze'), haze);
		context.uniform2fv(placeOf('hazeRange'), hazeRange);
		context.uniform4fv(placeOf('glow'), glow);
		context.uniform3fv(placeOf('glowTone'), glowTone);
		context.uniform4fv(placeOf('folds'), NO_CARD);

		return placeOf;
	}

	function drawMesh(
		name: string,
		group: string,
		place: Matrix,
		look: MeshLook = {},
	): void {
		const mesh = stored.get(name);
		const range = mesh?.groups.get(group);

		if (!mesh || !range || range[look.clear ? 2 : 1] === 0) {
			return;
		}

		dress(place, look);
		drawRange(mesh, group, {
			fromFrame: look.frames?.[0],
			toFrame: look.frames?.[1],
			clear: look.clear,
			unseen: look.unseen,
		});
	}

	function hangCloth(
		index: number,
		{ places, tones, sheet, roll }: HungCloth,
	): void {
		const cloth = cloths.get(index) ?? {
			places: context.createBuffer(),
			tones: context.createBuffer(),
			sheet,
			roll,
		};

		cloths.set(index, cloth);
		context.bindBuffer(context.ARRAY_BUFFER, cloth.places);
		context.bufferData(context.ARRAY_BUFFER, places, context.DYNAMIC_DRAW);
		context.bindBuffer(context.ARRAY_BUFFER, cloth.tones);
		context.bufferData(context.ARRAY_BUFFER, tones, context.DYNAMIC_DRAW);
	}

	function drawCloth(index: number, place: Matrix, look: MeshLook): void {
		const cloth = cloths.get(index);

		if (!cloth) {
			return;
		}

		const placeOf = dress(place, look);

		context.bindBuffer(context.ARRAY_BUFFER, cloth.places);
		context.vertexAttribPointer(FROM_PLACE, 4, context.FLOAT, false, 0, 0);
		context.vertexAttribPointer(TO_PLACE, 4, context.FLOAT, false, 0, 0);
		context.bindBuffer(context.ARRAY_BUFFER, cloth.tones);
		context.vertexAttribPointer(
			TONE,
			4,
			context.UNSIGNED_BYTE,
			true,
			TONE_BYTES,
			0,
		);
		context.drawArrays(context.TRIANGLES, cloth.sheet, cloth.roll);

		if (look.card) {
			context.uniformMatrix3fv(
				placeOf('fromPicture'),
				false,
				look.card.fromPicture,
			);
			context.uniform4fv(placeOf('cardShape'), look.card.shape);
			context.uniform4fv(placeOf('folds'), look.card.folds);
		}

		context.drawArrays(context.TRIANGLES, 0, cloth.sheet);
	}

	function drawDrops(values: number[], place?: Matrix): void {
		if (!view || values.length === 0) {
			return;
		}

		const placeOf = use(dropProgram, place ?? view.matrix);
		const stride = DROP_FIELDS * FLOAT_BYTES;

		context.uniform1f(placeOf('focal'), view.focal);
		context.bindBuffer(context.ARRAY_BUFFER, drops);
		context.bufferData(
			context.ARRAY_BUFFER,
			Float32Array.from(values),
			context.DYNAMIC_DRAW,
		);
		context.vertexAttribPointer(
			FROM_PLACE,
			4,
			context.FLOAT,
			false,
			stride,
			0,
		);
		context.vertexAttribPointer(
			TO_PLACE,
			4,
			context.FLOAT,
			false,
			stride,
			0,
		);
		context.vertexAttribPointer(
			TONE,
			4,
			context.FLOAT,
			false,
			stride,
			4 * FLOAT_BYTES,
		);
		context.enable(context.BLEND);
		context.drawArrays(context.POINTS, 0, values.length / DROP_FIELDS);
		context.disable(context.BLEND);
	}

	return { begin, drawSea, drawMesh, hangCloth, drawCloth, drawDrops, free };
}
