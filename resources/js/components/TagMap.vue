<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, toRaw, watch } from 'vue';
import { show as tagShow } from '@/actions/App/Http/Controllers/TagController';
import { formatNumber, formatPluginInstalls, isNewPlugin } from '@/utils/formatting';
import { cellsIn, estimateWidth, fitLabel, insidePolygon, interpolateZoom, layoutTags } from '@/utils/tagMap';
import type { CellShape, MapLabel, MapLayout, MapLink, MapPlugin, MapTag, MapTagInput, Point, SizeMetric, TextMeasure, ZoomView } from '@/utils/tagMap';
import type { LayoutRequest, SettledLayout } from '@/utils/tagMapLayout.worker';

const props = defineProps<{
	nodes: MapTagInput[];
	links: MapLink[];
	metric: SizeMetric;
	focused: string | null;
	plugins: MapPlugin[] | null;
	highlighted: string | null;
	linked: string | null;
	insets: { top: number; right: number; bottom: number };
}>();

const page = usePage();

const emit = defineEmits<{
	select: [slug: string];
	selectPlugin: [name: string, byMouse: boolean];
	more: [firstName: string];
	clear: [];
	hoverTag: [slug: string | null];
}>();

const MINIMUM_ZOOM = 0.7;
const MAXIMUM_ZOOM = 45;
const HOME_MINIMUM_ZOOM_SCALE = 1;
const HOME_ZOOM = 1.3;
const PHONE_WIDTH_PIXELS = 640;
const TAP_TOLERANCE_PIXELS = 16;
const DRAG_THRESHOLD_PIXELS = 6;
const MINIMUM_LABEL_PIXELS = 8;
const MAXIMUM_LABEL_PIXELS = 40;
const MAXIMUM_CELL_LABEL_PIXELS = 44;
const SHORT_WIDTH = 1.6;
const SHORT_MINIMUM_RADIUS = 1.5;
const MINIMUM_SHORT_CHARACTERS = 3;
const SPRITE_CELLS = [8, 16, 32, 64, 128];
const DIM_STEPS = 8;
const MAXIMUM_RELATED = 8;
const LISTED_TAGS = 180;
const FULL_TURN = Math.PI * 2;
const CELL_MINIMUM_SHARE = 0.003;
const MAXIMUM_CELLS = 60;
const CELL_FILL = 0.97;
const MEMBRANE = 'rgb(27, 20, 17)';

type Tone = readonly number[];
const TONE = {
	base: [78, 46, 30, 44, 27, 19, 255, 120, 60, 0.14, 1, 243, 244, 246],
	quiet: [52, 34, 25, 36, 24, 18, 255, 120, 60, 0.06, 1, 243, 244, 246],
	dim: [42, 39, 37, 31, 29, 28, 255, 255, 255, 0.04, 1, 120, 120, 120],
	related: [120, 62, 32, 66, 35, 20, 255, 108, 33, 0.7, 1.5, 255, 255, 255],
	active: [166, 80, 36, 94, 44, 21, 255, 140, 80, 1, 2, 255, 255, 255],
	focus: [162, 84, 42, 85, 41, 26, 255, 108, 33, 1, 2.5, 255, 255, 255],
	plugin: [162, 84, 42, 85, 41, 26, 255, 170, 120, 0.22, 1, 255, 241, 232],
	pluginActive: [220, 116, 58, 132, 62, 30, 255, 205, 170, 0.9, 1.5, 255, 255, 255],
	rest: [74, 59, 52, 42, 34, 30, 255, 255, 255, 0.1, 1, 214, 211, 209],
	restActive: [104, 84, 74, 62, 50, 44, 255, 255, 255, 0.5, 1.5, 255, 255, 255],
} satisfies Record<string, Tone>;

const SPRITE_ROWS = SPRITE_CELLS.map((_, level) => SPRITE_CELLS.slice(0, level).reduce((top, cell) => top + cell, 0));

interface ShortName {
	characters: string[] | null;
	widths: Float32Array | null;
	shortLength: number;
	shortText: string;
}

const UNMEASURED: ShortName = { characters: null, widths: null, shortLength: -1, shortText: '' };

interface Bubble extends ShortName {
	tag: MapTag;
	x: number;
	y: number;
	radius: number;
	fromX: number;
	fromY: number;
	fromRadius: number;
	active: number;
	related: number;
	dim: number;
	focus: number;
	linked: number;
}

interface BloomCell extends CellShape, ShortName {
	name: string;
	label: string;
	installs: number;
	rest: MapPlugin[];
	text: MapLabel | null;
	delay: number;
}

interface CellLevel {
	source: BloomCell | null;
	cells: BloomCell[];
	start: number;
	leaving: number | null;
}

interface Bloom {
	slug: string;
	levels: CellLevel[];
	leaving: number | null;
}

interface PendingLabel {
	lines: string[];
	x: number;
	y: number;
	fontSize: number;
	fill: string;
}

const root = ref<HTMLElement | null>(null);
const canvas = ref<HTMLCanvasElement | null>(null);
const ready = ref(false);
const hovered = ref<{ kind: 'tag' | 'plugin' | 'rest'; id: string } | null>(null);
const keyboardFocus = ref<string | null>(null);
const tooltip = ref<{ x: number; y: number } | null>(null);

let context: CanvasRenderingContext2D | null = null;
let width = 0;
let height = 0;
let pixelRatio = 1;
let camera: ZoomView = { x: 0, y: 0, width: 1000 };
let portrait = false;
let reducedMotion = false;
let measure: TextMeasure = estimateWidth;
let ellipsisWidth = estimateWidth('…');
let bubbles: Bubble[] = [];
let bySlug = new Map<string, Bubble>();
let linkedBubbles: Bubble[] = [];
let bounds = { minimumX: -500, minimumY: -300, maximumX: 500, maximumY: 300 };
let smallestRadius = 1;
let blooms: Bloom[] = [];
let sprites: HTMLCanvasElement | null = null;
let entranceStart = 0;
let morphStart = -Infinity;
let linkStart = 0;
let linkOwner: string | null = null;
let flight: { at: (fraction: number) => ZoomView; start: number; duration: number } | null = null;
let bloomWaiting = false;
let wholeMap = false;
let peeking = false;
let peekTimer: ReturnType<typeof setTimeout> | undefined;
let frameId = 0;
let lastFrame = 0;
let resizeObserver: ResizeObserver | null = null;
let homeCentre: { x: number; y: number } | null = null;
const layouts = new Map<SizeMetric, Promise<MapLayout>>();
let shownLayout: MapLayout | null = null;
let measured: Promise<void> = Promise.resolve();
let layoutWorker: Worker | null | undefined;
let nextRequest = 0;
const waitingLayouts = new Map<number, (settled: SettledLayout | null) => void>();

let adjacency: number[][] = [];

function buildAdjacency(): void {
	const linked: Array<Array<[number, number]>> = props.nodes.map(() => []);
	for (const [fromIndex, toIndex, strength] of props.links) {
		linked[fromIndex]?.push([toIndex, strength]);
		linked[toIndex]?.push([fromIndex, strength]);
	}
	adjacency = linked.map((neighbours) =>
		neighbours
			.sort((firstNeighbour, secondNeighbour) => secondNeighbour[1] - firstNeighbour[1])
			.slice(0, MAXIMUM_RELATED)
			.map(([index]) => index),
	);
}

