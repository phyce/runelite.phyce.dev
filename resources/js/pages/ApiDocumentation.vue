<script lang="ts">
const returning = { mountedOnce: false, fade: false };
</script>

<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { openApi, show as apiDocumentationShow } from '@/actions/App/Http/Controllers/ApiDocumentationController';
import ApiCopyButton from '@/components/ApiCopyButton.vue';
import ApiEndpointList from '@/components/ApiEndpointList.vue';
import ApiEndpointPanel from '@/components/ApiEndpointPanel.vue';
import ApiMethod from '@/components/ApiMethod.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {
	API_LIST_STATE_KEY,
	API_OPENED_KEY,
	asHistoryEntry,
	endpointIdFromHash,
	initialValues,
	listEntryFrom,
	readListState,
	rememberedValue,
	returnsToList,
	withRememberedValue,
} from '@/utils/apiDocumentation';
import type { ApiEndpoint, ApiFieldValues, ApiGroup, ApiListState } from '@/utils/apiDocumentation';
import { screenBand } from '@/utils/viewport';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	groups: ApiGroup[];
}>();

const page = usePage<{ apiUrl: string }>();

const PANEL_GAP_PIXELS = 16;
const FADE_MILLISECONDS = 140;
const LIST_SAVE_DELAY_MILLISECONDS = 250;
const LIST_TOP_PROPERTY = '--api-list-top';

const baseUrl = computed(() => page.props.apiUrl);
const endpoints = computed((): ApiEndpoint[] => props.groups.flatMap((group) => group.endpoints));
const endpointIds = computed((): ReadonlySet<string> => new Set(endpoints.value.map((endpoint) => endpoint.id)));
const firstId = computed(() => endpoints.value[0]?.id ?? '');

const hydrated = ref(false);
const selectedId = ref<string | null>(null);
const activeId = computed(() => selectedId.value ?? firstId.value);
const showsEndpoint = computed(() => hydrated.value && selectedId.value !== null);
const drafts = ref<Readonly<Record<string, ApiFieldValues>>>({});
const panel = ref<HTMLElement | null>(null);
const picker = ref<HTMLElement | null>(null);
const navigation = ref<HTMLElement | null>(null);
const listFilter = ref('');
const openGroups = ref<string[]>([]);
const fading = ref(false);

let fadeTimer: ReturnType<typeof setTimeout> | null = null;
let listSaveTimer: ReturnType<typeof setTimeout> | null = null;

const pickerValue = computed({
	get: (): string => activeId.value,
	set: (id: string) => select(id),
});

function valuesFor(endpoint: ApiEndpoint): ApiFieldValues {
	return drafts.value[endpoint.id] ?? initialValues(endpoint);
}

function storeValues(endpoint: ApiEndpoint, values: ApiFieldValues): void {
	drafts.value = { ...drafts.value, [endpoint.id]: values };
}

function synchroniseWithLocation(): void {
	selectedId.value = endpointIdFromHash(window.location.hash, endpointIds.value);
}

function revealActiveLink(): void {
	const box = navigation.value;

	if (!box || box.clientHeight === 0 || box.scrollHeight <= box.clientHeight) {
		return;
	}

	const link = box.querySelector<HTMLElement>('.api-navigation__link--active');

	if (!link) {
		return;
	}

	const boxTop = box.getBoundingClientRect().top + box.clientTop;
	const linkBox = link.getBoundingClientRect();
	const top = linkBox.top - boxTop;

	if (top >= 0 && top + linkBox.height <= box.clientHeight) {
		return;
	}

	box.scrollTop = Math.max(0, box.scrollTop + top - (box.clientHeight - linkBox.height) / 2);
}

function measureListTop(): void {
	const list = navigation.value;
	const row = panel.value;

	if (!list || !row || window.getComputedStyle(list).display === 'none') {
		return;
	}

	list.style.setProperty(LIST_TOP_PROPERTY, `${row.getBoundingClientRect().top + window.scrollY}px`);
}

function followLocation(): void {
	synchroniseWithLocation();
	void nextTick(revealActiveLink);
}

