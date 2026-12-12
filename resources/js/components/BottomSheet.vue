<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { searchPanelRoom } from '@/utils/searchPanel';
import { PHONE_MEDIA_QUERY } from '@/utils/viewport';

const props = withDefaults(
	defineProps<{
		id: string;
		title: string;
		trigger: HTMLElement | null;
		actionLabel: string;
		actionDisabled?: boolean;
		initialFocus?: string[];
		holdHeight?: boolean;
	}>(),
	{ actionDisabled: false, initialFocus: () => [], holdHeight: false },
);

const emit = defineEmits<{ action: [] }>();

const open = defineModel<boolean>('open', { required: true });

const FOCUSABLE = 'button:not([disabled]), input:not([disabled])';
const TOP_GAP_PIXELS = 40;

const layer = ref<HTMLElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const titleId = useId();
const lift = ref<{ bottom: string; maxHeight: string } | null>(null);
const heldHeight = ref<number | null>(null);
const panelStyle = computed((): Record<string, string> | undefined => {
	if (heldHeight.value === null && lift.value === null) {
		return undefined;
	}

	return { ...(heldHeight.value === null ? {} : { height: `${heldHeight.value}px` }), ...(lift.value ?? {}) };
});

let phoneQuery: MediaQueryList | null = null;

function focusables(): HTMLElement[] {
	return panel.value ? Array.from(panel.value.querySelectorAll<HTMLElement>(FOCUSABLE)) : [];
}

function firstFocus(): HTMLElement | null {
	for (const selector of props.initialFocus) {
		const element = panel.value?.querySelector<HTMLElement>(selector);

		if (element) {
			return element;
		}
	}

	return focusables()[0] ?? null;
}

function focusStart(): void {
	firstFocus()?.focus({ preventScroll: true });
}

function onKeydown(event: KeyboardEvent): void {
	if (!open.value) {
		return;
	}
	if (event.key === 'Escape') {
		event.preventDefault();
		event.stopPropagation();
		close();
		return;
	}
	if (event.key !== 'Tab') {
		return;
	}
	const items = focusables();
	if (!items.length) {
		return;
	}
	const first = items[0];
	const last = items[items.length - 1];
	const active = document.activeElement;
	const inside = active instanceof HTMLElement && panel.value?.contains(active);
	if (event.shiftKey && (active === first || !inside)) {
		event.preventDefault();
		last.focus({ preventScroll: true });
	} else if (!event.shiftKey && (active === last || !inside)) {
		event.preventDefault();
		first.focus({ preventScroll: true });
	}
}

function measure(): void {
	const viewport = window.visualViewport;
	const box = layer.value;

	if (!open.value || !viewport || !box) {
		lift.value = null;
		return;
	}

	const bounds = box.getBoundingClientRect();
	const overlap = bounds.bottom - (viewport.offsetTop + viewport.height);

	if (overlap < 1) {
		lift.value = null;
		return;
	}

	const room = searchPanelRoom({
		panelTop: Math.max(bounds.top, viewport.offsetTop),
		viewportTop: viewport.offsetTop,
		viewportHeight: viewport.height,
		tabBarTop: null,
	});

	lift.value = { bottom: `${overlap}px`, maxHeight: `${Math.max(0, room - TOP_GAP_PIXELS)}px` };
}

function listen(on: boolean): void {
	const viewport = window.visualViewport;

	if (on) {
		document.addEventListener('keydown', onKeydown, true);
		viewport?.addEventListener('resize', measure);
		viewport?.addEventListener('scroll', measure);
		return;
	}

	document.removeEventListener('keydown', onKeydown, true);
	viewport?.removeEventListener('resize', measure);
	viewport?.removeEventListener('scroll', measure);
}

function close(returnFocus = true): void {
	open.value = false;
	if (returnFocus) {
		props.trigger?.focus({ preventScroll: true });
	}
}

function onPhoneChange(event: MediaQueryListEvent): void {
	if (!event.matches && open.value) {
		close(false);
	}
}

watch(open, (value) => {
	listen(value);

	if (!value) {
		lift.value = null;
		heldHeight.value = null;
		return;
	}

	nextTick(() => {
		if (props.holdHeight && panel.value) {
			heldHeight.value = panel.value.getBoundingClientRect().height;
		}

		measure();
		focusStart();
	});
});

onMounted(() => {
	phoneQuery = window.matchMedia(PHONE_MEDIA_QUERY);
	phoneQuery.addEventListener('change', onPhoneChange);
});

onBeforeUnmount(() => {
	phoneQuery?.removeEventListener('change', onPhoneChange);
	listen(false);
});

defineExpose({ close, focusStart });
</script>

<template>
	<div v-show="open" ref="layer" class="bottom-sheet">
		<div class="bottom-sheet__backdrop" aria-hidden="true" @click="close()" />
		<div :id="id" ref="panel" class="bottom-sheet__panel" :style="panelStyle" role="dialog" aria-modal="true" :aria-labelledby="titleId">
			<div class="bottom-sheet__head">
				<p :id="titleId" class="bottom-sheet__title">{{ title }}</p>
				<button type="button" class="bottom-sheet__action" :disabled="actionDisabled" @click="emit('action')">{{ actionLabel }}</button>
			</div>
			<slot :close="close" />
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.bottom-sheet {
	@apply fixed inset-0;
	z-index: 60;
}

.bottom-sheet__backdrop {
	@apply absolute inset-0;
	background: rgba(0, 0, 0, 0.55);
	touch-action: none;
}

.bottom-sheet__panel {
	@apply absolute inset-x-0 bottom-0 flex flex-col rounded-t-2xl;
	max-height: calc(100% - 2.5rem);
	background: #1c1c1c;
	border-top: 1px solid #333;
	box-shadow: 0 -12px 32px rgba(0, 0, 0, 0.45);
	touch-action: none;
}

.bottom-sheet__head {
	@apply flex flex-none items-center justify-between gap-3 py-1.5 pr-2 pl-4;
	border-bottom: 1px solid #2e2e2e;
	touch-action: none;
}

.bottom-sheet__title {
	@apply text-base font-semibold text-gray-100;
}

.bottom-sheet__action {
	@apply inline-flex h-11 min-w-11 items-center justify-center rounded-lg px-3 text-base font-medium;
	color: #ff6c21;
}

.bottom-sheet__action:disabled {
	@apply cursor-default text-gray-600;
}

.bottom-sheet__action:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

@media (width >= 40rem) {
	.bottom-sheet {
		display: none;
	}
}
</style>