const listedNodes = computed(() => props.nodes.slice(0, LISTED_TAGS));

const activeSlug = computed(() => {
	if (props.focused) return props.focused;
	if (hovered.value?.kind === 'tag') return hovered.value.id;
	return keyboardFocus.value;
});

const pluginByName = computed(() => new Map((props.plugins ?? []).map((plugin) => [plugin.name, plugin])));

const tooltipContent = computed(() => {
	const target = hovered.value;
	if (!target) return null;
	if (target.kind === 'plugin') {
		const plugin = pluginByName.value.get(target.id);
		if (!plugin) return null;
		const installs = formatPluginInstalls(plugin.source, page.props.serverTime);
		return { value: isNewPlugin(plugin.source, page.props.serverTime) ? installs : `${installs} installs`, name: plugin.label, isTag: false };
	}
	if (target.kind === 'rest') {
		const rest = liveLevels(activeBloom())
			.flatMap((level) => level.cells)
			.find((cell) => cell.name === '' && cell.rest[0]?.name === target.id);
		return rest ? { value: `${formatNumber(rest.installs)} installs`, name: `${formatNumber(rest.rest.length)} more plugins`, isTag: false } : null;
	}
	const tag = bySlug.get(target.id)?.tag;
	if (!tag) return null;
	const plugins = `${formatNumber(tag.plugin_count)} ${tag.plugin_count === 1 ? 'plugin' : 'plugins'}`;
	return { value: `${plugins} · ${formatNumber(tag.total_installs)} installs`, name: tag.name, isTag: true };
});

const tooltipStyle = computed(() => {
	if (!tooltip.value) return {};
	const flip = tooltip.value.x > width - 240;
	return {
		left: `${tooltip.value.x}px`,
		top: `${tooltip.value.y}px`,
		transform: flip ? 'translate(calc(-100% - 14px), 14px)' : 'translate(14px, 14px)',
	};
});

function startWorker(): Worker | null {
	if (layoutWorker !== undefined) return layoutWorker;
	const failed = (): void => {
		layoutWorker?.terminate();
		layoutWorker = null;
		waitingLayouts.forEach((resolve) => resolve(null));
		waitingLayouts.clear();
	};
	try {
		layoutWorker = new Worker(new URL('../utils/tagMapLayout.worker.ts', import.meta.url), { type: 'module' });
		layoutWorker.onmessage = (event: MessageEvent<SettledLayout>) => {
			waitingLayouts.get(event.data.id)?.(event.data);
			waitingLayouts.delete(event.data.id);
		};
		layoutWorker.onerror = failed;
		const layoutRequest: LayoutRequest = { nodes: toRaw(props.nodes), links: toRaw(props.links) };
		layoutWorker.postMessage(layoutRequest);
	} catch {
		failed();
	}
	return layoutWorker ?? null;
}

function settleInWorker(metric: SizeMetric): Promise<SettledLayout | null> {
	const worker = startWorker();
	if (!worker) return Promise.resolve(null);
	const id = nextRequest++;
	return new Promise((resolve) => {
		waitingLayouts.set(id, resolve);
		const request: LayoutRequest = { id, metric };
		worker.postMessage(request);
	});
}

function layoutFor(metric: SizeMetric): Promise<MapLayout> {
	let layout = layouts.get(metric);
	if (!layout) {
		layout = Promise.all([settleInWorker(metric), measured]).then(async ([settled]) => {
			if (!settled) {
				const from = metric === 'plugin_count' ? undefined : await layoutFor('plugin_count');
				return layoutTags(props.nodes, props.links, metric, { from, measure });
			}
			const { positions, bounds } = settled;
			const tags = props.nodes.map((node, index): MapTag => {
				const radius = positions[index * 3 + 2];
				return { ...node, index, x: positions[index * 3], y: positions[index * 3 + 1], radius, label: fitLabel(node.name, radius, measure) };
			});
			return { tags, bounds };
		});
		layouts.set(metric, layout);
	}
	return layout;
}

function applyLayout(layout: MapLayout, animate: boolean): void {
	shownLayout = layout;
	const oriented = layout.tags.map((tag) => (portrait ? { ...tag, x: tag.y, y: tag.x } : tag));
	const { minimumX, minimumY, maximumX, maximumY } = layout.bounds;
	bounds = portrait ? { minimumX: minimumY, minimumY: minimumX, maximumX: maximumY, maximumY: maximumX } : { minimumX, minimumY, maximumX, maximumY };
	smallestRadius = oriented.reduce((smallest, tag) => Math.min(smallest, tag.radius), Infinity);

	if (bubbles.length !== oriented.length) {
		bubbles = oriented.map((tag) => ({
			tag,
			x: tag.x,
			y: tag.y,
			radius: tag.radius,
			fromX: tag.x,
			fromY: tag.y,
			fromRadius: tag.radius,
			active: 0,
			related: 0,
			dim: 0,
			focus: 0,
			linked: 0,
			...UNMEASURED,
		}));
	} else {
		bubbles.forEach((bubble, index) => {
			bubble.fromX = bubble.x;
			bubble.fromY = bubble.y;
			bubble.fromRadius = bubble.radius;
			bubble.tag = oriented[index];
			if (!animate) {
				bubble.x = bubble.tag.x;
				bubble.y = bubble.tag.y;
				bubble.radius = bubble.tag.radius;
			}
		});
	}
	bySlug = new Map(bubbles.map((bubble) => [bubble.tag.slug, bubble]));
	morphStart = animate && !reducedMotion ? performance.now() : -Infinity;
}

function pixelsPerUnit(view: ZoomView = camera): number {
	return width / view.width;
}

function viewCentredOn(x: number, y: number, zoomScale: number): ZoomView {
	const regionCentreX = (width - props.insets.right) / 2;
	const regionCentreY = props.insets.top + (height - props.insets.top - props.insets.bottom) / 2;
	return { x: x + (width / 2 - regionCentreX) / zoomScale, y: y + (height / 2 - regionCentreY) / zoomScale, width: width / zoomScale };
}

function fitZoomScale(): number {
	const regionWidth = width - props.insets.right;
	const regionHeight = height - props.insets.top - props.insets.bottom;
	return Math.min(regionWidth / ((bounds.maximumX - bounds.minimumX) * 1.04), regionHeight / ((bounds.maximumY - bounds.minimumY) * 1.04));
}

function fitView(): ZoomView {
	return viewCentredOn((bounds.minimumX + bounds.maximumX) / 2, (bounds.minimumY + bounds.maximumY) / 2, fitZoomScale());
}

function homeView(): ZoomView {
	if (wholeMap) return fitView();
	const centre = homeCentre ?? { x: (bounds.minimumX + bounds.maximumX) / 2, y: (bounds.minimumY + bounds.maximumY) / 2 };
	const zoomScale = Math.max(fitZoomScale() * HOME_ZOOM, width < PHONE_WIDTH_PIXELS ? HOME_MINIMUM_ZOOM_SCALE : 0);
	return clampView(viewCentredOn(centre.x, centre.y, zoomScale));
}

