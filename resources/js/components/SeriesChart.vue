<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
	Chart,
	Filler,
	LinearScale,
	LineController,
	LineElement,
	PointElement,
} from 'chart.js';
import type { Plugin as ChartPlugin, Scale } from 'chart.js';
import {
	computed,
	nextTick,
	onBeforeUnmount,
	onMounted,
	ref,
	shallowRef,
	useId,
	watch,
} from 'vue';
import ScrollRow from '@/components/ScrollRow.vue';
import { saveThroughBlob, startPlainDownload } from '@/utils/blobDownload';
import { visitorTimeZone } from '@/utils/dates';
import {
	activePreset,
	AXIS_EASE_MILLISECONDS,
	axesEqual,
	axisLabels,
	axisTarget,
	axisTicks,
	buildDailySeries,
	changeText,
	clampWindow,
	dailyGapSpans,
	dailySamples,
	DAY_MILLISECONDS,
	dayOfTime,
	dayStart,
	daysToFetch,
	DEFAULT_PRESET,
	easeAxisTo,
	easedAxis,
	findHourlyGaps,
	formatCount,
	formatDay,
	formatDayLabel,
	formatDayRange,
	formatInstantLabel,
	formatSigned,
	formatSinceLabel,
	FULL_DAY_READINGS,
	HOURLY_MAXIMUM_DAYS,
	isDefaultView,
	isolatedIndexes,
	isPresetId,
	labelPriority,
	lowerBound,
	nearestIndex,
	niceAxis,
	parseDay,
	parseWindowParameters,
	placeLabels,
	placeMarkers,
	presetWindow,
	PRESETS,
	rangeNeedsYear,
	readingsRequestDates,
	singleValueText,
	sliceParts,
	snapReadings,
	startAxisHold,
	stepAxisHold,
	summarise,
	timeTicks,
	upperBound,
	windowLength,
	windowSearch,
	windowsEqual,
	withBreaks,
	yearOfDay,
} from '@/utils/installChart';
import type {
	AxisEase,
	AxisRange,
	ChartMarker,
	ChartPoint,
	ChartWindow,
	DailyEntry,
	DailySeries,
	DownloadRange,
	PresetId,
	RawReading,
	SeriesSample,
	SliceParts,
	TimeSpan,
	WindowSummary,
} from '@/utils/installChart';
import { PHONE_MEDIA_QUERY } from '@/utils/viewport';

type ReadingsLoader = (
	fromDate: string,
	toDate: string,
	signal: AbortSignal,
) => Promise<RawReading[]>;

interface SeriesView {
	mode: 'daily' | 'hourly';
	samples: SeriesSample[];
	gaps: TimeSpan[];
	points: ChartPoint[];
	isolated: number[];
}

interface HoverInformation {
	left: number;
	top: number;
	flip: boolean;
	title: string;
	value: string;
	change: string | null;
	readings: string | null;
	note: string | null;
	markers: string[];
}

interface SelectionDrag {
	id: number;
	startPixel: number;
	currentPixel: number;
	active: boolean;
}

interface OverviewDrag {
	id: number;
	mode: 'pan' | 'start' | 'end';
	originX: number;
	origin: ChartWindow;
	pixelsPerDay: number;
	element: HTMLElement;
}

type AxisMotion = 'jump' | 'ease' | 'readings';

const props = withDefaults(
	defineProps<{
		days: readonly DailyEntry[] | null;
		label: string;
		valueLabel: string;
		dayStartHourUtc?: number;
		markers?: readonly ChartMarker[];
		loadReadings?: ReadingsLoader | null;
		formatValue?: (value: number) => string;
		mirrorUrl?: boolean;
		storageKey?: string | null;
		loading?: boolean;
		failed?: boolean;
		failedMessage?: string;
		emptyMessage?: string;
		notes?: readonly string[];
		pointNote?: ((day: string) => string | null) | null;
		presets?: readonly PresetId[] | null;
		defaultPreset?: PresetId;
		formatAxis?: ((value: number) => string) | null;
		markerToggle?: boolean;
		stepDays?: number;
		periodLabel?: ((day: number, withYear: boolean) => string) | null;
		percentChange?: boolean;
		valueLabelOne?: string | null;
		windowSpan?:
			| ((from: number, to: number) => { from: number; to: number } | null)
			| null;
		formatChange?: ((value: number) => string) | null;
		changeLabel?: string | null;
		pointChangeLabel?: string | null;
		totalLabel?: string | null;
		totalLabelOne?: string | null;
		download?: ((range: DownloadRange) => string | null) | null;
		rangeKey?: string | null;
	}>(),
	{
		dayStartHourUtc: 0,
		markers: () => [],
		loadReadings: null,
		formatValue: formatCount,
		mirrorUrl: false,
		storageKey: null,
		loading: false,
		failed: false,
		failedMessage: 'Could not load the data.',
		emptyMessage: 'No data yet',
		notes: () => [],
		pointNote: null,
		presets: null,
		defaultPreset: DEFAULT_PRESET,
		formatAxis: null,
		markerToggle: true,
		stepDays: 1,
		periodLabel: null,
		percentChange: true,
		valueLabelOne: null,
		windowSpan: null,
		formatChange: null,
		changeLabel: null,
		pointChangeLabel: null,
		totalLabel: null,
		totalLabelOne: null,
		download: null,
		rangeKey: null,
	},
);

const emit = defineEmits<{
	retry: [];
	preset: [preset: PresetId];
	range: [from: number, to: number];
}>();

const LINE_COLOR = '#ff6c21';
const FILL_COLOR = 'rgba(197, 72, 4, 0.28)';
const TICK_COLOR = '#ff6c21';
const GRID_COLOR = 'rgba(255, 108, 33, 0.08)';
const AXIS_COLOR = 'rgba(255, 108, 33, 0.2)';
const FONT_FAMILY = 'Poppins, ui-sans-serif, system-ui, sans-serif';
const LABEL_FONT = `500 11px ${FONT_FAMILY}`;
const LABEL_ROW = 22;
const RIGHT_PADDING = 24;
const AXIS_ROOM = 18;
const AXIS_TICK_LENGTH = 8;
const PHONE_AXIS_ROOM = 7;
const PHONE_AXIS_TICK_LENGTH = 4;
const SELECT_THRESHOLD = 5;
const KEY_GESTURE_MILLISECONDS = 400;
const MARKER_HOVER_PIXELS = 6;
const MAXIMUM_LABEL_CHARACTERS = 28;
const MARKER_COLORS: Record<ChartMarker['tone'], string> = {
	positive: '#4ade80',
	negative: '#f87171',
	neutral: '#cbd5e1',
};
const UPDATE_TICK_COLOR = 'rgba(253, 186, 116, 0.8)';
const SECONDARY_COLOR = 'rgba(148, 163, 184, 0.7)';
const SECONDARY_LABEL_COLOR = '#a5b4c8';

const rootRef = ref<HTMLElement | null>(null);
const moreOpen = ref(false);
const datesId = useId();
const actionsId = useId();
const overviewId = useId();
const canvasBoxRef = ref<HTMLElement | null>(null);
const canvasRef = ref<HTMLCanvasElement | null>(null);
const trackRef = ref<HTMLElement | null>(null);
const overviewRef = ref<HTMLCanvasElement | null>(null);

const mounted = ref(false);
const chartWindow = ref<ChartWindow | null>(null);
const zoomStack = ref<ChartWindow[]>([]);
const showMarkers = ref(true);
const fromZero = ref(true);
const heldAxis = shallowRef<AxisRange | null>(null);
const preferredPreset = ref<PresetId | null>(null);
const readingsCache = shallowRef(new Map<number, SeriesSample[]>());
const selection = ref<{ from: number; to: number } | null>(null);
const hover = ref<HoverInformation | null>(null);
const plotInsets = ref({ left: 56, right: RIGHT_PADDING });
const trackWidth = ref(0);
const overviewDragging = ref(false);

let chart: Chart<'line', ChartPoint[]> | null = null;
let renderFrame = 0;
let needsUpdate = false;
let tickLabels = new Map<number, string>();
let yAxisWidth = 0;
let rightPadding = RIGHT_PADDING;
let hatch: CanvasPattern | null = null;
let markerHits: { x: number; marker: ChartMarker }[] = [];
let hoverSample: SeriesSample | null = null;
let selectionSpan: TimeSpan | null = null;
let selectionDrag: SelectionDrag | null = null;
let overviewDrag: OverviewDrag | null = null;
let pointerOverChart = false;
let lastPointerType = '';
let urlTimer: ReturnType<typeof setTimeout> | null = null;
let readingsTimer: ReturnType<typeof setTimeout> | null = null;
let readingsController: AbortController | null = null;
let readingsRequest: { from: number; to: number } | null = null;
let trackObserver: ResizeObserver | null = null;
let keyGestureTimer: ReturnType<typeof setTimeout> | null = null;
let windowKey: string | null = null;
let axisMotion: AxisMotion = 'jump';
let axisEase: AxisEase | null = null;
let aimedAxis: AxisRange | null = null;
let drawnAxis: AxisRange | null = null;
let drawnWindow: ChartWindow | null = null;
let motionQuery: MediaQueryList | null = null;
let phoneQuery: MediaQueryList | null = null;
let downloadController: AbortController | null = null;

const series = computed(() =>
	props.days ? buildDailySeries(props.days, props.dayStartHourUtc) : null,
);

const visiblePresets = computed(() => {
	const allowed = props.presets;

	return allowed
		? PRESETS.filter((preset) => allowed.includes(preset.id))
		: PRESETS;
});

const formatAxisTick = computed(() => props.formatAxis ?? props.formatValue);

function pointTitle(day: number): string {
	if (!props.periodLabel) {
		return formatDayLabel(day, true);
	}

	const label = props.periodLabel(day, true);

	return label.charAt(0).toUpperCase() + label.slice(1);
}

function pointSince(day: number, withYear: boolean): string {
	return props.periodLabel
		? props.periodLabel(day, withYear)
		: formatDayLabel(day, withYear);
}

function changeSummary(summary: WindowSummary): WindowSummary {
	return props.percentChange ? summary : { ...summary, percent: null };
}

function valueLabelFor(value: number): string {
	return props.valueLabelOne !== null && Math.abs(Math.round(value)) === 1
		? props.valueLabelOne
		: props.valueLabel;
}

const formatChangeValue = computed(
	() => props.formatChange ?? props.formatValue,
);

function changeLabelFor(change: number): string {
	return props.changeLabel ?? valueLabelFor(change);
}

function totalText(total: number): string {
	const label =
		props.totalLabelOne !== null && Math.abs(Math.round(total)) === 1
			? props.totalLabelOne
			: props.totalLabel;

	return `${props.formatValue(total)} ${label ?? props.valueLabel}`;
}

function sampleTotal(
	samples: readonly SeriesSample[],
	start: number,
	end: number,
): number {
	let total = 0;

	for (
		let index = lowerBound(samples, start);
		index < upperBound(samples, end);
		index++
	) {
		total += samples[index].y;
	}

	return total;
}

const status = computed((): 'loading' | 'failed' | 'empty' | 'ready' => {
	if (props.failed) {
		return 'failed';
	}

	if (props.loading || props.days === null) {
		return 'loading';
	}

	return series.value ? 'ready' : 'empty';
});

