<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, inject, nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import ArrowButton from '@/components/ArrowButton.vue';
import HistoryChart from '@/components/HistoryChart.vue';
import HistoryUpdateCard from '@/components/HistoryUpdateCard.vue';
import HistoryWeek from '@/components/HistoryWeek.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { HIDING_HEADER } from '@/layouts/hidingHeader';
import { WIDE_LAYOUT } from '@/layouts/wideLayout';
import { isHistoryMonth, monthTitle, parseHistoryDays, parseHistoryMonth } from '@/utils/history';
import type { HistoryDay, HistoryMonthCount, HistoryUpdate } from '@/utils/history';
import { parsePlayersDaily } from '@/utils/historyChart';
import type { DayValue } from '@/utils/historyChart';
import {
	anchorWeek,
	buildWeeks,
	dayAtScroll,
	groupWeeks,
	isQuietMonth,
	monthStartScroll,
	monthSteps,
	monthsOfWeeks,
	navigationFor,
	navigationTarget,
	nearbyWeeks,
	nearestWeekScroll,
	parseSavedTrack,
	rangeLabel,
	restoredScroll,
	scrollBelowCover,
	scrollForDay,
	scrollForWeek,
	shownShare,
	visibleWeeks,
	weekDays,
	weekOutOfSight,
} from '@/utils/historyWeeks';
import type { HistoryNavigation, HistoryWeek as HistoryWeekData, SavedTrack, TrackGeometry, WeekSpan } from '@/utils/historyWeeks';
import { DAY_MILLISECONDS, parseGameUpdates } from '@/utils/installChart';
import { PHONE_MEDIA_QUERY, screenBand } from '@/utils/viewport';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	months: HistoryMonthCount[];
	feed: { month: string; days: unknown }[];
	firstDay: string | null;
	lastDay: string | null;
}>();

type TrackMode = 'static' | 'page' | 'swipe';
type WeekState = 'ready' | 'loading' | 'failed';

const LOAD_REACH = 2;
const FAST_SHARE = 0.5;
const SETTLE_MILLISECONDS = 180;
const SHOWN_SHARE = 0.35;
const TRACK_BOTTOM = 24;
const END_TOLERANCE = 2;
const PAN_SLOP = 5;
const CLICK_GUARD_MILLISECONDS = 60;
const TRACK_KEY = 'historyTrack';
const SAVE_MILLISECONDS = 200;

const page = usePage<{ apiUrl: string }>();
const layout = inject(WIDE_LAYOUT, null);
const hidingHeader = inject(HIDING_HEADER, null);
const barHidden = computed(() => hidingHeader?.headerHidden.value === true);

const weeks = computed(() => buildWeeks(props.firstDay, props.lastDay));
const groups = computed(() => groupWeeks(weeks.value));
const monthCounts = computed(() => new Map(props.months.map((month) => [month.month, month])));
const firstMonday = computed(() => weeks.value[0]?.monday ?? 0);
const chartEnd = computed(() => (weeks.value.length ? weeks.value[weeks.value.length - 1].monday + 7 : 1));

const monthDays = shallowRef<ReadonlyMap<string, HistoryDay[]>>(
	new Map(
		props.feed
			.filter((chunk) => isHistoryMonth(chunk.month))
			.map((chunk): [string, HistoryDay[]] => [chunk.month, parseHistoryDays(chunk.days, chunk.month)]),
	),
);
const failedMonths = shallowRef<ReadonlySet<string>>(new Set());

const dayIndex = computed(() => {
	const index = new Map<string, HistoryDay>();

	for (const days of monthDays.value.values()) {
		for (const day of days) {
			index.set(day.date, day);
		}
	}

	return index;
});

const mode = ref<TrackMode>('static');
const track = ref<HTMLElement | null>(null);
const chart = ref<HTMLElement | null>(null);
const bar = ref<HTMLElement | null>(null);
const column = ref<HTMLElement | null>(null);
const coverStart = ref<HTMLElement | null>(null);
const coverEnd = ref<HTMLElement | null>(null);
const canGoPrevious = ref(false);
const canGoNext = ref(false);
const canChangeMonth = ref({ previous: false, next: false });
const trackHeight = ref<number | null>(null);
const visible = ref<WeekSpan | null>(null);
const centred = ref<number | null>(null);
const windowDays = ref<{ from: number; to: number } | null>(null);
const scrubbing = ref(false);
const panning = ref(false);
const settling = ref(false);

const players = shallowRef<DayValue[] | null>(null);
const flags = shallowRef<{ day: number; label: string }[]>([]);
const chartFailed = ref(false);

const dialog = ref<HTMLDialogElement | null>(null);
const openedUpdate = shallowRef<HistoryUpdate | null>(null);