function focusZoomScale(radius: number): number {
	const regionWidth = width - props.insets.right;
	const regionHeight = height - props.insets.top - props.insets.bottom;
	return (Math.min(regionWidth, regionHeight) * 0.88) / (2 * radius);
}

function focusView(tag: MapTag): ZoomView {
	return viewCentredOn(tag.x, tag.y, focusZoomScale(tag.radius));
}

function cellView(bubble: Bubble, cell: BloomCell): ZoomView {
	const radius = bubble.radius * CELL_FILL;
	const xPositions = cell.polygon.map((point) => bubble.x + point.x * radius);
	const yPositions = cell.polygon.map((point) => bubble.y + point.y * radius);
	const [minimumX, maximumX, minimumY, maximumY] = [Math.min(...xPositions), Math.max(...xPositions), Math.min(...yPositions), Math.max(...yPositions)];
	const regionWidth = width - props.insets.right;
	const regionHeight = height - props.insets.top - props.insets.bottom;
	const zoomScale = Math.min(regionWidth / ((maximumX - minimumX) * 1.15), regionHeight / ((maximumY - minimumY) * 1.15));
	return viewCentredOn((minimumX + maximumX) / 2, (minimumY + maximumY) / 2, zoomScale);
}

function pairView(focus: Bubble, partner: Bubble): ZoomView | null {
	const minimumX = Math.min(focus.x - focus.radius, partner.x - partner.radius);
	const maximumX = Math.max(focus.x + focus.radius, partner.x + partner.radius);
	const minimumY = Math.min(focus.y - focus.radius, partner.y - partner.radius);
	const maximumY = Math.max(focus.y + focus.radius, partner.y + partner.radius);
	const regionWidth = width - props.insets.right;
	const regionHeight = height - props.insets.top - props.insets.bottom;
	const zoomScale = Math.min(regionWidth / ((maximumX - minimumX) * 1.15), regionHeight / ((maximumY - minimumY) * 1.15));
	return zoomScale >= focusZoomScale(focus.radius) ? null : viewCentredOn((minimumX + maximumX) / 2, (minimumY + maximumY) / 2, zoomScale);
}

function peekAtLinked(): void {
	clearTimeout(peekTimer);
	peekTimer = setTimeout(() => {
		if (!ready.value) return;
		const focus = props.focused ? bySlug.get(props.focused) : undefined;
		const partner = props.linked ? bySlug.get(props.linked) : undefined;
		const view = focus && partner ? pairView(focus, partner) : null;
		if (view) {
			peeking = true;
			flyTo(view);
		} else if (peeking) {
			peeking = false;
			flyTo(targetView());
		}
	}, 160);
}

function targetView(): ZoomView {
	const focus = props.focused ? bySlug.get(props.focused) : undefined;
	if (!focus) return homeView();
	const opened = liveLevels(activeBloom()).at(-1)?.source;
	return opened ? cellView(focus, opened) : focusView(focus.tag);
}

function clampView(view: ZoomView): ZoomView {
	const base = fitZoomScale();
	const deepest = props.focused && bySlug.has(props.focused) ? width / targetView().width : 0;
	const zoomScale = Math.min(Math.max(width / view.width, base * MINIMUM_ZOOM), Math.max(base * MAXIMUM_ZOOM, focusZoomScale(smallestRadius), deepest));
	return {
		x: Math.min(Math.max(view.x, bounds.minimumX), bounds.maximumX),
		y: Math.min(Math.max(view.y, bounds.minimumY), bounds.maximumY),
		width: width / zoomScale,
	};
}

function setCamera(view: ZoomView): void {
	camera = view;
	invalidate();
}

function flyTo(target: ZoomView): void {
	if (reducedMotion) {
		endFlight();
		setCamera(target);
		return;
	}
	const path = interpolateZoom(camera, target);
	flight = { at: path.at, start: performance.now(), duration: Math.min(Math.max(path.duration * 0.85, 420), 1300) };
	invalidate();
}

function endFlight(): void {
	flight = null;
	if (bloomWaiting) {
		bloomWaiting = false;
		synchroniseBloom();
	}
	buildLevels();
}

function easeInOutCubic(fraction: number): number {
	return fraction < 0.5 ? 4 * fraction * fraction * fraction : 1 - Math.pow(-2 * fraction + 2, 3) / 2;
}

function easeOutBack(fraction: number): number {
	const overshoot = 1.3;
	const fromEnd = fraction - 1;
	return 1 + (overshoot + 1) * fromEnd * fromEnd * fromEnd + overshoot * fromEnd * fromEnd;
}

function progress(elapsed: number, duration: number): number {
	return Math.min(Math.max(elapsed / duration, 0), 1);
}

function invalidate(): void {
	if (!frameId && context) frameId = requestAnimationFrame(frame);
}

function frame(now: number): void {
	frameId = 0;
	const frameDuration = lastFrame ? Math.min(now - lastFrame, 64) : 16;
	lastFrame = now;
	let animating = false;

	if (flight) {
		const flightProgress = progress(now - flight.start, flight.duration);
		camera = flight.at(easeInOutCubic(flightProgress));
		if (flightProgress < 1) {
			animating = true;
		} else {
			endFlight();
		}
	}

	animating = updateBubbles(now, frameDuration) || animating;
	animating = draw(now) || animating;

	if (animating) {
		invalidate();
	} else {
		lastFrame = 0;
	}
}

function linkedSlug(active: Bubble | undefined): string | null {
	if (props.linked) return props.linked;
	const target = hovered.value;
	if (!active || target?.kind !== 'tag' || target.id === active.tag.slug) return null;
	const other = bySlug.get(target.id);
	return other && adjacency[active.tag.index]?.includes(other.tag.index) ? target.id : null;
}

function updateBubbles(now: number, frameDuration: number): boolean {
	const morph = easeInOutCubic(progress(now - morphStart, 900));
	let animating = morph < 1;

	const active = activeSlug.value ? bySlug.get(activeSlug.value) : undefined;
	const related = new Set(active ? (adjacency[active.tag.index] ?? []) : []);
	const focused = props.focused;
	const linked = linkedSlug(active);
	linkedBubbles = [];
	const ease = reducedMotion ? 1 : 1 - Math.exp(-frameDuration / 90);
	const approach = (value: number, target: number): number => {
		if (value === target) return value;
		const next = value + (target - value) * ease;
		if (Math.abs(target - next) <= 0.002) return target;
		animating = true;
		return next;
	};

	for (const bubble of bubbles) {
		bubble.x = bubble.fromX + (bubble.tag.x - bubble.fromX) * morph;
		bubble.y = bubble.fromY + (bubble.tag.y - bubble.fromY) * morph;
		bubble.radius = bubble.fromRadius + (bubble.tag.radius - bubble.fromRadius) * morph;

		const isActive = bubble === active;
		const isLinked = active !== undefined && !isActive && bubble.tag.slug === linked;
		const isRelated = related.has(bubble.tag.index) || isLinked;
		bubble.active = approach(bubble.active, isActive ? 1 : 0);
		bubble.related = approach(bubble.related, isRelated ? 1 : 0);
		bubble.dim = approach(bubble.dim, active && !isActive && !isRelated ? 1 : 0);
		bubble.focus = approach(bubble.focus, bubble.tag.slug === focused ? 1 : 0);
		bubble.linked = approach(bubble.linked, isLinked ? 1 : 0);
		if (bubble.linked > 0) linkedBubbles.push(bubble);
	}

	return animating;
}

