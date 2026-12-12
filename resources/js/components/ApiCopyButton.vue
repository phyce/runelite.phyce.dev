<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { copyText } from '@/utils/apiDocumentation';

const props = defineProps<{
	text: string;
	label: string;
}>();

const RESET_AFTER_MILLISECONDS = 1600;

const state = ref<'idle' | 'copied' | 'failed'>('idle');

let resetTimer: ReturnType<typeof setTimeout> | null = null;

const caption = computed((): string => {
	if (state.value === 'copied') {
		return 'Copied';
	}

	return state.value === 'failed' ? 'Copy failed' : 'Copy';
});

async function copy(): Promise<void> {
	try {
		await copyText(props.text);
		state.value = 'copied';
	} catch {
		state.value = 'failed';
	}

	if (resetTimer !== null) {
		clearTimeout(resetTimer);
	}

	resetTimer = setTimeout(() => {
		state.value = 'idle';
		resetTimer = null;
	}, RESET_AFTER_MILLISECONDS);
}

onBeforeUnmount(() => {
	if (resetTimer !== null) {
		clearTimeout(resetTimer);
	}
});
</script>

<template>
	<button
		type="button"
		class="api-copy"
		:class="{ 'api-copy--copied': state === 'copied', 'api-copy--failed': state === 'failed' }"
		:aria-label="`Copy ${label}`"
		@click="copy"
	>
		<svg class="api-copy__icon" viewBox="0 0 16 16" aria-hidden="true">
			<path
				v-if="state === 'copied'"
				d="M3.5 8.5 6.5 11.5 12.5 4.5"
				fill="none"
				stroke="currentColor"
				stroke-width="1.6"
				stroke-linecap="round"
				stroke-linejoin="round"
			/>
			<template v-else>
				<rect x="5.5" y="5.5" width="8" height="8" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.3" />
				<path d="M10.5 3.5v-.5a1.5 1.5 0 0 0-1.5-1.5H4a1.5 1.5 0 0 0-1.5 1.5v5A1.5 1.5 0 0 0 4 9.5h.5" fill="none" stroke="currentColor" stroke-width="1.3" />
			</template>
		</svg>
		<span class="api-copy__caption" aria-live="polite">{{ caption }}</span>
	</button>
</template>

<style scoped>
@reference "tailwindcss";

.api-copy {
	@apply inline-flex shrink-0 items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium transition-colors duration-100;
	background: #232323;
	border: 1px solid #333;
	color: #d1d5db;
}

.api-copy:hover {
	background: #3a2010;
	border-color: rgba(255, 108, 33, 0.45);
	color: #ff6c21;
}

.api-copy:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.api-copy--copied,
.api-copy--copied:hover {
	background: rgba(16, 185, 129, 0.12);
	border-color: rgba(16, 185, 129, 0.45);
	color: #6ee7b7;
}

.api-copy--failed,
.api-copy--failed:hover {
	background: rgba(239, 68, 68, 0.12);
	border-color: rgba(239, 68, 68, 0.45);
	color: #fca5a5;
}

.api-copy__icon {
	@apply h-3.5 w-3.5;
}

.api-copy__caption {
	@apply whitespace-nowrap;
}

@media (width < 40rem) {
	.api-copy {
		@apply relative;
	}

	.api-copy::after {
		@apply absolute;
		content: '';
		inset: -0.625rem -1px;
	}
}
</style>
