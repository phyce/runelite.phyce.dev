<script setup lang="ts">
import type { Page } from '@inertiajs/core';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, provide, readonly, ref } from 'vue';
import AppFooter from '@/components/AppFooter.vue';
import AppHeader from '@/components/AppHeader.vue';
import AppNavigation from '@/components/AppNavigation.vue';
import AppTabBar from '@/components/AppTabBar.vue';
import { HIDING_HEADER } from '@/layouts/hidingHeader';
import { WIDE_LAYOUT } from '@/layouts/wideLayout';
import { useVisitorTimeZone } from '@/utils/dates';
import { onPlaceholderAnswered } from '@/utils/instantVisit';
import { installLinkPrefetch } from '@/utils/linkPrefetch';
import { screenBand } from '@/utils/viewport';

const SEO_TAG_SELECTOR = [
	'meta:not([charset]):not([name="viewport"])',
	'link[rel="canonical"]',
	'link[rel="amphtml"]',
	'link[rel="prev"]',
	'link[rel="next"]',
	'link[rel="alternate"]',
	'script[type="application/ld+json"]',
]
	.map((selector) => `${selector}:not([data-inertia])`)
	.join(', ');

let seoTags: Element[] = [];
let seoAnchor: Node | null = null;
let firstPageRead = false;
let stopSeoSynchronisation: VoidFunction | null = null;
let stopAnswerSynchronisation: VoidFunction | null = null;
let stopLinkPrefetch: VoidFunction | null = null;

function seoMarkup(page: Page): string | null {
	if (typeof page.props.seoTags === 'string') {
		return page.props.seoTags;
	}

	const remembered = page.rememberedState?.seoTags;

	return typeof remembered === 'string' ? remembered : null;
}

function copySeoTag(source: Element): Element {
	const tag = document.createElement(source.localName);

	for (const attribute of Array.from(source.attributes)) {
		tag.setAttribute(attribute.name, attribute.value);
	}

	if (tag instanceof HTMLScriptElement) {
		tag.textContent = source.textContent;
	}

	return tag;
}

function writeSeoTags(markup: string): void {
	const template = document.createElement('template');
	template.innerHTML = markup;

	const fresh = Array.from(template.content.querySelectorAll(SEO_TAG_SELECTOR), copySeoTag);
	const anchor = seoAnchor?.parentNode === document.head ? seoAnchor : null;

	seoTags.forEach((tag) => tag.remove());
	fresh.forEach((tag) => document.head.insertBefore(tag, anchor));
	seoTags = fresh;
}

function readFirstPage(page: Page): void {
	firstPageRead = true;
	seoTags = Array.from(document.head.querySelectorAll(SEO_TAG_SELECTOR));
	seoAnchor = seoTags.at(-1)?.nextSibling ?? null;

	if (typeof page.props.seoTags !== 'string') {
		router.remember(seoTags.map((tag) => tag.outerHTML).join(''), 'seoTags');
	}
}

function synchroniseSeoTags(page: Page): void {
	if (!firstPageRead) {
		readFirstPage(page);

		return;
	}

	const markup = seoMarkup(page);

	if (markup !== null) {
		writeSeoTags(markup);
	}
}

const page = usePage();

const wide = ref(false);
const viewWidth = ref<number | null>(null);

let viewObserver: ResizeObserver | null = null;

const layoutStyle = computed(() => (viewWidth.value === null ? undefined : { '--app-view-width': `${viewWidth.value}px` }));

function measureView(): void {
	const width = document.documentElement.clientWidth;

	if (viewWidth.value !== width) {
		viewWidth.value = width;
	}
}

function setWide(value: boolean): void {
	viewObserver?.disconnect();
	viewObserver = null;
	wide.value = value;

	if (!value) {
		viewWidth.value = null;

		return;
	}

	measureView();
	viewObserver = new ResizeObserver(measureView);
	viewObserver.observe(document.documentElement);
}

provide(WIDE_LAYOUT, { setWide });

const HEADER_HIDE_PIXELS = 24;