const tone = new Float64Array(14);

function mixTone(bubble: { active: number; related: number; dim: number; focus: number }, base: Tone, highlight: Tone): Float64Array {
	tone.set(base);
	const blend = (target: Tone, amount: number): void => {
		if (amount <= 0.001) return;
		for (let channel = 0; channel < 14; channel++) tone[channel] += (target[channel] - tone[channel]) * amount;
	};
	blend(TONE.dim, bubble.dim);
	blend(TONE.related, bubble.related);
	blend(highlight, bubble.active);
	blend(TONE.focus, bubble.focus);
	return tone;
}

function cssColor(sourceTone: Float64Array | Tone, offset: number, alpha = 1): string {
	return `rgba(${Math.round(sourceTone[offset])}, ${Math.round(sourceTone[offset + 1])}, ${Math.round(sourceTone[offset + 2])}, ${alpha})`;
}

function paintCircle(canvasContext: CanvasRenderingContext2D, x: number, y: number, radius: number, bubbleTone: Float64Array | Tone, halo: number): void {
	if (halo > 0.02) {
		canvasContext.beginPath();
		canvasContext.arc(x, y, radius + 4, 0, FULL_TURN);
		canvasContext.lineWidth = 6;
		canvasContext.strokeStyle = `rgba(255, 108, 33, ${0.2 * halo})`;
		canvasContext.stroke();
	}

	canvasContext.beginPath();
	canvasContext.arc(x, y, radius, 0, FULL_TURN);
	if (radius < 4) {
		canvasContext.fillStyle = cssColor(bubbleTone, 0);
	} else {
		const gradient = canvasContext.createRadialGradient(x - radius * 0.35, y - radius * 0.4, radius * 0.08, x, y, radius);
		gradient.addColorStop(0, cssColor(bubbleTone, 0));
		gradient.addColorStop(1, cssColor(bubbleTone, 3));
		canvasContext.fillStyle = gradient;
	}
	canvasContext.fill();

	if (bubbleTone[9] > 0.01 && radius > 3) {
		canvasContext.lineWidth = bubbleTone[10];
		canvasContext.strokeStyle = cssColor(bubbleTone, 6, bubbleTone[9]);
		canvasContext.stroke();
	}
}

function buildSprites(): HTMLCanvasElement | null {
	const atlas = document.createElement('canvas');
	const variants = 2 * (DIM_STEPS + 1);
	atlas.width = variants * SPRITE_CELLS[SPRITE_CELLS.length - 1];
	atlas.height = SPRITE_CELLS.reduce((sum, cell) => sum + cell, 0);
	const canvasContext = atlas.getContext('2d');
	if (!canvasContext) return null;

	SPRITE_CELLS.forEach((cell, level) => {
		for (let variant = 0; variant < variants; variant++) {
			const named = variant > DIM_STEPS;
			const dim = (variant % (DIM_STEPS + 1)) / DIM_STEPS;
			const spriteTone = mixTone({ active: 0, related: 0, dim, focus: 0 }, named ? TONE.base : TONE.quiet, TONE.active);
			const x = variant * cell + cell / 2;
			const y = SPRITE_ROWS[level] + cell / 2;
			if (cell <= 16) {
				canvasContext.beginPath();
				canvasContext.arc(x, y, cell / 2 - 1, 0, FULL_TURN);
				canvasContext.fillStyle = cssColor(spriteTone, 0);
				canvasContext.fill();
			} else {
				paintCircle(canvasContext, x, y, cell / 2 - 1, spriteTone, 0);
			}
		}
	});
	return atlas;
}

function paintSprite(canvasContext: CanvasRenderingContext2D, named: boolean, dim: number, x: number, y: number, radius: number): boolean {
	if (!sprites) return false;
	const diameter = 2 * radius * pixelRatio;
	const level = SPRITE_CELLS.findIndex((cell) => cell >= diameter);
	if (level < 0) return false;
	const cell = SPRITE_CELLS[level];
	const variant = (named ? DIM_STEPS + 1 : 0) + Math.round(dim * DIM_STEPS);
	const size = (cell / (cell / 2 - 1)) * radius;
	canvasContext.drawImage(sprites, variant * cell, SPRITE_ROWS[level], cell, cell, x - size / 2, y - size / 2, size, size);
	return true;
}

function shortName(target: ShortName, name: string, radius: number): string | null {
	if (radius < MINIMUM_LABEL_PIXELS * SHORT_MINIMUM_RADIUS) return null;
	if (!target.characters || !target.widths) {
		const characters = Array.from(name);
		const widths = new Float32Array(characters.length + 1);
		characters.forEach((character, index) => (widths[index + 1] = widths[index] + measure(character) * 1.04));
		target.characters = characters;
		target.widths = widths;
	}
	const { characters, widths } = target;
	const room = (radius * SHORT_WIDTH) / MINIMUM_LABEL_PIXELS;
	if (widths[characters.length] <= room) return name;

	const limit = room - ellipsisWidth;
	let low = 0;
	let high = characters.length;
	while (low < high) {
		const middle = (low + high + 1) >> 1;
		if (widths[middle] <= limit) {
			low = middle;
		} else {
			high = middle - 1;
		}
	}
	if (low < MINIMUM_SHORT_CHARACTERS) return null;
	if (target.shortLength !== low) {
		target.shortLength = low;
		target.shortText = `${characters.slice(0, low).join('').trimEnd()}…`;
	}
	return target.shortText;
}

let currentFont = '';

function setFont(canvasContext: CanvasRenderingContext2D, fontSize: number): void {
	const font = `${fontSize > 22 ? 600 : 500} ${fontSize.toFixed(1)}px Poppins, ui-sans-serif, sans-serif`;
	if (font !== currentFont) {
		canvasContext.font = font;
		currentFont = font;
	}
}

function paintLines(canvasContext: CanvasRenderingContext2D, lines: string[], x: number, y: number, fontSize: number, fill: string): void {
	setFont(canvasContext, fontSize);
	canvasContext.fillStyle = fill;
	lines.forEach((line, index) => {
		canvasContext.fillText(line, x, y + (index - (lines.length - 1) / 2) * fontSize * 1.08);
	});
}

function paintLabel(
	canvasContext: CanvasRenderingContext2D,
	label: MapLabel,
	x: number,
	y: number,
	pixelsPerWorld: number,
	labelTone: Float64Array | Tone,
	alpha: number,
	capAt: number,
): void {
	const fontSize = Math.min(label.fontSize * pixelsPerWorld, capAt);
	if (alpha <= 0.01 || fontSize < MINIMUM_LABEL_PIXELS) return;
	paintLines(canvasContext, label.lines, x, y, fontSize, cssColor(labelTone, 11, alpha));
}

