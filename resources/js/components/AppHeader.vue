<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { index as homeIndex } from '@/actions/App/Http/Controllers/HomeController';
import { show } from '@/actions/App/Http/Controllers/PluginController';
import type { Plugin } from '@/types';
import { prepareSearchList, searchPlugins } from '@/utils/formatting';
import { restOnLink } from '@/utils/linkPrefetch';
import { heldPluginList, loadPluginList, pluginListIsFresh } from '@/utils/pluginList';
import { chosenResult, movedHighlight, startingHighlight } from '@/utils/searchHighlight';
import type { HighlightMove } from '@/utils/searchHighlight';
import { grownRowLimit, nearListEnd, rowLimitShowing, SEARCH_ROW_STEP, searchListHeight, searchListScrollRoom, searchListSeenHeight } from '@/utils/searchPanel';
import { isPhone } from '@/utils/viewport';

const LISTBOX_ID = 'app-header-search-results';
const HOVER_POINTER_QUERY = '(any-hover: hover)';
const TAB_BAR_SELECTOR = '.app-tab-bar';
const NO_PLUGINS: Plugin[] = [];

const page = usePage<{ apiUrl: string }>();
const plugins = shallowRef<Plugin[] | null>(null);

const searchInput = ref('');
const searchQuery = ref('');
const searchVisible = ref(false);
const inputElement = ref<HTMLInputElement | null>(null);
const listboxElement = ref<HTMLElement | null>(null);
const noticeElement = ref<HTMLElement | null>(null);
const panelRoom = ref<number | null>(null);
const scrollRoom = ref(0);
const tabBarShowing = ref(false);
const highlighted = ref<number | null>(null);
const rowLimit = ref(SEARCH_ROW_STEP);

let pointerX = Number.NaN;
let pointerY = Number.NaN;
let highlightedByPointer = false;
let queryFrame: number | null = null;
let queryTimer: ReturnType<typeof setTimeout> | null = null;
let blurTimer: ReturnType<typeof setTimeout> | null = null;
let tabBarObserver: ResizeObserver | null = null;
let randomRequestRunning = false;

const pluginsLoaded = computed(() => plugins.value !== null);
const loadingPlugins = ref(false);
const pluginsFailed = ref(false);

function prepareSoon(list: Plugin[] | null): void {
	if (list !== null) {
		setTimeout(() => prepareSearchList(list), 0);
	}
}

function loadPlugins(): void {
	plugins.value = heldPluginList() ?? plugins.value;
	prepareSoon(plugins.value);

	if (pluginListIsFresh() || loadingPlugins.value) return;

	loadingPlugins.value = true;
	pluginsFailed.value = false;

	loadPluginList(page.props.apiUrl).then((list) => {
		loadingPlugins.value = false;
		plugins.value = list ?? plugins.value;
		pluginsFailed.value = plugins.value === null;
		prepareSoon(plugins.value);
	});
}

function stopBlurTimer(): void {
	if (blurTimer !== null) {
		clearTimeout(blurTimer);
		blurTimer = null;
	}
}

function openSearch(): void {
	stopBlurTimer();
	searchVisible.value = true;
	loadPlugins();
}

function stopQueryRun(): void {
	if (queryFrame !== null) {
		cancelAnimationFrame(queryFrame);
		queryFrame = null;
	}

	if (queryTimer !== null) {
		clearTimeout(queryTimer);
		queryTimer = null;
	}
}

function runQuery(): void {
	stopQueryRun();
	searchQuery.value = searchInput.value;
}

function scheduleQuery(): void {
	if (searchInput.value.trim() === '') {
		runQuery();

		return;
	}

	if (queryFrame !== null || queryTimer !== null) {
		return;
	}

	queryFrame = requestAnimationFrame(() => {
		queryFrame = null;
		queryTimer = setTimeout(runQuery, 0);
	});
}

watch(searchInput, scheduleQuery);

const searchResults = computed(() => searchPlugins(plugins.value ?? NO_PLUGINS, searchQuery.value));

const shownResults = computed(() => searchResults.value.slice(0, rowLimit.value));

watch(searchQuery, () => {
	rowLimit.value = SEARCH_ROW_STEP;
});

const searchNotice = computed(() => {
	if (!searchQuery.value.trim()) return '';
	if (!pluginsLoaded.value) return pluginsFailed.value ? 'Could not load the plugin list.' : 'Loading plugins…';
	return searchResults.value.length === 0 ? 'No results' : '';
});

