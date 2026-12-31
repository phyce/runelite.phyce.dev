<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import type { RewindOpeningEvents, RewindOpeningProps } from '@/utils/rewindOpening';

interface Pull {
	id: number;
	startX: number;
	startY: number;
	left: number;
	width: number;
}

const props = defineProps<RewindOpeningProps>();
const emit = defineEmits<RewindOpeningEvents>();

const TEETH = 14;
const TOOTH_DELAY_MILLISECONDS = 18;
const PULL_START_PIXELS = 6;
const OPENING_MILLISECONDS = 460;

const opening = ref(false);
const pulling = ref(false);
const pulledFrom = ref(0);
const pulledTo = ref(0);

let pull: Pull | null = null;
let openedTimer: number | undefined;

function isTorn(index: number): boolean {
	const center = (index + 0.5) / TEETH;

	return pulling.value && center >= Math.min(pulledFrom.value, pulledTo.value) && center <= Math.max(pulledFrom.value, pulledTo.value);
}

function shareAcross(clientX: number, { left, width }: Pull): number {
	return Math.min(1, Math.max(0, (clientX - left) / width));
}

function letGo(): void {
	pull = null;
	pulling.value = false;
	pulledTo.value = 0;
}

function open(): void {
	if (opening.value) {
		return;
	}

	letGo();
	opening.value = true;

	if (props.reducedMotion) {
		emit('opened');

		return;
	}

	openedTimer = window.setTimeout(() => emit('opened'), OPENING_MILLISECONDS);
}

function onPointerDown(event: PointerEvent): void {
	if (opening.value || pull || !(event.currentTarget instanceof HTMLElement) || (event.pointerType === 'mouse' && event.button !== 0)) {
		return;
	}

	const box = event.currentTarget.getBoundingClientRect();

	pull = { id: event.pointerId, startX: event.clientX, startY: event.clientY, left: box.left, width: box.width };
}

function onPointerMove(event: PointerEvent): void {
	if (!pull || event.pointerId !== pull.id) {
		return;
	}

	if (!pulling.value) {
		const distanceX = Math.abs(event.clientX - pull.startX);

		if (distanceX < PULL_START_PIXELS || distanceX <= Math.abs(event.clientY - pull.startY)) {
			return;
		}

		pulling.value = true;
		pulledFrom.value = shareAcross(pull.startX, pull);

		if (event.currentTarget instanceof HTMLElement) {
			event.currentTarget.setPointerCapture(event.pointerId);
		}
	}

	pulledTo.value = shareAcross(event.clientX, pull);
}

function onPointerUp(event: PointerEvent): void {
	if (!pull || event.pointerId !== pull.id) {
		return;
	}

	if (pulling.value) {
		open();
	} else {
		letGo();
	}
}

function onPointerCancel(event: PointerEvent): void {
	if (pull && event.pointerId === pull.id) {
		letGo();
	}
}

onBeforeUnmount(() => window.clearTimeout(openedTimer));
</script>

<template>
	<button
		type="button"
		class="rewind-pack"
		:class="{ 'rewind-pack--pulling': pulling, 'rewind-pack--opening': opening }"
		:aria-label="`Open the Rewind ${year} pack of ${cardCount} cards`"
		@click="open"
		@pointerdown="onPointerDown"
		@pointermove="onPointerMove"
		@pointerup="onPointerUp"
		@pointercancel="onPointerCancel"
		@dragstart.prevent
	>
		<span class="rewind-pack__strip">
			<span
				v-for="(tooth, index) in TEETH"
				:key="tooth"
				class="rewind-pack__tooth"
				:class="{ 'rewind-pack__tooth--torn': isTorn(index) }"
				:style="{ transitionDelay: opening ? `${index * TOOTH_DELAY_MILLISECONDS}ms` : undefined }"
			/>
			<span class="rewind-pack__knob" :style="pulling ? { transform: `translate3d(clamp(0px, ${pulledTo * 100}cqw - 24px, 100cqw - 48px), 0, 0)` } : undefined" />
		</span>
		<span class="rewind-pack__body">
			<span class="rewind-pack__hint">Tear to open</span>
			<img src="/img/runelite.png" alt="" width="64" height="64" draggable="false" class="rewind-pack__logo" />
			<span class="rewind-pack__year">{{ year }}</span>
			<span class="rewind-pack__count">{{ cardCount }} cards</span>
		</span>
	</button>
