<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import ArrowButton from '@/components/ArrowButton.vue';
import { dayTitle } from '@/utils/history';
import { chartDay, chartFrame, chartX, historyChartShape, pointerLeadsDrag, pointerMayStartDrag, valueOn } from '@/utils/historyChart';
import type { DayValue } from '@/utils/historyChart';
import type { HistoryNavigation } from '@/utils/historyWeeks';
import { navigationFor } from '@/utils/historyWeeks';
import { formatDay } from '@/utils/installChart';

interface ChartFlag {
	day: number;
	label: string;
}

const props = defineProps<{
	from: number;
	to: number;
	players: readonly DayValue[] | null;
	flags: readonly ChartFlag[];
	failed: boolean;
	windowFrom: number | null;
	windowTo: number | null;
	label: string;
	weekNow: number;
	weekCount: number;
	steps?: { previous: boolean; next: boolean } | null;
}>();

const emit = defineEmits<{
	seek: [day: number, smooth: boolean];
	navigate: [action: HistoryNavigation];
	scrub: [active: boolean];
	retry: [];
}>();

const COMPACT_WIDTH = 600;
const TOUCH_SLOP = 4;
const MINIMUM_WINDOW_WIDTH = 8;
const NEAR_DAYS = 2;

const plot = ref<HTMLElement | null>(null);
const size = ref<{ width: number; height: number } | null>(null);
const hover = ref<{ x: number; day: number } | null>(null);

let sizeObserver: ResizeObserver | null = null;
let drag: { pointerId: number; offset: number; startX: number; moved: boolean; touch: boolean } | null = null;

const frame = computed(() => (size.value === null || size.value.width === 0 ? null : chartFrame(size.value.width, size.value.height, props.from, props.to)));

const compact = computed(() => (size.value?.width ?? COMPACT_WIDTH) < COMPACT_WIDTH);

const shape = computed(() => {
	if (frame.value === null) {
		return null;
	}

	return historyChartShape(
		frame.value,
		props.players ?? [],
		props.flags.map((flag) => flag.day),
		compact.value,
	);
});

const startYear = computed(() => formatDay(props.from).slice(0, 4));

const windowBox = computed(() => {
	const current = frame.value;

	if (current === null || props.windowFrom === null || props.windowTo === null) {
		return null;
	}

	const x1 = chartX(current, Math.max(props.windowFrom, current.from));
	const x2 = chartX(current, Math.min(props.windowTo, current.to));
	const width = Math.max(MINIMUM_WINDOW_WIDTH, x2 - x1);
	const left = Math.min(Math.max(current.left - 2, x1 - (width - (x2 - x1)) / 2), current.right - width + 2);

	return { left: `${left.toFixed(1)}px`, width: `${width.toFixed(1)}px` };
});

const tip = computed(() => {
	const current = hover.value;

	if (current === null || current.day < props.from || current.day >= props.to) {
		return null;
	}

	const lines: { text: string; kind: 'value' | 'update' }[] = [];
	const players = props.players === null ? null : valueOn(props.players, current.day);

	if (players !== null) {
		lines.push({ text: `${Math.round(players / 1000)}k players`, kind: 'value' });
	}

	for (const flag of props.flags) {
		if (Math.abs(flag.day - current.day) <= NEAR_DAYS) {
			lines.push({ text: flag.label, kind: 'update' });
		}
	}

	const width = size.value?.width ?? 0;
	const position = current.x > width / 2 ? { right: `${(width - current.x + 12).toFixed(0)}px` } : { left: `${(current.x + 12).toFixed(0)}px` };

	return { title: dayTitle(formatDay(current.day), true), lines, position };
});

function pointerDay(clientX: number, clamp: boolean): number | null {
	const current = frame.value;
	const element = plot.value;

	if (current === null || element === null) {
		return null;
	}

	const x = clientX - element.getBoundingClientRect().left;

	return chartDay(current, clamp ? Math.min(Math.max(x, current.left), current.right) : x);
}

function onPointerDown(event: PointerEvent): void {
	if (event.button !== 0 || props.windowFrom === null || props.windowTo === null || !pointerMayStartDrag(drag?.pointerId ?? null, event.pointerId)) {
		return;
	}

	const day = pointerDay(event.clientX, true);

	if (day === null) {
		return;
	}

	const span = props.windowTo - props.windowFrom;
	const inside = event.target instanceof Element && event.target.closest('.history-chart__window') !== null;

	drag = { pointerId: event.pointerId, offset: inside ? day - props.windowFrom : span / 2, startX: event.clientX, moved: false, touch: event.pointerType !== 'mouse' };
	hover.value = null;
	emit('scrub', true);

	if (!inside) {
		emit('seek', day - drag.offset, true);
	}

	if (event.pointerType === 'mouse') {
		event.preventDefault();
		plot.value?.querySelector<HTMLElement>('.history-chart__window')?.focus({ preventScroll: true });
	}

	window.addEventListener('pointermove', onPointerMove);
	window.addEventListener('pointerup', onPointerUp);
	window.addEventListener('pointercancel', onPointerUp);
}