const panelOpen = computed(() => searchVisible.value && (searchNotice.value !== '' || searchResults.value.length > 0));

const resultsShowing = computed(() => searchVisible.value && searchNotice.value === '' && searchResults.value.length > 0);

const activeOption = computed(() => {
	const plugin = highlighted.value === null ? undefined : searchResults.value[highlighted.value];

	return plugin ? optionId(plugin) : undefined;
});

function optionId(plugin: Plugin): string {
	return `${LISTBOX_ID}-${plugin.id}`;
}

function resultRow(index: number): HTMLAnchorElement | null {
	const row = listboxElement.value?.children[index];

	return row instanceof HTMLAnchorElement ? row : null;
}

function revealRow(row: HTMLElement): void {
	const panel = listboxElement.value;

	if (!panel) {
		return;
	}

	const top = row.offsetTop;
	const bottom = top + row.offsetHeight;
	const seenHeight = searchListSeenHeight(panel.clientHeight, scrollRoom.value);

	if (top < panel.scrollTop) {
		panel.scrollTop = top;
	} else if (bottom > panel.scrollTop + seenHeight) {
		panel.scrollTop = bottom - seenHeight;
	}
}

function highlightByKey(index: number | null): void {
	highlighted.value = index;
	highlightedByPointer = false;

	const row = index === null ? null : resultRow(index);

	if (row) {
		revealRow(row);
	}

	restOnLink(row);
}

function clearHighlight(): void {
	highlighted.value = null;
	highlightedByPointer = false;
	restOnLink(null);
}

function keepsHighlight(): boolean {
	return !isPhone() && window.matchMedia(HOVER_POINTER_QUERY).matches;
}

function resetHighlight(): void {
	clearHighlight();

	if (!resultsShowing.value) {
		return;
	}

	highlighted.value = startingHighlight(searchResults.value.length, keepsHighlight());

	if (highlighted.value !== null) {
		void nextTick(() => {
			const row = highlighted.value === null ? null : resultRow(highlighted.value);

			if (row) {
				revealRow(row);
			}
		});
	}
}

function onResultPointer(index: number, event: PointerEvent): void {
	if (event.pointerType !== 'mouse' || (event.clientX === pointerX && event.clientY === pointerY)) {
		return;
	}

	pointerX = event.clientX;
	pointerY = event.clientY;
	highlightedByPointer = true;

	if (highlighted.value !== index) {
		highlighted.value = index;
		restOnLink(null);
	}
}

function onResultsPointerLeave(event: PointerEvent): void {
	if (event.pointerType === 'mouse' && highlightedByPointer && !keepsHighlight()) {
		clearHighlight();
	}
}

function moveHighlight(move: HighlightMove): void {
	const index = movedHighlight(highlighted.value, move, searchResults.value.length, keepsHighlight());
	const limit = rowLimitShowing(index, rowLimit.value);

	if (limit === rowLimit.value) {
		highlightByKey(index);

		return;
	}

	rowLimit.value = limit;
	highlighted.value = index;
	void nextTick(() => highlightByKey(index));
}

function openResult(index: number | null, event: KeyboardEvent | null): void {
	const row = index === null ? null : resultRow(index);

	if (row) {
		event?.preventDefault();
		row.click();
		inputElement.value?.blur();
	}
}

function actOnKey(key: string, event: KeyboardEvent | null): void {
	if (!resultsShowing.value) {
		return;
	}

	if (key === 'Enter') {
		openResult(chosenResult(highlighted.value, searchResults.value.length), event);

		return;
	}

	event?.preventDefault();
	moveHighlight(key === 'ArrowDown' ? 'down' : 'up');
}

function onSearchKeydown(event: KeyboardEvent): void {
	if (event.isComposing || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || isPhone()) {
		return;
	}

	const key = event.key;

	if (key !== 'ArrowDown' && key !== 'ArrowUp' && key !== 'Enter') {
		return;
	}

	if (searchQuery.value === searchInput.value) {
		actOnKey(key, event);

		return;
	}

	event.preventDefault();
	runQuery();
	void nextTick(() => actOnKey(key, null));
}

function onResultsScroll(): void {
	const panel = listboxElement.value;

	if (panel && nearListEnd(panel.scrollTop, panel.clientHeight, panel.scrollHeight)) {
		rowLimit.value = grownRowLimit(rowLimit.value, searchResults.value.length);
	}
}