const isReady = computed(
	() => status.value === 'ready' && chartWindow.value !== null,
);
const downloadLabel = computed(() => `Download ${props.valueLabel} as JSON`);
const downloadReady = computed(
	() =>
		!props.failed &&
		!props.loading &&
		props.days !== null &&
		props.days.length > 0,
);
const dayStartHour = computed(() => series.value?.dayStartHourUtc ?? 0);
const currentYear = computed(() =>
	series.value ? yearOfDay(series.value.last) : 0,
);

const dailyView = computed((): SeriesView | null => {
	const daily = series.value;

	if (!daily) {
		return null;
	}

	const samples = dailySamples(daily);
	const gaps = dailyGapSpans(daily, props.stepDays);
	const points = withBreaks(samples, gaps);

	return {
		mode: 'daily',
		samples,
		gaps,
		points,
		isolated: isolatedIndexes(points),
	};
});

const hourlyView = computed((): SeriesView | null => {
	const window = chartWindow.value;
	const daily = series.value;
	const cache = readingsCache.value;

	if (
		!window ||
		!daily ||
		!props.loadReadings ||
		windowLength(window) > HOURLY_MAXIMUM_DAYS
	) {
		return null;
	}

	const samples: SeriesSample[] = [];

	for (let day = window.from; day <= window.to; day++) {
		const readings = cache.get(day);

		if (!readings) {
			return null;
		}

		samples.push(...readings);
	}

	const gaps = findHourlyGaps(
		samples.map((sample) => sample.x),
		dayStart(window.from, daily.dayStartHourUtc),
		dayStart(window.to + 1, daily.dayStartHourUtc),
		window.from > daily.first,
		window.to < daily.last,
	);
	const points = withBreaks(samples, gaps);

	return {
		mode: 'hourly',
		samples,
		gaps,
		points,
		isolated: isolatedIndexes(points),
	};
});

const view = computed(() => hourlyView.value ?? dailyView.value);

const xRange = computed((): TimeSpan | null => {
	const window = chartWindow.value;

	if (!window) {
		return null;
	}

	const start = dayStart(window.from, dayStartHour.value);
	const end = dayStart(window.to + 1, dayStartHour.value);
	const hourly = hourlyView.value;

	if (window.tail !== null && hourly && hourly.samples.length > 1) {
		const first =
			hourly.samples[Math.max(0, hourly.samples.length - window.tail)];
		const last = hourly.samples[hourly.samples.length - 1];

		if (last.x > first.x) {
			return { start: first.x, end: last.x };
		}
	}

	return { start, end };
});

const yAxis = computed(() => {
	const current = view.value;
	const range = xRange.value;

	if (!current || !range) {
		return null;
	}

	const first = lowerBound(current.samples, range.start);
	const last = upperBound(current.samples, range.end);
	let minimum = Infinity;
	let maximum = -Infinity;

	for (let index = first; index < last; index++) {
		minimum = Math.min(minimum, current.samples[index].y);
		maximum = Math.max(maximum, current.samples[index].y);
	}

	if (minimum === Infinity) {
		for (const neighbour of [
			current.samples[first - 1],
			current.samples[first],
		]) {
			if (neighbour) {
				minimum = Math.min(minimum, neighbour.y);
				maximum = Math.max(maximum, neighbour.y);
			}
		}
	}

	if (minimum === Infinity) {
		minimum = 0;
		maximum = 1;
	}

	return niceAxis(minimum, maximum, fromZero.value);
});

const windowSummary = computed(() => {
	const current = view.value;
	const daily = dailyView.value;
	const range = xRange.value;
	const window = chartWindow.value;

	if (!current || !daily || !range || !window) {
		return null;
	}

	if (current.mode === 'hourly' && window.tail !== null) {
		const tail = summarise(current.samples, range.start, range.end);

		return tail ? { ...tail, peakHourly: true, single: false } : null;
	}

	const whole = summarise(
		daily.samples,
		dayStart(window.from, dayStartHour.value),
		dayStart(window.to + 1, dayStartHour.value) - 1,
	);

	if (!whole) {
		return null;
	}

	const fine =
		current.mode === 'hourly'
			? summarise(current.samples, range.start, range.end)
			: null;

	const single = whole.count === 1;

	return fine && fine.peakValue >= whole.peakValue
		? {
			  ...whole,
			  peakX: fine.peakX,
			  peakValue: fine.peakValue,
			  peakHourly: true,
			  single,
		  }
		: { ...whole, peakHourly: false, single };
});

const windowTotal = computed((): number | null => {
	const daily = dailyView.value;
	const window = chartWindow.value;

	if (props.totalLabel === null || !daily || !window) {
		return null;
	}

	return sampleTotal(
		daily.samples,
		dayStart(window.from, dayStartHour.value),
		dayStart(window.to + 1, dayStartHour.value) - 1,
	);
});

const summaryParts = computed(() => {
	const window = chartWindow.value;

	if (!window) {
		return null;
	}

	const span = props.windowSpan?.(window.from, window.to) ?? window;
	const range = formatDayRange(span.from, span.to, currentYear.value);
	const summary = windowSummary.value;

	if (!summary) {
		return { range, value: null, change: null, direction: 0, peak: null };
	}

	const total = windowTotal.value;

	if (summary.single) {
		return {
			range,
			value:
				total !== null
					? totalText(total)
					: singleValueText(
						  summary,
						  valueLabelFor(summary.startValue),
						  props.formatValue,
					  ),
			change: null,
			direction: 0,
			peak: null,
		};
	}

	const withYear = rangeNeedsYear(span.from, span.to, currentYear.value);
	const peakDay = dayOfTime(summary.peakX, dayStartHour.value);
	const peakDate = summary.peakHourly
		? formatInstantLabel(summary.peakX, withYear, visitorTimeZone())
		: formatDayLabel(peakDay, withYear);
	const peak = props.periodLabel
		? `Peak ${props.formatValue(summary.peakValue)} in ${props.periodLabel(peakDay, withYear)}`
		: `Peak ${props.formatValue(summary.peakValue)} on ${peakDate}`;

	return {
		range,
		value: null,
		change:
			total !== null
				? totalText(total)
				: changeText(
					  changeSummary(summary),
					  changeLabelFor(summary.change),
					  formatChangeValue.value,
				  ),
		direction: total !== null ? 0 : Math.sign(Math.round(summary.change)),
		peak,
	};
});

const selectionParts = computed((): SliceParts | null => {
	const picked = selection.value;
	const daily = dailyView.value;

	if (!picked || !daily) {
		return null;
	}

	const start = dayStart(picked.from, dayStartHour.value);
	const end = dayStart(picked.to + 1, dayStartHour.value) - 1;
	const summary = summarise(daily.samples, start, end);
	const span = props.windowSpan?.(picked.from, picked.to) ?? picked;

	if (summary && props.totalLabel !== null) {
		return {
			range: formatDayRange(span.from, span.to, currentYear.value),
			figure: totalText(sampleTotal(daily.samples, start, end)),
		};
	}

	const single = summary !== null && summary.count === 1;

	return sliceParts(
		span.from,
		span.to,
		summary ? changeSummary(summary) : null,
		currentYear.value,
		summary
			? single
				? valueLabelFor(summary.startValue)
				: changeLabelFor(summary.change)
			: props.valueLabel,
		single ? props.formatValue : formatChangeValue.value,
	);
});

const summaryText = computed(() => {
	const parts = summaryParts.value;

	if (!parts) {
		return '';
	}

	if (parts.change) {
		return `${parts.range}: ${parts.change}, ${parts.peak}`;
	}

	if (parts.value) {
		return `${parts.range}: ${parts.value}`;
	}

	return `${parts.range}: no data`;
});

const canvasLabel = computed(() =>
	summaryText.value
		? `${props.label} chart, ${summaryText.value}`
		: `${props.label} chart`,
);
const currentPreset = computed(() =>
	activePreset(chartWindow.value, series.value, preferredPreset.value),
);
const fromValue = computed(() =>
	chartWindow.value ? formatDay(chartWindow.value.from) : '',
);
const toValue = computed(() =>
	chartWindow.value ? formatDay(chartWindow.value.to) : '',
);
const firstDate = computed(() =>
	series.value ? formatDay(series.value.first) : undefined,
);
const lastDate = computed(() =>
	series.value ? formatDay(series.value.last) : undefined,
);

const overviewGeometry = computed(() => {
	const daily = series.value;
	const range = xRange.value;
	const width = trackWidth.value;

	if (!daily || !range || width <= 0) {
		return null;
	}

	const extentStart = dayStart(daily.first, daily.dayStartHourUtc);
	const extentEnd = dayStart(daily.last + 1, daily.dayStartHourUtc);
	const toPixel = (timestamp: number): number =>
		Math.min(
			width,
			Math.max(
				0,
				((timestamp - extentStart) / (extentEnd - extentStart)) * width,
			),
		);
	const left = toPixel(range.start);
	const right = Math.max(toPixel(range.end), left);
	const narrow = width < 600;
	const handle = narrow ? 44 : 20;
	const minimumBodyWidth = narrow ? 44 : 16;
	const endOverhang = Math.max(
		0,
		right + handle / 2 - (width + plotInsets.value.right),
	);
	const compact =
		right - left < handle + minimumBodyWidth + endOverhang;
	let bodyStart: number;
	let bodyEnd: number;

	if (!compact) {
		bodyStart = left + handle / 2;
		bodyEnd = right - handle / 2 - endOverhang;
	} else {
		const centre = (left + right) / 2;
		bodyStart = centre - minimumBodyWidth / 2;
		bodyEnd = centre + minimumBodyWidth / 2;
	}

	let startHandle = compact ? bodyStart - handle : left - handle / 2;
	let endHandle = bodyEnd;
	let shift = 0;

	if (startHandle < -plotInsets.value.left) {
		shift = -plotInsets.value.left - startHandle;
	}

	if (endHandle + handle + shift > width + plotInsets.value.right) {
		shift = width + plotInsets.value.right - (endHandle + handle);
	}

	startHandle += shift;
	endHandle += shift;
	bodyStart += shift;
	bodyEnd += shift;

	return {
		left,
		right,
		handle,
		bodyStart,
		bodyEnd,
		startHandle,
		endHandle,
		endGrip: compact ? handle / 2 : right - endHandle,
		compact,
		lensStart: startHandle + handle / 2,
		lensEnd: endHandle + handle / 2,
	};
});

function clamp(value: number, low: number, high: number): number {
	return Math.min(Math.max(value, low), high);
}

function readStoredChoices(): void {
	if (!props.storageKey) {
		return;
	}

	try {
		const stored = JSON.parse(
			window.localStorage.getItem(props.storageKey) ?? 'null',
		);

		if (stored === null || typeof stored !== 'object') {
			return;
		}

		if (typeof stored.markers === 'boolean') {
			showMarkers.value = stored.markers;
		}

		if (stored.axis === 'absolute' || stored.axis === 'relative') {
			fromZero.value = stored.axis === 'absolute';
		}

		if (isPresetId(stored.preset)) {
			preferredPreset.value = stored.preset;
		}
	} catch {
		return;
	}
}

function storeChoices(): void {
	if (!props.storageKey) {
		return;
	}

	try {
		window.localStorage.setItem(
			props.storageKey,
			JSON.stringify({
				markers: showMarkers.value,
				axis: fromZero.value ? 'absolute' : 'relative',
				preset: preferredPreset.value,
			}),
		);
	} catch {
		return;
	}
}

function announceWindow(): void {
	const current = chartWindow.value;

	if (current) {
		emit('range', current.from, current.to);
	}
}

