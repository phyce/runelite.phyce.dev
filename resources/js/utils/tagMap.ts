import type { PluginInstallCount } from '@/utils/formatting';

export type SizeMetric = 'plugin_count' | 'total_installs';

export interface MapTagInput {
	slug: string;
	name: string;
	plugin_count: number;
	total_installs: number;
}

export type MapNode = [slug: string, name: string, plugin_count: number, total_installs: number];

export type MapLink = [number, number, number];

export type TextMeasure = (text: string) => number;

export interface MapLabel {
	lines: string[];
	fontSize: number;
}

export interface MapTag extends MapTagInput {
	index: number;
	x: number;
	y: number;
	radius: number;
	label: MapLabel | null;
}

export interface MapLayout {
	tags: MapTag[];
	bounds: { minimumX: number; minimumY: number; maximumX: number; maximumY: number };
}

export interface MapPlugin {
	name: string;
	label: string;
	installs: number;
	source: PluginInstallCount;
}

export interface PackedCircle {
	x: number;
	y: number;
	radius: number;
}

const WORLD_RADIUS = 500;
const FILL = 0.58;
const GAP = 0.35;
const GOLDEN_ANGLE = Math.PI * (3 - Math.sqrt(5));
const STRETCH = 3.2;
const SIZE_EXPONENT = 0.45;
const MINIMUM_RADIUS_SHARE = 1 / 15;
const CORE_TAGS = 180;
const GRAVITY = 0.005;
const COMPACT_PASSES = 60;
const SETTLE_PASSES = 40;

export const estimateWidth: TextMeasure = (text) => text.length * 0.57;

export function layoutTags(
	input: MapTagInput[],
	links: MapLink[],
	metric: SizeMetric,
	options: { from?: MapLayout; measure?: TextMeasure; labels?: boolean } = {},
): MapLayout {
	const { from, measure = estimateWidth, labels = true } = options;
	const count = input.length;
	const sizes = input.map((tag) => Math.pow(Math.max(tag[metric], 1), SIZE_EXPONENT));
	const floor = Math.max(...sizes, 1) * MINIMUM_RADIUS_SHARE;
	for (let tagIndex = 0; tagIndex < count; tagIndex++) sizes[tagIndex] = Math.max(sizes[tagIndex], floor);
	const unit = Math.sqrt((FILL * WORLD_RADIUS * WORLD_RADIUS) / sizes.reduce((sum, size) => sum + size * size, 0));

	const tags: MapTag[] = input.map((tag, index) => {
		const radius = sizes[index] * unit;
		return { ...tag, index, radius, x: 0, y: 0, label: labels ? fitLabel(tag.name, radius, measure) : null };
	});

	const anchors = anchorsOf(input, links, Math.min(CORE_TAGS, count));
	const roots = [...new Set(anchors)].sort((firstRoot, secondRoot) => firstRoot - secondRoot);
	const slot = new Map(roots.map((root, position) => [root, position]));
	const satellites: number[][] = roots.map(() => []);
	for (let tagIndex = 0; tagIndex < count; tagIndex++) {
		if (anchors[tagIndex] !== tagIndex) satellites[slot.get(anchors[tagIndex])!].push(tagIndex);
	}

	const extents = roots.map((root, position) => packColony(tags[root], satellites[position].map((satelliteIndex) => tags[satelliteIndex]), position));
	const colonies: PackedCircle[] = roots.map((root, position) => {
		const previous = from?.tags[root];
		const angle = position * GOLDEN_ANGLE;
		const distance = WORLD_RADIUS * 0.92 * Math.sqrt((position + 0.5) / roots.length);
		return {
			radius: extents[position],
			x: previous ? previous.x : distance * Math.cos(angle) * Math.sqrt(STRETCH),
			y: previous ? previous.y : (distance * Math.sin(angle)) / Math.sqrt(STRETCH),
		};
	});
	const coreLinks = links.flatMap(([fromIndex, toIndex, strength]): MapLink[] => (slot.has(fromIndex) && slot.has(toIndex) ? [[slot.get(fromIndex)!, slot.get(toIndex)!, strength]] : []));
	settle(colonies, coreLinks, from ? 140 : 300, from ? 0.4 : 1);

	roots.forEach((root, position) => {
		const { x, y } = colonies[position];
		for (const tagIndex of [root, ...satellites[position]]) {
			tags[tagIndex].x += x;
			tags[tagIndex].y += y;
		}
	});
	compact(tags, anchors);
	resolveOverlaps(tags, anchors);

	return { tags, bounds: boundsOf(tags) };
}