watch([searchQuery, searchResults, resultsShowing], resetHighlight);

const headerStyle = computed(() =>
	panelRoom.value === null ? undefined : { '--app-header-room': `${panelRoom.value}px`, '--app-header-scroll-room': `${scrollRoom.value}px` },
);

async function randomPluginName(): Promise<string | null> {
	try {
		const response = await fetch(`${page.props.apiUrl}/plugins/random`);
		const json = response.ok ? await response.json() : null;

		return json?.success && typeof json.data?.name === 'string' && json.data.name !== '' ? json.data.name : null;
	} catch {
		return null;
	}
}

function releaseRandomButton(): void {
	randomRequestRunning = false;
}

async function navigateRandom(): Promise<void> {
	if (randomRequestRunning) {
		return;
	}

	randomRequestRunning = true;

	const name = await randomPluginName();

	if (name === null) {
		releaseRandomButton();

		return;
	}

	router.visit(show.url(name), { onSuccess: releaseRandomButton, onCancel: releaseRandomButton, onFinish: releaseRandomButton });
}

function onResultVisit(): void {
	searchInput.value = '';
	searchVisible.value = false;

	if (!isPhone()) {
		inputElement.value?.blur();
	}
}

function onBlur(): void {
	if (isPhone()) return;
	stopBlurTimer();
	blurTimer = setTimeout(() => {
		blurTimer = null;

		if (document.activeElement !== inputElement.value) {
			searchVisible.value = false;
		}
	}, 200);
}

function onResultsMousedown(event: MouseEvent): void {
	if (!isPhone()) {
		event.preventDefault();
	}
}

function onSearchInput(): void {
	searchVisible.value = true;
}

function onSearchEscape(): void {
	if (!searchVisible.value) return;
	inputElement.value?.focus({ preventScroll: true });
	searchVisible.value = false;
}

function closeSearch(): void {
	searchVisible.value = false;
	inputElement.value?.blur();
}

function onResultsGapTap(): void {
	if (isPhone()) {
		closeSearch();
	}
}

function tabBarTop(): number | null {
	const bar = document.querySelector(TAB_BAR_SELECTOR);

	return bar !== null && bar.getClientRects().length > 0 ? bar.getBoundingClientRect().top : null;
}

function measureRoom(): void {
	const viewport = window.visualViewport;
	const panel = listboxElement.value ?? noticeElement.value;
	const barTop = tabBarTop();
	tabBarShowing.value = panelOpen.value && barTop !== null;
	if (!panelOpen.value || !viewport || !panel || !isPhone()) {
		panelRoom.value = null;
		scrollRoom.value = 0;
		return;
	}
	const edges = {
		panelTop: panel.getBoundingClientRect().top,
		layoutHeight: document.documentElement.clientHeight,
		viewportTop: viewport.offsetTop,
		viewportHeight: viewport.height,
		tabBarTop: barTop,
	};
	panelRoom.value = searchListHeight(edges);
	scrollRoom.value = searchListScrollRoom(edges);
}

watch(panelOpen, () => nextTick(measureRoom));

defineExpose({ panelOpen });

let stopNavigateListener: VoidFunction | null = null;

onMounted(() => {
	window.visualViewport?.addEventListener('resize', measureRoom);
	window.visualViewport?.addEventListener('scroll', measureRoom);
	const bar = document.querySelector(TAB_BAR_SELECTOR);
	if (bar !== null && typeof ResizeObserver !== 'undefined') {
		tabBarObserver = new ResizeObserver(measureRoom);
		tabBarObserver.observe(bar);
	}
	stopNavigateListener = router.on('navigate', () => {
		if (isPhone() || searchVisible.value) closeSearch();
	});
});

onBeforeUnmount(() => {
	window.visualViewport?.removeEventListener('resize', measureRoom);
	window.visualViewport?.removeEventListener('scroll', measureRoom);
	tabBarObserver?.disconnect();
	stopQueryRun();
	stopBlurTimer();
	stopNavigateListener?.();
});
</script>