const rangeText = computed(() => {
	const span = mode.value === 'swipe' && centred.value !== null ? { first: centred.value, last: centred.value } : visible.value;
	const first = span === null ? undefined : weeks.value[span.first];
	const last = span === null ? undefined : weeks.value[span.last];

	if (!first || !last || props.firstDay === null || props.lastDay === null) {
		return '';
	}

	return rangeLabel(first.start < props.firstDay ? props.firstDay : first.start, last.end > props.lastDay ? props.lastDay : last.end);
});

const trackStyle = computed(() => (trackHeight.value === null ? undefined : { height: `${trackHeight.value}px` }));

const steps = computed(() => (mode.value === 'swipe' ? { previous: canGoPrevious.value, next: canGoNext.value } : null));

let geometry: TrackGeometry | null = null;
let weekElements: HTMLElement[] = [];
let lastLeft = 0;
let fittedWidth = 0;
let lastAnchor: number | null = null;
let frame = 0;
let settleTimer = 0;
let glideTarget: number | null = null;
let pan: { x: number; left: number; moved: boolean } | null = null;
let panEnded = 0;
let opener: HTMLElement | null = null;
let unmounted = false;
let phoneQuery: MediaQueryList | null = null;
let motionQuery: MediaQueryList | null = null;
let weekObserver: ResizeObserver | null = null;
let barObserver: ResizeObserver | null = null;
let frameInset = 0;
let frameWidth = 0;
let barWidth = 0;
let chartController: AbortController | null = null;
let saveTimer = 0;
let savedKey = '';
let trackHref = '';
let touching = false;
let landingTimer = 0;
let landedWeek: number | null = null;
let slideTarget: number | null = null;

const monthControllers = new Map<string, AbortController>();

function weekState(week: HistoryWeekData): WeekState {
	let state: WeekState = 'ready';

	for (const month of week.months) {
		if (isQuietMonth(monthCounts.value, month)) {
			continue;
		}

		if (failedMonths.value.has(month)) {
			return 'failed';
		}

		if (!monthDays.value.has(month)) {
			state = 'loading';
		}
	}

	return state;
}

function scrollLeft(): number {
	return mode.value === 'swipe' ? (track.value?.scrollLeft ?? 0) : window.scrollX;
}

function viewWidth(): number {
	return mode.value === 'swipe' ? (track.value?.clientWidth ?? 0) : frameWidth;
}

function maximumScroll(): number {
	if (mode.value === 'swipe') {
		return track.value === null ? 0 : Math.max(0, track.value.scrollWidth - track.value.clientWidth);
	}

	return Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth);
}

function scrollToLeft(left: number, smooth: boolean): void {
	const behavior: ScrollBehavior = smooth && !motionQuery?.matches ? 'smooth' : 'instant';

	if (mode.value === 'swipe') {
		track.value?.scrollTo({ left, behavior });
	} else {
		window.scrollTo({ left, behavior });
	}
}

function measureFrame(): void {
	const inPage = mode.value === 'page';
	const box = inPage ? column.value?.getBoundingClientRect() : undefined;
	const view = document.documentElement.clientWidth;

	frameInset = box ? box.left : 0;
	frameWidth = box ? box.width : view;
	barWidth = inPage ? (bar.value?.clientWidth ?? 0) : 0;

	if (inPage) {
		document.documentElement.style.scrollPaddingInline = `${Math.round(frameInset)}px ${Math.max(0, Math.round(view - frameInset - frameWidth))}px`;
	}
}

function measure(): void {
	const element = track.value;

	if (element === null || weekElements.length === 0 || mode.value === 'static') {
		geometry = null;

		return;
	}

	measureFrame();

	const origin = mode.value === 'swipe' ? element.getBoundingClientRect().left - element.scrollLeft : -window.scrollX;
	const first = weekElements[0].getBoundingClientRect();
	const last = weekElements[weekElements.length - 1].getBoundingClientRect();
	const count = weekElements.length;

	geometry = {
		start: first.left - origin - frameInset,
		pitch: count > 1 ? (last.left - first.left) / (count - 1) : first.width,
		width: first.width,
		count,
	};
}

function shownBand(): { left: number; right: number } | null {
	if (mode.value !== 'page' || coverStart.value === null || coverEnd.value === null) {
		return null;
	}

	return { left: coverStart.value.getBoundingClientRect().right, right: coverEnd.value.getBoundingClientRect().left };
}