function stickyOffset(): number {
	const element = picker.value;
	const bandTop = screenBand().top;

	if (!element || window.getComputedStyle(element).display === 'none') {
		return bandTop + PANEL_GAP_PIXELS;
	}

	return bandTop + element.getBoundingClientRect().height + PANEL_GAP_PIXELS;
}

function keepPanelInView(): void {
	const element = panel.value;

	if (!element) {
		return;
	}

	const offset = stickyOffset();
	const top = element.getBoundingClientRect().top;

	if (top < offset) {
		window.scrollTo({ top: Math.max(0, window.scrollY + top - offset) });
	}
}

function select(id: string): void {
	if (!endpointIds.value.has(id)) {
		return;
	}

	selectedId.value = id;

	if (window.location.hash !== `#${id}`) {
		window.history.pushState(window.history.state, '', `#${id}`);
	}

	void nextTick(() => {
		revealActiveLink();
		keepPanelInView();
	});
}

function isPlainClick(event: MouseEvent): boolean {
	return !(event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey);
}

function onNavigate(event: MouseEvent, id: string): void {
	if (!isPlainClick(event)) {
		return;
	}

	event.preventDefault();
	select(id);
}

function fade(): void {
	if (fadeTimer !== null) {
		clearTimeout(fadeTimer);
	}

	fading.value = true;
	fadeTimer = setTimeout(() => {
		fading.value = false;
		fadeTimer = null;
	}, FADE_MILLISECONDS);
}

function scrollToTop(top: number): void {
	window.scrollTo({ top, left: 0, behavior: 'instant' });
}

function currentList(): ApiListState {
	return { filter: listFilter.value, open: [...openGroups.value], top: window.scrollY };
}

function cancelListSave(): void {
	if (listSaveTimer !== null) {
		clearTimeout(listSaveTimer);
		listSaveTimer = null;
	}
}

function saveList(): void {
	listSaveTimer = null;

	const entry = asHistoryEntry(window.history.state);

	if (!entry || selectedId.value !== null || window.location.hash !== '' || entry.page.component !== 'ApiDocumentation') {
		return;
	}

	window.history.replaceState(withRememberedValue(entry, API_LIST_STATE_KEY, currentList()), '');
}

watch([listFilter, openGroups], () => {
	if (!hydrated.value) {
		return;
	}

	cancelListSave();
	listSaveTimer = setTimeout(saveList, LIST_SAVE_DELAY_MILLISECONDS);
});

function openEndpoint(event: MouseEvent, id: string): void {
	if (!isPlainClick(event) || !endpointIds.value.has(id)) {
		return;
	}

	event.preventDefault();
	cancelListSave();

	const entry = asHistoryEntry(window.history.state);

	if (entry) {
		const list = currentList();

		window.history.replaceState({ ...withRememberedValue(entry, API_LIST_STATE_KEY, list), documentScrollPosition: { top: list.top, left: 0 } }, '');
		window.history.pushState({ ...withRememberedValue(entry, API_OPENED_KEY, id), documentScrollPosition: { top: 0, left: 0 } }, '', `#${id}`);
	} else {
		window.history.pushState(window.history.state, '', `#${id}`);
	}

	selectedId.value = id;
	fade();
	void nextTick(() => scrollToTop(0));
}

function backToList(event: MouseEvent): void {
	if (!isPlainClick(event)) {
		return;
	}

	event.preventDefault();

	const entry = asHistoryEntry(window.history.state);

	if (returnsToList(entry, selectedId.value)) {
		returning.fade = true;
		window.history.back();
		return;
	}

	const path = `${window.location.pathname}${window.location.search}`;

	window.history.replaceState(entry ? listEntryFrom(entry) : window.history.state, '', path);
	selectedId.value = null;
	fade();
	void nextTick(() => scrollToTop(0));
}

function restoreList(): void {
	const entry = asHistoryEntry(window.history.state);
	const saved = readListState(
		rememberedValue(entry, API_LIST_STATE_KEY),
		props.groups.map((group) => group.key),
	);

	if (!saved) {
		return;
	}

	listFilter.value = saved.filter;
	openGroups.value = saved.open;
	void nextTick(() => scrollToTop(saved.top));
}