<template>
	<header class="app-header" :style="headerStyle">
		<div class="app-header__inner">
			<Link class="app-header__brand" :href="homeIndex.url()" title="RuneLite Plugin Stats">
				<img
					class="app-header__logo"
					width="44"
					height="44"
					src="/img/runelite.png"
					alt="RuneLite logo"
				/>
				<div class="app-header__title-group">
					<span class="app-header__title">RuneLite Plugin Stats</span>
					<span class="app-header__version">v0.7.0</span>
				</div>
			</Link>

			<div class="app-header__controls">
				<button class="app-header__random-button" title="Jump to a random plugin" @click="navigateRandom">
					<svg class="app-header__random-icon" width="16" height="16" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 512" aria-hidden="true">
						<path fill="currentColor" d="M274.9 34.3c-28.1-28.1-73.7-28.1-101.8 0L34.3 173.1c-28.1 28.1-28.1 73.7 0 101.8L173.1 413.7c28.1 28.1 73.7 28.1 101.8 0L413.7 274.9c28.1-28.1 28.1-73.7 0-101.8L274.9 34.3zM200 224a24 24 0 1 1 48 0 24 24 0 1 1 -48 0zM96 200a24 24 0 1 1 0 48 24 24 0 1 1 0-48zM224 376a24 24 0 1 1 0-48 24 24 0 1 1 0 48zM352 200a24 24 0 1 1 0 48 24 24 0 1 1 0-48zM224 120a24 24 0 1 1 0-48 24 24 0 1 1 0 48zm96 328c0 35.3 28.7 64 64 64H576c35.3 0 64-28.7 64-64V256c0-35.3-28.7-64-64-64H461.7c11.6 36 3.1 77-25.4 105.5L320 413.8V448zM480 328a24 24 0 1 1 0 48 24 24 0 1 1 0-48z" />
					</svg>
					<span class="app-header__random-label">Random</span>
					<span class="app-header__random-more"> plugin</span>
				</button>

				<div class="app-header__search" @keydown.escape="onSearchEscape">
					<div class="app-header__search-field">
						<svg class="app-header__search-icon" width="16" height="16" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" aria-hidden="true">
							<path fill="currentColor" d="M416 208c0 45.9-14.9 88.3-40 122.7L502.6 457.4c12.5 12.5 12.5 32.8 0 45.3s-32.8 12.5-45.3 0L330.7 376c-34.4 25.2-76.8 40-122.7 40C93.1 416 0 322.9 0 208S93.1 0 208 0S416 93.1 416 208zM208 352a144 144 0 1 0 0-288 144 144 0 1 0 0 288z" />
						</svg>
						<input
							ref="inputElement"
							v-model="searchInput"
							class="app-header__search-input"
							placeholder="Search plugins by name, author, tags..."
							type="text"
							role="combobox"
							:aria-expanded="resultsShowing ? 'true' : 'false'"
							:aria-controls="LISTBOX_ID"
							aria-autocomplete="list"
							:aria-activedescendant="activeOption"
							autocomplete="off"
							spellcheck="false"
							@focus="openSearch"
							@input="onSearchInput"
							@blur="onBlur"
							@keydown="onSearchKeydown"
						/>
						<span v-show="!searchInput" class="app-header__search-hint" aria-hidden="true">Search plugins</span>
					</div>
					<div v-if="searchVisible && searchNotice" ref="noticeElement" class="app-header__search-results">
						<span class="app-header__search-notice">{{ searchNotice }}</span>
					</div>
					<div
						v-else-if="searchVisible && searchResults.length > 0"
						:id="LISTBOX_ID"
						ref="listboxElement"
						class="app-header__search-results"
						:class="{ 'app-header__search-results--scroll-room': scrollRoom > 0 }"
						role="listbox"
						aria-label="Plugins"
						@click.self="onResultsGapTap"
						@mousedown="onResultsMousedown"
						@pointerleave="onResultsPointerLeave"
						@scroll.passive="onResultsScroll"
					>
						<Link
							v-for="(plugin, index) in shownResults"
							:id="optionId(plugin)"
							:key="plugin.id"
							:href="show.url(plugin.name)"
							class="app-header__search-result"
							:class="{ 'app-header__search-result--active': index === highlighted }"
							role="option"
							:aria-selected="index === highlighted ? 'true' : 'false'"
							@before="onResultVisit"
							@pointermove="onResultPointer(index, $event)"
						>
							<span class="app-header__search-result-name">{{ plugin.display || plugin.name }}</span>
							<span v-if="plugin.author" class="app-header__search-result-author">{{ plugin.author }}</span>
						</Link>
					</div>
				</div>
			</div>
		</div>

		<div v-if="panelOpen" class="app-header__backdrop" :class="{ 'app-header__backdrop--above-tab-bar': tabBarShowing }" aria-hidden="true" @click="closeSearch" />

		<a href="https://github.com/phyce/runelite.phyce.dev" class="app-header__github-corner" aria-label="View source on GitHub" title="View source on GitHub" target="_blank" rel="noopener noreferrer">
			<svg width="80" height="80" viewBox="0 0 250 250" class="app-header__github-corner-svg" aria-hidden="true">
				<path d="M0,0 L115,115 L130,115 L142,142 L250,250 L250,0 Z"></path>
				<path d="M128.3,109.0 C113.8,99.7 119.0,89.6 119.0,89.6 C122.0,82.7 120.5,78.6 120.5,78.6 C119.2,72.0 123.4,76.3 123.4,76.3 C127.3,80.9 125.5,87.3 125.5,87.3 C122.9,97.6 130.6,101.9 134.4,103.2" fill="currentColor" style="transform-origin: 130px 106px" class="octocat-arm"></path>
				<path d="M115.0,115.0 C114.9,115.1 118.7,116.5 119.8,115.4 L133.7,101.6 C136.9,99.2 139.9,98.4 142.2,98.6 C133.8,88.0 127.5,74.4 143.8,58.0 C148.5,53.4 154.0,51.2 159.7,51.0 C160.3,49.4 163.2,43.6 171.4,40.1 C171.4,40.1 176.1,42.5 178.8,56.2 C183.1,58.6 187.2,61.8 190.9,65.4 C194.5,69.0 197.7,73.2 200.1,77.6 C213.8,80.2 216.3,84.9 216.3,84.9 C212.7,93.1 206.9,96.0 205.4,96.6 C205.1,102.4 203.0,107.8 198.3,112.5 C181.9,128.9 168.3,122.5 157.7,114.1 C157.9,116.9 156.7,120.9 152.7,124.9 L141.0,136.5 C139.8,137.7 141.6,141.9 141.8,141.8 Z" fill="currentColor" class="octocat-body"></path>
			</svg>
		</a>
	</header>
