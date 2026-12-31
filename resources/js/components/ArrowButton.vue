<script setup lang="ts">
defineProps<{
	direction: 'previous' | 'next';
	label: string;
	disabled?: boolean;
	small?: boolean;
	chevron?: boolean;
}>();
</script>

<template>
	<button type="button" :class="['arrow-button', { 'arrow-button--small': small }]" :aria-label="label" :disabled="disabled">
		<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
			<path v-if="chevron" :d="direction === 'previous' ? 'M15 6l-6 6 6 6' : 'M9 6l6 6-6 6'" />
			<path v-else-if="direction === 'previous'" d="M19 12H5M11 6l-6 6 6 6" />
			<path v-else d="M5 12h14M13 6l6 6-6 6" />
		</svg>
	</button>
</template>

<style scoped>
@reference "tailwindcss";

.arrow-button {
	@apply flex size-9 cursor-pointer items-center justify-center rounded-full transition-colors duration-100;
	background: #1c1c1c;
	border: 1px solid #2a2a2a;
	color: #fb923c;
}

@media (hover: hover) {
	.arrow-button:hover:not(:disabled) {
		background: #c54704;
		border-color: #c54704;
		color: #fff;
	}
}

.arrow-button:focus-visible {
	@apply outline-none;
	border-color: #ff6c21;
	box-shadow: 0 0 0 1px #ff6c21;
}

.arrow-button:disabled {
	@apply cursor-default;
	color: #525252;
	border-color: #262626;
	background: transparent;
}

.arrow-button--small {
	@apply relative z-[1] flex-none;
	width: 20px;
	height: 20px;
	border-radius: 10px;
}

.arrow-button--small svg {
	width: 14px;
	height: 14px;
}

.arrow-button--small::after {
	content: '';
	position: absolute;
	top: 50%;
	left: 50%;
	width: 44px;
	height: 44px;
	transform: translate(-50%, -50%);
}
</style>