function traceRounded(canvasContext: CanvasRenderingContext2D, points: Point[], corner: number): void {
	const count = points.length;
	const last = points[count - 1];
	canvasContext.moveTo((last.x + points[0].x) / 2, (last.y + points[0].y) / 2);
	for (let pointIndex = 0; pointIndex < count; pointIndex++) {
		const point = points[pointIndex];
		const next = points[(pointIndex + 1) % count];
		const previous = points[(pointIndex + count - 1) % count];
		const toPrevious = Math.hypot(previous.x - point.x, previous.y - point.y);
		const toNext = Math.hypot(next.x - point.x, next.y - point.y);
		if (toPrevious < 1e-6 || toNext < 1e-6) {
			canvasContext.lineTo(point.x, point.y);
			continue;
		}
		const cosine = ((previous.x - point.x) * (next.x - point.x) + (previous.y - point.y) * (next.y - point.y)) / (toPrevious * toNext);
		const halfAngle = Math.acos(Math.min(Math.max(cosine, -1), 1)) / 2;
		canvasContext.arcTo(point.x, point.y, next.x, next.y, Math.min(corner, (Math.tan(halfAngle) * Math.min(toPrevious, toNext)) / 2));
	}
	canvasContext.closePath();
}

function paintCell(canvasContext: CanvasRenderingContext2D, points: Point[], x: number, y: number, inner: number, cellTone: Tone): void {
	canvasContext.beginPath();
	traceRounded(canvasContext, points, Math.min(inner * 0.45, 16));
	const reach = inner * 2 + 2;
	const gradient = canvasContext.createRadialGradient(x - inner * 0.3, y - inner * 0.35, inner * 0.05, x, y, reach);
	gradient.addColorStop(0, cssColor(cellTone, 0));
	gradient.addColorStop(1, cssColor(cellTone, 3));
	canvasContext.fillStyle = gradient;
	canvasContext.fill();
	canvasContext.lineWidth = 2.5;
	canvasContext.strokeStyle = MEMBRANE;
	canvasContext.stroke();
	canvasContext.lineWidth = cellTone[10];
	canvasContext.strokeStyle = cssColor(cellTone, 6, cellTone[9]);
	canvasContext.stroke();
}

function draw(now: number): boolean {
	const canvasContext = context;
	if (!canvasContext) return false;
	let animating = false;

	canvasContext.setTransform(pixelRatio, 0, 0, pixelRatio, 0, 0);
	canvasContext.clearRect(0, 0, width, height);
	canvasContext.textAlign = 'center';
	canvasContext.textBaseline = 'middle';
	currentFont = '';

	const zoomScale = pixelsPerUnit();
	const originX = width / 2 - camera.x * zoomScale;
	const originY = height / 2 - camera.y * zoomScale;
	const toScreen = (bubble: Bubble): { x: number; y: number; radius: number } => ({ x: originX + bubble.x * zoomScale, y: originY + bubble.y * zoomScale, radius: bubble.radius * zoomScale });
	const onScreen = (x: number, y: number, radius: number): boolean => x + radius > -8 && x - radius < width + 8 && y + radius > -8 && y - radius < height + 8;
	const labels: PendingLabel[] = [];

	const growOf = (bubble: Bubble): number => {
		if (reducedMotion) return 1;
		const entranceProgress = progress(now - entranceStart - Math.min(bubble.tag.index, 180) * 3, 650);
		if (entranceProgress < 1) animating = true;
		return entranceProgress <= 0 ? 0 : easeOutBack(entranceProgress);
	};

	const paintBubble = (bubble: Bubble, x: number, y: number, radius: number, scale: number, plain: boolean): void => {
		const lift = 1 + 0.05 * bubble.active * (1 - bubble.focus);
		const label = bubble.tag.label;
		const fontSize = label ? Math.min(label.fontSize * scale * lift, MAXIMUM_LABEL_PIXELS) : 0;
		const short = fontSize >= MINIMUM_LABEL_PIXELS ? null : shortName(bubble, bubble.tag.name, radius * lift);
		const named = fontSize >= MINIMUM_LABEL_PIXELS || short !== null;
		if (!plain || !paintSprite(canvasContext, named, bubble.dim, x, y, radius)) {
			paintCircle(canvasContext, x, y, radius * lift, mixTone(bubble, named ? TONE.base : TONE.quiet, TONE.active), Math.max(bubble.active, bubble.focus));
		}

		const alpha = 1 - bubble.focus;
		if (alpha <= 0.01 || !named) return;
		const labelTone = mixTone(bubble, TONE.base, TONE.active);
		if (label && fontSize >= MINIMUM_LABEL_PIXELS) {
			labels.push({ lines: label.lines, x, y, fontSize, fill: cssColor(labelTone, 11, alpha) });
		} else if (short) {
			labels.push({ lines: [short], x, y, fontSize: MINIMUM_LABEL_PIXELS, fill: cssColor(labelTone, 11, alpha) });
		}
	};

	const flushLabels = (): void => {
		for (const label of labels) paintLines(canvasContext, label.lines, label.x, label.y, label.fontSize, label.fill);
		labels.length = 0;
	};

	const highlighted: Bubble[] = [];
	for (const bubble of bubbles) {
		if (bubble.active > 0.01 || bubble.related > 0.01 || bubble.focus > 0.01) {
			highlighted.push(bubble);
			continue;
		}
		const grow = growOf(bubble);
		if (grow <= 0) continue;
		const x = originX + bubble.x * zoomScale;
		const y = originY + bubble.y * zoomScale;
		const radius = bubble.radius * zoomScale * grow;
		if (onScreen(x, y, radius)) paintBubble(bubble, x, y, radius, zoomScale * grow, true);
	}
	flushLabels();

	const raised: Bubble[] = [];
	let paintLink: ((other: Bubble) => void) | null = null;
	const owner = activeSlug.value ? bySlug.get(activeSlug.value) : undefined;
	if (owner) {
		if (linkOwner !== owner.tag.slug) {
			linkOwner = owner.tag.slug;
			linkStart = now;
		}
		const reach = reducedMotion ? 1 : 1 - Math.pow(1 - progress(now - linkStart, 380), 3);
		if (reach < 1) animating = true;
		const from = toScreen(owner);
		const partners = adjacency[owner.tag.index] ?? [];
		const emphasis = linkedBubbles.reduce((most, bubble) => Math.max(most, bubble.linked), 0);
		const lines = [
			...partners.map((index) => bubbles[index]),
			...linkedBubbles.filter((bubble) => bubble !== owner && !partners.includes(bubble.tag.index)),
		];
		const restingAlpha = 0.75 * (1 - 0.55 * emphasis);
		canvasContext.lineCap = 'round';
		paintLink = (other: Bubble): void => {
			const lift = other.linked;
			const shown = partners.includes(other.tag.index) ? 1 : lift;
			if (shown <= 0.01) return;
			const to = toScreen(other);
			const deltaX = to.x - from.x;
			const deltaY = to.y - from.y;
			const distance = Math.hypot(deltaX, deltaY);
			const gapStart = from.radius + 3;
			const gapEnd = to.radius + 3;
			if (distance <= gapStart + gapEnd) return;
			const directionX = deltaX / distance;
			const directionY = deltaY / distance;
			const startX = from.x + directionX * gapStart;
			const startY = from.y + directionY * gapStart;
			const length = (distance - gapStart - gapEnd) * reach * shown;
			const alpha = restingAlpha + (1 - restingAlpha) * lift;
			canvasContext.beginPath();
			canvasContext.moveTo(startX, startY);
			canvasContext.lineTo(startX + directionX * length, startY + directionY * length);
			canvasContext.lineWidth = 1.5 + 2.5 * lift;
			canvasContext.strokeStyle = `rgba(255, 108, 33, ${alpha})`;
			canvasContext.stroke();
			if (reach >= 1 && shown >= 0.99) {
				canvasContext.beginPath();
				canvasContext.arc(startX + directionX * length, startY + directionY * length, 2.5 + 1.5 * lift, 0, FULL_TURN);
				canvasContext.fillStyle = `rgba(255, 108, 33, ${Math.max(alpha, 0.9)})`;
				canvasContext.fill();
			}
		};
		for (const other of lines) {
			if (!other) continue;
			if (other.linked > 0.01) {
				raised.push(other);
			} else {
				paintLink(other);
			}
		}
	} else {
		linkOwner = null;
	}

	for (const bubble of highlighted) {
		const grow = growOf(bubble);
		if (grow <= 0) continue;
		const screen = toScreen(bubble);
		if (onScreen(screen.x, screen.y, screen.radius * grow * 1.05)) paintBubble(bubble, screen.x, screen.y, screen.radius * grow, zoomScale * grow, false);
	}
	flushLabels();
	for (const other of raised) paintLink?.(other);

	const focus = props.focused ? bySlug.get(props.focused) : undefined;
	if (focus && props.plugins === null && !reducedMotion) {
		const screen = toScreen(focus);
		canvasContext.beginPath();
		canvasContext.arc(screen.x, screen.y, screen.radius + 4, 0, FULL_TURN);
		canvasContext.lineWidth = 6;
		canvasContext.strokeStyle = `rgba(255, 108, 33, ${0.12 + 0.25 * (0.5 + 0.5 * Math.sin(now / 140))})`;
		canvasContext.stroke();
		animating = true;
	}

	blooms = blooms.filter((bloom) => bloom.leaving === null || now - bloom.leaving < 300);
	for (const bloom of blooms) {
		const bubble = bySlug.get(bloom.slug);
		if (!bubble) continue;
		const centre = toScreen(bubble);
		const radius = centre.radius * CELL_FILL;
		if (!onScreen(centre.x, centre.y, radius)) continue;
		const collapse = bloom.leaving === null ? 1 : 1 - easeInOutCubic(progress(now - bloom.leaving, 280));
		if (bloom.leaving !== null) animating = true;
		bloom.levels = bloom.levels.filter((level) => level.leaving === null || now - level.leaving < 300);

		bloom.levels.forEach((level, depth) => {
			const shrink = level.leaving === null ? collapse : collapse * (1 - easeInOutCubic(progress(now - level.leaving, 280)));
			if (level.leaving !== null) animating = true;
			const opened = bloom.levels[depth + 1]?.source ?? null;

			for (const cell of level.cells) {
				if (cell.polygon.length < 3) continue;
				const cellProgress = reducedMotion ? 1 : progress(now - level.start - cell.delay, 650);
				if (cellProgress < 1) animating = true;
				if (cellProgress <= 0) continue;
				const grow = Math.max(easeOutBack(cellProgress) * shrink, 0);
				if (grow < 0.02) continue;
				const x = centre.x + cell.x * radius;
				const y = centre.y + cell.y * radius;
				const points = cell.polygon.map((point) => ({ x: x + (centre.x + point.x * radius - x) * grow, y: y + (centre.y + point.y * radius - y) * grow }));
				const isRest = cell.name === '';
				const isOpen = cell === opened;
				const isHighlighted = isRest
					? !isOpen && ((hovered.value?.kind === 'rest' && hovered.value.id === cell.rest[0]?.name) || cell.rest.some((plugin) => plugin.name === props.highlighted))
					: cell.name === props.highlighted || (hovered.value?.kind === 'plugin' && hovered.value.id === cell.name);
				const cellTone = isRest ? (isHighlighted ? TONE.restActive : TONE.rest) : isHighlighted ? TONE.pluginActive : TONE.plugin;
				paintCell(canvasContext, points, x, y, cell.inner * radius * grow, cellTone);
				if (isOpen) continue;

				const alpha = Math.min(grow, 1);
				const fontSize = cell.text ? Math.min(cell.text.fontSize * radius * grow, MAXIMUM_CELL_LABEL_PIXELS) : 0;
				if (cell.text && fontSize >= MINIMUM_LABEL_PIXELS) {
					paintLabel(canvasContext, cell.text, x, y, radius * grow, cellTone, alpha, MAXIMUM_CELL_LABEL_PIXELS);
				} else {
					const short = shortName(cell, cell.label, cell.inner * radius * grow);
					if (short) paintLines(canvasContext, [short], x, y, MINIMUM_LABEL_PIXELS, cssColor(cellTone, 11, alpha));
				}
			}
		});
	}

	return animating;
}