</template>

<style scoped>
@reference "tailwindcss";

.app-header {
	@apply relative w-full border-b border-neutral-700/60;
	background: #1a1a1a;
}

.app-header__inner {
	@apply mx-auto flex w-full max-w-screen-2xl flex-row items-center gap-3 px-4 py-3;
}

.app-header__brand {
	@apply flex min-w-0 flex-1 items-center gap-3 no-underline sm:flex-none sm:flex-shrink-0;
}

.app-header__logo {
	@apply block flex-shrink-0 rounded;
	filter: drop-shadow(0 0 8px rgba(255, 108, 33, 0.35));
}

.app-header__title-group {
	@apply flex flex-col leading-tight;
}

.app-header__title {
	@apply truncate text-lg font-light tracking-wide text-white;
}

.app-header__version {
	@apply text-xs font-medium text-neutral-500;
}

.app-header__controls {
	@apply hidden flex-1 items-center gap-2 sm:flex;
}

.app-header__random-button {
	@apply flex flex-shrink-0 items-center gap-2 rounded-md border border-orange-700/60 bg-orange-800/40 px-3 py-2 text-sm font-medium text-orange-200 transition-colors hover:border-orange-600 hover:bg-orange-700/60 hover:text-white active:bg-orange-800;
}

.app-header__random-icon {
	@apply flex-shrink-0 opacity-90;
}

.app-header__search {
	@apply relative flex-1;
}

.app-header__search-field {
	@apply relative;
}

.app-header__search-icon {
	@apply pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-neutral-500;
}

.app-header__search-input {
	@apply w-full rounded-md border border-neutral-600/70 bg-neutral-800 py-2 pr-3 pl-9 text-sm text-white placeholder:text-neutral-500 focus:border-orange-600/70 focus:outline-none focus:ring-1 focus:ring-orange-600/50;
}

.app-header__search-results {
	@apply absolute top-full left-0 z-50 mt-1.5 max-h-96 w-full overflow-y-auto rounded-md border border-neutral-700 bg-neutral-900 shadow-xl;
	scrollbar-width: thin;
	scrollbar-color: #c2410c #262626;
}