function initialiseWindow(): void {
	const daily = series.value;

	windowKey = props.rangeKey;
	abortReadings();
	readingsCache.value = new Map();
	zoomStack.value = [];
	selection.value = null;
	yAxisWidth = 0;
	hideHover();

	if (!daily) {
		chartWindow.value = null;
		interruptGesture();

		return;
	}

	const requested = props.mirrorUrl
		? parseWindowParameters(window.location.search, daily)
		: { window: null, rewrite: false };

	chartWindow.value =
		requested.window ??
		presetWindow(preferredPreset.value ?? props.defaultPreset, daily);
	interruptGesture();

	if (requested.rewrite) {
		mirrorUrlNow();
	}

	scheduleReadings(0);
	nextTick(() => {
		drawOverview();
		scheduleRender();
	});
	announceWindow();
}

function carryWindow(previous: DailySeries): boolean {
	const daily = series.value;
	const current = chartWindow.value;

	if (
		!daily ||
		!current ||
		props.rangeKey === null ||
		props.rangeKey !== windowKey
	) {
		return false;
	}

	const preset = activePreset(current, previous, preferredPreset.value);
	const carried = (kept: ChartWindow): ChartWindow =>
		clampWindow(kept.from, kept.to, daily, kept.tail);

	abortReadings();
	readingsCache.value = new Map();
	selection.value = null;
	yAxisWidth = 0;
	hideHover();
	zoomStack.value = zoomStack.value.map(carried);
	chartWindow.value =
		preset === null ? carried(current) : presetWindow(preset, daily);
	interruptGesture();
	scheduleUrl();
	scheduleReadings(0);
	nextTick(() => {
		drawOverview();
		scheduleRender();
	});

	return true;
}

function clearKeyGesture(): void {
	if (keyGestureTimer !== null) {
		clearTimeout(keyGestureTimer);
		keyGestureTimer = null;
	}
}

function beginGesture(): void {
	const fit = yAxis.value;

	if (heldAxis.value !== null || !fit) {
		return;
	}

	axisEase = null;
	aimedAxis = drawnAxis;
	axisMotion = 'ease';
	heldAxis.value = startAxisHold(drawnAxis, fit, fromZero.value);
}

function endGesture(): void {
	if (
		overviewDrag !== null ||
		keyGestureTimer !== null ||
		heldAxis.value === null
	) {
		return;
	}

	heldAxis.value = null;
	axisMotion = 'ease';
	scheduleRender();
}

function interruptGesture(): void {
	clearKeyGesture();
	axisMotion = 'jump';
	heldAxis.value = overviewDrag !== null ? yAxis.value : null;
}

function applyWindow(
	next: ChartWindow,
	options: { push?: boolean; delay?: number; gesture?: boolean } = {},
): void {
	const daily = series.value;
	const current = chartWindow.value;

	if (!daily) {
		return;
	}

	const clamped = clampWindow(next.from, next.to, daily, next.tail);

	if (windowsEqual(clamped, current)) {
		return;
	}

	if (options.push && current) {
		zoomStack.value = [...zoomStack.value, current];
	}

	chartWindow.value = clamped;

	if (!options.gesture) {
		interruptGesture();
	}

	hideHover();
	scheduleUrl();
	scheduleReadings(options.delay ?? 0);

	if (!options.gesture) {
		announceWindow();
	}
}

function choosePreset(preset: PresetId): void {
	const daily = series.value;

	if (!daily) {
		return;
	}

	preferredPreset.value = preset;
	storeChoices();
	applyWindow(presetWindow(preset, daily));
	emit('preset', preset);
}

function back(): void {
	const stack = zoomStack.value;

	if (stack.length === 0) {
		return;
	}

	const previous = stack[stack.length - 1];
	zoomStack.value = stack.slice(0, -1);
	applyWindow(previous);
}

function reset(): void {
	const daily = series.value;

	if (!daily) {
		return;
	}

	zoomStack.value = [];
	preferredPreset.value = 'all';
	storeChoices();
	applyWindow(presetWindow('all', daily));
	emit('preset', 'all');
}

function toggleMarkers(): void {
	showMarkers.value = !showMarkers.value;
	storeChoices();
	hideHover();
}

function toggleFromZero(): void {
	fromZero.value = !fromZero.value;
	axisMotion = 'jump';

	if (heldAxis.value !== null) {
		heldAxis.value = yAxis.value;
	}

	storeChoices();
}

const modeLabel = computed(() =>
	fromZero.value
		? 'Chart: Absolute, axis starts at zero. Press for Relative'
		: 'Chart: Relative, axis fitted to the data. Press for Absolute',
);

function onDateChange(edge: 'from' | 'to', event: Event): void {
	const input = event.target as HTMLInputElement;
	const daily = series.value;
	const window = chartWindow.value;
	const day = parseDay(input.value);

	if (daily && window && day !== null) {
		const picked = clamp(day, daily.first, daily.last);

		applyWindow(
			edge === 'from'
				? { from: picked, to: Math.max(picked, window.to), tail: null }
				: {
					  from: Math.min(picked, window.from),
					  to: picked,
					  tail: null,
				  },
		);
	}

	nextTick(() => {
		input.value = edge === 'from' ? fromValue.value : toValue.value;
	});
}

function scheduleUrl(): void {
	if (!props.mirrorUrl) {
		return;
	}

	if (urlTimer !== null) {
		clearTimeout(urlTimer);
	}

	urlTimer = setTimeout(mirrorUrlNow, overviewDragging.value ? 400 : 200);
}

function mirrorUrlNow(): void {
	if (urlTimer !== null) {
		clearTimeout(urlTimer);
		urlTimer = null;
	}

	const daily = series.value;
	const current = chartWindow.value;

	if (!props.mirrorUrl || !mounted.value || !daily || !current) {
		return;
	}

	const search = windowSearch(
		window.location.search,
		isDefaultView(current, daily) ? null : current,
	);
	const url = `${window.location.pathname}${search}${window.location.hash}`;

	if (
		url ===
		`${window.location.pathname}${window.location.search}${window.location.hash}`
	) {
		return;
	}

	router.replace({ url, preserveScroll: true, preserveState: true });
}

function neededReadings(): { from: number; to: number } | null {
	const current = chartWindow.value;

	if (
		!props.loadReadings ||
		!current ||
		windowLength(current) > HOURLY_MAXIMUM_DAYS
	) {
		return null;
	}

	return daysToFetch(current, readingsCache.value);
}

function abortReadings(): void {
	if (readingsTimer !== null) {
		clearTimeout(readingsTimer);
		readingsTimer = null;
	}

	readingsController?.abort();
	readingsController = null;
	readingsRequest = null;
}

function scheduleReadings(delay: number): void {
	if (readingsTimer !== null) {
		clearTimeout(readingsTimer);
		readingsTimer = null;
	}

	const needed = neededReadings();

	if (needed === null) {
		abortReadings();

		return;
	}

	if (
		readingsRequest !== null &&
		readingsRequest.from === needed.from &&
		readingsRequest.to === needed.to
	) {
		return;
	}

	readingsController?.abort();
	readingsController = null;
	readingsRequest = null;

	if (delay <= 0) {
		fetchReadings(needed);

		return;
	}

	readingsTimer = setTimeout(() => {
		readingsTimer = null;
		const again = neededReadings();

		if (again !== null) {
			fetchReadings(again);
		}
	}, delay);
}

async function fetchReadings(range: {
	from: number;
	to: number;
}): Promise<void> {
	const loader = props.loadReadings;
	const daily = series.value;

	if (!loader || !daily) {
		return;
	}

	readingsController?.abort();

	const controller = new AbortController();
	readingsController = controller;
	readingsRequest = range;

	try {
		const dates = readingsRequestDates(
			range.from,
			range.to,
			daily.dayStartHourUtc,
		);
		const raw = await loader(
			dates.fromDate,
			dates.toDate,
			controller.signal,
		);

		if (readingsController !== controller || series.value !== daily) {
			return;
		}

		const start = dayStart(range.from, daily.dayStartHourUtc);
		const end = dayStart(range.to + 1, daily.dayStartHourUtc);
		const grouped = new Map<number, SeriesSample[]>();

		for (let day = range.from; day <= range.to; day++) {
			grouped.set(day, []);
		}

		for (const reading of snapReadings(raw)) {
			if (reading.at < start || reading.at >= end) {
				continue;
			}

			const day = dayOfTime(reading.at, daily.dayStartHourUtc);
			grouped.get(day)?.push({
				x: reading.at,
				y: reading.value,
				day,
				readings: null,
			});
		}

		const next = new Map(readingsCache.value);
		grouped.forEach((readings, day) => next.set(day, readings));
		readingsCache.value = next;
		axisMotion = 'readings';
	} catch {
		return;
	} finally {
		if (readingsController === controller) {
			readingsController = null;
			readingsRequest = null;
		}
	}
}

function scheduleRender(update = true): void {
	needsUpdate ||= update;

	if (renderFrame !== 0 || typeof window === 'undefined') {
		return;
	}

	renderFrame = window.requestAnimationFrame((time) => {
		renderFrame = 0;
		renderNow(time);
	});
}

function renderNow(time: number): void {
	const shouldUpdate = needsUpdate || axisEase !== null;
	needsUpdate = false;

	if (!ensureChart()) {
		return;
	}

	if (shouldUpdate) {
		updateChart(time);
	} else {
		chart?.draw();
	}

	if (axisEase !== null) {
		scheduleRender();
	}
}

function onPhone(): boolean {
	return phoneQuery?.matches ?? false;
}

function measureRightPadding(canvasBox: HTMLElement | null): number {
	return onPhone() && canvasBox?.parentElement
		? canvasBox.offsetWidth - canvasBox.parentElement.offsetWidth
		: RIGHT_PADDING;
}

function ensureChart(): boolean {
	if (chart) {
		return true;
	}

	if (!canvasRef.value || !isReady.value) {
		return false;
	}

	Chart.register(
		LineController,
		LineElement,
		PointElement,
		LinearScale,
		Filler,
	);
	rightPadding = measureRightPadding(canvasBoxRef.value);
	chart = new Chart<'line', ChartPoint[]>(canvasRef.value, {
		type: 'line',
		data: {
			datasets: [
				{
					data: [],
					borderColor: LINE_COLOR,
					backgroundColor: FILL_COLOR,
					borderWidth: 2,
					fill: 'start',
					pointRadius: 0,
					pointHoverRadius: 0,
					pointHitRadius: 0,
					tension: 0,
					spanGaps: false,
				},
			],
		},
		options: {
			responsive: true,
			maintainAspectRatio: false,
			animation: false,
			parsing: false,
			normalized: true,
			events: [],
			layout: {
				padding: {
					top: LABEL_ROW,
					right: rightPadding,
					left: 0,
					bottom: 0,
				},
			},
			scales: {
				x: {
					type: 'linear',
					afterBuildTicks: buildTimeTicks,
					afterFit: fitTimeAxis,
					ticks: {
						color: TICK_COLOR,
						maxRotation: 0,
						autoSkip: true,
						autoSkipPadding: 12,
						font: { family: FONT_FAMILY, size: 11 },
						callback: (value) =>
							tickLabels.get(Number(value)) ?? '',
					},
					grid: { color: GRID_COLOR },
					border: { color: AXIS_COLOR },
				},
				y: {
					type: 'linear',
					afterBuildTicks: buildValueTicks,
					afterFit: fixYAxisWidth,
					ticks: {
						color: TICK_COLOR,
						precision: 0,
						font: { family: FONT_FAMILY, size: 11 },
						callback: (value) =>
							formatAxisTick.value(Number(value)),
					},
					grid: {
						color: GRID_COLOR,
						tickLength: onPhone()
							? PHONE_AXIS_TICK_LENGTH
							: AXIS_TICK_LENGTH,
					},
					border: { color: AXIS_COLOR },
				},
			},
		},
		plugins: [overlayPlugin],
	});

	return true;
}