function anchorsOf(input: MapTagInput[], links: MapLink[], coreCount: number): Int32Array {
	const linked: Array<Array<[number, number]>> = input.map(() => []);
	for (const [fromIndex, toIndex, strength] of links) {
		linked[fromIndex]?.push([toIndex, strength]);
		linked[toIndex]?.push([fromIndex, strength]);
	}
	for (const neighbours of linked) neighbours.sort((firstNeighbour, secondNeighbour) => secondNeighbour[1] - firstNeighbour[1]);

	const anchors = new Int32Array(input.length).fill(-1);
	for (let tagIndex = 0; tagIndex < coreCount; tagIndex++) anchors[tagIndex] = tagIndex;

	for (let tagIndex = coreCount; tagIndex < input.length; tagIndex++) {
		if (anchors[tagIndex] >= 0) continue;
		const seen = new Set([tagIndex]);
		const queue = [tagIndex];
		let found = -1;
		for (let head = 0; head < queue.length && found < 0; head++) {
			for (const [neighbourIndex] of linked[queue[head]]) {
				if (neighbourIndex < coreCount) {
					found = neighbourIndex;
					break;
				}
				if (!seen.has(neighbourIndex)) {
					seen.add(neighbourIndex);
					queue.push(neighbourIndex);
				}
			}
		}
		if (found >= 0) {
			anchors[tagIndex] = found;
		} else {
			const root = Math.min(...queue);
			for (const member of queue) anchors[member] = root;
		}
	}
	return anchors;
}

function packColony(hub: MapTag, members: MapTag[], seed: number): number {
	hub.x = 0;
	hub.y = 0;
	if (!members.length) return hub.radius;

	members.sort((firstMember, secondMember) => secondMember.radius - firstMember.radius);
	let area = Math.PI * (hub.radius + GAP) ** 2;
	members.forEach((member, memberIndex) => {
		area += (Math.PI * (member.radius + GAP) ** 2) / 0.8;
		const distance = Math.max(Math.sqrt(area / Math.PI) - member.radius, hub.radius + member.radius + GAP);
		const angle = memberIndex * GOLDEN_ANGLE + seed;
		member.x = Math.cos(angle) * distance;
		member.y = Math.sin(angle) * distance;
	});

	const circles = [hub, ...members];
	const fixed = new Uint8Array(circles.length);
	fixed[0] = 1;
	const order = sweepOrder(circles.length);
	for (let pass = 0; pass < 80; pass++) {
		if (pass < 60) {
			for (const member of members) pullToward(member, hub, 0.1);
		}
		separate(circles, GAP, 1, order, fixed);
	}
	return members.reduce((reach, member) => Math.max(reach, Math.hypot(member.x, member.y) + member.radius), hub.radius);
}

function pullToward(circle: PackedCircle, target: PackedCircle, share: number): void {
	const deltaX = target.x - circle.x;
	const deltaY = target.y - circle.y;
	const distance = Math.sqrt(deltaX * deltaX + deltaY * deltaY) || 0.001;
	const slack = distance - (target.radius + circle.radius + GAP);
	if (slack > 0) {
		circle.x += (deltaX / distance) * slack * share;
		circle.y += (deltaY / distance) * slack * share;
	}
}