function fitHeight(span: WeekSpan, left: number, view: number): void {
	const element = track.value;

	if (element === null || geometry === null) {
		return;
	}

	const top = element.getBoundingClientRect().top;
	const band = shownBand();
	let bottom = 0;

	if (band === null) {
		for (let index = span.first; index <= span.last; index++) {
			if (span.first !== span.last && shownShare(geometry, index, left, view) < SHOWN_SHARE) {
				continue;
			}

			bottom = Math.max(bottom, weekElements[index].getBoundingClientRect().bottom - top);
		}
	} else {
		for (let index = Math.max(0, span.first - 1); index <= Math.min(weekElements.length - 1, span.last + 1); index++) {
			const box = weekElements[index].getBoundingClientRect();

			if (box.right > band.left && box.left < band.right) {
				bottom = Math.max(bottom, box.bottom - top);
			}
		}
	}

	const height = Math.ceil(bottom + TRACK_BOTTOM);
	const next =
		mode.value === 'swipe' ? Math.max(trackHeight.value ?? 0, height, Math.ceil(window.innerHeight - top - window.scrollY)) : height;

	if (bottom > 0 && trackHeight.value !== next) {
		trackHeight.value = next;
	}
}

function sameSpan(left: WeekSpan | null, right: WeekSpan): boolean {
	return left !== null && left.first === right.first && left.last === right.last;
}

function synchroniseWithScroll(): void {
	frame = 0;

	if (geometry === null || unmounted) {
		return;
	}

	const left = scrollLeft();
	const view = viewWidth();
	const maximum = maximumScroll();
	const span = visibleWeeks(geometry, left, view);

	if (!sameSpan(visible.value, span)) {
		visible.value = span;
	}

	windowDays.value = { from: dayAtScroll(geometry, firstMonday.value, left), to: dayAtScroll(geometry, firstMonday.value, left + view) };
	lastAnchor = left >= maximum - END_TOLERANCE ? null : anchorWeek(geometry, left);

	if (mode.value === 'swipe') {
		const anchor = anchorWeek(geometry, left);

		if (centred.value !== anchor) {
			centred.value = anchor;
		}

		rememberLater();
		landLater();
	}

	if (glideTarget !== null && Math.abs(left - glideTarget) < 1) {
		glideTarget = null;
		settling.value = false;
	}

	if (slideTarget !== null && Math.abs(window.scrollY - slideTarget) < 1) {
		slideTarget = null;
	}

	updateArrows();
	fitHeight(span, left, view);

	const moved = Math.abs(left - lastLeft);
	lastLeft = left;

	if (moved > view * FAST_SHARE) {
		settleLater();
	} else {
		window.clearTimeout(settleTimer);
		requestMonths(monthsOfWeeks(weeks.value, nearbyWeeks(geometry, span, view, LOAD_REACH)));
	}
}

function rememberLater(): void {
	window.clearTimeout(saveTimer);
	saveTimer = window.setTimeout(rememberTrack, SAVE_MILLISECONDS);
}

function rememberTrack(): void {
	window.clearTimeout(saveTimer);
	saveTimer = 0;

	if (unmounted || mode.value !== 'swipe' || geometry === null || window.location.href !== trackHref) {
		return;
	}

	const saved: SavedTrack = { left: Math.round(scrollLeft()), width: viewWidth(), anchor: lastAnchor };
	const key = `${saved.left}/${saved.width}/${saved.anchor}`;

	if (key !== savedKey) {
		savedKey = key;
		router.remember(saved, TRACK_KEY);
	}
}

function flushSave(): void {
	if (saveTimer !== 0) {
		rememberTrack();
	}
}

async function savedTrack(): Promise<SavedTrack | null> {
	await router.decryptHistory().catch(() => null);

	return parseSavedTrack(router.restore(TRACK_KEY), weeks.value.length);
}

function schedule(): void {
	if (frame === 0 && !unmounted) {
		frame = window.requestAnimationFrame(synchroniseWithScroll);
	}
}

function settleLater(): void {
	window.clearTimeout(settleTimer);
	settleTimer = window.setTimeout(() => {
		if (geometry !== null) {
			const view = viewWidth();

			requestMonths(monthsOfWeeks(weeks.value, nearbyWeeks(geometry, visibleWeeks(geometry, scrollLeft(), view), view, LOAD_REACH)));
		}
	}, SETTLE_MILLISECONDS);
}

function requestMonths(months: string[]): void {
	for (const month of months) {
		if (
			monthDays.value.has(month) ||
			failedMonths.value.has(month) ||
			monthControllers.has(month) ||
			isQuietMonth(monthCounts.value, month)
		) {
			continue;
		}

		void fetchMonth(month);
	}
}

async function fetchMonth(month: string): Promise<void> {
	const controller = new AbortController();
	monthControllers.set(month, controller);

	try {
		const response = await fetch(`${page.props.apiUrl}/hub/history/${month}`, { signal: controller.signal });
		const days = response.status === 404 ? [] : response.ok ? parseHistoryMonth(await response.json(), month) : null;

		if (days === null) {
			throw new Error(`Month ${month} could not be loaded`);
		}

		if (!controller.signal.aborted) {
			monthDays.value = new Map(monthDays.value).set(month, days);
		}
	} catch {
		if (!controller.signal.aborted) {
			failedMonths.value = new Set(failedMonths.value).add(month);
		}
	} finally {
		if (monthControllers.get(month) === controller) {
			monthControllers.delete(month);
		}
	}
}