function buildCells(plugins: MapPlugin[], boundary?: Point[]): BloomCell[] {
	const total = plugins.reduce((sum, plugin) => sum + Math.max(plugin.installs, 1), 0);
	let kept = plugins.filter((plugin) => plugin.installs / total >= CELL_MINIMUM_SHARE).slice(0, MAXIMUM_CELLS);
	let rest = plugins.slice(kept.length);
	if (rest.length <= 2) {
		kept = plugins;
		rest = [];
	}
	const restInstalls = rest.reduce((sum, plugin) => sum + plugin.installs, 0);
	const values = kept.map((plugin) => Math.max(plugin.installs, total * CELL_MINIMUM_SHARE));
	if (rest.length) values.push(Math.max(restInstalls, total * 0.015));

	const shapes = cellsIn(values, boundary);
	const cells: BloomCell[] = kept.map((plugin, index) => ({
		...shapes[index],
		...UNMEASURED,
		name: plugin.name,
		label: plugin.label,
		installs: plugin.installs,
		rest: [],
		text: fitLabel(plugin.label, shapes[index].inner, measure),
		delay: Math.min(index * 14, 520),
	}));
	if (rest.length) {
		const shape = shapes[shapes.length - 1];
		const label = `+${rest.length} more`;
		cells.push({
			...shape,
			...UNMEASURED,
			name: '',
			label,
			installs: restInstalls,
			rest,
			text: fitLabel(label, shape.inner, measure),
			delay: Math.min(kept.length * 14, 520),
		});
	}
	return cells;
}

function activeBloom(): Bloom | undefined {
	return blooms.find((bloom) => bloom.leaving === null);
}

function liveLevels(bloom: Bloom | undefined): CellLevel[] {
	return bloom?.levels.filter((level) => level.leaving === null) ?? [];
}

function buildLevels(): void {
	for (const level of liveLevels(activeBloom())) {
		if (level.cells.length || !level.source) continue;
		level.cells = buildCells(level.source.rest, level.source.polygon);
		level.start = performance.now();
	}
	invalidate();
}

function openRest(): void {
	const levels = liveLevels(activeBloom());
	const source = levels.at(-1)?.cells.find((cell) => cell.name === '' && cell.polygon.length > 2);
	if (!source) return;
	activeBloom()!.levels.push({ source, cells: [], start: 0, leaving: null });
	emit('more', source.rest[0]?.name ?? '');
	flyTo(targetView());
	if (!flight) buildLevels();
}

