<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import SeasonalShine from '@/components/SeasonalShine.vue';
import type { SeasonalLink } from '@/types';

defineProps<{ link: SeasonalLink }>();
</script>

<template>
	<Link :href="link.href" class="rewind-button">
		<svg class="rewind-button__stack" width="32" height="32" viewBox="0 0 32 32" aria-hidden="true">
			<rect x="8" y="6" width="16" height="22" rx="2.5" fill="#171717" transform="rotate(-16 16 28)" />
			<rect x="8" y="6" width="16" height="22" rx="2.5" fill="#ff6c21" />
			<g transform="rotate(16 16 28)">
				<rect x="8" y="6" width="16" height="22" rx="2.5" fill="#f3f4f6" />
				<path d="M15.5 13.5v7l-4.5-3.5zM20.5 13.5v7L16 17z" fill="#c54704" />
			</g>
		</svg>
		<span>{{ link.label }}</span>
		<svg class="rewind-button__arrow" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
			<path d="M3 10h14M11 4l6 6-6 6" />
		</svg>
		<SeasonalShine />
	</Link>
</template>

<style scoped>
@reference "tailwindcss";

.rewind-button {
	@apply relative flex h-12 items-center gap-3 pr-4 pl-3 text-base font-medium text-white no-underline transition-colors;
	border-radius: 8px;
	background: #c54704;
	-webkit-tap-highlight-color: transparent;
}

.rewind-button:hover {
	background: #d95208;
}

.rewind-button:active {
	background: #a33a03;
}

.rewind-button:focus-visible {
	outline: 2px solid #ff6c21;
	outline-offset: 2px;
}

.rewind-button__stack {
	@apply shrink-0;
}

.rewind-button__arrow {
	@apply ml-auto shrink-0;
}
</style>