function retryWeek(week: HistoryWeekData): void {
	const failed = new Set(failedMonths.value);

	week.months.forEach((month) => failed.delete(month));
	failedMonths.value = failed;
	requestMonths([...week.months]);
}

function jumpTo(left: number): void {
	if (geometry === null) {
		return;
	}

	const target = Math.min(Math.max(left, 0), maximumScroll());

	requestMonths(monthsOfWeeks(weeks.value, visibleWeeks(geometry, target, viewWidth())));
	glideTarget = target;
	updateArrows();
	scrollToLeft(target, true);
}

function weekAtRest(): number | null {
	if (geometry === null || mode.value !== 'swipe') {
		return null;
	}

	const left = scrollLeft();
	const week = anchorWeek(geometry, left);

	return Math.abs(left - scrollForWeek(geometry, week, maximumScroll())) > END_TOLERANCE ? null : week;
}

function landLater(): void {
	window.clearTimeout(landingTimer);
	landingTimer = window.setTimeout(land, SETTLE_MILLISECONDS);
}

function land(): void {
	const week = weekAtRest();

	if (week === null || week === landedWeek || touching || scrubbing.value || panning.value) {
		return;
	}

	landedWeek = week;
	slideToWeek(week);
}

function slideToWeek(week: number): void {
	if (track.value === null || chart.value === null) {
		return;
	}

	const screen = screenBand();
	const chartBox = chart.value.getBoundingClientRect();
	const weekBox = weekElements[week].getBoundingClientRect();
	const viewTop = Math.max(chartBox.bottom, barHidden.value ? 0 : screen.top);

	if (!weekOutOfSight(viewTop, screen.bottom, weekBox.top, weekBox.bottom)) {
		return;
	}

	const trackTop = track.value.getBoundingClientRect().top + window.scrollY;

	slideTarget = scrollBelowCover(trackTop, window.scrollY, chartBox.height, screen.top, barHidden.value);
	window.scrollTo({ top: slideTarget, behavior: motionQuery?.matches ? 'instant' : 'smooth' });
}

function stopSlide(): void {
	if (slideTarget !== null) {
		slideTarget = null;
		window.scrollTo({ top: window.scrollY, behavior: 'instant' });
	}
}

function onTouchStart(): void {
	touching = true;
	window.clearTimeout(landingTimer);
	stopSlide();
	landedWeek = weekAtRest() ?? landedWeek;
}

function onTouchEnd(event: TouchEvent): void {
	touching = event.touches.length > 0;
	landLater();
}

function settleCentred(): void {
	if (geometry === null || mode.value !== 'swipe') {
		return;
	}

	landLater();

	const target = nearestWeekScroll(geometry, glideTarget ?? scrollLeft(), maximumScroll());

	if (Math.abs(scrollLeft() - target) < 1) {
		glideTarget = null;
		settling.value = false;
		scrollToLeft(target, false);
		updateArrows();

		return;
	}

	settling.value = true;
	jumpTo(target);
}

function onTrackTouch(): void {
	if (settling.value) {
		glideTarget = null;
		settling.value = false;
	}
}

function navigate(action: HistoryNavigation): void {
	if (geometry === null) {
		return;
	}

	const anchor = anchorWeek(geometry, glideTarget ?? scrollLeft());

	jumpTo(scrollForWeek(geometry, navigationTarget(action, anchor, weeks.value, groups.value), maximumScroll()));
}

function monthTarget(direction: 'previous' | 'next', left: number): number {
	return geometry === null ? left : monthStartScroll(direction, left, geometry, groups.value, maximumScroll());
}

function goMonth(direction: 'previous' | 'next'): void {
	if (geometry !== null) {
		jumpTo(monthTarget(direction, glideTarget ?? scrollLeft()));
	}
}

function updateArrows(): void {
	if (geometry === null || mode.value === 'static') {
		return;
	}

	const left = glideTarget ?? scrollLeft();
	const anchor = anchorWeek(geometry, left);
	const previous = mode.value === 'swipe' ? anchor > 0 : monthTarget('previous', left) !== left;
	const next = mode.value === 'swipe' ? anchor < geometry.count - 1 : monthTarget('next', left) !== left;

	if (canGoPrevious.value !== previous) {
		canGoPrevious.value = previous;
	}

	if (canGoNext.value !== next) {
		canGoNext.value = next;
	}

	const months = monthSteps(anchor, weeks.value, groups.value);

	if (canChangeMonth.value.previous !== months.previous || canChangeMonth.value.next !== months.next) {
		canChangeMonth.value = months;
	}
}

