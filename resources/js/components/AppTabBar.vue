<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { show as aboutShow } from '@/actions/App/Http/Controllers/AboutController';
import { show as apiDocumentationShow } from '@/actions/App/Http/Controllers/ApiDocumentationController';
import { index as archiveIndex } from '@/actions/App/Http/Controllers/ArchiveController';
import { index as developersIndex } from '@/actions/App/Http/Controllers/DeveloperController';
import { index as historyIndex } from '@/actions/App/Http/Controllers/HistoryController';
import { index as homeIndex } from '@/actions/App/Http/Controllers/HomeController';
import { top100 } from '@/actions/App/Http/Controllers/MetricsController';
import { index as pluginsIndex } from '@/actions/App/Http/Controllers/PluginController';
import { show as statsShow } from '@/actions/App/Http/Controllers/StatsController';
import { index as tagsIndex } from '@/actions/App/Http/Controllers/TagController';
import { tabBarHidden, UNWATCHED_KEYBOARD, watchedKeyboard } from '@/utils/tabBarKeyboard';

type TabIcon = 'home' | 'plugins' | 'top' | 'developers';
type MoreIcon = 'tags' | 'history' | 'archive' | 'stats' | 'api' | 'about';

interface Destination {
	href: string;
	label: string;
	prefixes: string[];
}

interface Tab extends Destination {
	icon: TabIcon;
}

interface MoreLink extends Destination {
	icon: MoreIcon;
}

const SHEET_ID = 'app-tab-bar-more';
const NON_TYPING_INPUTS = ['button', 'checkbox', 'color', 'file', 'hidden', 'image', 'radio', 'range', 'reset', 'submit'];

const page = usePage();

const tabs: Tab[] = [
	{ href: homeIndex.url(), label: 'Home', icon: 'home', prefixes: [] },
	{ href: pluginsIndex.url(), label: 'Plugins', icon: 'plugins', prefixes: ['/plugin/'] },
	{ href: top100.url(), label: 'Top', icon: 'top', prefixes: ['/plugins/top/'] },
	{ href: developersIndex.url(), label: 'Developers', icon: 'developers', prefixes: ['/developers/'] },
];

const moreLinks: MoreLink[] = [
	{ href: tagsIndex.url(), label: 'Tags', icon: 'tags', prefixes: ['/tags/', '/tag/'] },
	{ href: historyIndex.url(), label: 'History', icon: 'history', prefixes: ['/history/'] },
	{ href: archiveIndex.url(), label: 'Archive', icon: 'archive', prefixes: [] },
	{ href: statsShow.url(), label: 'Stats', icon: 'stats', prefixes: [] },
	{ href: apiDocumentationShow.url(), label: 'API', icon: 'api', prefixes: [] },
	{ href: aboutShow.url(), label: 'About', icon: 'about', prefixes: [] },
];

const currentPath = computed(() => new URL(page.url, 'http://x').pathname);

function isActive(destination: Destination): boolean {
	return currentPath.value === destination.href || destination.prefixes.some((prefix) => currentPath.value.startsWith(prefix));
}

const moreActive = computed(() => moreLinks.some(isActive));

const sheet = ref<HTMLElement | null>(null);
const moreOpen = ref(false);
const fallbackOpen = ref(false);

let popoverSupported = false;

function onMoreClick(): void {
	if (popoverSupported) {
		return;
	}
	fallbackOpen.value = !fallbackOpen.value;
	moreOpen.value = fallbackOpen.value;
}

function onSheetToggle(event: ToggleEvent): void {
	moreOpen.value = event.newState === 'open';
}

function closeSheet(): void {
	if (popoverSupported && sheet.value?.matches(':popover-open')) {
		sheet.value.hidePopover();
	}
	fallbackOpen.value = false;
	moreOpen.value = false;
}

const keyboard = shallowRef(UNWATCHED_KEYBOARD);
const hiddenForKeyboard = computed(() => tabBarHidden(keyboard.value));

let coarsePointer: MediaQueryList | null = null;
let stopNavigateListener: VoidFunction | null = null;

function opensKeyboard(element: Element | null): boolean {
	if (!(element instanceof HTMLElement)) return false;
	if (element instanceof HTMLTextAreaElement) return !element.readOnly;
	if (element instanceof HTMLInputElement) return !element.readOnly && !NON_TYPING_INPUTS.includes(element.type);
	return element.isContentEditable;
}

function readKeyboard(): void {
	const viewport = window.visualViewport;

	keyboard.value = watchedKeyboard(keyboard.value, {
		typingFocused: Boolean(coarsePointer?.matches) && opensKeyboard(document.activeElement),
		layoutWidth: document.documentElement.clientWidth,
		visibleHeight: viewport ? viewport.height * viewport.scale : window.innerHeight,
	});
}