function destroyChart(): void {
	chart?.destroy();
	chart = null;
	hatch = null;
	markerHits = [];
	axisEase = null;
	aimedAxis = null;
	drawnAxis = null;
	drawnWindow = null;
}

function onPhoneChange(): void {
	yAxisWidth = 0;
	hideHover();
	destroyChart();
	scheduleRender();
}

function axisForFrame(time: number): AxisRange | null {
	const fit = yAxis.value;
	const motion = axisMotion;
	const sameWindow = windowsEqual(drawnWindow, chartWindow.value);

	axisMotion = 'jump';
	drawnWindow = chartWindow.value;

	if (!fit) {
		return null;
	}

	const target = axisTarget(heldAxis.value, fit);

	if (!axesEqual(target, aimedAxis)) {
		const from = drawnAxis;
		const smooth =
			from !== null &&
			!axesEqual(from, target) &&
			!motionQuery?.matches &&
			(motion === 'ease' || (motion === 'readings' && sameWindow));

		axisEase = smooth ? easeAxisTo(axisEase, from, target, time) : null;
		aimedAxis = target;
	}

	if (axisEase !== null) {
		drawnAxis = easedAxis(axisEase, time);

		if (time - axisEase.start >= AXIS_EASE_MILLISECONDS) {
			axisEase = null;
		}
	} else {
		drawnAxis = target;
	}

	return drawnAxis;
}

function updateChart(time: number): void {
	const current = view.value;
	const range = xRange.value;
	const axis = axisForFrame(time);

	if (!chart || !current || !range || !axis) {
		return;
	}

	const dataset = chart.data.datasets[0];

	if (dataset.data !== current.points) {
		dataset.data = current.points;
	}

	const scales = chart.options.scales;

	if (scales?.x && scales.y) {
		scales.x.min = range.start;
		scales.x.max = range.end;
		scales.y.min = axis.minimum;
		scales.y.max = axis.maximum;

		if (scales.y.ticks) {
			(scales.y.ticks as { stepSize?: number }).stepSize = axis.step;
		}
	}

	chart.update('none');
}

function buildTimeTicks(scale: Scale): void {
	const plotWidth = Math.max(
		120,
		scale.chart.width - yAxisWidth - rightPadding,
	);
	const ticks = timeTicks(
		scale.min,
		scale.max,
		Math.floor(plotWidth / 84),
		view.value?.mode === 'hourly' ? visitorTimeZone() : 'UTC',
	);

	tickLabels = new Map(ticks.map((tick) => [tick.value, tick.label]));
	scale.ticks = ticks.map((tick) => ({ value: tick.value }));
}

function fitTimeAxis(scale: Scale): void {
	if (onPhone()) {
		scale.paddingRight = 0;
	}
}

function keepTimeLabelsInside(target: Chart): void {
	const { ctx: context, chartArea: area } = target;

	context.save();
	context.font = `11px ${FONT_FAMILY}`;

	for (const { label, options } of target.scales.x.getLabelItems(area)) {
		if (options.translation) {
			options.translation[0] = Math.min(
				options.translation[0],
				area.right - context.measureText(String(label)).width / 2,
			);
		}
	}

	context.restore();
}

function buildValueTicks(scale: Scale): void {
	if (drawnAxis) {
		scale.ticks = axisTicks(drawnAxis).map((value) => ({ value }));
	}
}

function widestAxisLabel(
	context: CanvasRenderingContext2D,
	axes: readonly AxisRange[],
): number {
	let widest = 0;

	for (const axis of axes) {
		for (const label of axisLabels(axis, formatAxisTick.value)) {
			widest = Math.max(widest, context.measureText(label).width);
		}
	}

	return widest;
}

function fixYAxisWidth(scale: Scale): void {
	const daily = series.value;
	const axes = [
		yAxis.value,
		heldAxis.value,
		axisEase?.from ?? null,
		axisEase?.to ?? null,
	].filter((axis): axis is AxisRange => axis !== null);

	if (yAxisWidth === 0 && daily) {
		const low = Math.min(...daily.values);
		const high = Math.max(...daily.values);

		axes.push(niceAxis(low, high, false), niceAxis(low, high, true));
	}

	if (axes.length > 0) {
		const context = scale.chart.ctx;

		context.save();
		context.font = `11px ${FONT_FAMILY}`;
		yAxisWidth = Math.max(
			yAxisWidth,
			Math.ceil(widestAxisLabel(context, axes)) +
				(onPhone() ? PHONE_AXIS_ROOM : AXIS_ROOM),
		);
		context.restore();
	}

	if (yAxisWidth > 0) {
		scale.width = yAxisWidth;
	}
}

function hatchPattern(context: CanvasRenderingContext2D): CanvasPattern | string {
	if (hatch) {
		return hatch;
	}

	const tile = document.createElement('canvas');
	tile.width = 8;
	tile.height = 8;
	const tileContext = tile.getContext('2d');

	if (!tileContext) {
		return 'rgba(156, 163, 175, 0.12)';
	}

	tileContext.strokeStyle = 'rgba(156, 163, 175, 0.32)';
	tileContext.lineWidth = 1;
	tileContext.beginPath();
	tileContext.moveTo(0, 8);
	tileContext.lineTo(8, 0);
	tileContext.moveTo(-2, 2);
	tileContext.lineTo(2, -2);
	tileContext.moveTo(6, 10);
	tileContext.lineTo(10, 6);
	tileContext.stroke();
	hatch = context.createPattern(tile, 'repeat');

	return hatch ?? 'rgba(156, 163, 175, 0.12)';
}

function drawGaps(target: Chart): void {
	const current = view.value;
	const range = xRange.value;

	if (!current || !range || current.gaps.length === 0) {
		return;
	}

	const { ctx: context, chartArea: area } = target;
	const xScale = target.scales.x;

	context.save();
	context.beginPath();
	context.rect(
		area.left,
		area.top,
		area.right - area.left,
		area.bottom - area.top,
	);
	context.clip();
	context.font = LABEL_FONT;

	const labelWidth = context.measureText('No data').width;

	for (const gap of current.gaps) {
		if (gap.end <= range.start || gap.start >= range.end) {
			continue;
		}

		const left = Math.max(area.left, xScale.getPixelForValue(gap.start));
		const right = Math.min(area.right, xScale.getPixelForValue(gap.end));
		const width = Math.max(1, right - left);

		context.fillStyle = 'rgba(255, 255, 255, 0.03)';
		context.fillRect(left, area.top, width, area.bottom - area.top);
		context.fillStyle = hatchPattern(context);
		context.fillRect(left, area.top, width, area.bottom - area.top);

		if (width >= labelWidth + 16) {
			const centre = left + width / 2;
			const middle = (area.top + area.bottom) / 2;

			context.fillStyle = 'rgba(20, 20, 20, 0.85)';
			context.fillRect(
				centre - labelWidth / 2 - 5,
				middle - 9,
				labelWidth + 10,
				18,
			);
			context.fillStyle = '#d1d5db';
			context.textAlign = 'center';
			context.textBaseline = 'middle';
			context.fillText('No data', centre, middle);
		}
	}

	context.restore();
}

function drawIsolated(target: Chart): void {
	const current = view.value;
	const range = xRange.value;

	if (!current || !range || current.isolated.length === 0) {
		return;
	}

	const { ctx: context } = target;

	context.save();
	context.fillStyle = LINE_COLOR;

	for (const index of current.isolated) {
		const point = current.points[index];

		if (point.y === null || point.x < range.start || point.x > range.end) {
			continue;
		}

		context.beginPath();
		context.arc(
			target.scales.x.getPixelForValue(point.x),
			target.scales.y.getPixelForValue(point.y),
			2.5,
			0,
			Math.PI * 2,
		);
		context.fill();
	}

	context.restore();
}

function shortLabel(label: string): string {
	return label.length > MAXIMUM_LABEL_CHARACTERS
		? `${label.slice(0, MAXIMUM_LABEL_CHARACTERS - 1)}…`
		: label;
}

function drawMarkers(target: Chart): void {
	markerHits = [];
	const range = xRange.value;
	const window = chartWindow.value;
	const daily = series.value;

	if (
		!showMarkers.value ||
		!range ||
		!window ||
		!daily ||
		props.markers.length === 0
	) {
		return;
	}

	const { ctx: context, chartArea: area } = target;
	const xScale = target.scales.x;
	const pixelFor = (at: number): number =>
		Math.min(
			Math.max(
				Math.round(xScale.getPixelForValue(at)) + 0.5,
				Math.ceil(area.left) + 0.5,
			),
			Math.floor(area.right) - 0.5,
		);
	const placed = placeMarkers(props.markers, range, window, daily);
	const ordered = [...placed].sort(
		(left, right) =>
			(left.marker.style === 'tick' ? 0 : 1) -
			(right.marker.style === 'tick' ? 0 : 1),
	);

	context.save();

	for (const { marker, at } of ordered) {
		const x = pixelFor(at);

		markerHits.push({ x, marker });
		context.beginPath();

		if (marker.style === 'tick') {
			context.strokeStyle = UPDATE_TICK_COLOR;
			context.lineWidth = 1;
			context.setLineDash([]);
			context.moveTo(x, area.bottom);
			context.lineTo(x, area.bottom - 7);
		} else if (marker.style === 'secondary') {
			context.strokeStyle = SECONDARY_COLOR;
			context.lineWidth = 1;
			context.setLineDash([4, 4]);
			context.moveTo(x, area.top);
			context.lineTo(x, area.bottom);
		} else {
			context.strokeStyle = MARKER_COLORS[marker.tone];
			context.lineWidth = 1.25;
			context.setLineDash([]);
			context.moveTo(x, area.top);
			context.lineTo(x, area.bottom);
		}

		context.stroke();
	}

	context.setLineDash([]);
	context.font = LABEL_FONT;
	context.textBaseline = 'middle';
	context.textAlign = 'left';

	const labelled = placed.filter(({ marker }) => marker.style !== 'tick');
	const texts = labelled.map(({ marker }) => shortLabel(marker.label));
	const positions = placeLabels(
		labelled.map((entry, index) => ({
			anchor: pixelFor(entry.at),
			width: context.measureText(texts[index]).width + 10,
			priority: labelPriority(entry),
		})),
		area.left,
		area.right,
	);
	const labelTop = Math.max(0, area.top - LABEL_ROW + 2);

	labelled.forEach(({ marker }, index) => {
		const start = positions[index];

		if (start === null) {
			return;
		}

		const width = context.measureText(texts[index]).width + 10;

		context.fillStyle = 'rgba(20, 20, 20, 0.9)';
		context.fillRect(start, labelTop, width, LABEL_ROW - 6);
		context.fillStyle =
			marker.style === 'secondary'
				? SECONDARY_LABEL_COLOR
				: MARKER_COLORS[marker.tone];
		context.fillText(
			texts[index],
			start + 5,
			labelTop + (LABEL_ROW - 6) / 2 + 0.5,
		);
	});

	context.restore();
}