function onTrackKey(event: KeyboardEvent): void {
	if (event.target !== event.currentTarget) {
		return;
	}

	const action = navigationFor(event);

	if (action !== null) {
		event.preventDefault();
		navigate(action);
	}
}

function onSeek(day: number, smooth: boolean): void {
	if (geometry === null) {
		return;
	}

	const left = scrollForDay(geometry, firstMonday.value, day, maximumScroll());

	if (smooth) {
		jumpTo(left);
	} else {
		glideTarget = null;
		scrollToLeft(left, false);
	}
}

function onScrub(active: boolean): void {
	scrubbing.value = active;

	if (!active) {
		settleCentred();
		settleLater();
	}
}

function onScrollEnd(event: Event): void {
	if (event.target === document) {
		slideTarget = null;
	}

	glideTarget = null;
	settling.value = false;
	updateArrows();
}

function onPanMove(event: PointerEvent): void {
	if (pan === null) {
		return;
	}

	const shift = event.clientX - pan.x;

	if (!pan.moved && Math.abs(shift) > PAN_SLOP) {
		pan.moved = true;
		panning.value = true;
		window.getSelection()?.removeAllRanges();
	}

	if (pan.moved) {
		glideTarget = null;
		scrollToLeft(pan.left - shift, false);
	}
}

function onPanEnd(): void {
	if (pan?.moved) {
		panEnded = performance.now();
		settleCentred();
	}

	pan = null;
	panning.value = false;
	window.removeEventListener('pointermove', onPanMove);
	window.removeEventListener('pointerup', onPanEnd);
	window.removeEventListener('pointercancel', onPanEnd);
}

function onTrackPointerDown(event: PointerEvent): void {
	if (event.pointerType !== 'mouse' || event.button !== 0 || geometry === null) {
		return;
	}

	if (event.target instanceof Element && event.target.closest('a, button, input, select, textarea')) {
		return;
	}

	stopSlide();
	pan = { x: event.clientX, left: scrollLeft(), moved: false };
	window.addEventListener('pointermove', onPanMove);
	window.addEventListener('pointerup', onPanEnd);
	window.addEventListener('pointercancel', onPanEnd);
}

function onTrackClick(event: MouseEvent): void {
	if (performance.now() - panEnded < CLICK_GUARD_MILLISECONDS) {
		event.preventDefault();
		event.stopPropagation();
	}
}

async function openUpdate(update: HistoryUpdate, element: HTMLElement): Promise<void> {
	opener = element;
	openedUpdate.value = update;
	await nextTick();

	if (dialog.value !== null && !dialog.value.open) {
		dialog.value.showModal();
	}
}

function closeDialog(): void {
	dialog.value?.close();
}

function onDialogClick(event: MouseEvent): void {
	if (event.target === dialog.value) {
		closeDialog();
	}
}

function onDialogClose(): void {
	opener?.focus({ preventScroll: true });
	opener = null;
}

async function applyMode(next: TrackMode, anchor: number | null, saved: SavedTrack | null = null): Promise<void> {
	mode.value = next;
	layout?.setWide(next === 'page');
	hidingHeader?.setHidingHeader(next === 'swipe');
	trackHeight.value = null;

	if (next !== 'page') {
		document.documentElement.style.removeProperty('scroll-padding-inline');
	}

	await nextTick();

	if (unmounted) {
		return;
	}

	measure();
	fittedWidth = viewWidth();

	if (geometry === null) {
		return;
	}

	const maximum = maximumScroll();
	const target = saved !== null && next === 'swipe' ? restoredScroll(saved, geometry, viewWidth(), maximum) : anchor === null ? maximum : scrollForWeek(geometry, anchor, maximum);

	scrollToLeft(next === 'swipe' ? nearestWeekScroll(geometry, target, maximum) : target, false);
	lastLeft = scrollLeft();
	synchroniseWithScroll();
	landedWeek = weekAtRest();
}

function onResize(): void {
	if (phoneQuery === null || mode.value === 'static') {
		return;
	}

	const wanted: TrackMode = phoneQuery.matches ? 'swipe' : 'page';

	if (wanted !== mode.value) {
		void applyMode(wanted, lastAnchor);

		return;
	}

	if (mode.value === 'swipe' && viewWidth() !== fittedWidth) {
		fittedWidth = viewWidth();
		trackHeight.value = null;
	}

	measure();

	if (geometry !== null) {
		const maximum = maximumScroll();

		scrollToLeft(lastAnchor === null ? maximum : scrollForWeek(geometry, lastAnchor, maximum), false);
		synchroniseWithScroll();
	}
}

