import type { PotionName } from '@/utils/rewindBelt/potions';
import { fetchPacked, openPacked, readMeshes } from '@/utils/rewindScene/packed';
import type { PackedMesh, SceneMesh } from '@/utils/rewindScene/packed';

export interface PotionColors {
	first: number[];
	second: number[];
	top: number;
}

export interface Ring {
	y: number;
	reach: [near: number, far: number];
	lights: number[];
	heights?: number[];
	tone?: number;
}

export interface BottleShape {
	liquid: Ring[];
	cork: Ring[];
	stopper: [side: number, top: number];
	strands: [column: number, low: number, high: number][][];
}

export interface BeltCargo {
	fine: number;
	bottle: BottleShape;
	potions: Record<PotionName, PotionColors>;
	meshes: Map<string, SceneMesh>;
}

interface BeltHeader extends Omit<BeltCargo, 'meshes'> {
	meshes: PackedMesh[];
}

let known: BeltCargo | null = null;

export function readBelt(content: Uint8Array): BeltCargo {
	const { header, reader } = openPacked<BeltHeader>(content);

	return { ...header, meshes: readMeshes(reader, header.meshes) };
}

export function knownBelt(): BeltCargo | null {
	return known;
}

export async function loadBelt(address: string, signal: AbortSignal): Promise<BeltCargo> {
	known ??= readBelt(await fetchPacked(address, signal));

	return known;
}
