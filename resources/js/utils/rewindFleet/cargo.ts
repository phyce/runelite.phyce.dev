import type { Vector } from '@/utils/rewindScene/matrix';
import {
	fetchPacked,
	openPacked,
	readMeshes,
} from '@/utils/rewindScene/packed';
import type { PackedMesh, SceneMesh } from '@/utils/rewindScene/packed';

export interface FleetClip {
	first: number;
	times: number[];
	length: number;
	loop?: number;
}

export interface FleetCloth {
	color: number;
	ambient: number;
	strength: number;
}

export interface FleetBoat {
	depth: number;
	broad: number;
	boom: number;
	yard: number;
	sheet: [low: number, high: number];
	lamp: Vector;
	cloth: FleetCloth;
}

export interface FleetSway {
	length: number;
	every: number;
	roll: number[];
	pitch: number[];
	lift: number[];
}

export interface FleetPlan {
	boat: FleetBoat;
	clips: {
		gull: { stand: FleetClip };
		leaving: { leave: FleetClip };
		circling: { flap: FleetClip };
	};
	motion: FleetSway;
	zones: [dark: Vector, light: Vector][];
	beacon: Vector;
}

export interface FleetCargo {
	plan: FleetPlan;
	meshes: Map<string, SceneMesh>;
	pattern: { size: number; pixels: Uint8Array };
}

interface FleetHeader extends FleetPlan {
	pattern: number;
	meshes: PackedMesh[];
}

let known: FleetCargo | null = null;

export function readFleet(content: Uint8Array): FleetCargo {
	const { header, reader } = openPacked<FleetHeader>(content);
	const { pattern: size, meshes: entries, ...plan } = header;
	const meshes = readMeshes(reader, entries);

	return {
		plan,
		meshes,
		pattern: { size, pixels: reader.bytes(size * size) },
	};
}

export function knownFleet(): FleetCargo | null {
	return known;
}

export async function loadFleet(
	address: string,
	signal: AbortSignal,
): Promise<FleetCargo> {
	known ??= readFleet(await fetchPacked(address, signal));

	return known;
}