onMounted(() => {
	const remount = returning.mountedOnce;

	returning.mountedOnce = true;
	hydrated.value = true;
	measureListTop();
	followLocation();
	window.addEventListener('hashchange', followLocation);
	window.addEventListener('resize', measureListTop);
	void document.fonts.ready.then(measureListTop);

	if (remount && selectedId.value === null) {
		restoreList();
	}

	if (returning.fade) {
		returning.fade = false;
		fade();
	}
});

onBeforeUnmount(() => {
	window.removeEventListener('hashchange', followLocation);
	window.removeEventListener('resize', measureListTop);
	cancelListSave();

	if (fadeTimer !== null) {
		clearTimeout(fadeTimer);
	}
});
</script>

<template>
	<div class="api-documentation" :class="{ 'api-documentation--live': hydrated, 'api-documentation--endpoint': showsEndpoint, 'api-documentation--fade': fading }">
		<header class="api-documentation__introduction">
			<div class="api-documentation__introduction-text">
				<h1 class="api-documentation__title">RuneLite Plugin Stats API</h1>
			</div>

			<div class="api-documentation__base">
				<p class="api-documentation__base-label">Base URL</p>
				<div class="api-documentation__base-row">
					<code class="api-documentation__base-url">{{ baseUrl }}</code>
					<ApiCopyButton :text="baseUrl" label="base URL" />
				</div>
				<a :href="openApi.url()" class="api-documentation__download" download><span class="api-documentation__wide-only">Download </span>OpenAPI file</a>
			</div>
		</header>

		<div class="api-documentation__list">
			<ApiEndpointList v-model:filter="listFilter" v-model:open="openGroups" :groups="groups" @choose="openEndpoint" />
		</div>

		<div class="api-documentation__browser">
			<div class="api-documentation__back-bar">
				<a :href="apiDocumentationShow.url()" class="api-documentation__back" @click="backToList">
					<svg class="api-documentation__back-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M15 6l-6 6 6 6" />
					</svg>
					Endpoints
				</a>
			</div>

			<div ref="picker" class="api-documentation__picker">
				<label for="api-endpoint-picker" class="api-documentation__picker-label">Endpoint</label>
				<select id="api-endpoint-picker" v-model="pickerValue" class="api-documentation__picker-select">
					<optgroup v-for="group in groups" :key="group.key" :label="group.label">
						<option v-for="endpoint in group.endpoints" :key="endpoint.id" :value="endpoint.id">
							{{ endpoint.method }} {{ endpoint.path }}
						</option>
					</optgroup>
				</select>
			</div>

			<nav ref="navigation" class="api-documentation__navigation" aria-label="Endpoints">
				<div v-for="group in groups" :key="group.key" class="api-navigation__group">
					<p :id="`api-group-${group.key}`" class="api-navigation__label">{{ group.label }}</p>
					<ul class="api-navigation__list" :aria-labelledby="`api-group-${group.key}`">
						<li v-for="endpoint in group.endpoints" :key="endpoint.id">
							<a
								:href="`#${endpoint.id}`"
								class="api-navigation__link"
								:class="{ 'api-navigation__link--active': hydrated && endpoint.id === activeId }"
								:aria-current="hydrated && endpoint.id === activeId ? 'true' : undefined"
								@click="onNavigate($event, endpoint.id)"
							>
								<span class="api-navigation__line">
									<ApiMethod :method="endpoint.method" small />
									<code class="api-navigation__path">{{ endpoint.path }}</code>
								</span>
								<span v-if="endpoint.summary" class="api-navigation__summary">{{ endpoint.summary }}</span>
							</a>
						</li>
					</ul>
				</div>
			</nav>

			<div ref="panel" class="api-documentation__panel">
				<ApiEndpointPanel
					v-for="(endpoint, index) in endpoints"
					v-show="!hydrated || endpoint.id === activeId"
					:key="endpoint.id"
					:endpoint="endpoint"
					:base-url="baseUrl"
					:interactive="hydrated && endpoint.id === activeId"
					:separated="!hydrated && index > 0"
					:values="valuesFor(endpoint)"
					@update:values="storeValues(endpoint, $event)"
				/>
			</div>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.api-documentation {
	@apply mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 pt-4 pb-10 sm:gap-8 sm:pt-6;
}