function drawSelection(target: Chart): void {
	if (!selectionSpan) {
		return;
	}

	const { ctx: context, chartArea: area } = target;
	const left = Math.max(
		area.left,
		target.scales.x.getPixelForValue(selectionSpan.start),
	);
	const right = Math.min(
		area.right,
		target.scales.x.getPixelForValue(selectionSpan.end),
	);

	context.save();
	context.fillStyle = 'rgba(255, 108, 33, 0.16)';
	context.fillRect(
		left,
		area.top,
		Math.max(1, right - left),
		area.bottom - area.top,
	);
	context.strokeStyle = 'rgba(255, 108, 33, 0.7)';
	context.lineWidth = 1;
	context.beginPath();
	context.moveTo(Math.round(left) + 0.5, area.top);
	context.lineTo(Math.round(left) + 0.5, area.bottom);
	context.moveTo(Math.round(right) - 0.5, area.top);
	context.lineTo(Math.round(right) - 0.5, area.bottom);
	context.stroke();
	context.restore();
}

function drawCrosshair(target: Chart): void {
	if (!hoverSample) {
		return;
	}

	const { ctx: context, chartArea: area } = target;
	const x = Math.round(target.scales.x.getPixelForValue(hoverSample.x)) + 0.5;
	const y = target.scales.y.getPixelForValue(hoverSample.y);

	context.save();
	context.strokeStyle = 'rgba(229, 231, 235, 0.45)';
	context.lineWidth = 1;
	context.beginPath();
	context.moveTo(x, area.top);
	context.lineTo(x, area.bottom);
	context.stroke();
	context.beginPath();
	context.arc(x, y, 4.5, 0, Math.PI * 2);
	context.fillStyle = LINE_COLOR;
	context.fill();
	context.lineWidth = 2;
	context.strokeStyle = '#141414';
	context.stroke();
	context.restore();
}

const overlayPlugin: ChartPlugin<'line'> = {
	id: 'seriesChartOverlay',
	afterLayout(target) {
		const left = Math.round(target.chartArea.left);
		const right = Math.round(target.width - target.chartArea.right);

		if (
			left !== plotInsets.value.left ||
			right !== plotInsets.value.right
		) {
			plotInsets.value = { left, right };
		}

		if (onPhone()) {
			keepTimeLabelsInside(target as unknown as Chart);
		}
	},
	beforeDatasetsDraw(target) {
		drawGaps(target as unknown as Chart);
	},
	afterDatasetsDraw(target) {
		const base = target as unknown as Chart;
		drawIsolated(base);
		drawMarkers(base);
		drawSelection(base);
		drawCrosshair(base);
	},
};

function hideHover(): void {
	if (hover.value === null && hoverSample === null) {
		return;
	}

	hover.value = null;
	hoverSample = null;
	scheduleRender(false);
}

function markerDate(marker: ChartMarker): string {
	const day = Math.floor(marker.at / DAY_MILLISECONDS);

	return marker.dateOnly
		? formatDayLabel(day, true)
		: formatInstantLabel(marker.at, true, visitorTimeZone());
}

function localX(event: PointerEvent | MouseEvent): number {
	const bounds = canvasRef.value?.getBoundingClientRect();

	return bounds ? event.clientX - bounds.left : 0;
}

function updateHover(pixel: number): void {
	const current = view.value;
	const range = xRange.value;
	const daily = series.value;

	if (!chart || !current || !range || !daily) {
		return;
	}

	const area = chart.chartArea;
	const pointer = clamp(pixel, area.left, area.right);
	const index = nearestIndex(
		current.samples,
		chart.scales.x.getValueForPixel(pointer) ?? range.start,
		range.start,
		range.end,
	);

	if (index < 0) {
		hideHover();

		return;
	}

	const sample = current.samples[index];
	const previous = index > 0 ? current.samples[index - 1] : null;
	const hourly = current.mode === 'hourly';
	const sampleX = chart.scales.x.getPixelForValue(sample.x);
	let change: string | null = null;

	if (previous) {
		const otherYear = yearOfDay(previous.day) !== yearOfDay(sample.day);
		const since = hourly
			? formatSinceLabel(previous.x, sample.x, visitorTimeZone())
			: pointSince(previous.day, otherYear);
		const unit = props.pointChangeLabel ? ` ${props.pointChangeLabel}` : '';
		change = `${formatSigned(sample.y - previous.y, formatChangeValue.value)}${unit} since ${since}`;
	}

	const readings =
		!hourly &&
		sample.readings !== null &&
		sample.readings < FULL_DAY_READINGS &&
		sample.day !== daily.last
			? `${sample.readings} of ${FULL_DAY_READINGS} readings`
			: null;
	const nearby = markerHits
		.map((hit) => ({ hit, distance: Math.abs(hit.x - pointer) }))
		.filter((entry) => entry.distance <= MARKER_HOVER_PIXELS)
		.sort((left, right) => left.distance - right.distance)
		.map(
			(entry) =>
				`${entry.hit.marker.title} · ${markerDate(entry.hit.marker)}`,
		);
	const markers =
		nearby.length > 4
			? [...nearby.slice(0, 3), `and ${nearby.length - 3} more`]
			: nearby;

	hoverSample = sample;
	hover.value = {
		left: sampleX,
		top: area.top,
		flip:
			sampleX >
			(onPhone() ? chart.width : area.left + area.right) / 2,
		title: hourly
			? formatInstantLabel(sample.x, true, visitorTimeZone())
			: pointTitle(sample.day),
		value: `${props.formatValue(sample.y)} ${valueLabelFor(sample.y)}`,
		change,
		readings,
		note: props.pointNote ? props.pointNote(formatDay(sample.day)) : null,
		markers,
	};
	scheduleRender(false);
}

function updateSelection(drag: SelectionDrag): void {
	const daily = series.value;
	const range = xRange.value;

	if (!chart || !daily || !range) {
		return;
	}

	const xScale = chart.scales.x;
	const first =
		xScale.getValueForPixel(Math.min(drag.startPixel, drag.currentPixel)) ??
		range.start;
	const second =
		xScale.getValueForPixel(Math.max(drag.startPixel, drag.currentPixel)) ??
		range.end;
	const picked = clampWindow(
		dayOfTime(first, daily.dayStartHourUtc),
		dayOfTime(Math.min(second, range.end - 1), daily.dayStartHourUtc),
		daily,
	);

	selection.value = { from: picked.from, to: picked.to };
	selectionSpan = {
		start: Math.max(
			dayStart(picked.from, daily.dayStartHourUtc),
			range.start,
		),
		end: Math.min(
			dayStart(picked.to + 1, daily.dayStartHourUtc),
			range.end,
		),
	};
	scheduleRender(false);
}

function clearSelection(): void {
	selection.value = null;
	selectionSpan = null;
	scheduleRender(false);
}

function cancelSelection(): void {
	const drag = selectionDrag;
	selectionDrag = null;

	if (drag) {
		try {
			canvasBoxRef.value?.releasePointerCapture(drag.id);
		} catch {
			clearSelection();
		}
	}

	clearSelection();
}

function onChartPointerDown(event: PointerEvent): void {
	if (!chart || !isReady.value) {
		return;
	}

	const x = localX(event);
	pointerOverChart = true;
	lastPointerType = event.pointerType;

	if (event.pointerType === 'touch') {
		updateHover(x);

		return;
	}

	if (event.button !== 0) {
		return;
	}

	const area = chart.chartArea;
	const pixel = clamp(x, area.left, area.right);

	selectionDrag = {
		id: event.pointerId,
		startPixel: pixel,
		currentPixel: pixel,
		active: false,
	};
	canvasBoxRef.value?.setPointerCapture(event.pointerId);
}

function onChartPointerMove(event: PointerEvent): void {
	if (!chart || !isReady.value) {
		return;
	}

	pointerOverChart = true;
	const x = localX(event);
	const drag = selectionDrag;

	if (drag && event.pointerId === drag.id) {
		const area = chart.chartArea;
		drag.currentPixel = clamp(x, area.left, area.right);

		if (
			!drag.active &&
			Math.abs(drag.currentPixel - drag.startPixel) >= SELECT_THRESHOLD
		) {
			drag.active = true;
			hideHover();
		}

		if (drag.active) {
			updateSelection(drag);

			return;
		}
	}

	updateHover(x);
}

function onChartPointerUp(event: PointerEvent): void {
	const drag = selectionDrag;

	if (!drag || event.pointerId !== drag.id) {
		return;
	}

	selectionDrag = null;

	try {
		canvasBoxRef.value?.releasePointerCapture(drag.id);
	} catch {
		selectionSpan = null;
	}

	const picked = selection.value;
	clearSelection();

	if (drag.active && picked) {
		applyWindow(
			{ from: picked.from, to: picked.to, tail: null },
			{ push: true },
		);
	}
}

function onChartPointerCancel(event: PointerEvent): void {
	if (selectionDrag && selectionDrag.id === event.pointerId) {
		cancelSelection();
	}

	hideHover();
}

function onChartPointerLeave(event: PointerEvent): void {
	pointerOverChart = false;

	if (event.pointerType !== 'touch' && !selectionDrag) {
		hideHover();
	}
}

function onChartPointerEnter(): void {
	pointerOverChart = true;
}

function onChartContextMenu(event: MouseEvent): void {
	const bounds = canvasRef.value?.getBoundingClientRect();

	if (
		!chart ||
		!bounds ||
		!isReady.value ||
		zoomStack.value.length === 0 ||
		lastPointerType === 'touch'
	) {
		return;
	}

	const area = chart.chartArea;
	const x = event.clientX - bounds.left;
	const y = event.clientY - bounds.top;

	if (x < area.left || x > area.right || y < area.top || y > area.bottom) {
		return;
	}

	event.preventDefault();

	if (selectionDrag) {
		cancelSelection();
	}

	back();
}

function shownRange(): DownloadRange {
	const from = fromValue.value || firstDate.value || '';
	const to = toValue.value || lastDate.value || '';

	return {
		from,
		to,
		full: from === firstDate.value && to === lastDate.value,
	};
}

const downloadHref = computed(() =>
	downloadReady.value ? (props.download?.(shownRange()) ?? null) : null,
);

function onDownloadClick(event: MouseEvent): void {
	const link = event.currentTarget;

	if (
		!(link instanceof HTMLAnchorElement) ||
		!link.hasAttribute('href') ||
		event.defaultPrevented ||
		event.button !== 0 ||
		event.altKey ||
		event.ctrlKey ||
		event.metaKey ||
		event.shiftKey
	) {
		return;
	}

	if (downloadController !== null) {
		event.preventDefault();

		return;
	}

	const address = new URL(link.href, window.location.href);

	if (address.origin !== window.location.origin) {
		return;
	}

	event.preventDefault();

	const controller = new AbortController();
	downloadController = controller;

	void saveThroughBlob(address.href, 'json', controller.signal).then(
		(result) => {
			if (downloadController === controller) {
				downloadController = null;
			}

			if (result === 'failed') {
				startPlainDownload(address.href);
			}
		},
	);
}

function isEditable(element: Element | null): boolean {
	if (!element) {
		return false;
	}

	return element.matches(
		'input, textarea, select, [contenteditable=""], [contenteditable="true"]',
	);
}

function onDocumentKeydown(event: KeyboardEvent): void {
	if (event.key !== 'Escape' || event.defaultPrevented || !isReady.value) {
		return;
	}

	if (selectionDrag) {
		cancelSelection();
		event.preventDefault();

		return;
	}

	const active = document.activeElement;
	const focusInside =
		!!rootRef.value && !!active && rootRef.value.contains(active);

	if (
		!focusInside &&
		(!pointerOverChart || (active !== document.body && isEditable(active)))
	) {
		return;
	}

	if (zoomStack.value.length === 0) {
		return;
	}

	event.preventDefault();
	back();
}

