<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import type { Component, ComponentPublicInstance } from 'vue';
import { index as archiveIndex } from '@/actions/App/Http/Controllers/ArchiveController';
import { index as historyIndex } from '@/actions/App/Http/Controllers/HistoryController';
import { show as pluginShow } from '@/actions/App/Http/Controllers/PluginController';
import { month as rewindMonth, year as rewindYear } from '@/actions/App/Http/Controllers/RewindController';
import RewindCard from '@/components/RewindCard.vue';
import RewindCardFrame from '@/components/RewindCardFrame.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { nearestCard, snapPositions } from '@/utils/cardStrip';
import { fadeStrength, remInPixels } from '@/utils/edgeFade';
import { formatNumber } from '@/utils/formatting';
import { day, monthName, monthPart, NUMBERS_KEY, REMOVALS_KEY, spanText, winnerName, yearStatistics } from '@/utils/rewind';
import type { RewindCard as RewindCardData, RewindChanges, RewindMonthSummary, RewindNumbers, RewindRemovals, RewindUpdate } from '@/utils/rewind';
import type { RewindSceneHandle } from '@/utils/rewindOpening';
import { isPhone, PHONE_MEDIA_QUERY, screenBand } from '@/utils/viewport';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	year: number;
	from: string | null;
	to: string | null;
	numbers: RewindNumbers;
	changes: RewindChanges;
	cards: RewindCardData[];
	deck: string[];
	removals: RewindRemovals;
	updates: RewindUpdate[];
	months: RewindMonthSummary[];
	marked: string | null;
	otherYears: number[];
}>();

type Mode = 'article' | 'closed' | 'deck' | 'grid';

interface Drag {
	id: number;
	startX: number;
	startY: number;
	startTime: number;
	width: number;
	axis: 'pending' | 'x';
	staged: boolean;
	distanceX: number;
	maximumShift: number;
	slot: HTMLElement | null;
	previousSlot: HTMLElement | null;
}

interface Scene {
	name: string;
	load: () => Promise<{ default: Component }>;
}

const SCENES: Record<number, Scene> = {
	2024: { name: 'belt', load: () => import('@/components/RewindBelt.vue') },
	2025: { name: 'fleet', load: () => import('@/components/RewindFleet.vue') },
};
const CREDITED_YEARS = [2024, 2025];
const CREDIT = "Created using intellectual property belonging to Jagex Limited under the terms of Jagex's Fan Content Policy. This content is not endorsed by or affiliated with Jagex.";
const SWIPE_RATIO = 0.22;
const SWIPE_VELOCITY = 0.45;
const DRAG_START_PIXELS = 8;
const TILT_DEGREES_PER_PIXEL = 0.025;
const REVEAL_MARGIN_PIXELS = 12;
const DEAL_MILLISECONDS = 700;
const DEAL_STAGGER_MILLISECONDS = 80;
const MORE_RAMP_REM = 3;
const COPIED_MILLISECONDS = 2500;
const SLIDE_REST_MILLISECONDS = 150;

const mode = ref<Mode>('article');
const current = ref(0);
const dealing = ref(false);
const receiving = ref(false);
const openingComponent = shallowRef<Component | null>(null);
const sceneComponent = shallowRef<Component | null>(null);
const sceneHandle = ref<RewindSceneHandle | null>(null);
const sceneUsed = ref(props.year in SCENES);
const scenePainted = ref(false);
const revealed = ref<number | null>(null);
const sceneSlots = shallowRef<HTMLElement[]>([]);
const reducedMotion = ref(false);
const phone = ref(false);
const copied = ref<string | null>(null);
const copyFailed = ref<string | null>(null);

const cardsSection = ref<HTMLElement | null>(null);
const cardsTitle = ref<HTMLElement | null>(null);
const stageElement = ref<HTMLElement | null>(null);
const controlsElement = ref<HTMLElement | null>(null);
const deckElement = ref<HTMLElement | null>(null);
const slotElements: HTMLElement[] = [];
const slotsWithMore = ref<boolean[]>([]);

let drag: Drag | null = null;
let suppressDeckClick = false;
let dragFrame = 0;
let moreFrame = 0;
let moreRamp = 0;
let moreDeck: HTMLElement | null = null;
let moreStrength = Number.NaN;
let frameObserver: ResizeObserver | null = null;
let motionQuery: MediaQueryList | null = null;
let phoneQuery: MediaQueryList | null = null;
let followFrame = 0;
let slideTimer = 0;
let sliding = false;
let stripWidth = 0;
let synchronisedUrl = '';
let left = false;
const timers = new Set<number>();

const title = computed(() => `Plugin Hub Rewind ${props.year}`);
const credit = computed((): string | null => (CREDITED_YEARS.includes(props.year) ? CREDIT : null));
const statistics = computed(() => yearStatistics(props.numbers, props.changes));
const comparedWith = computed(() => `Compared with ${props.year - 1}`);
const cardsByKey = computed(() => new Map(props.cards.map((card) => [card.key, card])));
const deckKeys = computed((): string[] => props.deck);
const total = computed(() => deckKeys.value.length);
const stacked = computed(() => mode.value === 'closed' || mode.value === 'deck');
const staged = computed(() => sceneUsed.value && stacked.value);
const strip = computed(() => phone.value && mode.value === 'deck' && !sceneUsed.value);
const sceneClasses = computed(() => (staged.value ? ['rewind__stage--scene', `rewind__stage--${SCENES[props.year].name}`] : []));
const sceneCards = computed(() => deckKeys.value.map((key) => ({ key, foil: cardFor(key)?.foil ?? false })));
const canShare = computed(() => mode.value === 'grid');
const waiting = computed(() => mode.value === 'closed' || receiving.value);
const openingShown = computed(() => openingComponent.value !== null && mode.value === 'closed');
const span = computed(() => spanText(props.from, props.to));
const atLast = computed(() => current.value >= total.value - 1);

const historyUrl = historyIndex.url();

function cardFor(key: string): RewindCardData | null {
	return cardsByKey.value.get(key) ?? null;
}

function monthUrl(month: string): string {
	return rewindMonth.url({ year: props.year, month: monthPart(month) });
}