function onFocusOut(): void {
	requestAnimationFrame(readKeyboard);
}

watch(hiddenForKeyboard, (hidden) => {
	if (hidden) {
		closeSheet();
	}
});

onMounted(() => {
	popoverSupported = Object.prototype.hasOwnProperty.call(HTMLElement.prototype, 'popover');
	moreOpen.value = popoverSupported && Boolean(sheet.value?.matches(':popover-open'));
	coarsePointer = window.matchMedia('(pointer: coarse)');
	window.visualViewport?.addEventListener('resize', readKeyboard);
	window.addEventListener('resize', readKeyboard);
	document.addEventListener('focusin', readKeyboard);
	document.addEventListener('focusout', onFocusOut);
	readKeyboard();
	stopNavigateListener = router.on('navigate', closeSheet);
});

onBeforeUnmount(() => {
	window.visualViewport?.removeEventListener('resize', readKeyboard);
	window.removeEventListener('resize', readKeyboard);
	document.removeEventListener('focusin', readKeyboard);
	document.removeEventListener('focusout', onFocusOut);
	stopNavigateListener?.();
});
</script>

<template>
	<nav class="app-tab-bar" :class="{ 'app-tab-bar--keyboard': hiddenForKeyboard }" aria-label="Main">
		<Link
			v-for="tab in tabs"
			:key="tab.href"
			:href="tab.href"
			class="app-tab-bar__tab"
			:class="{ 'app-tab-bar__tab--active': isActive(tab) }"
			:aria-current="isActive(tab) ? 'page' : undefined"
		>
			<svg class="app-tab-bar__icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path v-if="tab.icon === 'home'" d="M4 11l8-7 8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z" />
				<path v-else-if="tab.icon === 'plugins'" d="M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01" />
				<path v-else-if="tab.icon === 'top'" d="M3 20h18M5 20v-6h4v6M10 20V9h4v11M15 20v-8h4v8" />
				<template v-else>
					<circle cx="9" cy="8" r="3.5" />
					<path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6" />
					<path d="M16 4.5a3.5 3.5 0 0 1 0 7M21 20c0-2.6-1.7-4.9-4-5.7" />
				</template>
			</svg>
			<span class="app-tab-bar__label">{{ tab.label }}</span>
		</Link>
		<button
			type="button"
			class="app-tab-bar__tab app-tab-bar__tab--more"
			:class="{ 'app-tab-bar__tab--active': moreActive, 'app-tab-bar__tab--open': moreOpen }"
			:popovertarget="SHEET_ID"
			:aria-expanded="moreOpen ? 'true' : 'false'"
			@click="onMoreClick"
		>
			<svg class="app-tab-bar__icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<g class="app-tab-bar__more-dots">
					<circle cx="5" cy="12" r="1" />
					<circle cx="12" cy="12" r="1" />
					<circle cx="19" cy="12" r="1" />
				</g>
				<path class="app-tab-bar__more-chevron" d="M6 9l6 6 6-6" />
			</svg>
			<span class="app-tab-bar__label">More</span>
		</button>
		<div
			:id="SHEET_ID"
			ref="sheet"
			popover="auto"
			class="app-tab-bar__sheet"
			:class="{ 'app-tab-bar__sheet--open': fallbackOpen }"
			@toggle="onSheetToggle"
		>
			<ul class="app-tab-bar__sheet-list">
				<li v-for="link in moreLinks" :key="link.href" class="app-tab-bar__sheet-item">
					<Link
						:href="link.href"
						class="app-tab-bar__sheet-link"
						:class="{ 'app-tab-bar__sheet-link--active': isActive(link) }"
						:aria-current="isActive(link) ? 'page' : undefined"
					>
						<svg class="app-tab-bar__sheet-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<template v-if="link.icon === 'tags'">
								<path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0L3 13V4a1 1 0 0 1 1-1h9l7.6 7.6a2 2 0 0 1 0 2.8z" />
								<path d="M7.5 7.5h.01" />
							</template>
							<template v-else-if="link.icon === 'history'">
								<circle cx="12" cy="12" r="9" />
								<path d="M12 7v5l3 2" />
							</template>
							<template v-else-if="link.icon === 'archive'">
								<rect x="3" y="4" width="18" height="4" rx="1" />
								<path d="M5 8v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8M10 12h4" />
							</template>
							<path v-else-if="link.icon === 'stats'" d="M3 17l6-6 4 4 8-8M15 7h6v6" />
							<path v-else-if="link.icon === 'api'" d="M9 7l-5 5 5 5M15 7l5 5-5 5" />
							<template v-else>
								<circle cx="12" cy="12" r="9" />
								<path d="M12 11v5M12 8h.01" />
							</template>
						</svg>
						<span class="app-tab-bar__sheet-label">{{ link.label }}</span>
					</Link>
				</li>
			</ul>
		</div>
	</nav>