function onDocumentPointerDown(event: PointerEvent): void {
	if (
		hover.value &&
		canvasBoxRef.value &&
		!canvasBoxRef.value.contains(event.target as Node)
	) {
		hideHover();
	}
}

function startOverviewDrag(
	mode: OverviewDrag['mode'],
	event: PointerEvent,
): void {
	const daily = series.value;
	const current = chartWindow.value;

	if (
		!isReady.value ||
		!daily ||
		!current ||
		trackWidth.value <= 0 ||
		(event.pointerType === 'mouse' && event.button !== 0)
	) {
		return;
	}

	event.preventDefault();
	beginGesture();

	const element = event.currentTarget as HTMLElement;
	element.setPointerCapture(event.pointerId);
	overviewDrag = {
		id: event.pointerId,
		mode,
		originX: event.clientX,
		origin: { ...current },
		pixelsPerDay: trackWidth.value / (daily.last - daily.first + 1),
		element,
	};
	overviewDragging.value = true;
	hideHover();
}

function onTrackPointerDown(event: PointerEvent): void {
	const daily = series.value;
	const current = chartWindow.value;
	const track = trackRef.value;

	if (
		!isReady.value ||
		!daily ||
		!current ||
		!track ||
		trackWidth.value <= 0 ||
		(event.pointerType === 'mouse' && event.button !== 0)
	) {
		return;
	}

	const bounds = track.getBoundingClientRect();
	const pixelsPerDay = trackWidth.value / (daily.last - daily.first + 1);
	const day = daily.first + Math.floor((event.clientX - bounds.left) / pixelsPerDay);
	const length = windowLength(current);
	const from = clamp(
		day - Math.floor((length - 1) / 2),
		daily.first,
		daily.last - length + 1,
	);

	beginGesture();
	applyWindow(
		{ from, to: from + length - 1, tail: null },
		{ delay: 300, gesture: true },
	);
	startOverviewDrag('pan', event);
}

function onOverviewPointerMove(event: PointerEvent): void {
	const drag = overviewDrag;
	const daily = series.value;

	if (!drag || event.pointerId !== drag.id || !daily) {
		return;
	}

	const delta = Math.round((event.clientX - drag.originX) / drag.pixelsPerDay);

	if (delta === 0 && windowsEqual(drag.origin, chartWindow.value)) {
		return;
	}

	const { from, to } = drag.origin;
	let next: ChartWindow;

	if (drag.mode === 'pan') {
		const span = to - from;
		const start = clamp(from + delta, daily.first, daily.last - span);
		next = {
			from: start,
			to: start + span,
			tail: delta === 0 ? drag.origin.tail : null,
		};
	} else if (drag.mode === 'start') {
		next = {
			from: clamp(from + delta, daily.first, to),
			to,
			tail: delta === 0 ? drag.origin.tail : null,
		};
	} else {
		next = {
			from,
			to: clamp(to + delta, from, daily.last),
			tail: delta === 0 ? drag.origin.tail : null,
		};
	}

	applyWindow(next, { delay: 300, gesture: true });
}

function endOverviewDrag(event: PointerEvent): void {
	const drag = overviewDrag;

	if (!drag || event.pointerId !== drag.id) {
		return;
	}

	overviewDrag = null;
	overviewDragging.value = false;

	try {
		drag.element.releasePointerCapture(drag.id);
	} catch {
		overviewDragging.value = false;
	}

	mirrorUrlNow();
	scheduleReadings(0);
	endGesture();
	announceWindow();
}

function onHandleKeydown(edge: 'start' | 'end', event: KeyboardEvent): void {
	const daily = series.value;
	const current = chartWindow.value;

	if (!daily || !current) {
		return;
	}

	const step = event.shiftKey ? 7 : 1;
	let target: number;
	const value = edge === 'start' ? current.from : current.to;

	switch (event.key) {
		case 'ArrowLeft':
		case 'ArrowDown':
			target = value - step;
			break;
		case 'ArrowRight':
		case 'ArrowUp':
			target = value + step;
			break;
		case 'PageDown':
			target = value - 30;
			break;
		case 'PageUp':
			target = value + 30;
			break;
		case 'Home':
			target = edge === 'start' ? daily.first : current.from;
			break;
		case 'End':
			target = edge === 'start' ? current.to : daily.last;
			break;
		default:
			return;
	}

	event.preventDefault();
	beginGesture();
	applyWindow(
		edge === 'start'
			? {
				  from: clamp(target, daily.first, current.to),
				  to: current.to,
				  tail: null,
			  }
			: {
				  from: current.from,
				  to: clamp(target, current.from, daily.last),
				  tail: null,
			  },
		{ delay: 250, gesture: true },
	);
	clearKeyGesture();
	keyGestureTimer = setTimeout(() => {
		keyGestureTimer = null;
		endGesture();
		announceWindow();
	}, KEY_GESTURE_MILLISECONDS);
}

function drawOverview(): void {
	const canvas = overviewRef.value;
	const daily = series.value;
	const current = dailyView.value;

	if (!canvas || typeof window === 'undefined') {
		return;
	}

	const width = canvas.clientWidth;
	const height = canvas.clientHeight;
	const ratio = window.devicePixelRatio || 1;

	canvas.width = Math.max(1, Math.round(width * ratio));
	canvas.height = Math.max(1, Math.round(height * ratio));

	const context = canvas.getContext('2d');

	if (!context) {
		return;
	}

	context.setTransform(ratio, 0, 0, ratio, 0, 0);
	context.clearRect(0, 0, width, height);

	if (!daily || !current || width <= 0 || height <= 0) {
		return;
	}

	const extentStart = dayStart(daily.first, daily.dayStartHourUtc);
	const extentEnd = dayStart(daily.last + 1, daily.dayStartHourUtc);
	const low = Math.min(...daily.values);
	const high = Math.max(...daily.values);
	const xOf = (timestamp: number): number =>
		((timestamp - extentStart) / (extentEnd - extentStart)) * width;
	const yOf = (value: number): number =>
		height -
		4 -
		(high === low ? 0.5 : (value - low) / (high - low)) * (height - 10);

	context.fillStyle = 'rgba(156, 163, 175, 0.18)';

	for (const gap of current.gaps) {
		context.fillRect(
			xOf(gap.start),
			0,
			Math.max(1, xOf(gap.end) - xOf(gap.start)),
			height,
		);
	}

	const segments: { x: number; y: number }[][] = [];
	let segment: { x: number; y: number }[] = [];

	for (const point of current.points) {
		if (point.y === null) {
			if (segment.length) {
				segments.push(segment);
			}

			segment = [];
			continue;
		}

		segment.push({ x: xOf(point.x), y: yOf(point.y) });
	}

	if (segment.length) {
		segments.push(segment);
	}

	for (const line of segments) {
		if (line.length === 1) {
			context.fillStyle = LINE_COLOR;
			context.beginPath();
			context.arc(line[0].x, line[0].y, 1.5, 0, Math.PI * 2);
			context.fill();
			continue;
		}

		context.beginPath();
		context.moveTo(line[0].x, height);

		for (const point of line) {
			context.lineTo(point.x, point.y);
		}

		context.lineTo(line[line.length - 1].x, height);
		context.closePath();
		context.fillStyle = 'rgba(197, 72, 4, 0.22)';
		context.fill();

		context.beginPath();
		line.forEach((point, index) =>
			index === 0
				? context.moveTo(point.x, point.y)
				: context.lineTo(point.x, point.y),
		);
		context.strokeStyle = 'rgba(255, 108, 33, 0.85)';
		context.lineWidth = 1.25;
		context.stroke();
	}
}

watch(series, (next, previous) => {
	if (mounted.value && !(previous && carryWindow(previous))) {
		initialiseWindow();
	}
});

watch(status, (value) => {
	if (value === 'empty') {
		destroyChart();
	}
});

watch(yAxis, (fit) => {
	const held = heldAxis.value;

	if (!held || !fit) {
		return;
	}

	const grown = stepAxisHold(held, fit, fromZero.value);

	if (grown !== held) {
		heldAxis.value = grown;
		axisMotion = 'ease';
	}
});

watch([view, xRange, yAxis, heldAxis, visitorTimeZone], () => scheduleRender());

watch([showMarkers, () => props.markers], () => scheduleRender(false));

watch(dailyView, () => nextTick(drawOverview));

watch(trackRef, (element, previous) => {
	if (previous) {
		trackObserver?.unobserve(previous);
	}

	if (element) {
		trackObserver?.observe(element);
	}
});

onMounted(() => {
	readStoredChoices();
	mounted.value = true;
	motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
	phoneQuery = window.matchMedia(PHONE_MEDIA_QUERY);
	phoneQuery.addEventListener('change', onPhoneChange);

	trackObserver = new ResizeObserver((entries) => {
		const entry = entries[entries.length - 1];
		trackWidth.value = entry ? entry.contentRect.width : 0;
		drawOverview();
	});

	if (trackRef.value) {
		trackObserver.observe(trackRef.value);
	}

	document.addEventListener('keydown', onDocumentKeydown);
	document.addEventListener('pointerdown', onDocumentPointerDown);

	if (series.value) {
		initialiseWindow();
	}
});

onBeforeUnmount(() => {
	mounted.value = false;

	if (renderFrame !== 0) {
		window.cancelAnimationFrame(renderFrame);
		renderFrame = 0;
	}

	if (urlTimer !== null) {
		clearTimeout(urlTimer);
		urlTimer = null;
	}

	clearKeyGesture();
	abortReadings();
	downloadController?.abort();
	downloadController = null;
	destroyChart();
	trackObserver?.disconnect();
	trackObserver = null;
	phoneQuery?.removeEventListener('change', onPhoneChange);
	phoneQuery = null;
	document.removeEventListener('keydown', onDocumentKeydown);
	document.removeEventListener('pointerdown', onDocumentPointerDown);
});
</script>

