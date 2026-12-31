<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { RewindSceneEvents, RewindSceneHandle, RewindSceneProps } from '@/utils/rewindOpening';
import type { SceneEngine } from '@/utils/rewindScene/engine';

type Phase = 'closed' | 'waiting' | 'playing' | 'open';

interface Props extends RewindSceneProps {
	engine: SceneEngine;
	hint: string;
	action: string;
}

interface Events extends RewindSceneEvents {
	tapped: [event: MouseEvent];
}

const props = defineProps<Props>();
const emit = defineEmits<Events>();

const LONGEST_WAIT_MILLISECONDS = 1500;
const MOST_LOST_CONTEXTS = 2;

const phase = ref<Phase>(props.closed ? 'closed' : 'open');
const painted = ref(false);
const canvasNumber = ref(0);
const sceneElement = ref<HTMLElement | null>(null);
const canvasElement = ref<HTMLCanvasElement | null>(null);

const loading = new AbortController();

let ready = false;
let measured = false;
let dragging = false;
let sizeObserver: ResizeObserver | null = null;
let screenObserver: IntersectionObserver | null = null;
let onScreen = false;
let frame = 0;
let restTimer: number | undefined;
let waitTimer: number | undefined;
let previousTime = 0;
let lostContexts = 0;

function measure(): void {
	const scene = sceneElement.value;
	const canvas = canvasElement.value;
	const card = props.slots[0];

	if (!scene || !canvas || !card || !scene.clientWidth) {
		return;
	}

	const { offsetLeft: left, offsetTop: top, offsetWidth: width, offsetHeight: height } = card;
	const { grain, columns, rows } = props.engine.fit({ width: scene.clientWidth, height: scene.clientHeight, card: { left, top, width, height } }, window.devicePixelRatio || 1);

	canvas.width = columns;
	canvas.height = rows;
	canvas.style.width = `${columns * grain}px`;
	canvas.style.height = `${rows * grain}px`;
	measured = true;
}

function releaseCards(): void {
	for (const { style } of props.slots) {
		style.transform = '';
		style.opacity = '';
		style.filter = '';
		style.willChange = '';
	}
}

function draw(): void {
	if (!ready || !measured) {
		return;
	}

	props.engine.draw(phase.value === 'open');

	if (!painted.value) {
		painted.value = true;
		emit('painted', true);
	}
}

function resize(): void {
	if (ready) {
		measure();
		draw();
	}
}

function pause(): void {
	cancelAnimationFrame(frame);
	window.clearTimeout(restTimer);
	frame = 0;
	restTimer = undefined;
}

function tick(now: number): void {
	const passed = Math.min(props.engine.longestFrameMilliseconds, Math.max(0, now - previousTime));

	frame = 0;
	previousTime = now;

	const opened = props.engine.advance(passed, phase.value === 'playing');

	draw();

	if (phase.value === 'playing' && opened) {
		finish();
	}

	animate();
}

function askFrame(): void {
	restTimer = undefined;
	frame = requestAnimationFrame(tick);
}

function animate(): void {
	if (!ready || !onScreen) {
		pause();
	} else if (!frame && restTimer === undefined) {
		if (props.engine.isResting() && phase.value !== 'playing') {
			restTimer = window.setTimeout(askFrame, props.engine.restMilliseconds);
		} else {
			askFrame();
		}
	}
}

function wake(): void {
	if (restTimer !== undefined || !frame) {
		pause();
		previousTime = performance.now();
		animate();
	}
}

function finish(): void {
	window.clearTimeout(waitTimer);
	props.engine.finish();
	phase.value = 'open';
	draw();
	emit('opened');
}

function play(): void {
	window.clearTimeout(waitTimer);
	phase.value = 'playing';
	emit('turning');
	wake();
}

function open(event: MouseEvent): void {
	if (phase.value === 'playing') {
		finish();
	} else if (phase.value === 'closed') {
		emit('tapped', event);
		emit('opening');

		if (ready) {
			play();
		} else {
			phase.value = 'waiting';
			waitTimer = window.setTimeout(fail, LONGEST_WAIT_MILLISECONDS);
		}
	}
}

function fail(): void {
	pause();
	loading.abort();
	ready = false;
	releaseCards();
	emit('painted', false);
	emit('failed', phase.value === 'waiting');
}

