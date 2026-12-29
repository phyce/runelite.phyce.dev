<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { HomeCardStatistic } from '@/types';

defineProps<{
	href: string;
	title: string;
	subtitle?: string | null;
	statistics: HomeCardStatistic[];
}>();
</script>

<template>
	<Link :href="href" class="home-card">
		<span class="home-card__head">
			<span class="home-card__title" :title="title">{{ title }}</span>
			<span class="home-card__subtitle" :title="subtitle ?? undefined">{{ subtitle || ' ' }}</span>
		</span>
		<span class="home-card__statistics">
			<span
				v-for="(statistic, index) in statistics"
				:key="index"
				class="home-card__statistic"
				:class="index === 0 ? 'home-card__statistic--primary' : 'home-card__statistic--secondary'"
				:title="statistic.hint"
			>
				<span class="home-card__value" :class="statistic.tone === 'gain' ? 'home-card__value--gain' : 'home-card__value--plain'">
					{{ statistic.value }}<span v-if="statistic.badge" class="home-card__badge">{{ statistic.badge }}</span>
				</span>
				<span class="home-card__label">{{ statistic.label || ' ' }}</span>
			</span>
		</span>
	</Link>
</template>

<style scoped>
@reference "tailwindcss";

.home-card {
	@apply flex min-w-0 flex-col justify-between gap-3 rounded-lg p-4 transition-colors duration-100;
	background: #1c1c1c;
	border: 1px solid #2a2a2a;
}

.home-card:hover {
	background: #3a2010;
	border-color: rgba(255, 108, 33, 0.4);
}

.home-card:focus-visible {
	@apply outline-none;
	border-color: #ff6c21;
	box-shadow: 0 0 0 1px #ff6c21;
}

.home-card__head {
	@apply flex min-w-0 flex-col gap-0.5;
}

.home-card__title {
	@apply truncate text-[0.9375rem] font-semibold leading-snug text-orange-400;
}

.home-card:hover .home-card__title {
	@apply text-orange-300;
}

.home-card__subtitle {
	@apply truncate text-xs text-gray-400;
}

.home-card__statistics {
	@apply flex items-end justify-between gap-3 border-t pt-3;
	border-color: #2a2a2a;
}

.home-card:hover .home-card__statistics {
	border-color: rgba(255, 108, 33, 0.18);
}

.home-card__statistic {
	@apply flex min-w-0 flex-col gap-0.5;
}

.home-card__statistic--secondary {
	@apply shrink-0 items-end text-right;
}

.home-card__value {
	@apply flex items-baseline gap-1.5 whitespace-nowrap tabular-nums leading-tight;
}

.home-card__statistic--primary .home-card__value {
	@apply text-lg font-bold;
}

.home-card__statistic--secondary .home-card__value {
	@apply text-sm font-semibold;
}

.home-card__value--gain {
	color: #4ade80;
}

.home-card__value--plain {
	@apply text-gray-100;
}

.home-card__statistic--secondary .home-card__value--plain {
	@apply text-gray-300;
}

.home-card__badge {
	@apply rounded px-1.5 py-px text-xs font-semibold;
	background: rgba(74, 222, 128, 0.12);
	color: #86efac;
}

.home-card__label {
	@apply truncate text-xs text-gray-500;
}

@media (width < 40rem) {
	.home-card {
		@apply p-3;
	}
}
</style>