function compact(tags: MapTag[], anchors: Int32Array): void {
	const count = tags.length;
	const xPositions = Float64Array.from(tags, (tag) => tag.x);
	const yPositions = Float64Array.from(tags, (tag) => tag.y);
	const radii = Float64Array.from(tags, (tag) => tag.radius);
	const order = sweepOrder(count);
	for (let pass = 0; pass < COMPACT_PASSES + SETTLE_PASSES; pass++) {
		if (pass < COMPACT_PASSES) {
			const gravity = GRAVITY * (1 - pass / COMPACT_PASSES);
			for (let tagIndex = 0; tagIndex < count; tagIndex++) {
				xPositions[tagIndex] -= xPositions[tagIndex] * gravity;
				yPositions[tagIndex] -= yPositions[tagIndex] * gravity;
				const hub = anchors[tagIndex];
				if (hub === tagIndex) continue;
				const deltaX = xPositions[hub] - xPositions[tagIndex];
				const deltaY = yPositions[hub] - yPositions[tagIndex];
				const distance = Math.sqrt(deltaX * deltaX + deltaY * deltaY) || 0.001;
				const slack = distance - (radii[hub] + radii[tagIndex] + GAP);
				if (slack > 0) {
					xPositions[tagIndex] += (deltaX / distance) * slack * 0.05;
					yPositions[tagIndex] += (deltaY / distance) * slack * 0.05;
				}
			}
		}
		separateArrays(xPositions, yPositions, radii, order);
		if (pass < COMPACT_PASSES) separateArrays(xPositions, yPositions, radii, order);
	}
	tags.forEach((tag, tagIndex) => {
		tag.x = xPositions[tagIndex];
		tag.y = yPositions[tagIndex];
	});
}

function separateArrays(xPositions: Float64Array, yPositions: Float64Array, radii: Float64Array, order: Int32Array): void {
	const count = order.length;
	for (let position = 1; position < count; position++) {
		const index = order[position];
		const left = xPositions[index] - radii[index];
		let earlierPosition = position - 1;
		while (earlierPosition >= 0 && xPositions[order[earlierPosition]] - radii[order[earlierPosition]] > left) {
			order[earlierPosition + 1] = order[earlierPosition];
			earlierPosition--;
		}
		order[earlierPosition + 1] = index;
	}

	for (let firstPosition = 0; firstPosition < count; firstPosition++) {
		const firstIndex = order[firstPosition];
		const reach = xPositions[firstIndex] + radii[firstIndex] + GAP;
		for (let secondPosition = firstPosition + 1; secondPosition < count; secondPosition++) {
			const secondIndex = order[secondPosition];
			if (xPositions[secondIndex] - radii[secondIndex] > reach) break;
			let deltaX = xPositions[secondIndex] - xPositions[firstIndex];
			let deltaY = yPositions[secondIndex] - yPositions[firstIndex];
			const minimumDistance = radii[firstIndex] + radii[secondIndex] + GAP;
			let distanceSquared = deltaX * deltaX + deltaY * deltaY;
			if (distanceSquared >= minimumDistance * minimumDistance) continue;
			if (distanceSquared === 0) {
				deltaX = (secondPosition - firstPosition) * 0.001;
				deltaY = 0.001;
				distanceSquared = deltaX * deltaX + deltaY * deltaY;
			}
			const distance = Math.sqrt(distanceSquared);
			const push = (minimumDistance - distance) / distance;
			const share = radii[firstIndex] / (radii[firstIndex] + radii[secondIndex]);
			xPositions[firstIndex] -= deltaX * push * (1 - share);
			yPositions[firstIndex] -= deltaY * push * (1 - share);
			xPositions[secondIndex] += deltaX * push * share;
			yPositions[secondIndex] += deltaY * push * share;
		}
	}
}

