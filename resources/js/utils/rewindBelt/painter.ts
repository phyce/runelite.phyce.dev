import { SHELL_FIELDS, corkPart, glassShell, liquidPart, stripePicture } from '@/utils/rewindBelt/bottle';
import type { BottlePart } from '@/utils/rewindBelt/bottle';
import type { BeltCargo } from '@/utils/rewindBelt/cargo';
import type { PotionName } from '@/utils/rewindBelt/potions';
import { LIQUID_FRAGMENT, LIQUID_VERTEX, SHELL_VERTEX, THING_FRAGMENT, THING_VERTEX } from '@/utils/rewindBelt/shaders';
import type { Matrix, Vector } from '@/utils/rewindScene/matrix';
import { FLOAT_BYTES, FROM_PLACE, TONE, TO_PLACE, createStage } from '@/utils/rewindScene/painter';
import type { PlaceOf } from '@/utils/rewindScene/painter';
import type { View } from '@/utils/rewindScene/projection';

export interface Shade {
	light: Vector;
	hazy: number;
	haze: Vector;
	air: readonly [from: number, to: number];
}

export interface ScanLight {
	height: number;
	reach: number;
	strength: number;
	flood: number;
	color: Vector;
}

export interface BottleState {
	phase: number;
	slosh: number;
	scan: ScanLight | null;
}

export interface MeshLook {
	group?: string;
	clear?: boolean;
}

export interface BeltPainter {
	begin: (view: View, sky: Vector) => void;
	drawMesh: (name: string, place: Matrix, shade: Shade, look?: MeshLook) => void;
	drawBottle: (potion: PotionName | null, place: Matrix, shade: Shade, state: BottleState) => void;
	drawPatches: (values: number[], place: Matrix, shade: Shade) => void;
	free: () => void;
}

interface StoredPart extends Pick<BottlePart, 'corners'> {
	places: WebGLBuffer;
	first: WebGLBuffer;
	second: WebGLBuffer;
}

const WHOLE = 'all';
const STRIPE_COLUMNS = 128;
const STRIPE_ROWS = 32;
const STRIPE_REACH = 3;
const NO_LIGHT: ScanLight = { height: 0, reach: 1, strength: 0, flood: 0, color: [0, 0, 0] };

