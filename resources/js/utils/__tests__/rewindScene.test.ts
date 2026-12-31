import { describe, expect, it } from 'vitest';
import { carry, chain, move, turnX, turnY, turnZ } from '@/utils/rewindScene/matrix';
import { gameColor, openPacked, readMeshes } from '@/utils/rewindScene/packed';
import type { PackedMesh, SceneMesh } from '@/utils/rewindScene/packed';

const COLORS: [packed: number, shown: number][] = [
	[6575, 0x997a47],
	[6699, 0x987436],
	[10328, 0xc1c1b9],
];
const ORANGE = (3 << 3) | 7;
const FLAG: PackedMesh = {
	name: 'flag',
	points: 4,
	faces: 2,
	frames: 2,
	hues: [ORANGE],
	mixed: false,
	clear: true,
	pulled: true,
	groups: [['cloth', 0, 1, 1]],
};
const FLAG_BODY = [
	...packWords([0, 0, 0, 1, 3, 0]),
	...packWords([-300, 400, 0, -400]),
	...packWords([5, 0, 500, 0]),
	...packWords([0, 0, 0, 0]),
	...packWords([0, 0, 0, 0]),
	...packWords([0, 0, 10, 10]),
	...packWords([-7, -7, -7, -7]),
	0,
	0,
	64,
	0,
	0,
	0,
	0,
	256 - 4,
	255,
	120,
	0,
	9,
];

function packWords(values: number[]): number[] {
	return [...values.map((value) => value & 255), ...values.map((value) => (value >> 8) & 255)];
}

function packFile(mesh: PackedMesh, body: number[]): Uint8Array {
	const header = new TextEncoder().encode(JSON.stringify({ meshes: [mesh] }));

	return Uint8Array.from([header.length & 255, header.length >> 8, 0, 0, ...header, ...body]);
}

function readFlag(content: Uint8Array): SceneMesh | undefined {
	const { header, reader } = openPacked<{ meshes: PackedMesh[] }>(content);

	return readMeshes(reader, header.meshes).get('flag');
}

describe('the matrices', () => {
	it('applies the last matrix of a chain first', () => {
		const [x, y, z] = carry(chain(move(10, 0, 0), turnY(Math.PI / 2)), [0, 5, 2]);

		expect([x, y, z].map((value) => Math.round(value * 1000) / 1000)).toEqual([12, 5, 0]);
	});

	it('keeps lengths when it turns', () => {
		const turned = carry(chain(turnX(0.4), turnY(1.1), turnZ(-0.7)), [3, 4, 12]);

		expect(Math.hypot(...turned)).toBeCloseTo(13, 10);
	});
});

describe('the packed models', () => {
	it('unfold shared points, frames, colors and groups', () => {
		const flag = readFlag(packFile(FLAG, FLAG_BODY));
		const pointAt = (index: number): number[] => Array.from(flag?.places.subarray(index * 4, index * 4 + 4) ?? []);
		const toneAt = (index: number): number[] => Array.from(flag?.tones.subarray(index * 4, index * 4 + 4) ?? []);

		expect(flag?.corners).toBe(6);
		expect(flag?.groups.get('cloth')).toEqual([0, 1, 1]);
		expect([0, 1, 2, 3, 4, 5].map(pointAt)).toEqual([
			[-300, 5, 0, 0],
			[100, 5, 0, 0],
			[100, 505, 0, 0],
			[100, 505, 0, 9],
			[-300, 5, 0, 9],
			[-300, 505, 0, 9],
		]);
		expect([6, 8, 11].map(pointAt)).toEqual([
			[-300, 5, -7, 0],
			[100, 515, -7, 0],
			[-300, 515, -7, 9],
		]);
		expect(toneAt(0)).toEqual([...gameColor((ORANGE << 7) | 64), 255]);
		expect(toneAt(5)).toEqual([...gameColor((ORANGE << 7) | 60), 120]);
	});

	it('refuse a file that was cut off', () => {
		expect(() => readFlag(packFile(FLAG, FLAG_BODY.slice(0, -1)))).toThrow(RangeError);
	});

	it.each(COLORS)('show the color %i as the game does', (packed, shown) => {
		const [red, green, blue] = gameColor(packed);

		expect((red << 16) | (green << 8) | blue).toBe(shown);
	});
});
