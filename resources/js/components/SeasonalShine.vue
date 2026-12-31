<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { takeSeasonalShine } from '@/utils/seasonalShine';

const props = withDefaults(defineProps<{ plays?: boolean }>(), { plays: true });

const element = ref<HTMLElement | null>(null);
const running = ref(false);

onMounted(() => {
	const visible = element.value !== null && element.value.getClientRects().length > 0;

	if (visible && takeSeasonalShine()) {
		running.value = props.plays;
	}
});
</script>

<template>
	<span
		ref="element"
		class="seasonal-shine"
		:class="{ 'seasonal-shine--running': running }"
		aria-hidden="true"
		@animationend="running = false"
	/>
</template>

<style scoped>
@reference "tailwindcss";

.seasonal-shine {
	@apply pointer-events-none absolute inset-0 overflow-hidden;
	border-radius: inherit;
	container-type: inline-size;
}

@media (prefers-reduced-motion: no-preference) {
	.seasonal-shine--running::before {
		@apply absolute left-0 w-3;
		top: -8px;
		bottom: -8px;
		background: rgb(255 255 255 / 0.32);
		content: '';
		animation: seasonal-shine 0.9s 0.6s ease-in-out both;
	}
}

@keyframes seasonal-shine {
	from {
		transform: translateX(-32px) skewX(-20deg);
	}

	to {
		transform: translateX(calc(100cqw + 32px)) skewX(-20deg);
	}
}
</style>