function resolveOverlaps(tags: MapTag[], anchors: Int32Array): void {
	const size = 8;
	const grid = new Map<number, number[]>();
	const key = (cellX: number, cellY: number): number => cellX * 100003 + cellY;
	const cellsOf = (x: number, y: number, radius: number, visit: (key: number) => void): void => {
		for (let cellX = Math.floor((x - radius) / size); cellX <= Math.floor((x + radius) / size); cellX++) {
			for (let cellY = Math.floor((y - radius) / size); cellY <= Math.floor((y + radius) / size); cellY++) visit(key(cellX, cellY));
		}
	};
	const insert = (tagIndex: number): void => cellsOf(tags[tagIndex].x, tags[tagIndex].y, tags[tagIndex].radius, (cellKey) => (grid.get(cellKey) ?? grid.set(cellKey, []).get(cellKey)!).push(tagIndex));
	const remove = (tagIndex: number): void => cellsOf(tags[tagIndex].x, tags[tagIndex].y, tags[tagIndex].radius, (cellKey) => {
		const list = grid.get(cellKey)!;
		list.splice(list.indexOf(tagIndex), 1);
	});
	const blocker = (tagIndex: number, x: number, y: number, radius: number, tolerance: number): number => {
		let found = -1;
		cellsOf(x, y, radius + GAP, (cellKey) => {
			if (found >= 0) return;
			for (const otherIndex of grid.get(cellKey) ?? []) {
				if (otherIndex === tagIndex) continue;
				const other = tags[otherIndex];
				const reach = radius + other.radius + GAP - tolerance;
				if ((other.x - x) ** 2 + (other.y - y) ** 2 < reach * reach) {
					found = otherIndex;
					return;
				}
			}
		});
		return found;
	};

	tags.forEach((_, tagIndex) => insert(tagIndex));
	const bySize = tags.map((_, tagIndex) => tagIndex).sort((firstIndex, secondIndex) => tags[firstIndex].radius - tags[secondIndex].radius);
	for (const tagIndex of bySize) {
		const tag = tags[tagIndex];
		if (blocker(tagIndex, tag.x, tag.y, tag.radius, GAP + 0.05) < 0) continue;
		remove(tagIndex);
		const hub = tags[anchors[tagIndex]];
		const facing = hub === tag ? 0 : Math.atan2(hub.y - tag.y, hub.x - tag.x);
		let placed = false;
		for (let ring = 1; ring < 400 && !placed; ring++) {
			const distance = ring * Math.min(tag.radius, 2) * 0.5;
			const steps = Math.max(8, Math.ceil((Math.PI * 2 * distance) / Math.min(tag.radius, 2)));
			for (let step = 0; step < steps; step++) {
				const angle = facing + (step % 2 ? 1 : -1) * Math.ceil(step / 2) * ((Math.PI * 2) / steps);
				const x = tag.x + Math.cos(angle) * distance;
				const y = tag.y + Math.sin(angle) * distance;
				if (blocker(tagIndex, x, y, tag.radius, 0) < 0) {
					tag.x = x;
					tag.y = y;
					placed = true;
					break;
				}
			}
		}
		insert(tagIndex);
	}
}

function settle(tags: PackedCircle[], links: MapLink[], ticks: number, startAlpha: number): void {
	const velocityX = new Float64Array(tags.length);
	const velocityY = new Float64Array(tags.length);
	const strongest = links.reduce((strongestSoFar, link) => Math.max(strongestSoFar, link[2]), 0.0001);
	const decay = 1 - Math.pow(0.001, 1 / ticks);
	const order = sweepOrder(tags.length);
	let alpha = startAlpha;

	for (let tick = 0; tick < ticks; tick++) {
		alpha -= alpha * decay;

		for (const [fromIndex, toIndex, strength] of links) {
			const from = tags[fromIndex];
			const to = tags[toIndex];
			const deltaX = to.x + velocityX[toIndex] - from.x - velocityX[fromIndex];
			const deltaY = to.y + velocityY[toIndex] - from.y - velocityY[fromIndex];
			const distance = Math.sqrt(deltaX * deltaX + deltaY * deltaY) || 0.001;
			const pull = ((distance - (from.radius + to.radius + GAP * 2)) / distance) * alpha * 0.3 * Math.sqrt(strength / strongest);
			const share = (from.radius * from.radius) / (from.radius * from.radius + to.radius * to.radius);

			velocityX[toIndex] -= deltaX * pull * share;
			velocityY[toIndex] -= deltaY * pull * share;
			velocityX[fromIndex] += deltaX * pull * (1 - share);
			velocityY[fromIndex] += deltaY * pull * (1 - share);
		}

		for (let tagIndex = 0; tagIndex < tags.length; tagIndex++) {
			velocityX[tagIndex] -= (tags[tagIndex].x * 0.035 * alpha) / STRETCH;
			velocityY[tagIndex] -= tags[tagIndex].y * 0.035 * alpha * STRETCH;
			velocityX[tagIndex] *= 0.6;
			velocityY[tagIndex] *= 0.6;
			tags[tagIndex].x += velocityX[tagIndex];
			tags[tagIndex].y += velocityY[tagIndex];
		}

		separate(tags, GAP, 0.7, order);
	}

	for (let pass = 0; pass < 50; pass++) {
		separate(tags, GAP, 1, order);
	}
}