function updateMonth(update: RewindUpdate): string | null {
	const month = update.date?.slice(0, 7) ?? null;

	return month !== null && props.months.some((entry) => entry.month === month) ? month : null;
}

function setSlot(element: Element | ComponentPublicInstance | null, index: number): void {
	if (element instanceof HTMLElement) {
		slotElements[index] = element;
	}
}

function slotClass(index: number): string | null {
	if (!stacked.value || strip.value) {
		return null;
	}

	const offset = index - current.value;

	if (offset < 0) {
		return 'rewind__slot--past';
	}

	return ['rewind__slot--current', 'rewind__slot--next', 'rewind__slot--after'][offset] ?? 'rewind__slot--later';
}

function isInert(index: number): boolean {
	return mode.value === 'closed' || (mode.value === 'deck' && (index !== current.value || (revealed.value !== null && index !== revealed.value)));
}

function frameOf(slot: HTMLElement | undefined): HTMLElement | null {
	const frame = slot?.firstElementChild;

	return frame instanceof HTMLElement ? frame : null;
}

function writeMoreStrength(frame: HTMLElement | null): void {
	const deck = deckElement.value;

	if (!deck) {
		return;
	}

	const remaining = frame === null ? 0 : frame.scrollHeight - frame.clientHeight - frame.scrollTop;
	const strength = Math.round(fadeStrength(remaining, moreRamp) * 1000) / 1000;

	if (deck !== moreDeck || strength !== moreStrength) {
		moreDeck = deck;
		moreStrength = strength;
		deck.style.setProperty('--rewind-more', String(strength));
	}
}

function measureMore(): void {
	if (moreFrame) {
		cancelAnimationFrame(moreFrame);
		moreFrame = 0;
	}

	const measuring = mode.value === 'deck' && !strip.value;
	const more = slotElements.map((slot) => {
		const frame = frameOf(slot);

		return measuring && frame !== null && frame.scrollHeight - frame.clientHeight > 1;
	});

	if (more.length !== slotsWithMore.value.length || more.some((value, index) => value !== slotsWithMore.value[index])) {
		slotsWithMore.value = more;
	}

	writeMoreStrength(measuring ? frameOf(slotElements[current.value]) : null);
}

function scheduleMore(): void {
	if (!moreFrame) {
		moreFrame = requestAnimationFrame(measureMore);
	}
}

function onFramesResize(): void {
	if (strip.value && deckElement.value?.clientWidth !== stripWidth) {
		scrollStrip('auto');
	}

	scheduleMore();
}

function watchFrames(): void {
	if (typeof ResizeObserver === 'undefined') {
		return;
	}

	frameObserver = new ResizeObserver(onFramesResize);

	if (deckElement.value) {
		frameObserver.observe(deckElement.value);
	}

	slotElements.forEach((slot) => {
		const frame = frameOf(slot);

		if (!frame) {
			return;
		}

		frameObserver?.observe(frame);

		for (const child of frame.children) {
			frameObserver?.observe(child);
		}
	});
}

function dealStyle(index: number): Record<string, string> | undefined {
	return dealing.value ? { animationDelay: `${Math.min(index - current.value, 3) * DEAL_STAGGER_MILLISECONDS}ms` } : undefined;
}

function later(callback: () => void, delay: number): void {
	const id = window.setTimeout(() => {
		timers.delete(id);
		callback();
	}, delay);

	timers.add(id);
}

function focusCurrent(): void {
	slotElements[current.value]?.focus({ preventScroll: true });
}

function scrollBehavior(): ScrollBehavior {
	return reducedMotion.value ? 'auto' : 'smooth';
}

function revealDeck(behavior: ScrollBehavior): void {
	if (!stageElement.value || !controlsElement.value || !cardsSection.value) {
		return;
	}

	const stage = stageElement.value.getBoundingClientRect();
	const controls = controlsElement.value.getBoundingClientRect();
	const section = cardsSection.value.getBoundingClientRect();
	const sectionMargin = parseFloat(getComputedStyle(cardsSection.value).scrollMarginTop) || 0;
	const band = screenBand();
	const top = band.top + REVEAL_MARGIN_PIXELS;
	const bottom = band.bottom - REVEAL_MARGIN_PIXELS;

	if (stage.top >= top && controls.bottom <= bottom) {
		return;
	}

	let shift: number;

	if (controls.bottom - section.top + sectionMargin <= bottom - band.top) {
		shift = section.top - sectionMargin - band.top;
	} else if (stage.top < top || controls.bottom - stage.top > bottom - top) {
		shift = stage.top - top;
	} else {
		shift = controls.bottom - bottom;
	}

	window.scrollTo({ top: window.scrollY + shift, behavior });
}

function stripPositions(deck: HTMLElement): number[] {
	return snapPositions(
		slotElements.map((slot) => slot.offsetLeft),
		deck.scrollWidth - deck.clientWidth,
	);
}

function scrollStrip(behavior: ScrollBehavior): void {
	const deck = deckElement.value;

	if (deck) {
		stripWidth = deck.clientWidth;
		deck.scrollTo({ left: stripPositions(deck)[current.value], behavior });
	}
}

function followStrip(): void {
	followFrame = 0;

	const deck = deckElement.value;

	if (deck && strip.value && !sliding && deck.clientWidth === stripWidth) {
		current.value = nearestCard(deck.scrollLeft, stripPositions(deck));
	}
}

function stopSliding(): void {
	window.clearTimeout(slideTimer);
	sliding = false;
}

function keepSliding(): void {
	window.clearTimeout(slideTimer);
	sliding = true;
	slideTimer = window.setTimeout(() => {
		sliding = false;
		followStrip();
	}, SLIDE_REST_MILLISECONDS);
}

function onDeckScroll(): void {
	if (!strip.value) {
		measureMore();
	} else if (sliding) {
		keepSliding();
	} else if (!followFrame) {
		followFrame = requestAnimationFrame(followStrip);
	}
}

function currentPath(): string {
	return `${window.location.pathname}${window.location.search}`;
}

function synchroniseUrl(): void {
	if (mode.value === 'article' || receiving.value) {
		return;
	}

	const key = mode.value === 'deck' ? deckKeys.value[current.value] : null;
	const url = key ? rewindYear.url(props.year, { query: { card: key } }) : rewindYear.url(props.year);

	if (url !== synchronisedUrl) {
		synchronisedUrl = url;
		router.replace({ url, preserveScroll: true, preserveState: true });
	}
}