.api-documentation__introduction {
	@apply flex flex-col gap-5 rounded-xl p-5 sm:p-6 lg:flex-row lg:items-center lg:justify-between lg:gap-10;
	background: #141414;
	border: 1px solid #2a2a2a;
}

.api-documentation__introduction-text {
	@apply flex max-w-3xl flex-col gap-2;
}

.api-documentation__title {
	@apply text-2xl font-bold tracking-tight text-orange-500 sm:text-3xl;
}

.api-documentation__base {
	@apply flex min-w-0 shrink-0 flex-col gap-2 rounded-lg px-4 py-3 lg:w-[26rem];
	background: #1c1c1c;
	border: 1px solid #2a2a2a;
}

.api-documentation__base-label {
	@apply text-xs font-medium tracking-wide text-gray-500 uppercase;
}

.api-documentation__base-row {
	@apply flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-2;
}

.api-documentation__base-url {
	@apply min-w-0 font-mono text-sm font-semibold text-orange-200 sm:text-base;
	overflow-wrap: anywhere;
}

.api-documentation__download {
	@apply self-start rounded-sm text-sm font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.api-documentation__download:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.api-documentation__browser {
	@apply grid grid-cols-1 gap-4 lg:gap-6;
}

.api-documentation__picker {
	@apply sticky top-0 z-20 -mx-4 flex flex-col gap-1 px-4 py-2.5;
	background: rgba(38, 38, 38, 0.96);
	border-bottom: 1px solid #333;
	backdrop-filter: blur(4px);
}

.api-documentation__picker-label {
	@apply text-[0.6875rem] font-semibold tracking-wider text-gray-500 uppercase;
}

.api-documentation__picker-select {
	@apply w-full min-w-0 cursor-pointer rounded-md px-3 py-2 font-mono text-sm text-gray-100;
	background: #1a1a1a;
	border: 1px solid #3a3a3a;
}

.api-documentation__picker-select:focus {
	outline: none;
	border-color: #ff6c21;
	box-shadow: 0 0 0 2px rgba(255, 108, 33, 0.25);
}

.api-documentation__navigation {
	@apply hidden;
}

.api-documentation__panel {
	@apply min-w-0 rounded-xl p-4 sm:p-6;
	background: #141414;
	border: 1px solid #2a2a2a;
}

.api-navigation__group {
	@apply flex flex-col gap-1;
}

.api-navigation__group + .api-navigation__group {
	@apply mt-4;
}

.api-navigation__label {
	@apply px-2 text-[0.6875rem] font-semibold tracking-widest text-gray-500 uppercase;
}

.api-navigation__list {
	@apply flex flex-col gap-0.5;
}

.api-navigation__link {
	@apply flex flex-col gap-0.5 rounded-md border-l-2 border-transparent px-2 py-1.5 transition-colors duration-100;
}

.api-navigation__link:hover {
	background: #1f1f1f;
}

.api-navigation__link:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: -2px;
}

.api-navigation__link--active,
.api-navigation__link--active:hover {
	background: rgba(255, 108, 33, 0.1);
	border-left-color: #ff6c21;
}

.api-navigation__line {
	@apply flex min-w-0 items-center gap-2;
}

.api-navigation__path {
	@apply min-w-0 truncate font-mono text-[0.8125rem] text-gray-200;
}

.api-navigation__link--active .api-navigation__path {
	@apply text-orange-200;
}

.api-navigation__summary {
	@apply truncate text-xs text-gray-500;
	padding-left: 3rem;
}

.api-documentation__list,
.api-documentation__back-bar {
	@apply hidden;
}

@keyframes api-documentation-fade {
	from {
		opacity: 0;
	}
}

