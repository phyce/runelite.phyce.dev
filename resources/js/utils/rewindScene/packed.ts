import type { Vector } from '@/utils/rewindScene/matrix';

export type FaceRange = [first: number, solid: number, clear: number];

export interface SceneMesh {
	corners: number;
	places: Int16Array;
	tones: Uint8Array;
	groups: Map<string, FaceRange>;
}

export interface PackedMesh {
	name: string;
	points: number;
	faces: number;
	frames: number;
	hues: number[];
	mixed: boolean;
	clear: boolean;
	pulled: boolean;
	groups: [name: string, ...range: FaceRange][];
}

export interface PackedReader {
	bytes: (count: number) => Uint8Array;
	words: (count: number) => Int16Array;
}

export interface PackedFile<Header> {
	header: Header;
	reader: PackedReader;
}

const HEADER_START = 4;
const AXES = [0, 1, 2];

function createReader(content: Uint8Array, start: number): PackedReader {
	let cursor = start;

	function bytes(count: number): Uint8Array {
		if (cursor + count > content.length) {
			throw new RangeError('The packed scene ends too early');
		}

		cursor += count;

		return content.subarray(cursor - count, cursor);
	}

	function words(count: number): Int16Array {
		const low = bytes(count);
		const high = bytes(count);
		const values = new Int16Array(count);

		for (let index = 0; index < count; index += 1) {
			values[index] = low[index] | (high[index] << 8);
		}

		return values;
	}

	return { bytes, words };
}

export function gameColor(packed: number): Vector {
	const hue = (packed >> 10) / 64 + 0.0078125;
	const saturation = ((packed >> 7) & 7) / 8 + 0.0625;
	const lightness = (packed & 127) / 128;
	const chroma = (1 - Math.abs(2 * lightness - 1)) * saturation;
	const between = chroma * (1 - Math.abs(((hue * 6) % 2) - 1));
	const low = lightness - chroma / 2;
	const mixtures: Vector[] = [
		[chroma, between, 0],
		[between, chroma, 0],
		[0, chroma, between],
		[0, between, chroma],
		[between, 0, chroma],
		[chroma, 0, between],
	];
	const [red, green, blue] = mixtures[Math.min(5, Math.floor(hue * 6))];
	const shown = (channel: number): number => Math.floor((Math.min(255, Math.floor((channel + low) * 256)) / 256) ** 0.8 * 256);

	return [shown(red), shown(green), shown(blue)];
}

function readOrder(reader: PackedReader, corners: number): Uint16Array {
	const steps = reader.words(corners);
	const order = new Uint16Array(corners);
	let known = 0;

	for (let corner = 0; corner < corners; corner += 1) {
		order[corner] = known - steps[corner];
		known += steps[corner] === 0 ? 1 : 0;
	}

	return order;
}

function readPlaces(reader: PackedReader, { points, frames }: PackedMesh, order: Uint16Array): Int16Array {
	const corners = order.length;
	const places = new Int16Array(corners * frames * 4);
	const previous: Int16Array[] = [];

	for (let frame = 0; frame < frames; frame += 1) {
		const start = frame * corners * 4;

		for (const axis of AXES) {
			const values = reader.words(points);
			const base = previous[axis];

			for (let point = 0; point < points; point += 1) {
				values[point] += base ? base[point] : point > 0 ? values[point - 1] : 0;
			}

			for (let corner = 0; corner < corners; corner += 1) {
				places[start + corner * 4 + axis] = values[order[corner]];
			}

			previous[axis] = values;
		}
	}

	return places;
}

function readMesh(reader: PackedReader, entry: PackedMesh, colors: Map<number, Vector>): SceneMesh {
	const { points, faces, frames, hues, mixed, clear, pulled, groups } = entry;
	const corners = faces * 3;
	const order = readOrder(reader, corners);
	const places = readPlaces(reader, entry, order);
	const hueOf = reader.bytes(mixed ? corners : faces);
	const lightSteps = reader.bytes(corners);
	const opacities = clear ? reader.bytes(faces) : null;
	const pulls = pulled ? reader.bytes(faces) : null;
	const lights = new Int16Array(points).fill(-1);
	const tones = new Uint8Array(corners * 4);
	let previousLight = 0;

	for (let corner = 0; corner < corners; corner += 1) {
		const face = Math.floor(corner / 3);
		const point = order[corner];
		const light = ((lights[point] < 0 ? previousLight : lights[point]) + lightSteps[corner]) & 127;
		const packed = (hues[hueOf[mixed ? corner : face]] << 7) | light;
		const color = colors.get(packed) ?? gameColor(packed);

		lights[point] = light;
		previousLight = light;
		colors.set(packed, color);
		tones.set(color, corner * 4);
		tones[corner * 4 + 3] = opacities ? opacities[face] : 255;

		for (let frame = 0; pulls && frame < frames; frame += 1) {
			places[(frame * corners + corner) * 4 + 3] = pulls[face];
		}
	}

	return { corners, places, tones, groups: new Map(groups.map(([name, ...range]) => [name, range])) };
}

export function readMeshes(reader: PackedReader, entries: PackedMesh[]): Map<string, SceneMesh> {
	const colors = new Map<number, Vector>();

	return new Map(entries.map((entry) => [entry.name, readMesh(reader, entry, colors)]));
}

export function openPacked<Header>(content: Uint8Array): PackedFile<Header> {
	const headerEnd = HEADER_START + new DataView(content.buffer, content.byteOffset).getUint32(0, true);

	return {
		header: JSON.parse(new TextDecoder().decode(content.subarray(HEADER_START, headerEnd))),
		reader: createReader(content, headerEnd),
	};
}

export async function fetchPacked(address: string, signal: AbortSignal): Promise<Uint8Array> {
	const response = await fetch(address, { signal });

	if (!response.ok || !response.body) {
		throw new Error(`The packed scene answered ${response.status}`);
	}

	const content = response.body.pipeThrough(new DecompressionStream('deflate-raw'));

	return new Uint8Array(await new Response(content).arrayBuffer());
}