function go(index: number): void {
	if (mode.value !== 'deck') {
		return;
	}

	if (receiving.value) {
		sceneHandle.value?.hurry?.();

		return;
	}

	if (index >= total.value) {
		showGrid();

		return;
	}

	current.value = Math.max(0, index);

	if (strip.value) {
		keepSliding();
		scrollStrip(scrollBehavior());
	}
}

function next(): void {
	go(current.value + 1);
}

function previous(): void {
	if (current.value > 0) {
		go(current.value - 1);
	}
}

function showGrid(): void {
	dealing.value = false;
	receiving.value = false;
	mode.value = 'grid';

	nextTick(() => {
		cardsTitle.value?.focus({ preventScroll: true });
		cardsSection.value?.scrollIntoView({ block: 'start' });
	});
}

function flipAgain(): void {
	current.value = 0;
	mode.value = 'deck';

	nextTick(() => {
		revealDeck('auto');
		focusCurrent();
	});
}

function deal(): void {
	mode.value = 'deck';
	dealing.value = true;
	later(() => {
		dealing.value = false;
	}, DEAL_MILLISECONDS);
}

async function loadOpening(): Promise<void> {
	try {
		openingComponent.value = (await import('@/components/RewindPack.vue')).default;
	} catch {
		if (!left && mode.value === 'closed') {
			deal();
		}
	}
}

async function loadScene(): Promise<void> {
	try {
		sceneComponent.value = (await SCENES[props.year].load()).default;
	} catch {
		onSceneFailed(false);
	}
}

function onSceneFailed(asked: boolean): void {
	sceneUsed.value = false;
	scenePainted.value = false;

	if (left || mode.value !== 'closed') {
		return;
	}

	if (asked) {
		onOpened();
	} else {
		void loadOpening();
	}
}

function onOpening(): void {
	revealDeck(scrollBehavior());
}

function onTurning(): void {
	if (mode.value === 'closed') {
		receiving.value = true;
		mode.value = 'deck';
	}
}

function onOpened(): void {
	if (mode.value === 'closed') {
		deal();
		nextTick(() => revealDeck(scrollBehavior()));
	} else {
		receiving.value = false;
	}

	nextTick(focusCurrent);
}

function paintDrag(): void {
	dragFrame = 0;

	if (!drag || drag.axis !== 'x') {
		return;
	}

	const { distanceX, width, slot, previousSlot } = drag;
	const pulled = distanceX > 0 && !previousSlot ? distanceX * 0.3 : distanceX;
	const moved = Math.min(pulled, drag.maximumShift);

	if (drag.staged) {
		sceneHandle.value?.drag(pulled);

		return;
	}

	if (slot) {
		slot.style.transform = `translate3d(${moved}px, 0, 0) rotate(${moved * TILT_DEGREES_PER_PIXEL}deg)`;
	}

	if (previousSlot) {
		const share = Math.min(1, Math.max(0, distanceX / width));

		previousSlot.style.transform = `translate3d(${-width * 1.15 * (1 - share)}px, 0, 0) rotate(${-8 * (1 - share)}deg)`;
		previousSlot.style.opacity = String(Math.min(1, share * 1.6));
	}
}

function releaseDrag(state: Drag): void {
	if (dragFrame) {
		cancelAnimationFrame(dragFrame);
		dragFrame = 0;
	}

	if (state.staged) {
		sceneHandle.value?.drop();

		return;
	}

	for (const element of [state.slot, state.previousSlot]) {
		if (element) {
			element.style.transition = '';
			element.style.transform = '';
			element.style.opacity = '';
		}
	}
}

function onDeckDown(event: PointerEvent): void {
	suppressDeckClick = false;

	if (mode.value !== 'deck' || strip.value || drag || !deckElement.value || (event.pointerType === 'mouse' && event.button !== 0)) {
		return;
	}

	const box = deckElement.value.getBoundingClientRect();
	const slot = slotElements[current.value] ?? null;
	const room = Math.max(0, document.documentElement.clientWidth - box.right - 1);
	const lean = 1 + ((slot?.offsetHeight ?? box.height) * TILT_DEGREES_PER_PIXEL * Math.PI) / 180;

	drag = {
		id: event.pointerId,
		startX: event.clientX,
		startY: event.clientY,
		startTime: event.timeStamp,
		width: slot?.offsetWidth ?? box.width,
		axis: 'pending',
		staged: scenePainted.value,
		distanceX: 0,
		maximumShift: room / lean,
		slot,
		previousSlot: current.value > 0 ? (slotElements[current.value - 1] ?? null) : null,
	};
}

function onDeckMove(event: PointerEvent): void {
	if (!drag || event.pointerId !== drag.id) {
		return;
	}

	const distanceX = event.clientX - drag.startX;
	const distanceY = event.clientY - drag.startY;

	if (drag.axis === 'pending') {
		if (Math.abs(distanceX) < DRAG_START_PIXELS && Math.abs(distanceY) < DRAG_START_PIXELS) {
			return;
		}

		if (Math.abs(distanceX) <= Math.abs(distanceY)) {
			drag = null;

			return;
		}

		drag.axis = 'x';
		deckElement.value?.setPointerCapture(event.pointerId);

		for (const element of [drag.slot, drag.previousSlot]) {
			if (element && !drag.staged) {
				element.style.transition = 'none';
			}
		}
	}

	drag.distanceX = distanceX;

	if (!dragFrame) {
		dragFrame = requestAnimationFrame(paintDrag);
	}
}

function onDeckUp(event: PointerEvent): void {
	if (!drag || event.pointerId !== drag.id) {
		return;
	}

	const state = drag;

	drag = null;

	if (state.axis !== 'x') {
		return;
	}

	suppressDeckClick = true;

	const distanceX = event.clientX - state.startX;
	const velocity = distanceX / Math.max(1, event.timeStamp - state.startTime);

	releaseDrag(state);

	if (distanceX < -state.width * SWIPE_RATIO || velocity < -SWIPE_VELOCITY) {
		next();
	} else if (distanceX > state.width * SWIPE_RATIO || velocity > SWIPE_VELOCITY) {
		previous();
	}
}

