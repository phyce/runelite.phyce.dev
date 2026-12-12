<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import BottomSheet from '@/components/BottomSheet.vue';
import SearchField from '@/components/SearchField.vue';
import type { ArchiveFilter } from '@/types';
import { reasonOptions, reasonsButtonText, searchReasons, showPluginsText, toggleReason } from '@/utils/archiveReasons';
import { formatNumber } from '@/utils/formatting';

const props = defineProps<{
	filters: ArchiveFilter[];
	selected: string[];
	shown: number;
}>();

const emit = defineEmits<{ change: [keys: string[]] }>();

const INITIAL_FOCUS = ['input[type="checkbox"]:checked', 'input[type="checkbox"]'];

const open = ref(false);
const search = ref('');
const button = ref<HTMLButtonElement | null>(null);
const sheet = ref<InstanceType<typeof BottomSheet> | null>(null);
const sheetId = useId();

const options = computed(() => reasonOptions(props.filters));
const shownOptions = computed(() => searchReasons(options.value, search.value));
const chosen = computed((): ReadonlySet<string> => new Set(props.selected));
const buttonText = computed(() => reasonsButtonText(props.selected, props.filters));
const showText = computed(() => showPluginsText(props.shown));

function toggle(key: string): void {
	emit('change', toggleReason(props.selected, key, props.filters));
}

function clearSelection(): void {
	if (props.selected.length > 0) {
		emit('change', []);
		sheet.value?.focusStart();
	}
}

watch(open, (value) => {
	if (!value) {
		search.value = '';
	}
});
</script>

<template>
	<div class="reasons-sheet">
		<button
			ref="button"
			type="button"
			class="reasons-sheet__button"
			:class="{ 'reasons-sheet__button--active': selected.length > 0 }"
			aria-haspopup="dialog"
			:aria-expanded="open"
			:aria-controls="sheetId"
			@click="open = true"
		>
			<svg class="reasons-sheet__button-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path d="M4 5h16l-6 7.5V19l-4-2v-4.5z" />
			</svg>
			<span class="reasons-sheet__button-label"><span class="reasons-sheet__hidden">Reasons: </span>{{ buttonText }}</span>
		</button>

		<BottomSheet
			:id="sheetId"
			ref="sheet"
			v-model:open="open"
			title="Reasons"
			:trigger="button"
			action-label="Clear"
			:action-disabled="selected.length === 0"
			hold-height
			:initial-focus="INITIAL_FOCUS"
			@action="clearSelection"
		>
			<div class="reasons-sheet__search">
				<SearchField v-model="search" label="Search reasons" clear-label="Clear search" />
			</div>

			<ul v-if="shownOptions.length" class="reasons-sheet__list" aria-label="Reasons">
				<li v-for="option in shownOptions" :key="option.key">
					<label class="reasons-sheet__option" :class="{ 'reasons-sheet__option--checked': chosen.has(option.key) }">
						<input type="checkbox" class="reasons-sheet__check" :checked="chosen.has(option.key)" @change="toggle(option.key)" />
						<span class="reasons-sheet__name">{{ option.label }}</span>
						<span class="reasons-sheet__count">{{ formatNumber(option.count) }}</span>
					</label>
				</li>
			</ul>
			<p v-else class="reasons-sheet__empty">No reasons match</p>

			<div class="reasons-sheet__foot">
				<button type="button" class="reasons-sheet__show" @click="sheet?.close()">{{ showText }}</button>
			</div>
		</BottomSheet>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.reasons-sheet {
	@apply min-w-0;
}

.reasons-sheet__button {
	@apply inline-flex h-11 w-full min-w-0 items-center gap-2 rounded-lg px-3.5 text-sm text-gray-100 transition-colors duration-100;
	background: #1c1c1c;
	border: 1px solid #404040;
}

.reasons-sheet__button:active {
	background: #3a2010;
}

.reasons-sheet__button--active,
.reasons-sheet__button--active:active {
	@apply text-white;
	background: #c54704;
	border-color: #c54704;
}

.reasons-sheet__button:focus-visible,
.reasons-sheet__show:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.reasons-sheet__button-icon {
	@apply flex-none text-gray-400;
}

.reasons-sheet__button--active .reasons-sheet__button-icon {
	@apply text-white;
}

.reasons-sheet__button-label {
	@apply min-w-0 truncate;
}

.reasons-sheet__hidden {
	@apply sr-only;
}

.reasons-sheet__search {
	@apply flex-none px-4 py-1;
	border-bottom: 1px solid #2e2e2e;
}

.reasons-sheet__list {
	@apply min-h-0 flex-1 overflow-y-auto px-2 py-2;
	overscroll-behavior: contain;
}

.reasons-sheet__option {
	@apply flex min-h-12 w-full cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-base text-gray-200;
}

.reasons-sheet__option:active {
	background: #2a2a2a;
}

.reasons-sheet__option--checked {
	@apply font-medium;
	color: #ff6c21;
}

.reasons-sheet__check {
	@apply size-5 flex-none cursor-pointer;
	accent-color: #ff6c21;
}

.reasons-sheet__name {
	@apply min-w-0 flex-1 leading-6;
	overflow-wrap: anywhere;
}

.reasons-sheet__count {
	@apply flex-none text-sm font-normal text-gray-400 tabular-nums;
}

.reasons-sheet__empty {
	@apply min-h-0 flex-1 px-4 py-6 text-center text-base text-gray-400;
}

.reasons-sheet__foot {
	@apply flex-none px-4 pt-2;
	padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));
	border-top: 1px solid #2e2e2e;
}

.reasons-sheet__show {
	@apply flex h-11 w-full items-center justify-center rounded-lg text-base font-semibold text-white;
	background: #c54704;
}

.reasons-sheet__show:active {
	background: #ff6c21;
}

@media (width >= 40rem) {
	.reasons-sheet {
		display: none;
	}
}
</style>