<template>
	<div
		ref="rootRef"
		class="series-chart"
		:class="{ 'series-chart--more': moreOpen }"
	>
		<p v-if="status === 'empty'" class="series-chart__empty">
			{{ emptyMessage }}
		</p>

		<template v-else>
			<div class="series-chart__controls">
				<div
					class="series-chart__presets"
					role="group"
					:aria-label="`${label} range`"
				>
					<ScrollRow>
						<button
							v-for="preset in visiblePresets"
							:key="preset.id"
							type="button"
							class="series-chart__preset"
							:class="
								currentPreset === preset.id
									? 'series-chart__preset--active'
									: 'series-chart__preset--inactive'
							"
							:aria-pressed="currentPreset === preset.id"
							:disabled="!isReady"
							@click="choosePreset(preset.id)"
						>
							{{ preset.label }}
						</button>
					</ScrollRow>
				</div>

				<button
					type="button"
					class="series-chart__more"
					:aria-expanded="moreOpen"
					:aria-controls="`${datesId} ${actionsId} ${overviewId}`"
					@click="moreOpen = !moreOpen"
				>
					More
					<svg
						class="series-chart__more-icon"
						width="12"
						height="12"
						viewBox="0 0 12 12"
						fill="none"
						stroke="currentColor"
						stroke-width="1.8"
						stroke-linecap="round"
						stroke-linejoin="round"
						aria-hidden="true"
					>
						<path d="M2.5 4.5 6 8l3.5-3.5" />
					</svg>
				</button>

				<div :id="datesId" class="series-chart__dates">
					<label class="series-chart__date">
						<span class="series-chart__date-label">From</span>
						<input
							class="series-chart__date-input"
							type="date"
							:value="fromValue"
							:min="firstDate"
							:max="lastDate"
							:disabled="!isReady"
							autocomplete="off"
							data-1p-ignore
							data-lpignore="true"
							data-bwignore
							data-form-type="other"
							@change="onDateChange('from', $event)"
						/>
					</label>
					<label class="series-chart__date">
						<span class="series-chart__date-label">To</span>
						<input
							class="series-chart__date-input"
							type="date"
							:value="toValue"
							:min="firstDate"
							:max="lastDate"
							:disabled="!isReady"
							autocomplete="off"
							data-1p-ignore
							data-lpignore="true"
							data-bwignore
							data-form-type="other"
							@change="onDateChange('to', $event)"
						/>
					</label>
				</div>

				<div :id="actionsId" class="series-chart__tools">
					<div class="series-chart__actions">
						<button
							type="button"
							class="series-chart__action"
							:disabled="!isReady || zoomStack.length === 0"
							@click="back"
						>
							Back
						</button>
						<button
							type="button"
							class="series-chart__action"
							:disabled="!isReady"
							@click="reset"
						>
							Reset
						</button>
						<button
							v-if="markerToggle"
							type="button"
							class="series-chart__toggle"
							:class="{ 'series-chart__toggle--on': showMarkers }"
							:aria-pressed="showMarkers"
							:disabled="!isReady"
							@click="toggleMarkers"
						>
							Markers
						</button>
					</div>
					<div class="series-chart__mode">
						<span class="series-chart__mode-label">Chart</span>
						<button
							type="button"
							class="series-chart__action series-chart__mode-button"
							:aria-label="modeLabel"
							:disabled="!isReady"
							@click="toggleFromZero"
						>
							<span
								class="series-chart__mode-text"
								:class="{
									'series-chart__mode-text--hidden': !fromZero,
								}"
								>Absolute</span
							>
							<span
								class="series-chart__mode-text"
								:class="{
									'series-chart__mode-text--hidden': fromZero,
								}"
								>Relative</span
							>
						</button>
					</div>
					<a
						v-if="download"
						class="series-chart__action series-chart__action--icon"
						:href="downloadHref ?? undefined"
						:aria-disabled="
							downloadHref === null ? 'true' : undefined
						"
						:aria-label="downloadLabel"
						:title="downloadLabel"
						download
						rel="nofollow"
						@click="onDownloadClick"
					>
						<svg
							class="series-chart__action-icon"
							width="16"
							height="16"
							viewBox="0 0 16 16"
							fill="none"
							stroke="currentColor"
							stroke-width="1.6"
							stroke-linecap="round"
							stroke-linejoin="round"
							aria-hidden="true"
						>
							<path d="M8 2.25v7.5" />
							<path d="M4.75 6.75 8 10l3.25-3.25" />
							<path d="M2.5 10.5v2a1.25 1.25 0 0 0 1.25 1.25h8.5a1.25 1.25 0 0 0 1.25-1.25v-2" />
						</svg>
					</a>
				</div>
			</div>

			<p
				class="series-chart__summary"
				:class="{ 'series-chart__summary--selecting': selectionParts }"
			>
				<template v-if="selectionParts">
					<span class="series-chart__summary-line"
						>{{ selectionParts.range }}:</span
					>{{ ' ' }}
					<span class="series-chart__summary-line">{{
						selectionParts.figure
					}}</span>
					<span class="series-chart__summary-line" />
				</template>
				<template v-else-if="summaryParts">
					<span
						class="series-chart__summary-line series-chart__summary-range"
						>{{ summaryParts.range }}:</span
					>{{ ' ' }}
					<span
						v-if="summaryParts.change"
						class="series-chart__summary-line series-chart__summary-change"
						:class="{
							'series-chart__summary-change--up':
								summaryParts.direction > 0,
							'series-chart__summary-change--down':
								summaryParts.direction < 0,
						}"
						>{{ summaryParts.change }}</span
					>
					<span
						v-else-if="summaryParts.value"
						class="series-chart__summary-line series-chart__summary-value"
						>{{ summaryParts.value }}</span
					>
					<span
						v-else
						class="series-chart__summary-line series-chart__summary-peak"
						>no data</span
					>{{ ' ' }}
					<span
						class="series-chart__summary-line series-chart__summary-peak"
						>{{
							summaryParts.change ? summaryParts.peak : ''
						}}</span
					>
				</template>
				<template v-else>
					<span class="series-chart__summary-line" />
					<span class="series-chart__summary-line" />
					<span class="series-chart__summary-line" />
				</template>
			</p>

			<p v-for="note in notes" :key="note" class="series-chart__note">
				{{ note }}
			</p>

			<div class="series-chart__main">
				<div
					ref="canvasBoxRef"
					class="series-chart__canvas-box"
					:class="{ 'series-chart__canvas-box--hidden': !isReady }"
					@pointerdown="onChartPointerDown"
					@pointermove="onChartPointerMove"
					@pointerup="onChartPointerUp"
					@pointercancel="onChartPointerCancel"
					@pointerleave="onChartPointerLeave"
					@pointerenter="onChartPointerEnter"
					@contextmenu="onChartContextMenu"
					@dblclick="reset"
				>
					<canvas
						ref="canvasRef"
						class="series-chart__canvas"
						role="img"
						:aria-label="canvasLabel"
					/>
				</div>

				<div v-if="status === 'failed'" class="series-chart__message">
					<p>{{ failedMessage }}</p>
					<button
						type="button"
						class="series-chart__retry"
						@click="emit('retry')"
					>
						Retry
					</button>
				</div>
				<div
					v-else-if="!isReady"
					class="series-chart__skeleton"
					aria-hidden="true"
				/>

				<div
					v-if="hover"
					class="series-chart__tooltip"
					:class="{ 'series-chart__tooltip--flip': hover.flip }"
					:style="{ left: `${hover.left}px`, top: `${hover.top}px` }"
					aria-hidden="true"
				>
					<p class="series-chart__tooltip-title">{{ hover.title }}</p>
					<p class="series-chart__tooltip-value">{{ hover.value }}</p>
					<p v-if="hover.change" class="series-chart__tooltip-line">
						{{ hover.change }}
					</p>
					<p v-if="hover.readings" class="series-chart__tooltip-line">
						{{ hover.readings }}
					</p>
					<p v-if="hover.note" class="series-chart__tooltip-line">
						{{ hover.note }}
					</p>
					<p
						v-for="marker in hover.markers"
						:key="marker"
						class="series-chart__tooltip-marker"
					>
						{{ marker }}
					</p>
				</div>
			</div>

			<div :id="overviewId" class="series-chart__overview">
				<div
					ref="trackRef"
					class="series-chart__track"
					:style="{
						left: `${plotInsets.left}px`,
						right: `${plotInsets.right}px`,
					}"
					@pointerdown="onTrackPointerDown"
					@pointermove="onOverviewPointerMove"
					@pointerup="endOverviewDrag"
					@pointercancel="endOverviewDrag"
				>
					<canvas
						ref="overviewRef"
						class="series-chart__overview-canvas"
						aria-hidden="true"
					/>
					<div
						v-if="!isReady && status !== 'failed'"
						class="series-chart__overview-skeleton"
						aria-hidden="true"
					/>
					<template
						v-if="
							isReady && overviewGeometry && series && chartWindow
						"
					>
						<div
							class="series-chart__shade"
							:style="{
								left: '0px',
								width: `${overviewGeometry.left}px`,
							}"
						/>
						<div
							class="series-chart__shade"
							:style="{
								left: `${overviewGeometry.right}px`,
								right: '0px',
							}"
						/>
						<div
							class="series-chart__window"
							:class="{
								'series-chart__window--dragging':
									overviewDragging,
							}"
							:style="{
								left: `${overviewGeometry.left}px`,
								width: `${Math.max(2, overviewGeometry.right - overviewGeometry.left)}px`,
							}"
						/>
						<div
							v-if="overviewGeometry.compact"
							class="series-chart__lens"
							:style="{
								left: `${overviewGeometry.lensStart}px`,
								width: `${overviewGeometry.lensEnd - overviewGeometry.lensStart}px`,
							}"
						/>
						<div
							class="series-chart__pan"
							:style="{
								left: `${overviewGeometry.bodyStart}px`,
								width: `${overviewGeometry.bodyEnd - overviewGeometry.bodyStart}px`,
							}"
							@pointerdown.stop="startOverviewDrag('pan', $event)"
						/>
						<div
							class="series-chart__handle"
							role="slider"
							tabindex="0"
							aria-label="Start of the visible range"
							aria-orientation="horizontal"
							:aria-valuemin="0"
							:aria-valuemax="chartWindow.to - series.first"
							:aria-valuenow="chartWindow.from - series.first"
							:aria-valuetext="
								formatDayLabel(chartWindow.from, true)
							"
							:style="{
								left: `${overviewGeometry.startHandle}px`,
								width: `${overviewGeometry.handle}px`,
							}"
							@pointerdown.stop="
								startOverviewDrag('start', $event)
							"
							@keydown="onHandleKeydown('start', $event)"
						>
							<span class="series-chart__grip" />
						</div>
						<div
							class="series-chart__handle"
							role="slider"
							tabindex="0"
							aria-label="End of the visible range"
							aria-orientation="horizontal"
							:aria-valuemin="chartWindow.from - series.first"
							:aria-valuemax="series.last - series.first"
							:aria-valuenow="chartWindow.to - series.first"
							:aria-valuetext="
								formatDayLabel(chartWindow.to, true)
							"
							:style="{
								left: `${overviewGeometry.endHandle}px`,
								width: `${overviewGeometry.handle}px`,
							}"
							@pointerdown.stop="startOverviewDrag('end', $event)"
							@keydown="onHandleKeydown('end', $event)"
						>
							<span
								class="series-chart__grip"
								:style="{ left: `${overviewGeometry.endGrip}px` }"
							/>
						</div>
					</template>
				</div>
			</div>
		</template>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.series-chart {
	@apply flex flex-col gap-2;
}

.series-chart__empty {
	@apply rounded-lg px-4 py-10 text-center text-sm text-gray-400;
	background: #1c1c1c;
}

.series-chart__controls {
	@apply flex flex-wrap items-center gap-x-3 gap-y-2;
}

.series-chart__presets {
	@apply flex flex-wrap gap-1.5;
}

.series-chart__preset {
	@apply rounded-full px-3 py-1 text-sm font-medium transition-colors duration-100 sm:px-4;
}

.series-chart__preset--active {
	background: #c54704;
	color: #fff;
	border: 1px solid #c54704;
}

.series-chart__preset--inactive {
	@apply bg-neutral-800 text-gray-400;
	border: 1px solid #333;
}

.series-chart__preset--inactive:not(:disabled):hover {
	background: #3a2010;
	color: #ff6c21;
	border-color: rgba(255, 108, 33, 0.3);
}

.series-chart__preset:disabled,
.series-chart__action:disabled,
.series-chart__action[aria-disabled='true'],
.series-chart__toggle:disabled {
	@apply cursor-default opacity-50;
}

.series-chart__preset:focus-visible,
.series-chart__action:focus-visible,
.series-chart__toggle:focus-visible,
.series-chart__retry:focus-visible,
.series-chart__date-input:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.series-chart__dates {
	@apply flex flex-wrap gap-1.5;
}