function onDeckCancel(event: PointerEvent): void {
	stopSliding();

	if (drag && event.pointerId === drag.id) {
		const state = drag;

		drag = null;
		releaseDrag(state);
	}
}

function onDeckDragStart(event: DragEvent): void {
	if (mode.value === 'deck') {
		event.preventDefault();
	}
}

function onDeckClickCapture(event: MouseEvent): void {
	if (suppressDeckClick) {
		suppressDeckClick = false;
		event.preventDefault();
		event.stopPropagation();
	}
}

function onDeckClick(event: MouseEvent): void {
	if (mode.value !== 'deck' || event.detail === 0 || !deckElement.value) {
		return;
	}

	const target = event.target instanceof Element ? event.target : null;

	if (target?.closest('a, button, summary, input, select, textarea')) {
		return;
	}

	if (window.getSelection()?.toString() || sceneHandle.value?.hurry?.()) {
		return;
	}

	const box = deckElement.value.getBoundingClientRect();

	if (event.clientX - box.left < box.width / 2) {
		previous();
	} else {
		next();
	}
}

function isTyping(target: EventTarget | null): boolean {
	return target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));
}

function onKeydown(event: KeyboardEvent): void {
	if (mode.value !== 'deck' || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || isTyping(event.target)) {
		return;
	}

	if (event.key === 'ArrowRight') {
		event.preventDefault();
		next();
	} else if (event.key === 'ArrowLeft') {
		event.preventDefault();
		previous();
	}
}

function onMotionChange(event: MediaQueryListEvent): void {
	reducedMotion.value = event.matches;

	if (event.matches && stacked.value) {
		showGrid();
	}
}

function onPhoneChange(event: MediaQueryListEvent): void {
	phone.value = event.matches;
}

function shareUrl(key: string): string {
	return `${window.location.origin}${rewindYear.url(props.year, { query: { card: key } })}`;
}

function shareTitle(key: string): string {
	const card = cardFor(key);

	if (card) {
		return `${card.title}: ${winnerName(card)} | RuneLite ${title.value}`;
	}

	return key === REMOVALS_KEY ? `Notable removals | RuneLite ${title.value}` : `The year in numbers | RuneLite ${title.value}`;
}

async function share(key: string): Promise<void> {
	const url = shareUrl(key);

	copied.value = null;
	copyFailed.value = null;

	if (typeof navigator.share === 'function') {
		try {
			await navigator.share({ title: shareTitle(key), url });
		} catch {
			return;
		}

		return;
	}

	try {
		await navigator.clipboard.writeText(url);
		copied.value = key;
		later(() => {
			if (copied.value === key) {
				copied.value = null;
			}
		}, COPIED_MILLISECONDS);
	} catch {
		copyFailed.value = key;
	}
}

watch([mode, current, receiving, revealed], (_, [previousMode]) => {
	synchroniseUrl();
	scheduleMore();

	if (mode.value === 'deck' && previousMode === 'deck') {
		nextTick(() => {
			const active = document.activeElement;

			if (!active || active === document.body || slotElements.some((slot, index) => index !== current.value && slot.contains(active))) {
				focusCurrent();
			}
		});
	}
});

watch(
	strip,
	(shown) => {
		stopSliding();

		if (shown) {
			if (drag) {
				releaseDrag(drag);
				drag = null;
			}

			scrollStrip('auto');
		}

		scheduleMore();
	},
	{ flush: 'post' },
);

onMounted(() => {
	moreRamp = remInPixels(MORE_RAMP_REM);
	synchronisedUrl = currentPath();
	motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
	reducedMotion.value = motionQuery.matches;
	motionQuery.addEventListener('change', onMotionChange);
	phoneQuery = window.matchMedia(PHONE_MEDIA_QUERY);
	phone.value = phoneQuery.matches;
	phoneQuery.addEventListener('change', onPhoneChange);
	window.addEventListener('keydown', onKeydown);
	watchFrames();

	if (sceneUsed.value && !reducedMotion.value) {
		sceneSlots.value = [...slotElements];
		void loadScene();
	}

	const requested = new URLSearchParams(window.location.search).get('card');
	const index = requested === null ? -1 : deckKeys.value.indexOf(requested);

	if (reducedMotion.value || total.value === 0) {
		mode.value = 'grid';

		if (index >= 0) {
			nextTick(() => slotElements[index]?.scrollIntoView({ block: isPhone() ? 'start' : 'center' }));
		}

		return;
	}

	if (index >= 0) {
		current.value = index;
		mode.value = 'deck';

		nextTick(() => {
			revealDeck('auto');
			focusCurrent();
		});

		return;
	}

	mode.value = 'closed';

	if (!sceneUsed.value) {
		void loadOpening();
	}
});

onBeforeUnmount(() => {
	left = true;
	window.removeEventListener('keydown', onKeydown);
	motionQuery?.removeEventListener('change', onMotionChange);
	phoneQuery?.removeEventListener('change', onPhoneChange);
	stopSliding();

	for (const frame of [dragFrame, moreFrame, followFrame]) {
		if (frame) {
			cancelAnimationFrame(frame);
		}
	}

	frameObserver?.disconnect();
	frameObserver = null;

	timers.forEach((id) => window.clearTimeout(id));
	timers.clear();
	drag = null;
});
</script>