function prepare(): void {
	ready = canvasElement.value !== null && props.engine.prepare(canvasElement.value);

	if (!ready) {
		fail();

		return;
	}

	resize();

	if (phase.value === 'waiting') {
		play();
	} else {
		animate();
	}
}

async function load(): Promise<void> {
	try {
		await props.engine.load(loading.signal);
	} catch {
		if (!loading.signal.aborted) {
			fail();
		}

		return;
	}

	if (!loading.signal.aborted) {
		prepare();
	}
}

async function onContextLost(event: Event): Promise<void> {
	if (event.target !== canvasElement.value || !ready) {
		return;
	}

	pause();
	ready = false;
	painted.value = false;
	emit('painted', false);
	lostContexts += 1;

	if (phase.value === 'playing') {
		finish();
	}

	if (lostContexts > MOST_LOST_CONTEXTS) {
		fail();

		return;
	}

	canvasNumber.value += 1;
	await nextTick();
	prepare();
}

function drag(distance: number): void {
	dragging = true;
	props.engine.drag(distance);
	wake();
}

function drop(): void {
	if (dragging) {
		dragging = false;
		props.engine.aim(props.current);
		wake();
	}
}

function hurry(): boolean {
	if (phase.value === 'playing') {
		finish();

		return true;
	}

	const hurried = ready && (props.engine.hurry?.() ?? false);

	if (hurried) {
		draw();
		wake();
	}

	return hurried;
}

watch(
	() => props.current,
	(current) => {
		dragging = false;

		if (ready && onScreen) {
			props.engine.aim(current);
			wake();
		} else {
			props.engine.place(current);
			draw();
		}
	},
	{ flush: 'sync' },
);

onMounted(() => {
	sizeObserver = new ResizeObserver(resize);
	screenObserver = new IntersectionObserver((entries) => {
		onScreen = entries.at(-1)?.isIntersecting ?? onScreen;
		previousTime = performance.now();
		animate();
	});

	if (sceneElement.value) {
		sizeObserver.observe(sceneElement.value);
		screenObserver.observe(sceneElement.value);
	}

	void load();
});

onBeforeUnmount(() => {
	loading.abort();
	pause();
	window.clearTimeout(waitTimer);
	sizeObserver?.disconnect();
	screenObserver?.disconnect();
	releaseCards();

	if (ready) {
		props.engine.free();
	}

	ready = false;
});

defineExpose<RewindSceneHandle>({ drag, drop, hurry });
</script>

<template>
	<div ref="sceneElement" class="rewind-scene">
		<canvas :key="canvasNumber" ref="canvasElement" class="rewind-scene__canvas" aria-hidden="true" @webglcontextlost="onContextLost" />
		<div class="rewind-scene__cover" :class="{ 'rewind-scene__cover--gone': painted }" aria-hidden="true">
			<slot name="cover" :open="phase === 'open'" />
		</div>
		<slot />
		<template v-if="phase !== 'open'">
			<p class="rewind-scene__hint" :class="{ 'rewind-scene__hint--gone': phase !== 'closed' }" aria-hidden="true">{{ hint }}</p>
			<button type="button" class="rewind-scene__play" :aria-label="action" @click="open" />
		</template>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.rewind-scene {
	@apply absolute inset-0 overflow-hidden;
	border-radius: 16px;
	background: var(--rewind-scene-ground);
	user-select: none;
	-webkit-user-select: none;
}

.rewind-scene__canvas {
	@apply pointer-events-none absolute top-0 left-0 max-w-none;
	image-rendering: pixelated;
}

.rewind-scene__cover {
	@apply pointer-events-none absolute inset-0 flex flex-col items-center justify-center gap-4;
	background: var(--rewind-scene-ground);
}

.rewind-scene__cover--gone {
	visibility: hidden;
	opacity: 0;
	transition:
		opacity 0.3s ease,
		visibility 0s 0.3s;
}

.rewind-scene__hint {
	@apply pointer-events-none absolute inset-x-0 z-10 text-center text-sm font-medium text-gray-100;
	bottom: 8px;
}

@media (min-width: 640px) {
	.rewind-scene__hint {
		bottom: 16px;
	}
}

.rewind-scene__hint--gone {
	visibility: hidden;
}

.rewind-scene__play {
	@apply absolute inset-0 z-10 h-full w-full cursor-pointer;
	border-radius: 16px;
	touch-action: manipulation;
	-webkit-tap-highlight-color: transparent;
}

.rewind-scene__play:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: -6px;
}
</style>