.series-chart__date {
	@apply flex items-center gap-1.5 rounded-full bg-neutral-800 px-3 py-1 text-sm text-gray-400;
	border: 1px solid #333;
}

.series-chart__date-label {
	@apply text-xs tracking-wider text-gray-500 uppercase;
}

.series-chart__date-input {
	@apply bg-transparent text-sm text-gray-200;
	border: none;
	padding: 0;
	width: 7.5rem;
	color-scheme: dark;
}

.series-chart__date-input:disabled {
	@apply opacity-50;
}

.series-chart__tools {
	@apply flex flex-auto items-end gap-x-3;
}

.series-chart__actions {
	@apply flex min-w-0 flex-wrap gap-1.5;
}

.series-chart__action,
.series-chart__toggle {
	@apply rounded-full bg-neutral-800 px-3 py-1 text-sm text-gray-300 transition-colors duration-100;
	border: 1px solid #333;
}

@media (hover: hover) {
	.series-chart__action:not(:disabled, [aria-disabled='true']):hover {
		background: #3a2010;
		color: #ff6c21;
		border-color: rgba(255, 108, 33, 0.3);
	}
}

.series-chart__action:not(:disabled, [aria-disabled='true']):active {
	background: #3a2010;
	color: #ff6c21;
	border-color: rgba(255, 108, 33, 0.3);
}

.series-chart__toggle:not(:disabled):hover {
	@apply bg-neutral-700 text-gray-100;
	border-color: #4a4a4a;
}

.series-chart__toggle--on {
	color: #fb923c;
	background: rgba(197, 71, 4, 0.18);
	border-color: rgba(255, 108, 33, 0.45);
}

.series-chart__toggle--on:not(:disabled):hover {
	color: #ff6c21;
	background: rgba(197, 71, 4, 0.3);
	border-color: rgba(255, 108, 33, 0.6);
}

.series-chart__mode {
	@apply ml-auto flex flex-none items-center gap-1.5;
}

.series-chart__mode-label {
	@apply text-xs tracking-wider text-gray-500 uppercase;
}

.series-chart__mode-button {
	@apply inline-grid flex-none content-center justify-items-center;
	border-radius: 15px;
}

.series-chart__mode-text {
	grid-area: 1 / 1;
}

.series-chart__mode-text--hidden {
	visibility: hidden;
}

.series-chart__action--icon {
	@apply inline-flex flex-none items-center justify-center p-0;
	width: 30px;
	height: 30px;
	border-radius: 15px;
}

.series-chart__action-icon {
	@apply flex-none;
}

.series-chart__summary {
	@apply flex flex-col text-sm text-gray-300 tabular-nums;
}

.series-chart__summary-line {
	@apply block h-5 truncate leading-5;
}

.series-chart__summary--selecting {
	@apply font-medium;
	color: #fb923c;
}

.series-chart__summary-range {
	@apply text-gray-400;
}

.series-chart__summary-change {
	@apply font-semibold text-gray-100;
}

.series-chart__summary-change--up {
	color: #4ade80;
}

.series-chart__summary-change--down {
	color: #f87171;
}

.series-chart__summary-peak {
	@apply text-gray-400;
}

.series-chart__summary-value {
	@apply font-semibold text-gray-100;
}

.series-chart__note {
	@apply -mt-1 text-xs text-gray-400;
}

.series-chart__main {
	@apply relative h-[260px] sm:h-[360px];
}

.series-chart__canvas-box {
	@apply relative h-full w-full select-none;
	touch-action: pan-y;
}

.series-chart__canvas-box--hidden {
	visibility: hidden;
}

.series-chart__canvas {
	@apply block;
}

.series-chart__skeleton {
	@apply absolute inset-0 animate-pulse rounded-lg;
	background: #222222;
}

.series-chart__message {
	@apply absolute inset-0 flex flex-col items-center justify-center gap-3 rounded-lg text-sm text-gray-300;
	background: #1c1c1c;
}

.series-chart__retry {
	@apply rounded-full border border-orange-600 px-4 py-1 text-sm text-orange-400 transition hover:bg-orange-600 hover:text-white;
}

.series-chart__tooltip {
	@apply pointer-events-none absolute z-10 flex max-w-[16rem] flex-col gap-0.5 rounded-md px-3 py-2 text-xs;
	transform: translateX(14px);
	background: rgba(30, 30, 30, 0.95);
	border: 1px solid rgba(255, 108, 33, 0.3);
	color: #d1d5db;
}

.series-chart__tooltip--flip {
	transform: translateX(calc(-100% - 14px));
}

.series-chart__tooltip-title {
	@apply font-semibold whitespace-nowrap;
	color: #ff6c21;
}

.series-chart__tooltip-value {
	@apply text-sm font-semibold whitespace-nowrap text-gray-100 tabular-nums;
}

.series-chart__tooltip-line {
	@apply whitespace-nowrap text-gray-300 tabular-nums;
}

.series-chart__tooltip-marker {
	@apply mt-0.5 border-t pt-0.5 text-gray-200;
	border-color: rgba(255, 255, 255, 0.08);
}

.series-chart__overview {
	@apply relative h-14 overflow-hidden;
}

.series-chart__track {
	@apply absolute top-0 bottom-0;
	touch-action: pan-y;
}

.series-chart__overview-canvas {
	@apply absolute inset-0 block h-full w-full rounded;
	background: #1a1a1a;
}

.series-chart__overview-skeleton {
	@apply absolute inset-0 animate-pulse rounded;
	background: #222222;
}

.series-chart__shade {
	@apply pointer-events-none absolute top-0 bottom-0;
	background: rgba(10, 10, 10, 0.55);
}

.series-chart__window {
	@apply pointer-events-none absolute top-0 bottom-0;
	border-left: 2px solid #ff6c21;
	border-right: 2px solid #ff6c21;
	background: rgba(255, 108, 33, 0.08);
}

.series-chart__window--dragging {
	background: rgba(255, 108, 33, 0.16);
}

.series-chart__lens {
	@apply pointer-events-none absolute top-0 bottom-0 rounded-sm;
	border: 1px solid rgba(255, 108, 33, 0.45);
	background: rgba(255, 108, 33, 0.05);
}

.series-chart__pan {
	@apply absolute top-0 bottom-0 cursor-grab;
	touch-action: none;
}

.series-chart__pan:active {
	@apply cursor-grabbing;
}

.series-chart__handle {
	@apply absolute top-0 bottom-0 cursor-ew-resize;
	touch-action: none;
}

.series-chart__handle:focus {
	outline: none;
}

.series-chart__grip {
	@apply pointer-events-none absolute top-1/2 left-1/2 h-6 w-1.5 rounded-full;
	transform: translate(-50%, -50%);
	background: #ff6c21;
	box-shadow: 0 0 0 1px #141414;
}

.series-chart__handle:focus-visible .series-chart__grip {
	@apply h-8 w-2;
	background: #fff;
	box-shadow:
		0 0 0 2px #ff6c21,
		0 0 0 3px #141414;
}

.series-chart__more {
	display: none;
}

@media (width < 40rem) {
	.series-chart__date-input {
		@apply text-base;
	}

	.series-chart__controls {
		margin-block: -0.4375rem;
		row-gap: 0.0625rem;
	}

	.series-chart__canvas-box,
	.series-chart__overview {
		width: calc(100% + var(--page-edge));
	}

	.series-chart__presets {
		@apply block min-w-0 flex-1;
		margin-inline: -0.75rem;
		--scroll-row-pad: 0.75rem;
		--scroll-row-background: #141414;
	}

	.series-chart__preset,
	.series-chart__action,
	.series-chart__toggle,
	.series-chart__more {
		@apply relative min-w-11 flex-shrink-0;
		min-height: 1.875rem;
		margin-block: 0.4375rem;
		border-width: 0;
	}

	.series-chart__preset::after,
	.series-chart__action::after,
	.series-chart__toggle::after,
	.series-chart__more::after {
		@apply absolute;
		content: '';
		inset: -0.4375rem 0;
	}

	.series-chart__preset--inactive,
	.series-chart__preset--inactive:not(:disabled):hover,
	.series-chart__action,
	.series-chart__action:not(:disabled, [aria-disabled='true']):hover,
	.series-chart__toggle,
	.series-chart__toggle:not(:disabled):hover,
	.series-chart__toggle--on,
	.series-chart__toggle--on:not(:disabled):hover {
		box-shadow: inset 0 0 0 1px #333;
	}

	.series-chart__preset--inactive:not(:disabled):hover,
	.series-chart__action:not(:disabled, [aria-disabled='true']):active {
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.3);
	}

	.series-chart__toggle:not(:disabled):hover {
		box-shadow: inset 0 0 0 1px #4a4a4a;
	}

	.series-chart__toggle--on {
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.45);
	}

	.series-chart__toggle--on:not(:disabled):hover {
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.6);
	}

	.series-chart__more {
		@apply ml-auto inline-flex items-center gap-1.5 rounded-full bg-neutral-800 px-3 text-sm font-medium text-gray-300 transition-colors duration-100;
		box-shadow: inset 0 0 0 1px #333;
	}

	.series-chart__more:focus-visible,
	.series-chart__action:focus-visible,
	.series-chart__toggle:focus-visible {
		outline: 2px solid #ff6c21;
		outline-offset: 2px;
	}

	.series-chart__more[aria-expanded='true'] {
		color: #fb923c;
		background-color: rgba(197, 71, 4, 0.18);
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.45);
	}

	.series-chart__more-icon {
		@apply flex-none transition-transform duration-150;
	}

	.series-chart__more[aria-expanded='true'] .series-chart__more-icon {
		transform: rotate(180deg);
	}

	.series-chart__dates,
	.series-chart__tools {
		@apply basis-full;
	}

	.series-chart__dates {
		@apply grid grid-cols-2 gap-x-1.5 gap-y-0;
	}

	.series-chart__date {
		@apply flex min-w-0 flex-col items-stretch gap-0.5 rounded-none bg-transparent p-0;
		border-width: 0;
	}

	.series-chart__date-label {
		@apply px-3 leading-4;
	}

	.series-chart__date-input {
		@apply w-full min-w-0 rounded-full bg-neutral-800 px-3;
		height: 1.875rem;
		margin-bottom: 0.4375rem;
		box-shadow: inset 0 0 0 1px #333;
	}

	.series-chart:not(.series-chart--more) .series-chart__dates,
	.series-chart:not(.series-chart--more) .series-chart__tools,
	.series-chart:not(.series-chart--more) .series-chart__overview {
		display: none;
	}

	.series-chart__action--icon {
		min-width: 30px;
		min-height: 30px;
	}

	.series-chart__action--icon::after {
		inset: -0.4375rem;
	}

	.series-chart__tools {
		@apply gap-x-[3px];
		margin-top: -0.4375rem;
	}

	.series-chart__actions {
		@apply flex-nowrap gap-[3px];
	}

	.series-chart__mode {
		@apply gap-[3px];
	}

	.series-chart__mode-label {
		@apply text-[11px] tracking-normal normal-case;
	}

	.series-chart__tools .series-chart__action:not(.series-chart__action--icon),
	.series-chart__tools .series-chart__toggle {
		@apply min-w-0 px-1.5 text-xs;
	}

	.series-chart__tools .series-chart__action:not(.series-chart__action--icon)::after,
	.series-chart__tools .series-chart__toggle::after {
		inset: -0.4375rem -1.5px;
	}
}

@media (width < 40rem) and (hover: hover) {
	.series-chart__action:not(:disabled, [aria-disabled='true']):hover {
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.3);
	}
}
</style>