<template>
	<Head :title="`RuneLite ${title} | RuneLite Plugin Stats`" />

	<div class="rewind" :class="`rewind--${mode}`">
		<header class="rewind__intro">
			<h1 class="rewind__title">{{ title }}</h1>
			<p v-if="span" class="rewind__span">{{ span }}</p>
		</header>

		<section ref="cardsSection" class="rewind__cards" aria-labelledby="rewind-cards-title">
			<h2 id="rewind-cards-title" ref="cardsTitle" class="rewind__cards-title" tabindex="-1">Cards</h2>
			<div v-if="mode === 'grid' && !reducedMotion && total > 0" class="rewind__actions">
				<button type="button" class="rewind__pill" @click="flipAgain">Flip through them again</button>
			</div>

			<div ref="stageElement" class="rewind__stage" :class="[{ 'rewind__stage--stack': stacked && !strip, 'rewind__stage--strip': strip }, sceneClasses]">
				<component
					:is="sceneComponent"
					v-if="staged && sceneComponent"
					ref="sceneHandle"
					:year="year"
					:cards="sceneCards"
					:slots="sceneSlots"
					:current="current"
					:closed="mode === 'closed'"
					@opening="onOpening"
					@turning="onTurning"
					@opened="onOpened"
					@painted="scenePainted = $event"
					@failed="onSceneFailed"
					@revealed="revealed = $event"
				/>
				<component
					:is="openingComponent"
					v-if="openingShown"
					class="rewind__opening"
					:year="year"
					:card-count="total"
					:reduced-motion="reducedMotion"
					@opened="onOpened"
				/>

				<ol
					ref="deckElement"
					class="rewind__deck"
					:class="{ 'rewind__deck--dealing': dealing, 'rewind__deck--receiving': receiving, 'rewind__deck--hidden': mode === 'closed', 'rewind__deck--painted': staged && scenePainted }"
					@pointerdown="onDeckDown"
					@pointermove="onDeckMove"
					@pointerup="onDeckUp"
					@pointercancel="onDeckCancel"
					@dragstart="onDeckDragStart"
					@wheel.passive="stopSliding"
					@scroll.capture.passive="onDeckScroll"
					@click.capture="onDeckClickCapture"
					@click="onDeckClick"
				>
					<li
						v-for="(key, index) in deckKeys"
						:key="key"
						:ref="(element) => setSlot(element, index)"
						class="rewind__slot"
						:class="[slotClass(index), { 'rewind__slot--more': slotsWithMore[index], 'rewind__slot--foil': cardFor(key)?.foil }]"
						:inert="isInert(index)"
						:tabindex="stacked ? -1 : undefined"
						:style="dealStyle(index)"
					>
						<RewindCardFrame
							v-if="key === NUMBERS_KEY"
							:id="`card-${NUMBERS_KEY}`"
							title="The year in numbers"
							:marked="marked === NUMBERS_KEY && !stacked"
						>
							<dl class="rewind__statistics">
								<div v-for="statistic in statistics" :key="statistic.key" class="rewind__statistic">
									<dt class="rewind__statistic-label">{{ statistic.label }}</dt>
									<dd class="rewind__statistic-value">{{ statistic.value }}</dd>
									<dd v-if="statistic.change" class="rewind__statistic-change" :class="`rewind__statistic-change--${statistic.change.direction}`" :title="comparedWith">
										{{ statistic.change.text }} <span class="rewind__statistic-change-hint">{{ comparedWith }}</span>
									</dd>
									<dd v-if="statistic.note" class="rewind__statistic-note">{{ statistic.note }}</dd>
								</div>
							</dl>
						</RewindCardFrame>

						<RewindCardFrame
							v-else-if="key === REMOVALS_KEY"
							:id="`card-${REMOVALS_KEY}`"
							title="Notable removals"
							:marked="marked === REMOVALS_KEY && !stacked"
						>
							<p class="rewind__removals-count">{{ formatNumber(removals.count) }} gone by the end of {{ year }}</p>
							<template v-if="removals.by === 'story'">
								<ul class="rewind__removals">
									<li v-for="entry in removals.entries" :key="entry.name" class="rewind__removal">
										<Link :href="pluginShow.url(entry.name)" class="rewind__removal-name">{{ entry.display }}</Link>
										<span class="rewind__removal-story">{{ entry.story.title }}</span>
										<span class="rewind__removal-meta">{{ entry.story.summary }}</span>
										<span v-if="entry.removed_on" class="rewind__removal-meta">Removed {{ day(entry.removed_on) }}</span>
									</li>
								</ul>
							</template>
							<template v-else>
								<ul class="rewind__removals">
									<li v-for="entry in removals.entries" :key="entry.name" class="rewind__removal">
										<Link :href="pluginShow.url(entry.name)" class="rewind__removal-name">{{ entry.display }}</Link>
										<span class="rewind__removal-meta">
											{{ formatNumber(entry.peak) }} installs at its peak · {{ entry.reason }}<template v-if="entry.removed_on"> · removed {{ day(entry.removed_on) }}</template>
										</span>
									</li>
								</ul>
							</template>
							<Link :href="archiveIndex.url()" class="rewind__removals-link">All removed plugins</Link>
						</RewindCardFrame>

						<RewindCard v-else-if="cardFor(key)" :card="cardFor(key)!" :marked="marked === key && !stacked" />

						<div v-if="canShare" class="rewind__share">
							<button type="button" class="rewind__pill" @click="share(key)">Share</button>
							<span class="rewind__share-status" role="status">
								<template v-if="copied === key">Link copied</template>
								<template v-else-if="copyFailed === key">Copy this link: {{ shareUrl(key) }}</template>
							</span>
						</div>
					</li>
				</ol>
			</div>

			<div v-if="stacked" ref="controlsElement" class="rewind__controls" :class="{ 'rewind__controls--waiting': waiting }">
				<button type="button" class="rewind__control" :disabled="current === 0" aria-label="Previous card" @click="previous">
					<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false" class="rewind__control-icon"><path d="M12.5 4.5 7 10l5.5 5.5" /></svg>
				</button>
				<div class="rewind__controls-middle">
					<p class="rewind__counter" aria-live="polite">{{ current + 1 }} of {{ total }}</p>
					<button type="button" class="rewind__pill" @click="showGrid">Skip to all cards</button>
				</div>
				<button type="button" class="rewind__control" :aria-label="atLast ? 'Show all cards' : 'Next card'" @click="next">
					<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false" class="rewind__control-icon"><path d="M7.5 4.5 13 10l-5.5 5.5" /></svg>
				</button>
			</div>
		</section>

		<section v-if="updates.length" class="rewind__updates" aria-labelledby="rewind-updates-title">
			<div class="rewind__section-head">
				<h2 id="rewind-updates-title" class="rewind__section-title">Major game updates</h2>
				<Link :href="historyUrl" class="rewind__pill">Timeline</Link>
			</div>
			<ol class="rewind__update-list">
				<li v-for="(update, index) in updates" :key="update.slug ?? index" class="rewind__update">
					<time v-if="update.date" :datetime="update.date" class="rewind__update-date">{{ day(update.date) }}</time>
					<Link v-if="updateMonth(update)" :href="monthUrl(updateMonth(update)!)" class="rewind__update-name">{{ update.label ?? update.title }}</Link>
					<span v-else class="rewind__update-name">{{ update.label ?? update.title }}</span>
				</li>
			</ol>
		</section>

		<section v-if="months.length" class="rewind__months" aria-labelledby="rewind-months-title">
			<h2 id="rewind-months-title" class="rewind__section-title">Month by month</h2>
			<ul class="rewind__month-list">
				<li v-for="entry in months" :key="entry.month">
					<Link :href="monthUrl(entry.month)" class="rewind-month">
						<span class="rewind-month__name">{{ monthName(entry.month) }}</span>
						<span class="rewind-month__counts">
							{{ formatNumber(entry.released) }} released · {{ formatNumber(entry.removed) }} removed
						</span>
						<span v-if="entry.top_gainer" class="rewind-month__gainer">
							Most gained: {{ entry.top_gainer.display }}<template v-if="entry.top_gainer.gain !== null"> (+{{ formatNumber(entry.top_gainer.gain) }})</template>
						</span>
						<span v-if="entry.updates.length" class="rewind-month__updates">{{ entry.updates.join(', ') }}</span>
					</Link>
				</li>
			</ul>
		</section>

		<nav v-if="otherYears.length" class="rewind__years" aria-label="Other years">
			<Link v-for="other in otherYears" :key="other" :href="rewindYear.url(other)" class="rewind__pill">Rewind {{ other }}</Link>
		</nav>

		<p v-if="credit" class="rewind__credit">{{ credit }}</p>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.rewind {
	@apply mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 pt-4 pb-12 sm:gap-8 sm:pt-6;
}