function separate(circles: PackedCircle[], gap: number, strength: number, order: Int32Array, fixed?: Uint8Array): void {
	for (let position = 1; position < order.length; position++) {
		const index = order[position];
		const left = circles[index].x - circles[index].radius;
		let earlierPosition = position - 1;
		while (earlierPosition >= 0 && circles[order[earlierPosition]].x - circles[order[earlierPosition]].radius > left) {
			order[earlierPosition + 1] = order[earlierPosition];
			earlierPosition--;
		}
		order[earlierPosition + 1] = index;
	}

	for (let firstPosition = 0; firstPosition < order.length; firstPosition++) {
		const firstCircle = circles[order[firstPosition]];
		const firstFixed = fixed?.[order[firstPosition]] === 1;

		for (let secondPosition = firstPosition + 1; secondPosition < order.length; secondPosition++) {
			const secondCircle = circles[order[secondPosition]];
			if (secondCircle.x - secondCircle.radius > firstCircle.x + firstCircle.radius + gap) break;
			const secondFixed = fixed?.[order[secondPosition]] === 1;
			if (firstFixed && secondFixed) continue;

			let deltaX = secondCircle.x - firstCircle.x;
			let deltaY = secondCircle.y - firstCircle.y;
			const minimumDistance = firstCircle.radius + secondCircle.radius + gap;
			let distanceSquared = deltaX * deltaX + deltaY * deltaY;

			if (distanceSquared >= minimumDistance * minimumDistance) continue;

			if (distanceSquared === 0) {
				deltaX = (secondPosition - firstPosition) * 0.001;
				deltaY = 0.001;
				distanceSquared = deltaX * deltaX + deltaY * deltaY;
			}

			const distance = Math.sqrt(distanceSquared);
			const push = ((minimumDistance - distance) / distance) * strength;
			const share = firstFixed ? 1 : secondFixed ? 0 : firstCircle.radius / (firstCircle.radius + secondCircle.radius);

			firstCircle.x -= deltaX * push * (1 - share);
			firstCircle.y -= deltaY * push * (1 - share);
			secondCircle.x += deltaX * push * share;
			secondCircle.y += deltaY * push * share;
		}
	}
}

function sweepOrder(count: number): Int32Array {
	return Int32Array.from({ length: count }, (_, index) => index);
}

function boundsOf(circles: PackedCircle[]): MapLayout['bounds'] {
	return circles.reduce(
		(bounds, circle) => ({
			minimumX: Math.min(bounds.minimumX, circle.x - circle.radius),
			minimumY: Math.min(bounds.minimumY, circle.y - circle.radius),
			maximumX: Math.max(bounds.maximumX, circle.x + circle.radius),
			maximumY: Math.max(bounds.maximumY, circle.y + circle.radius),
		}),
		{ minimumX: Infinity, minimumY: Infinity, maximumX: -Infinity, maximumY: -Infinity },
	);
}

export function fitLabel(name: string, radius: number, measure: TextMeasure = estimateWidth): MapLabel | null {
	const lines = name.length > 11 && name.includes(' ') ? balancedLines(name) : [name];
	const widest = Math.max(...lines.map((line) => measure(line)), 0.5);
	const byWidth = (radius * 1.5) / widest;
	const byHeight = (radius * (lines.length > 1 ? 0.58 : 0.42)) / lines.length;
	const fontSize = Math.min(byWidth, byHeight);

	return fontSize < radius * 0.13 ? null : { lines, fontSize };
}

function balancedLines(name: string): string[] {
	const words = name.split(' ');
	let best = [name];
	let bestLength = Infinity;

	for (let split = 1; split < words.length; split++) {
		const first = words.slice(0, split).join(' ');
		const second = words.slice(split).join(' ');
		const length = Math.max(first.length, second.length);

		if (length < bestLength) {
			best = [first, second];
			bestLength = length;
		}
	}

	return best;
}

export interface Point {
	x: number;
	y: number;
}

export interface CellShape {
	polygon: Point[];
	x: number;
	y: number;
	inner: number;
}

function polygonArea(polygon: Point[]): number {
	let area = 0;
	for (let index = 0, previousIndex = polygon.length - 1; index < polygon.length; previousIndex = index++) {
		area += (polygon[previousIndex].x + polygon[index].x) * (polygon[previousIndex].y - polygon[index].y);
	}
	return Math.abs(area) / 2;
}