function collapse(): boolean {
	const levels = liveLevels(activeBloom());
	if (levels.length < 2) return false;
	levels[levels.length - 1].leaving = performance.now();
	flyTo(targetView());
	return true;
}

function synchroniseBloom(): void {
	const now = performance.now();
	const current = activeBloom();
	const wanted = props.focused && props.plugins?.length ? props.focused : null;
	const shown = current?.levels[0].cells.reduce((sum, cell) => sum + Math.max(cell.rest.length, 1), 0);

	if (current && (current.slug !== wanted || shown !== props.plugins?.length)) {
		current.leaving = now;
	}
	if (wanted && props.plugins && (!current || current.leaving !== null)) {
		if (!bySlug.has(wanted)) {
			bloomWaiting = false;
		} else if (flight && !reducedMotion) {
			bloomWaiting = true;
		} else {
			blooms.push({ slug: wanted, leaving: null, levels: [{ source: null, cells: buildCells(props.plugins), start: now, leaving: null }] });
		}
	}
	invalidate();
}

function toWorld(point: { x: number; y: number }, view: ZoomView = camera): { x: number; y: number } {
	const zoomScale = pixelsPerUnit(view);
	return { x: view.x + (point.x - width / 2) / zoomScale, y: view.y + (point.y - height / 2) / zoomScale };
}

type Hit = { kind: 'tag' | 'plugin'; id: string } | { kind: 'rest'; id: string; deepest: boolean } | { kind: 'inside' } | null;

function hitTest(point: { x: number; y: number }): Hit {
	const world = toWorld(point);
	const tolerance = TAP_TOLERANCE_PIXELS / pixelsPerUnit();
	const focus = props.focused ? bySlug.get(props.focused) : undefined;

	if (focus && Math.hypot(world.x - focus.x, world.y - focus.y) <= focus.radius) {
		const bloom = activeBloom();
		const levels = bloom?.slug === focus.tag.slug ? liveLevels(bloom) : [];
		const radius = focus.radius * CELL_FILL;
		const x = (world.x - focus.x) / radius;
		const y = (world.y - focus.y) / radius;
		for (let depth = 0; depth < levels.length; depth++) {
			const cell = levels[depth].cells.find((candidate) => candidate.polygon.length > 2 && insidePolygon(candidate.polygon, x, y));
			if (!cell) break;
			if (cell.name) return { kind: 'plugin', id: cell.name };
			if (levels[depth + 1]?.cells.length) continue;
			return { kind: 'rest', id: cell.rest[0]?.name ?? '', deepest: depth === levels.length - 1 };
		}
		return { kind: 'inside' };
	}

	let nearest: Bubble | null = null;
	let nearestGap = tolerance;
	for (const bubble of bubbles) {
		const gap = Math.hypot(world.x - bubble.x, world.y - bubble.y) - bubble.radius;
		if (gap <= 0) return { kind: 'tag', id: bubble.tag.slug };
		if (gap < nearestGap) {
			nearest = bubble;
			nearestGap = gap;
		}
	}
	return nearest ? { kind: 'tag', id: nearest.tag.slug } : null;
}

const pointers = new Map<number, { x: number; y: number }>();
let gesture:
	| { kind: 'pan'; start: ZoomView; origin: { x: number; y: number }; moved: boolean }
	| { kind: 'pinch'; start: ZoomView; middle: { x: number; y: number }; distance: number }
	| null = null;

function localPoint(event: PointerEvent | WheelEvent): { x: number; y: number } {
	const rootBounds = root.value!.getBoundingClientRect();
	return { x: event.clientX - rootBounds.left, y: event.clientY - rootBounds.top };
}

function onPointerDown(event: PointerEvent): void {
	if (!ready.value || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey) return;
	root.value?.setPointerCapture(event.pointerId);
	pointers.set(event.pointerId, localPoint(event));
	endFlight();

	if (pointers.size === 1) {
		gesture = { kind: 'pan', start: { ...camera }, origin: localPoint(event), moved: false };
	} else if (pointers.size === 2) {
		const [firstPointer, secondPointer] = [...pointers.values()];
		gesture = {
			kind: 'pinch',
			start: { ...camera },
			middle: { x: (firstPointer.x + secondPointer.x) / 2, y: (firstPointer.y + secondPointer.y) / 2 },
			distance: Math.max(Math.hypot(firstPointer.x - secondPointer.x, firstPointer.y - secondPointer.y), 1),
		};
	}
}

function onPointerMove(event: PointerEvent): void {
	if (!ready.value) return;
	const point = localPoint(event);

	if (!pointers.has(event.pointerId)) {
		if (event.pointerType === 'mouse') updateHover(point);
		return;
	}
	pointers.set(event.pointerId, point);

	if (gesture?.kind === 'pan') {
		const deltaX = point.x - gesture.origin.x;
		const deltaY = point.y - gesture.origin.y;
		if (!gesture.moved && Math.hypot(deltaX, deltaY) < DRAG_THRESHOLD_PIXELS) return;
		gesture.moved = true;
		hovered.value = null;
		tooltip.value = null;
		const zoomScale = pixelsPerUnit(gesture.start);
		setCamera(clampView({ x: gesture.start.x - deltaX / zoomScale, y: gesture.start.y - deltaY / zoomScale, width: gesture.start.width }));
	} else if (gesture?.kind === 'pinch' && pointers.size >= 2) {
		const [firstPointer, secondPointer] = [...pointers.values()];
		const middle = { x: (firstPointer.x + secondPointer.x) / 2, y: (firstPointer.y + secondPointer.y) / 2 };
		const anchor = toWorld(gesture.middle, gesture.start);
		const viewWidth = (gesture.start.width * gesture.distance) / Math.max(Math.hypot(firstPointer.x - secondPointer.x, firstPointer.y - secondPointer.y), 1);
		const zoomScale = width / viewWidth;
		setCamera(clampView({ x: anchor.x - (middle.x - width / 2) / zoomScale, y: anchor.y - (middle.y - height / 2) / zoomScale, width: viewWidth }));
	}
}

function onPointerUp(event: PointerEvent): void {
	if (!pointers.has(event.pointerId)) return;
	const point = localPoint(event);
	const wasTap = gesture?.kind === 'pan' && !gesture.moved && pointers.size === 1;
	pointers.delete(event.pointerId);

	if (pointers.size === 1 && gesture?.kind === 'pinch') {
		const [remaining] = [...pointers.values()];
		gesture = { kind: 'pan', start: { ...camera }, origin: remaining, moved: true };
	}
	if (pointers.size === 0) gesture = null;
	if (wasTap && event.type === 'pointerup') tap(point, event.pointerType === 'mouse');
}

function tap(point: { x: number; y: number }, byMouse: boolean): void {
	const hit = hitTest(point);
	if (hit === null) {
		if (props.focused) emit('clear');
		return;
	}
	if (hit.kind === 'rest') {
		if (hit.deepest) openRest();
	} else if (hit.kind === 'plugin') {
		emit('selectPlugin', hit.id, byMouse);
	} else if (hit.kind === 'tag' && hit.id !== props.focused) {
		emit('select', hit.id);
	}
}

function updateHover(point: { x: number; y: number }): void {
	const hit = hitTest(point);
	const next = hit && hit.kind !== 'inside' ? hit : null;
	if (next?.id !== hovered.value?.id) {
		hovered.value = next;
		emit('hoverTag', next?.kind === 'tag' ? next.id : null);
	}
	tooltip.value = next ? point : null;
}