</template>

<style scoped>
@reference "tailwindcss";

.app-tab-bar {
	@apply fixed inset-x-0 bottom-0 z-40 flex px-1 sm:hidden;
	height: var(--app-tab-bar-height);
	padding-bottom: env(safe-area-inset-bottom, 0px);
	background: #1c1c1c;
	border-top: 1px solid #333;
}

.app-tab-bar--keyboard {
	@apply hidden;
}

.app-tab-bar__tab {
	@apply flex min-h-11 flex-col items-center justify-center gap-0.5 px-1 text-neutral-400 no-underline transition-colors;
	flex: 1 1 0;
	min-width: max-content;
	-webkit-tap-highlight-color: transparent;
}

.app-tab-bar__tab--active {
	@apply font-medium;
	color: #ff6c21;
}

.app-tab-bar__icon {
	@apply flex-shrink-0;
}

.app-tab-bar__more-chevron {
	display: none;
}

.app-tab-bar__tab--open {
	color: #ff6c21;
}

.app-tab-bar__tab--open .app-tab-bar__more-dots {
	display: none;
}

.app-tab-bar__tab--open .app-tab-bar__more-chevron {
	display: inline;
}

.app-tab-bar:has(.app-tab-bar__sheet:popover-open) .app-tab-bar__tab--more {
	color: #ff6c21;
}

.app-tab-bar:has(.app-tab-bar__sheet:popover-open) .app-tab-bar__more-dots {
	display: none;
}

.app-tab-bar:has(.app-tab-bar__sheet:popover-open) .app-tab-bar__more-chevron {
	display: inline;
}

.app-tab-bar__label {
	@apply text-sm leading-5 whitespace-nowrap;
}

.app-tab-bar__sheet {
	@apply z-50 hidden overflow-y-auto;
	position: fixed;
	inset: auto 0 var(--app-tab-bar-height) 0;
	width: auto;
	max-width: none;
	height: auto;
	max-height: calc(100dvh - var(--app-tab-bar-height));
	margin: 0;
	border: 0;
	border-top: 2px solid #ff6c21;
	color: inherit;
	background: #1c1c1c;
	opacity: 0;
	transition-property: opacity, transform, display, overlay;
	transition-duration: 140ms;
	transition-timing-function: ease-in;
	transition-behavior: allow-discrete;
}

.app-tab-bar__sheet:popover-open {
	@apply block;
	opacity: 1;
	transition-duration: 180ms;
	transition-timing-function: ease-out;
}

.app-tab-bar__sheet--open {
	@apply block;
	opacity: 1;
	transition-duration: 180ms;
	transition-timing-function: ease-out;
}

@starting-style {
	.app-tab-bar__sheet:popover-open {
		opacity: 0;
	}
}

@starting-style {
	.app-tab-bar__sheet--open {
		opacity: 0;
	}
}

@media (prefers-reduced-motion: no-preference) {
	.app-tab-bar__sheet {
		transform: translateY(0.75rem);
	}

	.app-tab-bar__sheet:popover-open {
		transform: none;
	}

	.app-tab-bar__sheet--open {
		transform: none;
	}

	@starting-style {
		.app-tab-bar__sheet:popover-open {
			transform: translateY(0.75rem);
		}
	}

	@starting-style {
		.app-tab-bar__sheet--open {
			transform: translateY(0.75rem);
		}
	}
}

.app-tab-bar__sheet-list {
	@apply grid grid-cols-2 gap-2 p-3;
	grid-auto-rows: 1fr;
}

.app-tab-bar__sheet-item {
	@apply flex min-w-0;
}

.app-tab-bar__sheet-link {
	@apply flex min-h-12 w-full min-w-0 items-center justify-start gap-2.5 px-3 text-left text-base text-neutral-300 no-underline transition-colors;
	border: 1px solid #333;
	border-radius: 8px;
	background: #242424;
	-webkit-tap-highlight-color: transparent;
}

.app-tab-bar__sheet-link:active {
	background: #2e2e2e;
}

.app-tab-bar__sheet-link:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.app-tab-bar__sheet-icon {
	@apply flex-shrink-0 text-neutral-400;
}

.app-tab-bar__sheet-label {
	@apply whitespace-nowrap;
}

.app-tab-bar__sheet-link--active {
	border-color: #ff6c21;
	color: #ff6c21;
}

.app-tab-bar__sheet-link--active .app-tab-bar__sheet-icon {
	color: #ff6c21;
}
</style>