function polygonCentroid(polygon: Point[]): Point {
	let area = 0;
	let x = 0;
	let y = 0;
	for (let index = 0, previousIndex = polygon.length - 1; index < polygon.length; previousIndex = index++) {
		const cross = polygon[previousIndex].x * polygon[index].y - polygon[index].x * polygon[previousIndex].y;
		area += cross;
		x += (polygon[previousIndex].x + polygon[index].x) * cross;
		y += (polygon[previousIndex].y + polygon[index].y) * cross;
	}
	return Math.abs(area) < 1e-12 ? { ...polygon[0] } : { x: x / (3 * area), y: y / (3 * area) };
}

function clipToHalfPlane(polygon: Point[], normalX: number, normalY: number, limit: number): Point[] {
	if (polygon.every((point) => normalX * point.x + normalY * point.y <= limit)) return polygon;
	const clipped: Point[] = [];
	for (let index = 0; index < polygon.length; index++) {
		const current = polygon[index];
		const next = polygon[(index + 1) % polygon.length];
		const currentDistance = normalX * current.x + normalY * current.y - limit;
		const nextDistance = normalX * next.x + normalY * next.y - limit;
		if (currentDistance <= 0) clipped.push(current);
		if (currentDistance <= 0 !== nextDistance <= 0) {
			const fraction = currentDistance / (currentDistance - nextDistance);
			clipped.push({ x: current.x + (next.x - current.x) * fraction, y: current.y + (next.y - current.y) * fraction });
		}
	}
	return clipped;
}

function powerCells(sites: Point[], weights: Float64Array, boundary: Point[]): Point[][] {
	return sites.map((site, siteIndex) => {
		let cell = boundary;
		for (let otherIndex = 0; otherIndex < sites.length && cell.length > 2; otherIndex++) {
			if (otherIndex === siteIndex) continue;
			const other = sites[otherIndex];
			cell = clipToHalfPlane(
				cell,
				2 * (other.x - site.x),
				2 * (other.y - site.y),
				other.x * other.x + other.y * other.y - site.x * site.x - site.y * site.y - weights[otherIndex] + weights[siteIndex],
			);
		}
		return cell;
	});
}

function distanceToEdges(polygon: Point[], point: Point): number {
	let nearest = Infinity;
	for (let index = 0; index < polygon.length; index++) {
		const start = polygon[index];
		const end = polygon[(index + 1) % polygon.length];
		const length = Math.hypot(end.x - start.x, end.y - start.y) || 1e-9;
		nearest = Math.min(nearest, Math.abs((point.x - start.x) * (end.y - start.y) - (point.y - start.y) * (end.x - start.x)) / length);
	}
	return nearest;
}

const UNIT_CIRCLE: Point[] = Array.from({ length: 96 }, (_, pointIndex) => ({
	x: Math.cos((pointIndex / 96) * Math.PI * 2),
	y: Math.sin((pointIndex / 96) * Math.PI * 2),
}));