@media (width < 40rem) {
	.api-documentation {
		@apply gap-2 px-(--page-edge) pt-2 pb-0;
	}

	.api-documentation__browser {
		@apply gap-2;
	}

	.api-documentation--endpoint,
	.api-documentation:not(.api-documentation--live):has(.api-endpoint:target) {
		@apply pt-0;
	}

	.api-documentation__introduction {
		@apply grid items-center gap-2 rounded-none border-0 p-0;
		grid-template-columns: minmax(0, 1fr);
		grid-template-rows: auto auto auto;
		background: none;
	}

	.api-documentation__introduction-text,
	.api-documentation__base {
		display: contents;
	}

	.api-documentation__title {
		@apply text-xl;
	}

	.api-documentation__wide-only,
	.api-documentation__base-label {
		@apply hidden;
	}

	.api-documentation__download {
		@apply relative row-start-3 self-center justify-self-start leading-5;
	}

	.api-documentation__download::after {
		@apply absolute;
		content: '';
		inset: -16px -8px -8px;
	}

	.api-documentation__base-row {
		@apply row-start-2 flex-nowrap;
	}

	.api-documentation__base-url {
		@apply text-sm whitespace-nowrap;
		overflow-wrap: normal;
		overflow-x: auto;
		scrollbar-width: none;
	}

	.api-documentation__base-url::-webkit-scrollbar {
		display: none;
	}

	.api-documentation__list {
		@apply block;
	}

	.api-documentation__browser,
	.api-documentation__picker {
		@apply hidden;
	}

	.api-documentation--endpoint .api-documentation__browser,
	.api-documentation:not(.api-documentation--live):has(.api-endpoint:target) .api-documentation__browser {
		@apply grid;
	}

	.api-documentation--endpoint .api-documentation__introduction,
	.api-documentation--endpoint .api-documentation__list,
	.api-documentation:not(.api-documentation--live):has(.api-endpoint:target) .api-documentation__introduction,
	.api-documentation:not(.api-documentation--live):has(.api-endpoint:target) .api-documentation__list {
		@apply hidden;
	}

	.api-documentation:not(.api-documentation--live) .api-endpoint:not(:target) {
		@apply hidden;
	}

	.api-documentation__back-bar {
		@apply sticky z-20 -mx-(--page-edge) flex items-center px-0;
		top: var(--app-header-height);
		background: rgba(38, 38, 38, 0.96);
		border-bottom: 1px solid #333;
		backdrop-filter: blur(4px);
	}

	.api-documentation__back {
		@apply inline-flex h-11 items-center gap-1 rounded-lg pr-3 text-base font-medium;
		padding-left: calc(var(--page-edge) - 0.4167rem);
		color: #ff6c21;
	}

	.api-documentation__back:active {
		background: #2a2a2a;
	}

	.api-documentation__back:focus-visible {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.api-documentation__back-icon {
		@apply flex-none;
	}

	.api-documentation__panel {
		@apply rounded-none border-0 p-0;
		background: none;
	}

	.api-documentation--fade > * {
		animation: api-documentation-fade 140ms ease-out;
	}
}

@media (width < 40rem) and (prefers-reduced-motion: reduce) {
	.api-documentation--fade > * {
		animation: none;
	}
}

@media (min-width: 64rem) {
	.api-documentation__browser {
		grid-template-columns: 19rem minmax(0, 1fr);
		align-items: start;
	}

	.api-documentation__picker {
		@apply hidden;
	}

	.api-documentation__navigation {
		@apply sticky top-4 block overflow-y-auto rounded-xl p-2;
		height: max(24rem, calc(100dvh - var(--api-list-top, 20.25rem) - 2rem));
		background: #141414;
		border: 1px solid #2a2a2a;
		scrollbar-width: thin;
		scrollbar-color: #c2410c #33363a;
	}

	.api-documentation__navigation::-webkit-scrollbar {
		width: 8px;
	}

	.api-documentation__navigation::-webkit-scrollbar-track {
		background: #33363a;
	}

	.api-documentation__navigation::-webkit-scrollbar-thumb {
		background-color: #c2410c;
		border-radius: 4px;
	}
}
</style>
