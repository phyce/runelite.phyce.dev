export function snapPositions(offsets: number[], farthest: number): number[] {
	const first = offsets[0] ?? 0;

	return offsets.map((offset) => Math.min(offset - first, farthest));
}

export function nearestCard(scrolled: number, positions: number[]): number {
	return positions.reduce((nearest, position, index) => (Math.abs(position - scrolled) < Math.abs(positions[nearest] - scrolled) ? index : nearest), 0);
}
