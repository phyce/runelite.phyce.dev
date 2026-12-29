<script setup lang="ts">
import { onBeforeUnmount, onMounted, onUpdated, ref } from 'vue';
import { edgeFades, edgeFadeWriter, remInPixels } from '@/utils/edgeFade';
import type { EdgeFades } from '@/utils/edgeFade';
import { isPhone } from '@/utils/viewport';

const props = withDefaults(defineProps<{ snap?: boolean }>(), { snap: false });

const CUE_RAMP_REM = 3;

const root = ref<HTMLElement | null>(null);
const track = ref<HTMLElement | null>(null);

let observer: ResizeObserver | null = null;
let revealed: HTMLElement | null = null;
let cueRamp = 0;
let writeCues: ((fades: EdgeFades) => void) | null = null;

function update(): void {
	const element = track.value;
	if (!element) {
		return;
	}
	const offset = Math.abs(element.scrollLeft);
	writeCues?.(edgeFades({ scrollLeft: offset, scrollWidth: element.scrollWidth, clientWidth: element.clientWidth }, cueRamp));
}

function revealCurrent(): void {
	const element = track.value;
	if (!element || !isPhone() || element.scrollWidth - element.clientWidth <= 1) {
		return;
	}
	const current = element.querySelector<HTMLElement>(':scope > [aria-current="page"], :scope > [aria-pressed="true"], :scope > [class*="--active"]');
	if (!current || current === revealed) {
		return;
	}
	revealed = current;
	const trackBox = element.getBoundingClientRect();
	const box = current.getBoundingClientRect();
	const room = parseFloat(getComputedStyle(element).scrollPaddingInlineEnd) || 0;
	if (box.left >= trackBox.left && box.right <= trackBox.right - room) {
		return;
	}
	element.scrollLeft += box.left - trackBox.left - (trackBox.width - box.width) / 2;
}

function observeChildren(): void {
	const element = track.value;
	if (!element || !observer) {
		return;
	}
	observer.disconnect();
	observer.observe(element);
	for (const child of Array.from(element.children)) {
		observer.observe(child);
	}
}

onMounted(() => {
	const element = track.value;
	if (!element) {
		return;
	}
	cueRamp = remInPixels(CUE_RAMP_REM);
	if (root.value) {
		writeCues = edgeFadeWriter(root.value, '--scroll-row-before', '--scroll-row-after');
	}
	element.addEventListener('scroll', update, { passive: true });
	observer = new ResizeObserver(update);
	observeChildren();
	revealCurrent();
	update();
});

onUpdated(() => {
	observeChildren();
	revealCurrent();
	update();
});

onBeforeUnmount(() => {
	track.value?.removeEventListener('scroll', update);
	observer?.disconnect();
	observer = null;
	writeCues = null;
});
</script>

<template>
	<span ref="root" class="scroll-row" :class="{ 'scroll-row--snap': props.snap }">
		<span ref="track" class="scroll-row__track"><slot /></span>
		<span class="scroll-row__cue scroll-row__cue--before" aria-hidden="true" />
		<span class="scroll-row__cue scroll-row__cue--after" aria-hidden="true" />
	</span>
</template>

<style scoped>
@reference "tailwindcss";

.scroll-row,
.scroll-row__track {
	display: contents;
}

.scroll-row__cue {
	display: none;
}

@media (width < 40rem) {
	.scroll-row {
		@apply relative block min-w-0;
	}

	.scroll-row__track {
		@apply flex items-center overflow-x-auto overflow-y-hidden;
		gap: var(--scroll-row-gap, 0.375rem);
		padding-inline-start: var(--scroll-row-pad, var(--page-edge));
		scroll-padding-inline: var(--scroll-row-room, calc(var(--scroll-row-pad, var(--page-edge)) + 1.75rem));
		overscroll-behavior-x: contain;
		scrollbar-width: none;
	}

	.scroll-row__track::-webkit-scrollbar {
		display: none;
	}

	.scroll-row__track > :slotted(:focus-visible) {
		outline: 2px solid #ff6c21;
		outline-offset: var(--scroll-row-focus-offset, 2px);
	}

	.scroll-row__track::after {
		content: '';
		flex: none;
		align-self: stretch;
		width: max(1px, calc(var(--scroll-row-pad, var(--page-edge)) - var(--scroll-row-gap, 0.375rem)));
	}

	.scroll-row--snap .scroll-row__track {
		scroll-snap-type: x mandatory;
	}

	.scroll-row__cue {
		@apply pointer-events-none absolute inset-y-0 block;
		width: calc(var(--scroll-row-pad, var(--page-edge)) + 1.75rem);
	}

	.scroll-row__cue--before {
		left: 0;
		opacity: var(--scroll-row-before, 0);
		background: linear-gradient(to left, transparent, var(--scroll-row-background, #262626) 1rem);
	}

	.scroll-row__cue--after {
		right: 0;
		opacity: var(--scroll-row-after, 0);
		background: linear-gradient(to right, transparent, var(--scroll-row-background, #262626) 1rem);
	}

	.scroll-row__cue::before {
		@apply absolute;
		top: calc(50% + var(--scroll-row-touch-shift, 0rem));
		content: '';
		width: 0.625rem;
		height: 0.625rem;
		border-top: 2px solid #ff6c21;
		border-right: 2px solid #ff6c21;
	}

	.scroll-row__cue--before::before {
		left: calc(var(--scroll-row-pad, var(--page-edge)) + 0.1295rem);
		transform: translateY(-50%) rotate(-135deg);
	}

	.scroll-row__cue--after::before {
		right: calc(var(--scroll-row-pad, var(--page-edge)) + 0.1295rem);
		transform: translateY(-50%) rotate(45deg);
	}
}
</style>
