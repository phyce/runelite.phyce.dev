<script setup lang="ts">
import { ref, useId } from 'vue';

defineProps<{
	label: string;
	clearLabel: string;
}>();

const model = defineModel<string>({ required: true });

const id = useId();
const input = ref<HTMLInputElement | null>(null);

function clear(): void {
	model.value = '';
	input.value?.focus({ preventScroll: true });
}

function finish(): void {
	input.value?.blur();
}
</script>

<template>
	<div class="search-field">
		<label :for="id" class="search-field__hit"><span class="search-field__label">{{ label }}</span></label>
		<input
			:id="id"
			ref="input"
			v-model="model"
			type="search"
			class="search-field__input"
			:placeholder="label"
			enterkeyhint="search"
			autocomplete="off"
			autocapitalize="off"
			spellcheck="false"
			@keydown.enter.prevent="finish"
		/>
		<svg class="search-field__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
			<circle cx="11" cy="11" r="7" />
			<path d="M20 20l-3.5-3.5" />
		</svg>
		<button v-if="model !== ''" type="button" class="search-field__clear" :aria-label="clearLabel" @click="clear">
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true">
				<path d="M6 6l12 12M18 6L6 18" />
			</svg>
		</button>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.search-field {
	@apply relative flex h-11 w-full min-w-0 items-center;
}

.search-field__hit {
	@apply absolute inset-0 cursor-text;
}

.search-field__label {
	@apply sr-only;
}

.search-field__input {
	@apply relative h-9 w-full min-w-0 rounded-lg pr-11 pl-9 text-base text-gray-100;
	background: #141414;
	border: 1px solid #404040;
}

.search-field__input::placeholder {
	@apply text-gray-500;
}

.search-field__input::-webkit-search-cancel-button {
	appearance: none;
}

.search-field__input:focus {
	outline: none;
	border-color: #ff6c21;
}

.search-field__icon {
	@apply pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-gray-500;
}

.search-field__clear {
	@apply absolute top-0 right-0 flex size-11 items-center justify-center text-gray-400;
}

.search-field__clear:active {
	@apply text-gray-200;
}

.search-field__clear:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: -8px;
}
</style>