.app-header__search-results::-webkit-scrollbar { width: 6px; }
.app-header__search-results::-webkit-scrollbar-track { background: #262626; }
.app-header__search-results::-webkit-scrollbar-thumb { background-color: #c2410c; border-radius: 3px; }

.app-header__search-result {
	@apply flex items-baseline justify-between gap-3 px-3 py-2.5 text-sm text-white transition-colors;
}

.app-header__search-result--active {
	background: rgba(255, 108, 33, 0.16);
}

.app-header__search-result--active .app-header__search-result-author {
	@apply text-neutral-300;
}

.app-header__search-result + .app-header__search-result {
	@apply border-t border-neutral-800;
}

.app-header__search-notice {
	@apply block px-3 py-2.5 text-sm text-neutral-400;
}

.app-header__search-result-name {
	@apply truncate font-medium;
}

.app-header__search-result-author {
	@apply flex-shrink-0 text-xs text-neutral-500;
}

.app-header__search-hint,
.app-header__random-more,
.app-header__backdrop {
	display: none;
}

.app-header__github-corner {
	@apply hidden sm:block;
	position: absolute;
	top: 0;
	right: 0;
	pointer-events: none;
}

.app-header__github-corner-svg {
	fill: rgba(154, 52, 18, 0.65);
	color: rgba(255, 255, 255, 0.6);
	display: block;
}

.app-header__github-corner-svg path {
	pointer-events: auto;
}

.app-header__github-corner:hover .octocat-arm {
	animation: octocat-wave 560ms ease-in-out;
}

@keyframes octocat-wave {
	0%, 100% { transform: rotate(0); }
	20%, 60% { transform: rotate(-25deg); }
	40%, 80% { transform: rotate(10deg); }
}

@media (width < 40rem) {
	.app-header {
		@apply sticky top-0 z-50;
	}

	.app-header__inner {
		@apply gap-2 py-0 pr-2 pl-3;
		height: calc(var(--app-header-height) - 1px);
	}

	.app-header__brand {
		@apply -mx-1 h-11 w-11 flex-none justify-center;
	}

	.app-header__logo {
		@apply h-9 w-9;
	}

	.app-header__title-group,
	.app-header__random-label,
	.app-header__random-more {
		@apply sr-only;
	}

	.app-header__random-more {
		@apply inline;
	}

	.app-header__controls {
		@apply flex min-w-0;
	}

	.app-header__random-button {
		@apply relative order-1 h-9 w-9 justify-center rounded-lg p-0;
	}

	.app-header__random-button::after {
		@apply absolute;
		content: '';
		inset: calc(-0.25rem - 1px);
	}

	.app-header__random-icon {
		width: 22px;
		height: 18px;
	}

	.app-header__search {
		@apply static min-w-0;
	}

	.app-header__search-input {
		@apply h-9 rounded-lg py-0 text-base;
	}

	.app-header__search-input::placeholder {
		color: transparent;
	}

	.app-header__search-hint {
		@apply pointer-events-none absolute top-1/2 left-9 block -translate-y-1/2 text-base text-neutral-500;
	}

	.app-header__search-results {
		@apply absolute inset-x-0 top-full mt-0 w-auto rounded-none border-x-0 border-t border-t-neutral-700/60;
		max-height: var(--app-header-room, calc(100dvh - var(--app-header-height) - var(--app-tab-bar-height)));
		overscroll-behavior: contain;
	}

	.app-header__search-results--scroll-room {
		@apply border-b-0 shadow-none;
		padding-bottom: var(--app-header-scroll-room, 0px);
		background-attachment: local;
		background-clip: content-box;
		border-top-color: color-mix(in srgb, var(--color-neutral-700) 60%, var(--color-neutral-900));
	}

	.app-header__search-result {
		@apply h-11 items-center px-4 py-0;
	}

	.app-header__search-results--scroll-room::after {
		@apply block h-px bg-neutral-700;
		content: '';
	}

	.app-header__search-results--scroll-room .app-header__search-result:last-child {
		@apply shadow-xl;
	}

	.app-header__search-result:hover {
		@apply bg-neutral-800;
	}

	.app-header__search-result--active,
	.app-header__search-result--active:hover {
		background: rgba(255, 108, 33, 0.16);
	}

	.app-header__search-result-name {
		@apply min-w-0 text-base;
	}

	.app-header__search-result-author {
		@apply truncate text-sm;
		max-width: 40%;
	}

	.app-header__search-notice {
		@apply px-4 py-3;
	}

	.app-header__backdrop {
		@apply fixed inset-x-0 bottom-0 z-40 block;
		top: var(--app-header-height);
		background: rgba(0, 0, 0, 0.45);
	}

	.app-header__backdrop--above-tab-bar {
		bottom: var(--app-tab-bar-height);
	}
}
</style>