export function cellsIn(values: number[], boundary: Point[] = UNIT_CIRCLE): CellShape[] {
	const centre = polygonCentroid(boundary);
	if (values.length <= 1) {
		return values.length ? [{ polygon: boundary, x: centre.x, y: centre.y, inner: distanceToEdges(boundary, centre) }] : [];
	}

	const count = values.length;
	const boundaryArea = polygonArea(boundary);
	const scale = boundaryArea / Math.PI;
	const reach = distanceToEdges(boundary, centre) * 0.85;
	const total = values.reduce((sum, value) => sum + Math.max(value, 1e-9), 0);
	const targets = values.map((value) => (Math.max(value, 1e-9) / total) * boundaryArea);
	const sites: Point[] = values.map((_, index) => {
		const radius = reach * Math.sqrt((index + 0.5) / count);
		return { x: centre.x + radius * Math.cos(index * GOLDEN_ANGLE), y: centre.y + radius * Math.sin(index * GOLDEN_ANGLE) };
	});
	const weights = new Float64Array(count).fill(1e-4 * scale);
	let cells = powerCells(sites, weights, boundary);

	for (let round = 0; round < 120; round++) {
		const areas = cells.map((cell) => (cell.length > 2 ? polygonArea(cell) : 0));
		const error = areas.reduce((sum, area, index) => sum + Math.abs(area - targets[index]), 0) / (2 * boundaryArea);
		if (error < 0.01) break;

		for (let siteIndex = 0; siteIndex < count; siteIndex++) {
			if (cells[siteIndex].length > 2) {
				const centroid = polygonCentroid(cells[siteIndex]);
				sites[siteIndex].x = centroid.x;
				sites[siteIndex].y = centroid.y;
			}
			const ratio = areas[siteIndex] > 0 ? targets[siteIndex] / areas[siteIndex] : 2;
			weights[siteIndex] = Math.max(weights[siteIndex] * Math.min(Math.max(ratio, 0.5), 2), 1e-7 * scale);
		}
		for (let siteIndex = 0; siteIndex < count; siteIndex++) {
			let nearest = Infinity;
			for (let otherIndex = 0; otherIndex < count; otherIndex++) {
				if (otherIndex !== siteIndex) nearest = Math.min(nearest, (sites[siteIndex].x - sites[otherIndex].x) ** 2 + (sites[siteIndex].y - sites[otherIndex].y) ** 2);
			}
			weights[siteIndex] = Math.min(weights[siteIndex], nearest);
		}
		cells = powerCells(sites, weights, boundary);
	}

	return cells.map((polygon) => {
		if (polygon.length < 3) return { polygon: [], x: 0, y: 0, inner: 0 };
		const centroid = polygonCentroid(polygon);
		return { polygon, x: centroid.x, y: centroid.y, inner: distanceToEdges(polygon, centroid) };
	});
}

export function insidePolygon(polygon: Point[], x: number, y: number): boolean {
	let inside = false;
	for (let index = 0, previousIndex = polygon.length - 1; index < polygon.length; previousIndex = index++) {
		const current = polygon[index];
		const previous = polygon[previousIndex];
		if (current.y > y !== previous.y > y && x < ((previous.x - current.x) * (y - current.y)) / (previous.y - current.y) + current.x) inside = !inside;
	}
	return inside;
}

export interface ZoomView {
	x: number;
	y: number;
	width: number;
}

export function interpolateZoom(from: ZoomView, to: ZoomView): { at: (progress: number) => ZoomView; duration: number } {
	const curvature = Math.SQRT2;
	const deltaX = to.x - from.x;
	const deltaY = to.y - from.y;
	const distanceSquared = deltaX * deltaX + deltaY * deltaY;

	if (distanceSquared < 1e-12) {
		const pathLength = Math.log(to.width / from.width) / curvature;

		return {
			at: (progress) => ({ x: from.x + progress * deltaX, y: from.y + progress * deltaY, width: from.width * Math.exp(curvature * progress * pathLength) }),
			duration: Math.abs(pathLength) * 1000,
		};
	}

	const distance = Math.sqrt(distanceSquared);
	const startCoefficient = (to.width * to.width - from.width * from.width + 4 * distanceSquared) / (2 * from.width * 2 * distance);
	const endCoefficient = (to.width * to.width - from.width * from.width - 4 * distanceSquared) / (2 * to.width * 2 * distance);
	const startParameter = Math.log(Math.sqrt(startCoefficient * startCoefficient + 1) - startCoefficient);
	const endParameter = Math.log(Math.sqrt(endCoefficient * endCoefficient + 1) - endCoefficient);
	const pathLength = (endParameter - startParameter) / curvature;

	return {
		at: (progress) => {
			const step = progress * pathLength;
			const startHyperbolicCosine = Math.cosh(startParameter);
			const travelled = (from.width / (2 * distance)) * (startHyperbolicCosine * Math.tanh(curvature * step + startParameter) - Math.sinh(startParameter));

			return { x: from.x + travelled * deltaX, y: from.y + travelled * deltaY, width: (from.width * startHyperbolicCosine) / Math.cosh(curvature * step + startParameter) };
		},
		duration: Math.abs(pathLength) * 1000,
	};
}

export function tagSlug(name: string): string {
	return name
		.trim()
		.toLowerCase()
		.replace(/[^\p{L}\p{Nd}]+/gu, '-')
		.replace(/^-+|-+$/g, '');
}
