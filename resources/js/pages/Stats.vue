<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import SeriesChart from '@/components/SeriesChart.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dayTitle } from '@/utils/history';
import { formatAxisValue } from '@/utils/historyChart';
import { formatStatisticValue, loadHubStats, metricChart, periodSpan, plotsWeekly, plotsWeeklyForDays, rangeTitle, sparklineShape, WEEK_DAYS, weekNote, weekStart } from '@/utils/hubStats';
import type { HubStatsFile, StatsMetric } from '@/utils/hubStats';
import { formatCount, formatDayLabel, parseDay } from '@/utils/installChart';
import type { PresetId } from '@/utils/installChart';
import { screenBand } from '@/utils/viewport';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	metrics: StatsMetric[];
	lastDay: string;
}>();

const page = usePage<{ apiUrl: string }>();

const CHART_PRESETS: readonly PresetId[] = ['7d', '30d', '180d', '1y', 'all'];
const DEFAULT_RANGE: PresetId = 'all';
const SPARKLINE_WIDTH = 200;
const SPARKLINE_HEIGHT = 40;
const SCROLL_MARGIN_PIXELS = 16;

const hydrated = ref(false);
const selectedKey = ref<string | null>(null);
const file = shallowRef<HubStatsFile | null>(null);
const failed = ref(false);
const chartPanel = ref<HTMLElement | null>(null);
const shownDays = ref<number | null>(null);

let unmounted = false;
let motionQuery: MediaQueryList | null = null;

const metricKeys = computed((): ReadonlySet<string> => new Set(props.metrics.map((metric) => metric.key)));
const firstKey = computed(() => props.metrics[0]?.key ?? '');
const activeKey = computed(() => selectedKey.value ?? firstKey.value);
const activeMetric = computed((): StatsMetric | null => props.metrics.find((metric) => metric.key === activeKey.value) ?? null);

const isWeekly = computed(() => {
	const metric = activeMetric.value;

	if (!metric) {
		return false;
	}

	return shownDays.value === null ? plotsWeekly(metric, DEFAULT_RANGE) : plotsWeeklyForDays(metric, shownDays.value);
});

const chart = computed(() => {
	const metric = activeMetric.value;

	return metric && file.value ? metricChart(file.value, { column: metric.column, weekly: isWeekly.value }) : null;
});

const chartDays = computed(() => (file.value ? (chart.value?.entries ?? []) : null));

const valueLabels = computed((): { many: string; one: string | null } => {
	const metric = activeMetric.value;

	if (!metric) {
		return { many: '', one: null };
	}

	if (metric.weekly && !isWeekly.value) {
		return { many: metric.noun ?? metric.unit, one: metric.nounOne ?? metric.unitOne };
	}

	return { many: metric.unit, one: metric.unitOne };
});

const cards = computed(() =>
	props.metrics.map((metric) => ({
		metric,
		value: metric.latest ? formatStatisticValue(metric.latest.value) : 'No data yet',
		caption: cardCaption(metric),
		sparkline: sparklineShape(metric.sparkline, SPARKLINE_WIDTH, SPARKLINE_HEIGHT),
	})),
);

function onRange(from: number, to: number): void {
	shownDays.value = to - from + 1;
}

function weekLabel(day: number, withYear: boolean): string {
	return `the week of ${formatDayLabel(weekStart(day), withYear)}`;
}

function weekPointNote(date: string): string | null {
	const day = parseDay(date);

	return day === null ? null : weekNote(chart.value?.periods.get(day));
}

function weekSpan(from: number, to: number): { from: number; to: number } | null {
	const periods = chart.value?.periods;

	return periods ? periodSpan(periods, from, to) : null;
}

function cardCaption(metric: StatsMetric): string | null {
	const latest = metric.latest;

	if (!latest) {
		return null;
	}

	if (metric.weekly) {
		return rangeTitle(latest.from, latest.to);
	}

	return `${latest.value === 1 ? metric.unitOne : metric.unit} on ${dayTitle(latest.to, true)}`;
}

function keyFromHash(hash: string): string | null {
	if (hash.length < 2) {
		return null;
	}

	let key: string;

	try {
		key = decodeURIComponent(hash.slice(1));
	} catch {
		return null;
	}

	return metricKeys.value.has(key) ? key : null;
}

function synchroniseWithLocation(): void {
	selectedKey.value = keyFromHash(window.location.hash) ?? firstKey.value;
}

function revealChart(): void {
	const element = chartPanel.value;

	if (!element) {
		return;
	}

	const box = element.getBoundingClientRect();
	const band = screenBand();

	if (box.top >= band.top && box.bottom <= band.bottom) {
		return;
	}

	const behavior: ScrollBehavior = motionQuery?.matches ? 'instant' : 'smooth';

	window.scrollTo({ top: Math.max(0, window.scrollY + box.top - band.top - SCROLL_MARGIN_PIXELS), behavior });
}