.rewind__intro {
	@apply flex flex-col gap-2 rounded-xl p-5 sm:p-6;
	background: #141414;
	border: 1px solid #2a2a2a;
}

.rewind__title {
	@apply text-2xl font-bold tracking-tight text-orange-500 sm:text-3xl;
}

.rewind__span {
	@apply text-xs text-gray-500;
}

.rewind__cards {
	@apply flex flex-col gap-4;
	scroll-margin-top: 1rem;
}

.rewind__cards-title {
	@apply sr-only;
}

.rewind__section-head {
	@apply flex items-center justify-between gap-2;
}

.rewind__section-title {
	@apply border-l-2 pl-3 text-lg font-bold tracking-tight text-gray-100 sm:text-xl;
	border-color: #ff6c21;
}

.rewind__actions {
	@apply flex flex-wrap items-center gap-2;
}

.rewind__pill {
	@apply relative inline-flex shrink-0 cursor-pointer items-center px-3 text-sm font-medium text-orange-300 transition-colors duration-100 hover:text-orange-200;
	height: 30px;
	border-radius: 15px;
	background: rgba(255, 108, 33, 0.12);
	border: 1px solid rgba(255, 108, 33, 0.35);
}

.rewind__pill::after {
	@apply absolute inset-x-0;
	content: '';
	top: 50%;
	height: 44px;
	transform: translateY(-50%);
}

.rewind__pill:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.rewind__stage {
	--rewind-stage-height: clamp(30rem, calc(100svh - 16.5rem), 41rem);
	--rewind-deck-peek: 1.75rem;
	--rewind-controls-gap: 1rem;
	@apply relative;
}

.rewind__deck {
	@apply grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3;
}

.rewind__slot {
	@apply flex min-w-0 flex-col gap-2;
}

.rewind__slot:focus {
	outline: none;
}

.rewind__slot > :deep(.rewind-frame) {
	min-height: 0;
}

.rewind--grid .rewind__slot {
	animation: rewind-fade 0.35s ease-out both;
}

.rewind__stage--stack {
	@apply mx-auto w-full max-w-md;
	height: var(--rewind-stage-height);
}

.rewind__stage--stack .rewind__deck {
	@apply absolute inset-0 block;
	touch-action: pan-y;
	user-select: none;
	-webkit-user-select: none;
}

.rewind__stage--stack .rewind__slot {
	@apply absolute inset-x-0 top-0;
	bottom: var(--rewind-deck-peek);
	transform-origin: 50% 100%;
	transition:
		transform 0.42s cubic-bezier(0.22, 0.8, 0.24, 1),
		opacity 0.32s ease;
	will-change: transform;
}

.rewind__stage--stack .rewind__slot > :deep(.rewind-frame) {
	overflow-y: auto;
	overscroll-behavior: contain;
	touch-action: pan-y;
	scrollbar-width: thin;
	scrollbar-color: #444 transparent;
}

.rewind__slot--current {
	z-index: 4;
	transform: none;
	box-shadow: 0 18px 40px -18px rgba(0, 0, 0, 0.8);
}

.rewind__slot--next {
	z-index: 3;
	transform: translate3d(0, 0.85rem, 0) scale(0.95);
}

.rewind__slot--after {
	z-index: 2;
	transform: translate3d(0, 1.7rem, 0) scale(0.9);
}

.rewind__slot--later {
	z-index: 1;
	opacity: 0;
	transform: translate3d(0, 1.7rem, 0) scale(0.9);
}

.rewind__slot--past {
	z-index: 5;
	opacity: 0;
	transform: translate3d(-115%, 0, 0) rotate(-8deg);
	pointer-events: none;
}

.rewind__stage--stack .rewind__slot :deep(.rewind-frame__body) {
	@apply min-h-auto;
}

.rewind__stage--stack .rewind__slot--next::after,
.rewind__stage--stack .rewind__slot--after::after {
	@apply pointer-events-none absolute inset-x-0 bottom-0 rounded-b-2xl;
	content: '';
	height: calc(1.25rem + 1px);
	background: #161616;
	border: 1px solid #2c2c2c;
	border-top: 0;
	will-change: transform;
}

.rewind__stage--stack .rewind__slot--foil.rewind__slot--next::after,
.rewind__stage--stack .rewind__slot--foil.rewind__slot--after::after {
	border-color: #ff6c21;
}

