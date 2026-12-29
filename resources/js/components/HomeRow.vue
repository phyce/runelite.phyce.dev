<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import ArrowButton from '@/components/ArrowButton.vue';
import { edgeFades, edgeFadeWriter, remInPixels } from '@/utils/edgeFade';
import type { EdgeFades } from '@/utils/edgeFade';

defineProps<{
	headingId: string;
	title: string;
	seeAll?: { href: string; label: string };
	wide?: boolean;
}>();

const track = ref<HTMLElement | null>(null);
const list = ref<HTMLElement | null>(null);
const overflows = ref(true);
const canGoBack = ref(false);
const canGoForward = ref(true);

const FADE_RAMP_REM = 12;

let observer: ResizeObserver | null = null;
let fadeRamp = 0;
let writeFades: ((fades: EdgeFades) => void) | null = null;

function update(): void {
	const element = track.value;
	if (!element) {
		return;
	}
	const box = { scrollLeft: element.scrollLeft, scrollWidth: element.scrollWidth, clientWidth: element.clientWidth };
	const overflow = box.scrollWidth - box.clientWidth;
	overflows.value = overflow > 1;
	canGoBack.value = overflows.value && box.scrollLeft > 1;
	canGoForward.value = overflows.value && overflow - box.scrollLeft > 1;
	writeFades?.(edgeFades(box, fadeRamp));
}

interface CardSpan {
	start: number;
	end: number;
}

function cardSpans(element: HTMLElement): CardSpan[] {
	const container = list.value;
	if (!container) {
		return [];
	}
	const origin = container.getBoundingClientRect().left;
	const inset = parseFloat(getComputedStyle(element).scrollPaddingInlineStart) || 0;

	return Array.from(container.children).map((card) => {
		const box = card.getBoundingClientRect();

		return { start: box.left - origin - inset, end: box.right - origin - inset };
	});
}

function visibleWidth(element: HTMLElement): number {
	const style = getComputedStyle(element);
	const inset = (parseFloat(style.scrollPaddingInlineStart) || 0) + (parseFloat(style.scrollPaddingInlineEnd) || 0);

	return Math.max(element.clientWidth - inset, 1);
}

function goForward(): void {
	const element = track.value;
	if (!element) {
		return;
	}
	const offset = element.scrollLeft;
	const edge = offset + visibleWidth(element);
	const spans = cardSpans(element).filter((span) => span.start > offset + 1);
	const target = spans.find((span) => span.end > edge + 1) ?? spans[spans.length - 1];
	element.scrollTo({ left: target ? target.start : element.scrollWidth });
}

function goBack(): void {
	const element = track.value;
	if (!element) {
		return;
	}
	const offset = element.scrollLeft;
	const spans = cardSpans(element).filter((span) => span.start < offset - 1);
	const target = spans.find((span) => span.start >= offset - visibleWidth(element) - 1) ?? spans[spans.length - 1];
	element.scrollTo({ left: Math.max(target ? target.start : 0, 0) });
}

onMounted(() => {
	const element = track.value;
	if (!element) {
		return;
	}
	fadeRamp = remInPixels(FADE_RAMP_REM);
	writeFades = edgeFadeWriter(element, '--home-row-fade-start', '--home-row-fade-end');
	element.addEventListener('scroll', update, { passive: true });
	observer = new ResizeObserver(update);
	observer.observe(element);
	if (list.value) {
		observer.observe(list.value);
	}
	update();
});

onBeforeUnmount(() => {
	track.value?.removeEventListener('scroll', update);
	observer?.disconnect();
	observer = null;
	writeFades = null;
});
</script>