function onBarResize(): void {
	if (mode.value === 'page' && bar.value !== null && bar.value.clientWidth !== barWidth) {
		onResize();
	}
}

async function fetchJson(path: string, signal: AbortSignal): Promise<unknown> {
	const response = await fetch(`${page.props.apiUrl}${path}`, { signal });

	return response.ok ? response.json() : null;
}

function loadChartData(): void {
	chartController?.abort();

	const controller = new AbortController();
	chartController = controller;
	chartFailed.value = false;

	const settled = (): boolean => controller.signal.aborted || unmounted;
	const fail = (): void => {
		if (!settled()) {
			chartFailed.value = true;
		}
	};

	if (players.value === null) {
		fetchJson('/osrs/players/daily', controller.signal)
			.then((payload) => {
				if (!settled()) {
					players.value = parsePlayersDaily(payload);
					chartFailed.value ||= players.value === null;
				}
			})
			.catch(fail);
	}

	if (flags.value.length === 0) {
		fetchJson('/osrs/updates', controller.signal)
			.then((payload) => {
				if (!settled()) {
					flags.value = parseGameUpdates(payload).map((update) => ({ day: Math.floor(update.at / DAY_MILLISECONDS), label: update.label }));
				}
			})
			.catch(() => undefined);
	}
}

onMounted(async () => {
	trackHref = window.location.href;
	phoneQuery = window.matchMedia(PHONE_MEDIA_QUERY);
	motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
	loadChartData();

	if (track.value === null) {
		return;
	}

	const phone = phoneQuery.matches;
	const saved = phone ? await savedTrack() : null;

	if (unmounted) {
		return;
	}

	weekElements = Array.from(track.value?.querySelectorAll<HTMLElement>('[data-week]') ?? []);
	await applyMode(phone ? 'swipe' : 'page', null, saved);

	if (unmounted) {
		return;
	}

	document.addEventListener('click', flushSave, true);
	window.addEventListener('scroll', schedule, { passive: true });
	window.addEventListener('scrollend', onScrollEnd);
	window.addEventListener('touchstart', onTouchStart, { passive: true });
	window.addEventListener('touchend', onTouchEnd);
	window.addEventListener('touchcancel', onTouchEnd);
	window.addEventListener('wheel', stopSlide, { passive: true });
	window.addEventListener('resize', onResize);
	phoneQuery.addEventListener('change', onResize);
	weekObserver = new ResizeObserver(schedule);
	weekElements.forEach((element) => weekObserver?.observe(element));
	barObserver = new ResizeObserver(onBarResize);

	if (bar.value !== null) {
		barObserver.observe(bar.value);
	}
});

onBeforeUnmount(() => {
	unmounted = true;
	window.cancelAnimationFrame(frame);
	window.clearTimeout(settleTimer);
	window.clearTimeout(saveTimer);
	window.clearTimeout(landingTimer);
	stopSlide();
	document.removeEventListener('click', flushSave, true);
	window.removeEventListener('scroll', schedule);
	window.removeEventListener('scrollend', onScrollEnd);
	window.removeEventListener('touchstart', onTouchStart);
	window.removeEventListener('touchend', onTouchEnd);
	window.removeEventListener('touchcancel', onTouchEnd);
	window.removeEventListener('wheel', stopSlide);
	window.removeEventListener('resize', onResize);
	phoneQuery?.removeEventListener('change', onResize);
	weekObserver?.disconnect();
	barObserver?.disconnect();
	document.documentElement.style.removeProperty('scroll-padding-inline');
	onPanEnd();
	chartController?.abort();
	monthControllers.forEach((controller) => controller.abort());
	monthControllers.clear();
	layout?.setWide(false);
	hidingHeader?.setHidingHeader(false);
});
</script>