function onPointerLeave(): void {
	if (pointers.size > 0) return;
	hovered.value = null;
	tooltip.value = null;
	emit('hoverTag', null);
}

function onWheel(event: WheelEvent): void {
	if (!ready.value) return;
	endFlight();
	const point = localPoint(event);
	const pixels = event.deltaMode === 1 ? event.deltaY * 16 : event.deltaY;
	const factor = Math.exp(pixels * (event.ctrlKey ? 0.01 : 0.0018));
	const anchor = toWorld(point);
	const viewWidth = camera.width * factor;
	const zoomScale = width / viewWidth;
	setCamera(clampView({ x: anchor.x - (point.x - width / 2) / zoomScale, y: anchor.y - (point.y - height / 2) / zoomScale, width: viewWidth }));
	updateHover(point);
}

function onTagKey(event: MouseEvent, slug: string): void {
	if (event.ctrlKey || event.metaKey || event.shiftKey) return;
	event.preventDefault();
	emit('select', slug);
}

function zoomBy(factor: number): void {
	flyTo(clampView({ ...camera, width: camera.width / factor }));
}

function resetView(): void {
	homeCentre = null;
	wholeMap = true;
	if (props.focused) {
		emit('clear');
	} else {
		flyTo(fitView());
	}
}

defineExpose({ zoomBy, resetView, collapse });

function measureCanvas(): void {
	const rootElement = root.value;
	const canvasElement = canvas.value;
	if (!rootElement || !canvasElement) return;
	width = rootElement.clientWidth;
	height = rootElement.clientHeight;
	pixelRatio = Math.min(window.devicePixelRatio || 1, 2);
	canvasElement.width = Math.round(width * pixelRatio);
	canvasElement.height = Math.round(height * pixelRatio);
}

async function loadMeasure(): Promise<void> {
	try {
		await Promise.race([document.fonts.load('500 16px Poppins'), new Promise((resolve) => setTimeout(resolve, 1500))]);
	} catch {
		return;
	}
	const probe = document.createElement('canvas').getContext('2d');
	if (!probe) return;
	probe.font = '500 100px Poppins, ui-sans-serif, sans-serif';
	const widths = new Map<string, number>();
	measure = (text) => {
		let known = widths.get(text);
		if (known === undefined) {
			known = probe.measureText(text).width / 100;
			widths.set(text, known);
		}
		return known;
	};
	ellipsisWidth = measure('…');
}

watch(activeSlug, invalidate);
watch(() => props.highlighted, invalidate);
watch(
	() => props.linked,
	() => {
		invalidate();
		peekAtLinked();
	},
);
watch(hovered, invalidate);

watch(
	() => props.focused,
	(focused, previous) => {
		const left = previous ? bySlug.get(previous) : undefined;
		if (left) homeCentre = { x: left.x, y: left.y };
		if (focused) wholeMap = false;
		peeking = false;
		clearTimeout(peekTimer);
		if (ready.value) flyTo(targetView());
		synchroniseBloom();
	},
);

watch(() => props.plugins, synchroniseBloom);

watch(
	() => [props.insets.top, props.insets.right, props.insets.bottom],
	() => {
		if (ready.value) flyTo(targetView());
	},
);

watch(
	() => props.metric,
	async (metric) => {
		if (!ready.value) return;
		const layout = await layoutFor(metric);
		if (metric !== props.metric || !context) return;
		applyLayout(layout, true);
		flyTo(targetView());
	},
);

onMounted(async () => {
	reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	context = canvas.value?.getContext('2d') ?? null;
	sprites = buildSprites();
	measureCanvas();
	portrait = height > width * 1.05;
	measured = loadMeasure();
	buildAdjacency();

	const layout = await layoutFor(props.metric);
	if (!context) return;
	applyLayout(layout, false);
	const settled = homeView();
	camera = reducedMotion ? settled : { ...settled, width: settled.width * 1.12 };
	entranceStart = performance.now();
	ready.value = true;
	flyTo(settled);
	synchroniseBloom();

	if (layoutWorker) layoutFor(props.metric === 'plugin_count' ? 'total_installs' : 'plugin_count');

	resizeObserver = new ResizeObserver(() => {
		const [previousWidth, previousHeight] = [width, height];
		measureCanvas();
		if (width === previousWidth && height === previousHeight) return;
		const nextPortrait = height > width * 1.05;
		if (nextPortrait !== portrait && shownLayout) {
			portrait = nextPortrait;
			applyLayout(shownLayout, false);
		}
		endFlight();
		camera = clampView(targetView());
		invalidate();
	});
	if (root.value) resizeObserver.observe(root.value);
});

onBeforeUnmount(() => {
	cancelAnimationFrame(frameId);
	clearTimeout(peekTimer);
	layoutWorker?.terminate();
	resizeObserver?.disconnect();
	context = null;
});
</script>

<template>
	<div
		ref="root"
		class="tag-map"
		:class="{ 'tag-map--ready': ready, 'tag-map--hovering': !!hovered }"
		@pointerdown="onPointerDown"
		@pointermove="onPointerMove"
		@pointerup="onPointerUp"
		@pointercancel="onPointerUp"
		@pointerleave="onPointerLeave"
		@wheel.prevent="onWheel"
	>
		<canvas ref="canvas" class="tag-map__canvas" aria-hidden="true" />

		<ul class="tag-map__index" aria-label="Most used tags on the map">
			<li v-for="node in listedNodes" :key="node.slug">
				<a
					:href="tagShow.url(node.slug)"
					@click="onTagKey($event, node.slug)"
					@focus="keyboardFocus = node.slug"
					@blur="keyboardFocus = null"
				>{{ node.name }}: {{ node.plugin_count }} plugins</a>
			</li>
		</ul>

		<div v-if="tooltip && tooltipContent" class="tag-map__tooltip" :style="tooltipStyle">
			<span class="tag-map__tooltip-value">{{ tooltipContent.value }}</span>
			<span class="tag-map__tooltip-name" :class="{ 'tag-map__tooltip-name--tag': tooltipContent.isTag }">{{ tooltipContent.name }}</span>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.tag-map {
	@apply relative h-full w-full overflow-hidden select-none;
	touch-action: none;
	cursor: grab;
}

.tag-map:active {
	cursor: grabbing;
}

.tag-map--hovering {
	cursor: pointer;
}

.tag-map__canvas {
	@apply absolute inset-0 block h-full w-full opacity-0 transition-opacity duration-300;
}

.tag-map--ready .tag-map__canvas {
	@apply opacity-100;
}

.tag-map__index {
	@apply sr-only;
}

.tag-map__tooltip {
	@apply pointer-events-none absolute z-20 flex flex-col rounded-lg px-2.5 py-1.5 text-xs whitespace-nowrap shadow-lg;
	background: rgba(13, 13, 13, 0.94);
	border: 1px solid rgba(255, 108, 33, 0.35);
}

.tag-map__tooltip-value {
	@apply font-semibold tabular-nums text-white;
}

.tag-map__tooltip-name {
	@apply text-gray-400;
}

.tag-map__tooltip-name--tag {
	@apply capitalize;
}
</style>