function select(key: string): void {
	if (!metricKeys.value.has(key)) {
		return;
	}

	selectedKey.value = key;

	if (window.location.hash !== `#${key}`) {
		window.history.pushState(window.history.state, '', `#${key}`);
	}

	void nextTick(revealChart);
}

function onNavigate(event: MouseEvent, key: string): void {
	if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
		return;
	}

	event.preventDefault();
	select(key);
}

function loadFile(): void {
	failed.value = false;

	loadHubStats(page.props.apiUrl).then((loaded) => {
		if (unmounted) {
			return;
		}

		if (loaded) {
			file.value = loaded;
		} else {
			failed.value = true;
		}
	});
}

onMounted(() => {
	motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
	hydrated.value = true;
	synchroniseWithLocation();
	window.addEventListener('hashchange', synchroniseWithLocation);
	loadFile();
});

onBeforeUnmount(() => {
	unmounted = true;
	window.removeEventListener('hashchange', synchroniseWithLocation);
});
</script>

<template>
	<div class="stats">
		<header class="stats__introduction">
			<div class="stats__introduction-text">
				<h1 class="stats__title">The Plugin Hub in Numbers</h1>
				<p class="stats__lead">Take a look into RuneLite Plugin Hub statistics.</p>
			</div>
		</header>

		<section ref="chartPanel" class="stats__chart" aria-labelledby="stats-chart-title">
			<div class="stats__chart-head">
				<template v-if="hydrated && activeMetric">
					<h2 id="stats-chart-title" class="stats__chart-title">{{ activeMetric.label }}</h2>
					<p class="stats__chart-text">{{ activeMetric.description }}</p>
				</template>
				<template v-else>
					<h2 id="stats-chart-title" class="stats__chart-title stats__chart-title--pending">
						<span class="stats__skeleton stats__skeleton--title" aria-hidden="true" />
						<span class="stats__screen-reader-only">Chart</span>
					</h2>
					<p class="stats__chart-text" aria-hidden="true">
						<span class="stats__skeleton stats__skeleton--text" />
					</p>
				</template>
			</div>

			<SeriesChart
				:days="chartDays"
				:day-start-hour-utc="file ? file.dayStartHourUtc : 0"
				:failed="failed"
				:label="activeMetric ? activeMetric.label : 'Hub statistics'"
				:value-label="valueLabels.many"
				:value-label-one="valueLabels.one"
				:format-value="formatCount"
				:format-axis="formatAxisValue"
				:presets="CHART_PRESETS"
				:default-preset="DEFAULT_RANGE"
				:marker-toggle="false"
				:step-days="isWeekly ? WEEK_DAYS : 1"
				:period-label="isWeekly ? weekLabel : null"
				:point-note="isWeekly ? weekPointNote : null"
				:window-span="isWeekly ? weekSpan : null"
				:total-label="activeMetric?.weekly ? activeMetric.noun : null"
				:total-label-one="activeMetric?.weekly ? activeMetric.nounOne : null"
				failed-message="Could not load the hub statistics."
				empty-message="No data for this measure yet"
				:range-key="activeKey"
				@retry="loadFile"
				@range="onRange"
			/>
		</section>

		<section class="stats__measures" aria-labelledby="stats-measures-title">
			<h2 id="stats-measures-title" class="stats__section-title">Every measure</h2>

			<ul class="stats__cards">
				<li v-for="card in cards" :key="card.metric.key" class="stats__card-item">
					<a
						:href="`#${card.metric.key}`"
						class="stats-card"
						:class="{ 'stats-card--active': hydrated && card.metric.key === activeKey }"
						:aria-current="hydrated && card.metric.key === activeKey ? 'true' : undefined"
						@click="onNavigate($event, card.metric.key)"
					>
						<h3 class="stats-card__name">{{ card.metric.label }}</h3>
						<p class="stats-card__text">{{ card.metric.description }}</p>
						<p class="stats-card__value" :class="{ 'stats-card__value--missing': !card.metric.latest }">{{ card.value }}</p>
						<p v-if="card.caption" class="stats-card__caption">{{ card.caption }}</p>
						<svg
							v-if="card.sparkline"
							class="stats-card__sparkline"
							:viewBox="`0 0 ${SPARKLINE_WIDTH} ${SPARKLINE_HEIGHT}`"
							preserveAspectRatio="none"
							aria-hidden="true"
							focusable="false"
						>
							<path class="stats-card__sparkline-area" :d="card.sparkline.area" />
							<path class="stats-card__sparkline-line" :d="card.sparkline.line" vector-effect="non-scaling-stroke" />
							<path
								v-for="dot in card.sparkline.dots"
								:key="`${dot.x}-${dot.y}`"
								class="stats-card__sparkline-dot"
								:d="`M${dot.x} ${dot.y} h0`"
								vector-effect="non-scaling-stroke"
							/>
						</svg>
					</a>
				</li>
			</ul>
		</section>

		<p class="stats__sources">
			This data is gathered from the
			<a href="https://github.com/runelite/plugin-hub" class="stats__link" target="_blank" rel="noopener noreferrer">RuneLite Plugin Hub repository</a>
			and RuneLite's install counts. Old School RuneScape player counts come from
			<a href="https://osrsplayercount.com" class="stats__link" target="_blank" rel="noopener noreferrer">osrsplayercount.com</a>
			and the
			<a href="https://oldschool.runescape.com" class="stats__link" target="_blank" rel="noopener noreferrer">official Old School RuneScape website</a>.
		</p>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.stats {
	@apply mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 pt-4 pb-10 sm:gap-8 sm:pt-6;
}