export function createBeltPainter(canvas: HTMLCanvasElement, { bottle, meshes, potions }: BeltCargo): BeltPainter | null {
	const stage = createStage(canvas, [
		[THING_VERTEX, THING_FRAGMENT],
		[SHELL_VERTEX, THING_FRAGMENT],
		[LIQUID_VERTEX, LIQUID_FRAGMENT],
	]);

	if (!stage) {
		return null;
	}

	const { context, programs, begin, store, use, drawRange, free } = stage;
	const [thingProgram, shellProgram, liquidProgram] = programs;
	const stored = stage.storeMeshes(meshes);
	const liquids = new Map<PotionName, StoredPart>();
	const cork = storePart(corkPart(bottle));
	const shell = glassShell();
	const panels = store(shell.panels);
	const body = store(shell.body);
	const lines = store(shell.lines);
	const stream = context.createBuffer();

	context.bindTexture(context.TEXTURE_2D, context.createTexture());
	context.texImage2D(context.TEXTURE_2D, 0, context.LUMINANCE, STRIPE_COLUMNS, STRIPE_ROWS, 0, context.LUMINANCE, context.UNSIGNED_BYTE, stripePicture(bottle.strands, STRIPE_COLUMNS, STRIPE_ROWS, STRIPE_REACH));
	context.texParameteri(context.TEXTURE_2D, context.TEXTURE_MIN_FILTER, context.LINEAR);
	context.texParameteri(context.TEXTURE_2D, context.TEXTURE_MAG_FILTER, context.LINEAR);
	context.texParameteri(context.TEXTURE_2D, context.TEXTURE_WRAP_S, context.REPEAT);
	context.texParameteri(context.TEXTURE_2D, context.TEXTURE_WRAP_T, context.CLAMP_TO_EDGE);

	function shadeWith(placeOf: PlaceOf, { light, hazy, haze, air }: Shade): void {
		context.uniform4f(placeOf('tint'), ...light, hazy);
		context.uniform3fv(placeOf('haze'), haze);
		context.uniform2fv(placeOf('air'), air);
	}

	function lightWith(placeOf: PlaceOf, { height, reach, strength, flood, color }: ScanLight): void {
		context.uniform4f(placeOf('scan'), height, reach, strength, flood);
		context.uniform3fv(placeOf('beam'), color);
	}

	function storePart({ corners, places, first, second }: BottlePart): StoredPart {
		return { corners, places: store(places), first: store(first), second: store(second) };
	}

	function liquidOf(potion: PotionName): StoredPart {
		const known = liquids.get(potion) ?? storePart(liquidPart(bottle, potions[potion]));

		liquids.set(potion, known);

		return known;
	}

	function drawMesh(name: string, place: Matrix, shade: Shade, { group = WHOLE, clear = false }: MeshLook = {}): void {
		const mesh = stored.get(name);

		if (!mesh?.groups.get(group)?.[clear ? 2 : 1]) {
			return;
		}

		shadeWith(use(thingProgram, place), shade);
		drawRange(mesh, group, { clear });
	}

	function drawPart({ corners, places, first, second }: StoredPart): void {
		context.bindBuffer(context.ARRAY_BUFFER, places);
		context.vertexAttribPointer(FROM_PLACE, 4, context.FLOAT, false, 0, 0);
		context.bindBuffer(context.ARRAY_BUFFER, second);
		context.vertexAttribPointer(TO_PLACE, 4, context.UNSIGNED_BYTE, true, 0, 0);
		context.bindBuffer(context.ARRAY_BUFFER, first);
		context.vertexAttribPointer(TONE, 4, context.UNSIGNED_BYTE, true, 0, 0);
		context.drawArrays(context.TRIANGLES, 0, corners);
	}

	function drawShell(buffer: WebGLBuffer, fields: number, sides: GLenum[]): void {
		const stride = SHELL_FIELDS * FLOAT_BYTES;

		context.bindBuffer(context.ARRAY_BUFFER, buffer);
		context.vertexAttribPointer(FROM_PLACE, 4, context.FLOAT, false, stride, 0);
		context.vertexAttribPointer(TO_PLACE, 4, context.FLOAT, false, stride, 4 * FLOAT_BYTES);
		context.vertexAttribPointer(TONE, 4, context.FLOAT, false, stride, 8 * FLOAT_BYTES);
		context.enable(context.BLEND);
		context.depthMask(false);

		for (const hidden of sides) {
			context.cullFace(hidden);
			context.drawArrays(context.TRIANGLES, 0, fields / SHELL_FIELDS);
		}

		context.cullFace(context.BACK);
		context.depthMask(true);
		context.disable(context.BLEND);
	}

	function drawBottle(potion: PotionName | null, place: Matrix, shade: Shade, { phase, slosh, scan }: BottleState): void {
		if (potion) {
			const placeOf = use(liquidProgram, place);

			lightWith(placeOf, scan ?? NO_LIGHT);
			context.uniform1f(placeOf('slosh'), slosh);
			context.uniform2f(placeOf('swirl'), phase, 1);
			drawPart(liquidOf(potion));
			context.uniform1f(placeOf('slosh'), 0);
			context.uniform2f(placeOf('swirl'), 0, 0);
			drawPart(cork);
		}

		shadeWith(use(shellProgram, place), shade);

		if (!potion) {
			drawShell(body, shell.body.length, [context.FRONT, context.BACK]);
		}

		drawShell(panels, shell.panels.length, [context.FRONT, context.BACK]);
		drawShell(lines, shell.lines.length, [context.BACK]);
	}

	function drawPatches(values: number[], place: Matrix, shade: Shade): void {
		shadeWith(use(shellProgram, place), shade);
		context.bindBuffer(context.ARRAY_BUFFER, stream);
		context.bufferData(context.ARRAY_BUFFER, Float32Array.from(values), context.DYNAMIC_DRAW);
		drawShell(stream, values.length, [context.BACK]);
	}

	return { begin, drawMesh, drawBottle, drawPatches, free };
}