</template>

<style scoped>
@reference "tailwindcss";

.rewind-pack {
	@apply flex cursor-pointer flex-col text-left;
	border-radius: 16px;
	touch-action: pan-y;
	user-select: none;
	-webkit-user-select: none;
	-webkit-tap-highlight-color: transparent;
}

.rewind-pack:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 4px;
}

.rewind-pack--pulling {
	cursor: grabbing;
}

.rewind-pack__strip {
	@apply relative flex h-12 w-full shrink-0;
	container-type: inline-size;
}

.rewind-pack__tooth {
	@apply block h-full flex-1;
	background: #ff6c21;
	clip-path: polygon(0 0, 100% 0, 100% 78%, 75% 100%, 50% 78%, 25% 100%, 0 78%);
	transform-origin: 0 100%;
	transition:
		transform 0.12s ease-out,
		opacity 0.12s ease-out;
}

.rewind-pack__tooth + .rewind-pack__tooth {
	margin-left: -1px;
}

.rewind-pack__tooth:first-child {
	border-top-left-radius: 16px;
}

.rewind-pack__tooth:nth-last-child(2) {
	border-top-right-radius: 16px;
}

.rewind-pack__tooth--torn {
	opacity: 0.3;
	transform: translate3d(0, -8px, 0) rotate(-4deg);
}

.rewind-pack__tooth--torn:nth-child(odd) {
	transform: translate3d(0, -12px, 0) rotate(-8deg);
}

.rewind-pack__knob {
	@apply pointer-events-none absolute h-6 w-6;
	top: 12px;
	left: 12px;
	border-radius: 12px;
	background: #fff7ed;
	box-shadow:
		0 0 0 3px rgba(255, 108, 33, 0.55),
		0 4px 10px rgba(0, 0, 0, 0.5);
	transition: transform 0.45s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.rewind-pack--pulling .rewind-pack__knob {
	transition: none;
}

.rewind-pack__body {
	@apply relative -mt-2 flex flex-1 flex-col items-center gap-2 px-6 pt-5 pb-8 text-center;
	border-radius: 0 0 16px 16px;
	background: #1d1511;
	border: 1px solid rgba(255, 108, 33, 0.45);
	border-top: 2px dashed rgba(255, 196, 150, 0.55);
	box-shadow: 0 24px 50px -20px rgba(0, 0, 0, 0.9);
	transition:
		transform 0.42s cubic-bezier(0.55, 0, 0.75, 0.3) 0.12s,
		opacity 0.32s ease 0.18s;
}

.rewind-pack__hint {
	@apply flex items-center px-4 text-sm font-semibold text-white;
	height: 32px;
	border-radius: 16px;
	background: #c54704;
}

.rewind-pack__logo {
	@apply mt-auto h-16 w-16;
	border-radius: 12px;
}

.rewind-pack__year {
	@apply text-7xl leading-none font-black tracking-tight sm:text-8xl;
	color: #ff8a4c;
}

.rewind-pack__count {
	@apply mb-auto text-sm text-gray-400;
}

.rewind-pack--opening .rewind-pack__tooth {
	opacity: 0;
	transform: translate3d(0, -2.75rem, 0) rotate(-16deg);
	transition:
		transform 0.36s cubic-bezier(0.3, 0.6, 0.4, 1),
		opacity 0.3s ease;
}

.rewind-pack--opening .rewind-pack__knob {
	opacity: 0;
	transform: translate3d(100cqw, 0, 0);
	transition:
		transform 0.36s ease-in,
		opacity 0.3s ease;
}

.rewind-pack--opening .rewind-pack__body {
	opacity: 0;
	transform: translate3d(0, 40%, 0) scale(0.96);
}
</style>