<template>
	<div :class="[`history history--${mode}`, { 'history--bar-hidden': barHidden }]">
		<header class="history__head">
			<h1 class="history__title">Plugin Hub History</h1>
			<p class="history__line">Tracking plugins since December 2019</p>
		</header>

		<section ref="chart" class="history__chart" aria-label="Old School RuneScape players over time">
			<HistoryChart
				:from="firstMonday"
				:to="chartEnd"
				:players="players"
				:flags="flags"
				:failed="chartFailed"
				:window-from="windowDays ? windowDays.from : null"
				:window-to="windowDays ? windowDays.to : null"
				:label="rangeText"
				:week-now="visible ? visible.first : 0"
				:week-count="weeks.length"
				:steps="steps"
				@seek="onSeek"
				@navigate="navigate"
				@scrub="onScrub"
				@retry="loadChartData"
			/>
		</section>

		<p v-if="weeks.length === 0" class="history__empty">The timeline is being rebuilt. Check back in a few minutes.</p>

		<div v-if="weeks.length > 0" ref="bar" class="history__bar">
			<div ref="column" class="history__column">
				<ArrowButton direction="previous" label="Previous month" :disabled="!canGoPrevious" @click="goMonth('previous')" />
				<ArrowButton direction="next" label="Next month" :disabled="!canGoNext" @click="goMonth('next')" />
			</div>
		</div>

		<div v-if="mode === 'swipe'" class="history__month-steps">
			<ArrowButton
				class="history__month-step"
				direction="previous"
				label="Previous month"
				chevron
				:disabled="!canChangeMonth.previous"
				@click="navigate('previous-month')"
			/>
			<ArrowButton class="history__month-step" direction="next" label="Next month" chevron :disabled="!canChangeMonth.next" @click="navigate('next-month')" />
		</div>

		<div
			v-if="weeks.length > 0"
			ref="track"
			:class="{
				history__track: true,
				'history__track--scrubbing': scrubbing,
				'history__track--panning': panning,
				'history__track--settling': settling,
			}"
			:style="trackStyle"
			tabindex="0"
			role="region"
			aria-label="Weeks"
			@keydown="onTrackKey"
			@touchstart.passive="onTrackTouch"
			@pointerdown="onTrackPointerDown"
			@click.capture="onTrackClick"
			@scroll.passive="schedule"
			@scrollend="onScrollEnd"
		>
			<span ref="coverStart" class="history__cover history__cover--start" aria-hidden="true" />
			<span class="history__fade history__fade--start" aria-hidden="true" />
			<section v-for="group in groups" :key="group.month" class="history__month" :aria-labelledby="`history-month-${group.month}`">
				<h2 :id="`history-month-${group.month}`" class="history__month-title">{{ monthTitle(group.month) }}</h2>
				<div class="history__weeks">
					<HistoryWeek
						v-for="week in group.weeks"
						:key="week.start"
						:data-week="week.start"
						:week="week"
						:days="weekDays(week, dayIndex)"
						:state="weekState(week)"
						@open="openUpdate"
						@retry="retryWeek(week)"
					/>
				</div>
			</section>
			<span class="history__fade history__fade--end" aria-hidden="true" />
			<span ref="coverEnd" class="history__cover history__cover--end" aria-hidden="true" />
		</div>

		<dialog ref="dialog" class="history__dialog" :aria-label="openedUpdate ? openedUpdate.heading : 'Game update'" @click="onDialogClick" @close="onDialogClose">
			<div class="history__dialog-inner">
				<div class="history__dialog-bar">
					<button type="button" class="history__dialog-close" @click="closeDialog">Close</button>
				</div>
				<HistoryUpdateCard v-if="openedUpdate" :update="openedUpdate" />
			</div>
		</dialog>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.history {
	@apply flex flex-col gap-4 pt-4 pb-10 sm:pt-6;
}

.history__head {
	@apply flex flex-col gap-0.5 px-4;
}

.history__title {
	@apply text-2xl font-bold tracking-tight text-orange-500 sm:text-3xl;
}

.history__line {
	@apply text-sm text-gray-400 sm:text-[15px];
}

.history__chart {
	@apply px-4;
}

.history--page {
	--history-side: max(1rem, (var(--app-view-width) - var(--page-column-width)) / 2);
	--history-column: min(var(--app-view-width) - 2rem, var(--page-column-width));
	--history-column-shortfall: calc((var(--page-column-width) - var(--history-column)) * 1000);
	--history-week-width: min(296px, (var(--history-column) - 3rem) / 4 + var(--history-column-shortfall));
	--history-edge-shift: max(0px, 1rem - var(--history-column-shortfall));
}

.history--page .history__head,
.history--page .history__chart,
.history--page .history__bar {
	position: sticky;
	left: 0;
	align-self: flex-start;
	width: var(--app-view-width, 100%);
}

.history__bar {
	@apply hidden sm:block;
}

.history__column {
	@apply mx-auto flex justify-end gap-2;
	width: min(100% - 2rem, var(--page-column-width));
}

.history__empty {
	@apply px-4 text-sm text-gray-400;
}

.history__track {
	@apply relative flex items-start gap-4 px-4;
	outline: none;
}

.history__track:focus-visible {
	box-shadow: inset 0 0 0 2px rgba(255, 108, 33, 0.6);
}

.history--static .history__track {
	width: 100%;
	justify-content: flex-end;
	overflow-x: clip;
}

.history--page .history__track {
	align-self: flex-start;
	width: max-content;
	padding-inline: 0;
	overflow-x: visible;
	overflow-y: clip;
	cursor: grab;
}

.history__cover,
.history__fade {
	display: none;
}

.history--page .history__cover,
.history--page .history__fade {
	@apply bg-neutral-800;
	display: block;
	position: sticky;
	flex: none;
	align-self: stretch;
}