.stats__introduction {
	@apply flex flex-col gap-3 rounded-xl p-5 lg:flex-row lg:items-end lg:justify-between lg:gap-8 sm:p-6;
	background: #141414;
	border: 1px solid #2a2a2a;
}

.stats__introduction-text {
	@apply flex max-w-3xl flex-col gap-2;
}

.stats__title {
	@apply text-2xl font-bold tracking-tight text-orange-500 sm:text-3xl;
}

.stats__lead {
	@apply text-sm leading-relaxed text-gray-300 sm:text-base;
}

.stats__chart {
	@apply flex flex-col gap-3 rounded-xl p-4 sm:p-5;
	background: #141414;
	border: 1px solid #2a2a2a;
}

.stats__chart :deep(.series-chart__main) {
	@apply h-[220px] sm:h-[360px];
}

.stats__chart-head {
	@apply flex flex-col gap-0.5 border-l-2 pl-3;
	border-color: #ff6c21;
	min-height: 2.75rem;
}

.stats__chart-title {
	@apply text-lg font-bold tracking-tight text-gray-100 sm:text-xl;
}

.stats__chart-title--pending {
	@apply flex items-center;
	height: 1.75rem;
}

.stats__chart-text {
	@apply text-sm text-gray-400;
}

.stats__skeleton {
	@apply block animate-pulse rounded;
	background: #2a2a2a;
}

.stats__skeleton--title {
	width: 12rem;
	height: 1.25rem;
}

.stats__skeleton--text {
	width: 18rem;
	max-width: 100%;
	height: 0.875rem;
	margin-top: 0.25rem;
	background: #232323;
}

.stats__screen-reader-only {
	@apply sr-only;
}

.stats__measures {
	@apply flex flex-col gap-4;
}

.stats__section-title {
	@apply border-l-2 pl-3 text-lg font-bold tracking-tight text-gray-100 sm:text-xl;
	border-color: #ff6c21;
}

.stats__cards {
	@apply grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4;
}

.stats__card-item {
	@apply flex min-w-0;
}

.stats-card {
	@apply flex w-full min-w-0 flex-col gap-1 rounded-lg p-4 transition-colors duration-100;
	background: #1a1a1a;
	border: 1px solid #2a2a2a;
}

.stats-card:hover {
	background: #1f1a17;
	border-color: rgba(255, 108, 33, 0.35);
}

.stats-card:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.stats-card--active {
	background: rgba(197, 71, 4, 0.14);
	border-color: #ff6c21;
}

.stats-card--active:hover {
	background: rgba(197, 71, 4, 0.2);
	border-color: #ff6c21;
}

.stats-card__name {
	@apply text-sm font-semibold text-gray-100;
}

.stats-card--active .stats-card__name {
	color: #fb923c;
}

.stats-card__text {
	@apply text-xs leading-snug text-gray-400;
}

.stats-card__value {
	@apply mt-auto pt-2 text-2xl font-bold text-gray-100 tabular-nums;
}

.stats-card__value--missing {
	@apply text-base font-medium text-gray-500;
}

.stats-card__caption {
	@apply text-xs text-gray-500 tabular-nums sm:min-h-8;
}

.stats-card__sparkline {
	@apply mt-2 block w-full;
	height: 2.5rem;
	overflow: visible;
}

.stats-card__sparkline-area {
	fill: rgba(197, 72, 4, 0.18);
}

.stats-card__sparkline-line {
	fill: none;
	stroke: rgba(255, 108, 33, 0.85);
	stroke-width: 1.5;
	stroke-linejoin: round;
	stroke-linecap: round;
}

.stats-card__sparkline-dot {
	fill: none;
	stroke: #ff6c21;
	stroke-width: 3;
	stroke-linecap: round;
}

.stats__sources {
	@apply max-w-3xl text-sm leading-relaxed text-gray-400;
}

.stats__link {
	@apply text-orange-400 underline-offset-2 hover:text-orange-300 hover:underline;
}

@media (width < 40rem) {
	.stats {
		@apply gap-2 px-(--page-edge) pt-2 pb-2;
	}

	.stats__introduction,
	.stats__chart,
	.stats-card {
		@apply p-3;
	}

	.stats__chart {
		@apply gap-2;
	}

	.stats__measures {
		@apply mt-2 gap-2;
	}

	.stats__cards {
		@apply gap-2;
	}
}
</style>