function onPointerMove(event: PointerEvent): void {
	if (drag === null || !pointerLeadsDrag(drag.pointerId, event.pointerId)) {
		return;
	}

	if (drag.touch && !drag.moved && Math.abs(event.clientX - drag.startX) < TOUCH_SLOP) {
		return;
	}

	drag.moved = true;

	const day = pointerDay(event.clientX, true);

	if (day !== null) {
		emit('seek', day - drag.offset, false);
	}
}

function stopDrag(): void {
	window.removeEventListener('pointermove', onPointerMove);
	window.removeEventListener('pointerup', onPointerUp);
	window.removeEventListener('pointercancel', onPointerUp);
	drag = null;
}

function onPointerUp(event: PointerEvent): void {
	if (drag === null || !pointerLeadsDrag(drag.pointerId, event.pointerId)) {
		return;
	}

	stopDrag();
	emit('scrub', false);
}

function onHover(event: PointerEvent): void {
	if (event.pointerType !== 'mouse' || drag !== null) {
		hover.value = null;

		return;
	}

	const day = pointerDay(event.clientX, false);
	const element = plot.value;

	hover.value = day === null || element === null ? null : { x: event.clientX - element.getBoundingClientRect().left, day: Math.round(day) };
}

function onWindowKey(event: KeyboardEvent): void {
	if (event.target !== event.currentTarget) {
		return;
	}

	const action = navigationFor(event);

	if (action !== null) {
		event.preventDefault();
		emit('navigate', action);
	}
}

function measure(): void {
	const element = plot.value;

	if (element !== null) {
		size.value = { width: element.clientWidth, height: element.clientHeight };
	}
}

onMounted(() => {
	measure();

	if (plot.value !== null) {
		sizeObserver = new ResizeObserver(measure);
		sizeObserver.observe(plot.value);
	}
});

onBeforeUnmount(() => {
	sizeObserver?.disconnect();
	sizeObserver = null;

	if (drag !== null) {
		stopDrag();
	}
});
</script>

<template>
	<div :class="['history-chart', { 'history-chart--steps': steps }]">
		<div class="history-chart__head">
			<div class="history-chart__key">
				<span class="history-chart__key-item">
					<span class="history-chart__swatch history-chart__swatch--players" />
					Players
				</span>
			</div>
			<div v-if="steps" class="history-chart__steps">
				<ArrowButton direction="previous" label="Previous week" small :disabled="!steps.previous" @click="emit('navigate', 'previous-week')" />
				<span class="history-chart__range" aria-live="polite">{{ label }}</span>
				<ArrowButton direction="next" label="Next week" small :disabled="!steps.next" @click="emit('navigate', 'next-week')" />
			</div>
			<span v-else class="history-chart__range" aria-live="polite">{{ label }}</span>
		</div>
		<div ref="plot" class="history-chart__plot" @pointerdown="onPointerDown" @pointermove="onHover" @pointerleave="hover = null">
			<svg v-if="frame && shape" class="history-chart__svg" :viewBox="`0 0 ${frame.width} ${frame.height}`" aria-hidden="true">
				<line class="history-chart__baseline" :x1="frame.left" :x2="frame.right" :y1="frame.bottom" :y2="frame.bottom" />
				<template v-for="tick in shape.ticks" :key="`tick-${tick.x}`">
					<line
						:class="tick.year ? 'history-chart__tick history-chart__tick--year' : 'history-chart__tick'"
						:x1="tick.x.toFixed(1)"
						:x2="tick.x.toFixed(1)"
						:y1="frame.bottom"
						:y2="frame.bottom + (tick.year ? 7 : 3)"
					/>
					<line v-if="tick.year" class="history-chart__year-line" :x1="tick.x.toFixed(1)" :x2="tick.x.toFixed(1)" :y1="frame.top" :y2="frame.bottom" />
					<text
						v-if="tick.label"
						:class="tick.year ? 'history-chart__tick-label history-chart__tick-label--year' : 'history-chart__tick-label'"
						:x="(tick.x + (tick.year ? 4 : 3)).toFixed(1)"
						:y="frame.bottom + 14"
					>
						{{ tick.label }}
					</text>
				</template>
				<text class="history-chart__tick-label history-chart__tick-label--year" :x="frame.left + 2" :y="frame.bottom + 14">{{ startYear }}</text>
				<path class="history-chart__area" :d="shape.area" />
				<path class="history-chart__players" :d="shape.players" />
				<template v-for="(x, index) in shape.flags" :key="`flag-${index}`">
					<line class="history-chart__flag-line" :x1="x.toFixed(1)" :x2="x.toFixed(1)" :y1="frame.top - 6" :y2="frame.bottom" />
					<path
						class="history-chart__flag"
						:d="compact ? `M${x.toFixed(1)} ${frame.top - 10}l4 2l-4 2z` : `M${x.toFixed(1)} ${frame.top - 12}l7 3l-7 3z`"
					/>
				</template>
			</svg>
			<p v-if="failed" class="history-chart__failed">
				Couldn't load the chart
				<button type="button" class="history-chart__retry" @click.stop="emit('retry')" @pointerdown.stop>Retry</button>
			</p>
			<div
				v-if="windowBox"
				class="history-chart__window"
				tabindex="0"
				role="slider"
				aria-label="Weeks shown"
				aria-orientation="horizontal"
				aria-valuemin="0"
				:aria-valuemax="Math.max(0, weekCount - 1)"
				:aria-valuenow="weekNow"
				:aria-valuetext="label"
				:style="windowBox"
				@keydown="onWindowKey"
			/>
			<div v-if="tip" class="history-chart__tip" :style="tip.position">
				<span class="history-chart__tip-title">{{ tip.title }}</span>
				<span
					v-for="(line, index) in tip.lines"
					:key="index"
					:class="line.kind === 'value' ? 'history-chart__tip-line' : `history-chart__tip-line history-chart__tip-line--${line.kind}`"
				>
					{{ line.text }}
				</span>
			</div>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.history-chart {
	@apply flex flex-col gap-1.5 rounded-xl px-3.5 pt-3 pb-2.5;
	background: #141414;
	border: 1px solid #2a2a2a;
}

