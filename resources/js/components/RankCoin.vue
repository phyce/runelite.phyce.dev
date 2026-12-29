<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
	rank: number;
}>();

const clipPathId = computed((): string => `rank-coin-face-${props.rank}`);
</script>

<template>
	<svg class="rank-coin" :class="`rank-coin--${rank}`" viewBox="0 0 100 100" role="img" :aria-label="`Rank ${rank}`">
		<clipPath :id="clipPathId">
			<circle cx="50" cy="50" r="36.19" />
		</clipPath>
		<circle class="rank-coin__rim" cx="50" cy="50" r="47" />
		<circle
			class="rank-coin__beads"
			cx="50"
			cy="50"
			r="41.595"
			fill="none"
			stroke-width="3.525"
			stroke-linecap="round"
			stroke-dasharray="0 8.168"
		/>
		<circle class="rank-coin__face" cx="50" cy="50" r="36.19" />
		<g class="rank-coin__shine" :clip-path="`url(#${clipPathId})`" opacity="0.42">
			<path d="M3 61.75L61.75 3h23.5L3 85.25z" />
			<path d="M14.75 97L97 14.75v7.99L22.74 97z" />
		</g>
		<text class="rank-coin__numeral" x="50" y="66.2" text-anchor="middle" font-size="46" font-weight="700">{{ rank }}</text>
	</svg>
</template>

<style scoped>
@reference "tailwindcss";

.rank-coin {
	@apply block size-full;
}

.rank-coin--1 {
	--rank-coin-face: #f6bd3f;
	--rank-coin-light: #ffdf86;
	--rank-coin-rim: #c4831a;
	--rank-coin-ink: #6a3f00;
}

.rank-coin--2 {
	--rank-coin-face: #bfcad6;
	--rank-coin-light: #eaf0f5;
	--rank-coin-rim: #7f8ea0;
	--rank-coin-ink: #36414e;
}

.rank-coin--3 {
	--rank-coin-face: #d28b5c;
	--rank-coin-light: #f2ba92;
	--rank-coin-rim: #94522d;
	--rank-coin-ink: #4d2410;
}

.rank-coin__rim {
	fill: var(--rank-coin-rim);
}

.rank-coin__beads {
	stroke: var(--rank-coin-light);
}

.rank-coin__face {
	fill: var(--rank-coin-face);
}

.rank-coin__shine {
	fill: var(--rank-coin-light);
}

.rank-coin__numeral {
	fill: var(--rank-coin-ink);
}
</style>