.rewind__stage--stack .rewind__slot--current.rewind__slot--more::after {
	@apply pointer-events-none absolute inset-x-px bottom-px;
	content: '';
	height: 3.75rem;
	border-radius: 0 0 calc(var(--rewind-label-radius, 16px) - 1px) calc(var(--rewind-label-radius, 16px) - 1px);
	background: linear-gradient(to bottom, rgba(22, 22, 22, 0), #161616 2.5rem);
	opacity: var(--rewind-more, 1);
}

.rewind__stage--stack .rewind__slot--current.rewind__slot--more::before {
	@apply pointer-events-none absolute bottom-3 left-1/2 z-1 size-3;
	content: '';
	border-right: 2px solid #ff6c21;
	border-bottom: 2px solid #ff6c21;
	transform: translateX(-50%) rotate(45deg);
	opacity: var(--rewind-more, 1);
}

.rewind__stage--strip .rewind__deck {
	@apply flex gap-2 overflow-x-auto overflow-y-hidden;
	margin-inline: calc(-1 * var(--page-edge));
	padding-inline: var(--page-edge);
	scroll-padding-inline: var(--page-edge);
	scroll-snap-type: x mandatory;
	overscroll-behavior-x: contain;
	scrollbar-width: none;
}

.rewind__stage--strip .rewind__deck::-webkit-scrollbar {
	display: none;
}

.rewind__stage--strip .rewind__slot {
	flex: none;
	width: calc(100% - 1.25rem);
	scroll-snap-align: start;
}

.rewind__stage--strip .rewind__slot:last-child {
	scroll-snap-align: end;
}

.rewind__stage--strip .rewind__slot :deep(.rewind-card__chart) {
	flex: 1 1 auto;
}

.rewind__stage--strip .rewind__slot :deep(.rewind-card__sparkline) {
	flex: 1 1 2.75rem;
}

.rewind__stage--strip .rewind__statistics {
	@apply flex-1 content-between;
}

.rewind__deck--hidden .rewind__slot {
	opacity: 0;
}

@media (scripting: enabled) and (prefers-reduced-motion: no-preference) {
	.rewind--article .rewind__stage {
		@apply mx-auto w-full max-w-md overflow-hidden;
		height: var(--rewind-stage-height);
		margin-bottom: calc(44px + var(--rewind-controls-gap));
		visibility: hidden;
	}
}

.rewind__deck--dealing .rewind__slot {
	animation: rewind-deal 0.6s cubic-bezier(0.2, 0.9, 0.25, 1) both;
}

@keyframes rewind-deal {
	from {
		opacity: 0;
		transform: translate3d(0, 55%, 0) scale(0.86);
	}
}

@keyframes rewind-fade {
	from {
		opacity: 0;
	}
}

.rewind__stage--strip .rewind__deck--dealing .rewind__slot {
	animation-name: rewind-rise;
}

@keyframes rewind-rise {
	from {
		opacity: 0;
		transform: translate3d(0, 55%, 0);
	}
}

.rewind__deck--receiving {
	pointer-events: none;
}

.rewind__stage--scene {
	@apply max-w-none;
	border-radius: 16px;
}

.rewind__stage--belt,
.rewind__stage--fleet {
	container-type: size;
}

:is(.rewind__stage--belt, .rewind__stage--fleet) .rewind__deck {
	--rewind-label-inset: 10px;
	--rewind-label-half: 50%;
	--rewind-label-top: 16px;
	--rewind-label-bottom: 18px;
	--rewind-label-tallest: none;
	--rewind-label-radius: 12px;
}

@container (width < 344px) {
	:is(.rewind__stage--belt, .rewind__stage--fleet) .rewind__deck {
		--rewind-label-inset: 8px;
	}
}

@container (width >= 414px) {
	:is(.rewind__stage--belt, .rewind__stage--fleet) .rewind__deck {
		--rewind-label-inset: 12px;
	}
}

@container (height >= 480px) {
	:is(.rewind__stage--belt, .rewind__stage--fleet) .rewind__deck {
		--rewind-label-top: 18px;
		--rewind-label-bottom: 25px;
	}
}

@container (height >= 560px) {
	:is(.rewind__stage--belt, .rewind__stage--fleet) .rewind__deck {
		--rewind-label-top: 20px;
		--rewind-label-bottom: 30px;
	}
}

@container (height >= 640px) {
	:is(.rewind__stage--belt, .rewind__stage--fleet) .rewind__deck {
		--rewind-label-top: 22px;
		--rewind-label-bottom: 36px;
	}
}

@container (width >= 640px) {
	:is(.rewind__stage--belt, .rewind__stage--fleet) .rewind__deck {
		--rewind-label-half: 14rem;
	}
}

@container (width >= 640px) and (height >= 480px) {
	:is(.rewind__stage--belt, .rewind__stage--fleet) .rewind__deck {
		--rewind-label-top: 22px;
		--rewind-label-bottom: 88px;
		--rewind-label-radius: 16px;
	}
}

.rewind__stage--belt {
	background: #c4ab84;
}

.rewind__stage--belt .rewind__deck {
	--rewind-label-radius: 0px;
}

@container (height >= 620px) {
	.rewind__stage--belt .rewind__deck {
		--rewind-label-half: 14rem;
		--rewind-label-top: 18px;
		--rewind-label-bottom: 214px;
	}
}

@container (width >= 640px) and (height >= 620px) {
	.rewind__stage--belt .rewind__deck {
		--rewind-label-bottom: 182px;
	}
}

@container (width >= 700px) {
	.rewind__stage--belt .rewind__deck {
		--rewind-label-half: 365px;
		--rewind-label-top: clamp(14px, 50% - 274px, 26px);
		--rewind-label-bottom: 0px;
		--rewind-label-tallest: 312px;
	}
}

.rewind__stage--scene .rewind__deck {
	overflow: clip;
	border-radius: 16px;
}

.rewind__stage--scene .rewind__slot {
	left: max(var(--rewind-label-inset), 50% - var(--rewind-label-half));
	right: max(var(--rewind-label-inset), 50% - var(--rewind-label-half));
	top: var(--rewind-label-top);
	bottom: var(--rewind-label-bottom);
	max-height: var(--rewind-label-tallest);
	z-index: auto;
	opacity: 0;
	visibility: visible;
	border-radius: var(--rewind-label-radius);
	box-shadow: none;
	transform: none;
	transform-origin: 0 0;
	transition: none;
}

.rewind__stage--scene .rewind__slot--current {
	z-index: 1;
	opacity: 1;
}

.rewind__stage--scene .rewind__deck--hidden .rewind__slot {
	opacity: 0;
}

.rewind__stage--scene .rewind__slot > :deep(.rewind-frame) {
	border-radius: inherit;
	overscroll-behavior: auto;
}

.rewind__stage--scene .rewind__slot:not(.rewind__slot--current)::after {
	display: none;
}

.rewind__stage--belt .rewind__slot > :deep(.rewind-frame) {
	@apply gap-2 border-0 px-3 py-2.5 sm:px-5 sm:py-3;
}

.rewind__stage--fleet .rewind__deck--painted .rewind__slot {
	box-shadow: 0 0 0 1px #161616;
}

.rewind__opening {
	@apply absolute inset-x-0 top-0 z-10;
	bottom: var(--rewind-deck-peek);
}

.rewind__controls {
	@apply mx-auto flex w-full max-w-md items-center justify-between gap-2;
}

.rewind__controls--waiting .rewind__control,
.rewind__controls--waiting .rewind__counter {
	visibility: hidden;
}

.rewind__controls-middle {
	@apply flex items-center gap-3;
	transition: transform 0.3s ease;
}

.rewind__controls--waiting .rewind__controls-middle {
	transform: translateX(-1.5rem);
}

.rewind__control {
	@apply flex shrink-0 cursor-pointer items-center justify-center text-gray-100 transition-colors duration-100;
	width: 44px;
	height: 44px;
	border-radius: 22px;
	background: #1f1f1f;
	border: 1px solid #333;
}

.rewind__control:hover:not(:disabled) {
	border-color: #ff6c21;
	color: #ffb184;
}

.rewind__control:disabled {
	@apply cursor-default opacity-40;
}

.rewind__control:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.rewind__control-icon {
	@apply h-5 w-5;
	fill: none;
	stroke: currentColor;
	stroke-width: 2;
	stroke-linecap: round;
	stroke-linejoin: round;
}

.rewind__counter {
	@apply text-sm font-semibold text-gray-300 tabular-nums;
}

.rewind__statistics {
	@apply grid grid-cols-2 gap-x-4 gap-y-3;
}

.rewind__statistic {
	@apply flex min-w-0 flex-col;
}

.rewind__statistic-label {
	@apply text-xs leading-snug text-gray-400;
}

.rewind__statistic-value {
	@apply text-xl font-bold text-gray-100 tabular-nums;
}

.rewind__statistic-change {
	@apply text-xs leading-snug font-semibold tabular-nums;
}

.rewind__statistic-change--up {
	color: #4ade80;
}

.rewind__statistic-change--down {
	@apply text-gray-500;
}

.rewind__statistic-change-hint {
	@apply sr-only;
}

.rewind__statistic-note {
	@apply text-[0.7rem] leading-snug text-gray-500;
}

.rewind__removals-count {
	@apply text-sm leading-relaxed text-gray-300;
}

.rewind__removals {
	@apply flex flex-col gap-2.5;
}

.rewind__removal {
	@apply flex min-w-0 flex-col;
}

.rewind__removal-name {
	@apply font-semibold text-orange-300 hover:text-orange-200;
	overflow-wrap: anywhere;
}

.rewind__removal-story {
	@apply text-sm font-medium text-gray-200;
}

.rewind__removal-meta {
	@apply text-xs leading-snug text-gray-400;
}

.rewind__removals-link {
	@apply mt-auto pt-2 text-sm font-medium text-orange-400 hover:text-orange-300;
}

.rewind__share {
	@apply flex flex-wrap items-center gap-2;
}

.rewind__share-status {
	@apply min-w-0 text-xs text-gray-400;
	overflow-wrap: anywhere;
}

.rewind__updates,
.rewind__months {
	@apply flex flex-col gap-3;
}

.rewind__update-list {
	@apply grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3;
}

.rewind__update {
	@apply flex flex-wrap items-baseline gap-x-2 gap-y-0.5 rounded-lg px-4 py-3;
	background: #1a1a1a;
	border: 1px solid #2a2a2a;
	border-left: 3px solid #c54704;
}

.rewind__update-date {
	@apply w-full text-xs text-gray-500;
}

.rewind__update-name {
	@apply font-semibold text-gray-100;
}

a.rewind__update-name {
	@apply text-orange-300 hover:text-orange-200;
}

.rewind__month-list {
	@apply grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4;
}

.rewind-month {
	@apply flex h-full flex-col gap-1 rounded-lg px-4 py-3 transition-colors duration-100;
	background: #1a1a1a;
	border: 1px solid #2a2a2a;
}

.rewind-month:hover {
	border-color: rgba(255, 108, 33, 0.6);
}

.rewind-month__name {
	@apply font-semibold text-orange-300;
}

.rewind-month__counts {
	@apply text-sm text-gray-300 tabular-nums;
}

.rewind-month__gainer,
.rewind-month__updates {
	@apply text-xs text-gray-400;
	overflow-wrap: anywhere;
}

.rewind__years {
	@apply flex flex-wrap items-center gap-2;
}

.rewind__credit {
	@apply text-gray-400;
	font-size: 11px;
	line-height: 16px;
}

@media (width < 40rem) {
	.rewind {
		@apply gap-2 px-(--page-edge) pt-2 pb-2;
	}

	.rewind__intro {
		@apply gap-1 p-3;
	}

	.rewind__cards,
	.rewind__updates,
	.rewind__months,
	.rewind__deck {
		@apply gap-2;
	}

	.rewind__updates,
	.rewind__months {
		@apply mt-2;
	}

	.rewind__update,
	.rewind-month {
		@apply px-3 py-2;
	}

	.rewind__slot {
		scroll-margin-top: 1rem;
	}

	.rewind__stage {
		--rewind-stage-height: clamp(22rem, calc(100svh - var(--app-header-height) - var(--app-tab-bar-height) - 4.75rem), 41rem);
		--rewind-controls-gap: 0.5rem;
	}
}

@media (prefers-reduced-motion: reduce) {
	.rewind__slot {
		transition: opacity 0.2s ease !important;
	}

	.rewind__deck--dealing .rewind__slot {
		animation: rewind-fade 0.3s ease-out both;
	}
}
</style>