.history-chart__head {
	@apply flex items-center justify-between gap-3;
	min-height: 1.25rem;
}

.history-chart__key {
	@apply flex gap-3.5 text-xs text-gray-400;
}

.history-chart__key-item {
	@apply inline-flex items-center gap-1.5;
}

.history-chart__swatch {
	@apply inline-block rounded-sm;
	width: 14px;
	height: 2px;
}

.history-chart__swatch--players {
	background: #ff6c21;
}

.history-chart__range {
	@apply text-[13px] font-semibold whitespace-nowrap tabular-nums;
	color: #ff6c21;
}

.history-chart--steps .history-chart__head {
	container: history-chart-head / inline-size;
}

.history-chart__steps {
	@apply ml-auto flex items-center gap-1;
}

@container history-chart-head (width < 300px) {
	.history-chart__key {
		@apply hidden;
	}
}

.history-chart__plot {
	@apply relative cursor-pointer select-none;
	height: 160px;
	touch-action: pan-y;
}

.history-chart__svg {
	@apply absolute inset-0 h-full w-full;
	font-family: Poppins, ui-sans-serif, system-ui, sans-serif;
}

.history-chart__baseline {
	stroke: rgba(255, 108, 33, 0.2);
	stroke-width: 1;
}

.history-chart__tick {
	stroke: rgba(255, 108, 33, 0.25);
	stroke-width: 1;
}

.history-chart__tick--year {
	stroke: rgba(255, 108, 33, 0.6);
}

.history-chart__year-line {
	stroke: rgba(255, 108, 33, 0.12);
	stroke-width: 1;
}

.history-chart__tick-label {
	fill: #6b7280;
	font-size: 10px;
}

.history-chart__tick-label--year {
	fill: #d1d5db;
	font-size: 11px;
	font-weight: 600;
}

.history-chart__area {
	fill: rgba(197, 72, 4, 0.28);
	stroke: none;
}

.history-chart__players {
	fill: none;
	stroke: #ff6c21;
	stroke-width: 1.5;
	stroke-linejoin: round;
}

.history-chart__flag-line {
	stroke: rgba(165, 180, 200, 0.4);
	stroke-width: 1;
	stroke-dasharray: 2 3;
}

.history-chart__flag {
	fill: #a5b4c8;
}

.history-chart__failed {
	@apply absolute inset-0 flex items-center justify-center gap-2 text-sm text-gray-400;
}

.history-chart__retry {
	@apply rounded-full px-2.5 text-xs font-medium;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.history-chart__retry:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.history-chart__window {
	@apply absolute rounded;
	top: 14px;
	bottom: 20px;
	min-width: 8px;
	border: 1.5px solid #ff6c21;
	background: rgba(255, 108, 33, 0.14);
	cursor: grab;
}

.history-chart__window::after {
	content: '';
	position: absolute;
	left: 50%;
	bottom: -9px;
	width: 18px;
	height: 6px;
	transform: translateX(-50%);
	border-radius: 3px;
	background: #ff6c21;
}

.history-chart__window:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 3px;
}

.history-chart__tip {
	@apply pointer-events-none absolute top-0 z-10 flex flex-col gap-px rounded-md px-2.5 py-1.5 text-xs whitespace-nowrap tabular-nums text-gray-300;
	background: rgba(30, 30, 30, 0.96);
	border: 1px solid rgba(255, 108, 33, 0.3);
}

.history-chart__tip-title {
	@apply font-semibold;
	color: #ff6c21;
}

.history-chart__tip-line--update {
	@apply mt-0.5 pt-0.5 text-gray-200;
	border-top: 1px solid rgba(255, 255, 255, 0.08);
}

@media (width < 40rem) {
	.history-chart {
		@apply px-3;
	}

	.history-chart__plot {
		height: 120px;
	}

	.history-chart__key {
		@apply gap-3;
	}

	.history-chart__flag-line {
		stroke: rgba(165, 180, 200, 0.3);
	}
}
</style>
