<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import BottomSheet from '@/components/BottomSheet.vue';

interface SortSheetOption {
	key: string;
	label: string;
}

const props = withDefaults(
	defineProps<{
		options: SortSheetOption[];
		current: string;
		title?: string;
	}>(),
	{ title: 'Sort by' },
);

const emit = defineEmits<{ choose: [key: string] }>();

const INITIAL_FOCUS = ['[aria-pressed="true"]'];

const open = ref(false);
const button = ref<HTMLButtonElement | null>(null);
const sheet = ref<InstanceType<typeof BottomSheet> | null>(null);
const sheetId = useId();

const currentLabel = computed(() => props.options.find((option) => option.key === props.current)?.label ?? props.options[0]?.label ?? '');

function close(): void {
	sheet.value?.close();
}

function choose(key: string): void {
	emit('choose', key);
	close();
}
</script>

<template>
	<div class="sort-sheet">
		<button
			ref="button"
			type="button"
			class="sort-sheet__button"
			aria-haspopup="dialog"
			:aria-expanded="open"
			:aria-controls="sheetId"
			@click="open = true"
		>
			<svg class="sort-sheet__button-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path d="M7 4v16M7 20l-3-3M7 20l3-3M17 20V4M17 4l-3 3M17 4l3 3" />
			</svg>
			<span class="sort-sheet__button-label"><span class="sort-sheet__hidden">{{ title }}: </span>{{ currentLabel }}</span>
		</button>

		<BottomSheet
			:id="sheetId"
			ref="sheet"
			v-model:open="open"
			:title="title"
			:trigger="button"
			action-label="Done"
			:initial-focus="INITIAL_FOCUS"
			@action="close"
		>
			<ul class="sort-sheet__options">
				<li v-for="option in options" :key="option.key" class="sort-sheet__item">
					<button
						type="button"
						class="sort-sheet__option"
						:class="{ 'sort-sheet__option--current': option.key === current }"
						:aria-pressed="option.key === current"
						@click="choose(option.key)"
					>
						<span class="sort-sheet__option-label">{{ option.label }}</span>
						<svg v-if="option.key === current" class="sort-sheet__check" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M5 12.5l4.5 4.5L19 7.5" />
						</svg>
					</button>
				</li>
			</ul>
		</BottomSheet>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.sort-sheet {
	@apply flex-none;
}

.sort-sheet__button {
	@apply inline-flex h-11 max-w-full items-center gap-2 rounded-lg px-3.5 text-sm text-gray-100 transition-colors duration-100;
	background: #1c1c1c;
	border: 1px solid #404040;
}

.sort-sheet__button:active {
	background: #3a2010;
}

.sort-sheet__button:focus-visible,
.sort-sheet__option:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.sort-sheet__button-icon {
	@apply flex-none text-gray-400;
}

.sort-sheet__button-label {
	@apply truncate;
}

.sort-sheet__hidden {
	@apply sr-only;
}

.sort-sheet__options {
	@apply min-h-0 flex-1 overflow-y-auto px-2 pt-2;
	padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));
	overscroll-behavior: contain;
}

.sort-sheet__option {
	@apply flex min-h-12 w-full items-center justify-between gap-3 rounded-lg px-3 text-left text-base text-gray-200;
}

.sort-sheet__option:active {
	background: #2a2a2a;
}

.sort-sheet__option--current {
	@apply font-medium;
	color: #ff6c21;
}

.sort-sheet__check {
	@apply flex-none;
}

@media (width >= 40rem) {
	.sort-sheet {
		display: none;
	}
}
</style>