.history--page .history__cover {
	z-index: 2;
	width: calc(var(--history-side) - var(--history-edge-shift));
}

.history--page .history__cover--start {
	left: 0;
	margin-inline-end: -1rem;
}

.history--page .history__cover--end {
	right: 0;
	margin-inline-start: -1rem;
}

.history--page .history__fade {
	z-index: 1;
	width: 1rem;
	pointer-events: none;
}

.history--page .history__fade--start {
	left: calc(var(--history-side) - var(--history-edge-shift));
	margin-inline-end: calc(var(--history-edge-shift) - 2rem);
	mask-image: linear-gradient(to right, #000, transparent);
}

.history--page .history__fade--end {
	right: calc(var(--history-side) - var(--history-edge-shift));
	margin-inline-start: calc(var(--history-edge-shift) - 2rem);
	mask-image: linear-gradient(to left, #000, transparent);
}

.history--page .history__month-title {
	z-index: 1;
	left: var(--history-side);
}

.history--swipe .history__track {
	overflow-x: auto;
	overflow-y: hidden;
	overscroll-behavior-x: contain;
	scroll-snap-type: x mandatory;
}

.history--swipe .history__track.history__track--scrubbing,
.history--swipe .history__track.history__track--panning,
.history--swipe .history__track.history__track--settling {
	scroll-snap-type: none;
}

.history--swipe .history__month-title {
	left: 0;
}

.history__track--panning {
	cursor: grabbing;
	user-select: none;
}

.history__track--panning * {
	cursor: grabbing;
}

.history__month {
	@apply flex flex-none flex-col gap-2;
}

.history__month-title {
	@apply self-start text-[13px] font-semibold whitespace-nowrap;
	position: sticky;
	left: 16px;
	padding-right: 12px;
	color: #fb923c;
}

.history__weeks {
	@apply flex items-start gap-4;
}

.history__dialog {
	@apply m-auto rounded-xl p-0 text-gray-200;
	width: min(560px, calc(100vw - 32px));
	max-width: none;
	max-height: calc(100dvh - 32px);
	overflow-y: auto;
	overscroll-behavior: contain;
	background: #141414;
	border: 1px solid #2a2a2a;
}

.history__dialog::backdrop {
	background: rgba(0, 0, 0, 0.6);
}

.history__dialog-inner {
	@apply flex flex-col gap-2 p-4;
}

.history__dialog-bar {
	@apply flex justify-end;
}

.history__dialog-close {
	@apply rounded-full px-3 py-0.5 text-xs font-medium text-gray-300;
	background: #262626;
	border: 1px solid #333333;
}

.history__dialog-close:hover {
	color: #ff6c21;
	border-color: rgba(255, 108, 33, 0.3);
	background: #3a2010;
}

@media (width >= 40rem) {
	.history--static .history__track {
		--history-side: max(1rem, (100% - var(--page-column-width)) / 2);
		padding-inline: var(--history-side);
		mask-image: linear-gradient(
			to right,
			transparent var(--history-side),
			#000 calc(var(--history-side) + 1rem),
			#000 calc(100% - var(--history-side) - 1rem),
			transparent calc(100% - var(--history-side))
		);
	}

	.history--static .history__month-title {
		left: max(1rem, (100% - var(--page-column-width)) / 2);
	}
}

@media (width < 40rem) {
	.history__dialog {
		width: calc(100vw - 2 * var(--page-edge));
	}

	.history__dialog-inner {
		@apply p-3;
	}

	.history {
		@apply gap-2 pt-2 pb-0;
		--history-week-width: calc(100vw - 2 * (0.75rem + 0.5rem));
	}

	.history__head,
	.history__empty {
		@apply px-(--page-edge);
	}

	.history__chart {
		@apply sticky z-30 bg-neutral-800 px-(--page-edge);
		top: var(--app-header-height);
		transition: top 180ms ease;
	}

	.history--bar-hidden .history__chart {
		top: 0;
	}

	.history--swipe .history__chart {
		@apply -my-2 py-2;
	}

	.history__weeks {
		@apply gap-2;
	}

	.history .history__track {
		@apply gap-2;
		padding-inline: calc((100% - var(--history-week-width)) / 2);
	}

	.history__month-title {
		@apply leading-8;
	}

	.history__month-steps {
		@apply pointer-events-none relative z-1 -mb-10 flex gap-2 self-end bg-neutral-800 pl-2;
		padding-right: calc((100vw - var(--history-week-width)) / 2);
	}

	.history__month-step {
		@apply pointer-events-auto relative size-8;
	}

	.history__month-step::after {
		@apply absolute -inset-x-1 -inset-y-1.5;
		content: '';
	}
}

@media (width < 40rem) and (prefers-reduced-motion: reduce) {
	.history__chart {
		transition: none;
	}
}
</style>
