import type { Matrix, Vector } from '@/utils/rewindScene/matrix';
import type { SceneMesh } from '@/utils/rewindScene/packed';
import type { View } from '@/utils/rewindScene/projection';

export type PlaceOf = (name: string) => WebGLUniformLocation | null;

export type ProgramText = readonly [vertex: string, fragment: string];

interface Program {
	program: WebGLProgram;
	places: Map<string, WebGLUniformLocation>;
}

export interface StoredMesh extends Pick<SceneMesh, 'corners' | 'groups'> {
	places: WebGLBuffer;
	tones: WebGLBuffer;
}

export interface RangeLook {
	fromFrame?: number;
	toFrame?: number;
	clear?: boolean;
	unseen?: boolean;
}

export interface SceneStage {
	context: WebGLRenderingContext;
	programs: Program[];
	store: (values: AllowSharedBufferSource) => WebGLBuffer;
	storeMeshes: (meshes: Map<string, SceneMesh>) => Map<string, StoredMesh>;
	begin: (view: View, sky: Vector) => void;
	use: (program: Program, matrix: Matrix) => PlaceOf;
	drawRange: (mesh: StoredMesh, group: string, look: RangeLook) => void;
	free: () => void;
}

export const FROM_PLACE = 0;
export const TO_PLACE = 1;
export const TONE = 2;
export const FLOAT_BYTES = 4;

const ATTRIBUTES = ['fromPlace', 'toPlace', 'tone'];
const PLACE_BYTES = 8;
const TONE_BYTES = 4;

function createProgram(context: WebGLRenderingContext, vertexText: string, fragmentText: string): Program | null {
	const program = context.createProgram();

	for (const [kind, text] of [
		[context.VERTEX_SHADER, vertexText],
		[context.FRAGMENT_SHADER, fragmentText],
	] as const) {
		const shader = context.createShader(kind);

		if (!shader) {
			return null;
		}

		context.shaderSource(shader, text);
		context.compileShader(shader);
		context.attachShader(program, shader);
	}

	ATTRIBUTES.forEach((name, index) => context.bindAttribLocation(program, index, name));
	context.linkProgram(program);

	if (!context.getProgramParameter(program, context.LINK_STATUS)) {
		return null;
	}

	const places = new Map<string, WebGLUniformLocation>();
	const count: number = context.getProgramParameter(program, context.ACTIVE_UNIFORMS);

	for (let index = 0; index < count; index += 1) {
		const name = context.getActiveUniform(program, index)?.name ?? '';
		const location = context.getUniformLocation(program, name);

		if (location) {
			places.set(name.replace('[0]', ''), location);
		}
	}

	return { program, places };
}

function loseContext(context: WebGLRenderingContext): void {
	context.getExtension('WEBGL_lose_context')?.loseContext();
}

export function createStage(canvas: HTMLCanvasElement, texts: ProgramText[]): SceneStage | null {
	const found = canvas.getContext('webgl', { alpha: true, antialias: false, depth: true, stencil: false, premultipliedAlpha: true });

	if (!found) {
		return null;
	}

	const context = found;
	const programs = texts.map(([vertex, fragment]) => createProgram(context, vertex, fragment)).filter((program) => program !== null);

	if (programs.length < texts.length) {
		loseContext(context);

		return null;
	}

	context.enable(context.DEPTH_TEST);
	context.depthFunc(context.LEQUAL);
	context.enable(context.CULL_FACE);
	context.blendFunc(context.ONE, context.ONE_MINUS_SRC_ALPHA);
	ATTRIBUTES.forEach((_, index) => context.enableVertexAttribArray(index));

	let lens = [1, 1, 0, 0];
	let depthRange = [1, -1];

	function store(values: AllowSharedBufferSource): WebGLBuffer {
		const buffer = context.createBuffer();

		context.bindBuffer(context.ARRAY_BUFFER, buffer);
		context.bufferData(context.ARRAY_BUFFER, values, context.STATIC_DRAW);

		return buffer;
	}

	function storeMeshes(meshes: Map<string, SceneMesh>): Map<string, StoredMesh> {
		const stored = new Map<string, StoredMesh>();

		meshes.forEach(({ corners, groups, places, tones }, name) => {
			stored.set(name, { corners, groups, places: store(places), tones: store(tones) });
		});

		return stored;
	}

	function begin({ focal, centerX, centerY, near, far }: View, sky: Vector): void {
		const { width, height } = canvas;

		lens = [(focal * 2) / width, (focal * 2) / height, (centerX / width) * 2 - 1, 1 - (centerY / height) * 2];
		depthRange = [(far + near) / (far - near), (-2 * far * near) / (far - near)];
		context.viewport(0, 0, width, height);
		context.clearColor(...sky, 1);
		context.clear(context.COLOR_BUFFER_BIT | context.DEPTH_BUFFER_BIT);
	}

	function use({ program, places }: Program, matrix: Matrix): PlaceOf {
		const placeOf: PlaceOf = (name) => places.get(name) ?? null;

		context.useProgram(program);
		context.uniform4fv(placeOf('across'), matrix.slice(0, 4));
		context.uniform4fv(placeOf('upward'), matrix.slice(4, 8));
		context.uniform4fv(placeOf('away'), matrix.slice(8, 12));
		context.uniform4fv(placeOf('lens'), lens);
		context.uniform2fv(placeOf('depthRange'), depthRange);

		return placeOf;
	}

	function drawRange({ corners, groups, places, tones }: StoredMesh, group: string, { fromFrame = 0, toFrame = 0, clear = false, unseen = false }: RangeLook): void {
		const [first, solid, transparent] = groups.get(group) ?? [0, 0, 0];

		context.bindBuffer(context.ARRAY_BUFFER, places);
		context.vertexAttribPointer(FROM_PLACE, 4, context.SHORT, false, PLACE_BYTES, fromFrame * corners * PLACE_BYTES);
		context.vertexAttribPointer(TO_PLACE, 4, context.SHORT, false, PLACE_BYTES, toFrame * corners * PLACE_BYTES);
		context.bindBuffer(context.ARRAY_BUFFER, tones);
		context.vertexAttribPointer(TONE, 4, context.UNSIGNED_BYTE, true, TONE_BYTES, 0);

		if (clear) {
			context.enable(context.BLEND);
			context.depthMask(false);
		}

		context.colorMask(!unseen, !unseen, !unseen, !unseen);
		context.drawArrays(context.TRIANGLES, (first + (clear ? solid : 0)) * 3, (clear ? transparent : solid) * 3);
		context.colorMask(true, true, true, true);
		context.disable(context.BLEND);
		context.depthMask(true);
	}

	return { context, programs, store, storeMeshes, begin, use, drawRange, free: () => loseContext(context) };
}