<template>
	<section class="home-row" :class="{ 'home-row--wide': wide }" :aria-labelledby="headingId">
		<div class="home-row__head">
			<h2 :id="headingId" class="home-row__title">{{ title }}</h2>
			<Link v-if="seeAll" :href="seeAll.href" class="home-row__see-all">
				{{ seeAll.label }}<span class="home-row__see-all-arrow" aria-hidden="true">→</span>
			</Link>
			<div class="home-row__arrows" :class="{ 'home-row__arrows--idle': !overflows }">
				<ArrowButton direction="previous" label="Previous" :disabled="!canGoBack" @click="goBack" />
				<ArrowButton direction="next" label="Next" :disabled="!canGoForward" @click="goForward" />
			</div>
		</div>
		<div ref="track" class="home-row__track">
			<div ref="list" class="home-row__list"><slot /></div>
		</div>
	</section>
</template>

<style scoped>
@reference "tailwindcss";

.home-row {
	@apply flex flex-col gap-3;
	container-type: inline-size;
	--home-row-gap: 0.75rem;
	--home-row-pad: 0.25rem;
}

.home-row__head {
	@apply flex min-w-0 items-center gap-x-3 border-l-2 pl-3;
	border-color: #ff6c21;
}

.home-row__title {
	@apply min-w-0 text-lg font-bold tracking-tight text-gray-100 sm:text-xl;
}

.home-row__see-all {
	@apply flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-3 py-1 text-sm font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.home-row__see-all:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.home-row__see-all-arrow {
	@apply text-xs;
}

.home-row__arrows {
	@apply ml-auto hidden shrink-0 gap-2 sm:flex;
}

.home-row__arrows--idle {
	@apply invisible;
}

.home-row__track {
	@apply overflow-x-auto overflow-y-hidden;
	margin-block: calc(var(--home-row-pad) * -1);
	scroll-snap-type: x mandatory;
	scroll-behavior: smooth;
	overscroll-behavior-x: contain;
	scrollbar-width: none;
}

.home-row__track::-webkit-scrollbar {
	display: none;
}

.home-row__list {
	@apply flex w-max;
	gap: var(--home-row-gap);
	padding-block: var(--home-row-pad);
	--home-row-count: 4;
	--home-row-peek: 0.5;
	--home-row-bleed: 0rem;
}

.home-row--wide .home-row__list {
	--home-row-count: 3;
}

@container (width < 64rem) {
	.home-row__list {
		--home-row-count: 3;
	}

	.home-row--wide .home-row__list {
		--home-row-count: 2;
	}
}

@container (width < 50rem) {
	.home-row__list {
		--home-row-count: 2;
	}
}

@container (width < 46rem) {
	.home-row--wide .home-row__list {
		--home-row-count: 1;
	}
}

.home-row__list > :slotted(*) {
	flex: none;
	width: 15rem;
	width: calc(
		(100cqi + var(--home-row-bleed) - var(--home-row-count) * var(--home-row-gap)) / (var(--home-row-count) + var(--home-row-peek))
	);
	scroll-snap-align: start;
}

@media (width >= 40rem) {
	.home-row__track {
		--home-row-fade: 3rem;
		mask-image: linear-gradient(
			to right,
			rgb(0 0 0 / calc(1 - var(--home-row-fade-start, 0))),
			#000 var(--home-row-fade),
			#000 calc(100% - var(--home-row-fade)),
			rgb(0 0 0 / calc(1 - var(--home-row-fade-end, 1)))
		);
	}
}

@media (width < 40rem) {
	.home-row {
		@apply gap-2;
		--home-row-gap: 0.5rem;
	}

	.home-row .home-row__list {
		--home-row-count: 1;
		--home-row-peek: 0.3;
		--home-row-bleed: var(--page-edge);
		padding-inline: var(--page-edge);
	}

	.home-row__track {
		margin-inline: calc(var(--page-edge) * -1);
		scroll-padding-inline: var(--page-edge);
	}
}

@media (35rem <= width < 40rem) {
	.home-row .home-row__list {
		--home-row-count: 2;
	}
}

@media (prefers-reduced-motion: reduce) {
	.home-row__track {
		scroll-behavior: auto;
	}
}
</style>