const header = ref<InstanceType<typeof AppHeader> | null>(null);
const headerHides = ref(false);
const headerHidden = ref(false);

let headerLastY = 0;
let headerTurnY = 0;
let headerDirection = 0;

function headerElement(): HTMLElement | null {
	const element: unknown = header.value?.$el;

	return element instanceof HTMLElement ? element : null;
}

function headerBusy(): boolean {
	const element = headerElement();

	return header.value?.panelOpen === true || (element !== null && element.contains(document.activeElement));
}

function restartHeaderScroll(): void {
	headerLastY = window.scrollY;
	headerTurnY = headerLastY;
	headerDirection = 0;
}

function onHeaderScroll(): void {
	const y = window.scrollY;
	const end = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);

	if (y < 0 || y > end) {
		return;
	}

	if (y < screenBand().top || headerBusy()) {
		headerHidden.value = false;
		headerLastY = y;
		headerTurnY = y;

		return;
	}

	const step = y - headerLastY;

	if (step === 0) {
		return;
	}

	const direction = step > 0 ? 1 : -1;

	if (direction !== headerDirection) {
		headerDirection = direction;
		headerTurnY = headerLastY;
	}

	headerLastY = y;

	if (direction > 0 && y - headerTurnY > HEADER_HIDE_PIXELS) {
		headerHidden.value = true;
	}
}

function onHeaderFocus(): void {
	headerHidden.value = false;
	restartHeaderScroll();
}

function setHidingHeader(hiding: boolean): void {
	if (hiding === headerHides.value) {
		return;
	}

	headerHides.value = hiding;
	headerHidden.value = false;
	window.removeEventListener('scroll', onHeaderScroll);
	headerElement()?.removeEventListener('focusin', onHeaderFocus);

	if (hiding) {
		restartHeaderScroll();
		window.addEventListener('scroll', onHeaderScroll, { passive: true });
		headerElement()?.addEventListener('focusin', onHeaderFocus);
	}
}

provide(HIDING_HEADER, { setHidingHeader, headerHidden: readonly(headerHidden) });

useVisitorTimeZone();

onMounted(() => {
	stopSeoSynchronisation = router.on('navigate', (event) => synchroniseSeoTags(event.detail.page));
	stopAnswerSynchronisation = onPlaceholderAnswered(synchroniseSeoTags);
	stopLinkPrefetch = installLinkPrefetch();
});

onBeforeUnmount(() => {
	setHidingHeader(false);
	viewObserver?.disconnect();
	viewObserver = null;
	stopSeoSynchronisation?.();
	stopSeoSynchronisation = null;
	stopAnswerSynchronisation?.();
	stopAnswerSynchronisation = null;
	stopLinkPrefetch?.();
	stopLinkPrefetch = null;
});
</script>

<template>
	<Head :title="page.props.title" />

	<div
		class="app-layout"
		:class="{ 'app-layout--wide': wide, 'app-layout--header-hides': headerHides, 'app-layout--header-hidden': headerHidden }"
		:style="layoutStyle"
	>
		<AppTabBar />
		<AppHeader ref="header" class="app-layout__pinned app-layout__header" />
		<AppNavigation class="app-layout__pinned" />
		<main class="app-layout__main">
			<slot />
		</main>
		<AppFooter class="app-layout__pinned" />
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.app-layout {
	@apply flex min-h-screen flex-col bg-neutral-800 text-gray-200;
}

.app-layout--wide {
	width: max-content;
	min-width: 100%;
}

.app-layout--wide .app-layout__pinned {
	position: sticky;
	left: 0;
	width: var(--app-view-width);
}

.app-layout__main {
	@apply flex-1;
}

@media (width < 40rem) {
	.app-layout {
		padding-bottom: var(--app-tab-bar-height);
	}

	.app-layout--header-hides .app-layout__header {
		transition: top 180ms ease;
	}

	.app-layout--header-hidden .app-layout__header {
		top: calc(-1 * var(--app-header-height));
	}
}

@media (width < 40rem) and (prefers-reduced-motion: reduce) {
	.app-layout--header-hides .app-layout__header {
		transition: none;
	}
}
</style>
