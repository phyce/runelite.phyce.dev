<script setup lang="ts">
import { computed } from 'vue';
import HistoryDay from '@/components/HistoryDay.vue';
import { pluralise } from '@/utils/history';
import type { HistoryDay as HistoryDayData, HistoryUpdate } from '@/utils/history';
import { weekTotals } from '@/utils/historyWeeks';
import type { HistoryWeek } from '@/utils/historyWeeks';

const props = defineProps<{
	week: HistoryWeek;
	days: HistoryDayData[];
	state: 'ready' | 'loading' | 'failed';
}>();

const emit = defineEmits<{
	open: [update: HistoryUpdate, opener: HTMLElement];
	retry: [];
}>();

const totals = computed(() => weekTotals(props.days));

const BONES = ['100%', '82%', '64%', '74%'];

const titleId = computed(() => `history-week-${props.week.start}`);
</script>

<template>
	<article class="history-week" :aria-labelledby="titleId" :aria-busy="state === 'loading' ? 'true' : undefined">
		<header class="history-week__head">
			<h3 :id="titleId" class="history-week__title">{{ week.label }}</h3>
			<p v-if="state === 'ready'" class="history-week__counts">
				<span v-if="totals.releases" class="history-week__count history-week__count--released" :title="`${totals.releases} released`">
					+{{ totals.releases }}<span class="history-week__hidden"> released</span>
				</span>
				<span v-if="totals.restored" class="history-week__count history-week__count--restored" :title="`${totals.restored} restored`">
					<svg class="history-week__icon" viewBox="0 0 16 16" aria-hidden="true">
						<path d="M3 8a5 5 0 1 0 1.6-3.7" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" />
						<path d="M2.6 1.8v3.4H6" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round" />
					</svg>
					{{ totals.restored }}<span class="history-week__hidden"> restored</span>
				</span>
				<span v-if="totals.removals" class="history-week__count history-week__count--removed" :title="`${totals.removals} removed`">
					−{{ totals.removals }}<span class="history-week__hidden"> removed</span>
				</span>
				<span
					v-if="totals.updates"
					class="history-week__count history-week__count--updates"
					:title="`${totals.updates} game ${pluralise(totals.updates, 'update')}`"
				>
					<svg class="history-week__icon" viewBox="0 0 16 16" aria-hidden="true">
						<path d="M3.5 1.5v13" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round" />
						<path d="M4.2 2.2h8.6l-2.1 3.1 2.1 3.1H4.2z" fill="currentColor" />
					</svg>
					{{ totals.updates }}<span class="history-week__hidden"> game {{ pluralise(totals.updates, 'update') }}</span>
				</span>
			</p>
		</header>
		<div class="history-week__body">
			<template v-if="state === 'ready'">
				<HistoryDay v-for="day in days" :key="day.date" :day="day" @open="(update, opener) => emit('open', update, opener)" />
				<p v-if="days.length === 0" class="history-week__quiet">No changes</p>
			</template>
			<div v-else-if="state === 'loading'" class="history-week__skeleton">
				<span class="history-week__hidden">Loading</span>
				<span v-for="width in BONES" :key="width" class="history-week__bone" :style="{ width }" aria-hidden="true" />
			</div>
			<div v-else class="history-week__failed">
				<p class="history-week__failed-text">Couldn't load</p>
				<button type="button" class="history-week__retry" @click="emit('retry')">Retry</button>
			</div>
		</div>
	</article>
</template>

<style scoped>
@reference "tailwindcss";

.history-week {
	@apply flex-none rounded-xl;
	width: var(--history-week-width, 296px);
	background: #1c1c1c;
	border: 1px solid #2a2a2a;
}

.history-week__head {
	@apply flex items-center justify-between gap-2.5;
	padding: 10px 14px 9px;
	border-bottom: 1px solid #2a2a2a;
}

.history-week__title {
	@apply text-sm font-semibold whitespace-nowrap text-gray-200;
}

.history-week__counts {
	@apply flex flex-wrap items-center justify-end text-[11.5px] font-medium tabular-nums;
	gap: 2px 8px;
}

.history-week__count {
	@apply inline-flex items-center gap-[3px] whitespace-nowrap;
}

.history-week__count--released {
	color: #86efac;
}

.history-week__count--restored {
	color: #93c5fd;
}

.history-week__count--removed {
	color: #fca5a5;
}

.history-week__count--updates {
	color: #fb923c;
}

.history-week__icon {
	width: 11px;
	height: 11px;
}

.history-week__hidden {
	@apply sr-only;
}

.history-week__body {
	padding: 2px 14px 4px 10px;
}

.history-week__quiet {
	@apply py-3 text-[13px] text-gray-500;
	padding-left: 4px;
}

.history-week__skeleton {
	@apply flex flex-col gap-2.5 py-3;
	padding-left: 4px;
}

.history-week__bone {
	@apply block animate-pulse rounded;
	height: 14px;
	background: #2a2a2a;
}

.history-week__failed {
	@apply flex items-center gap-2.5 py-3;
	padding-left: 4px;
}

.history-week__failed-text {
	@apply text-[13px] text-gray-400;
}

.history-week__retry {
	@apply rounded-full px-2.5 py-px text-[11.5px] font-medium;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.history-week__retry:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

@media (width < 40rem) {
	.history-week {
		width: min(320px, calc(100vw - 72px));
		scroll-snap-align: center;
	}

	.history-week__head {
		padding: 9px 12px 8px;
	}

	.history-week__body {
		padding: 2px 12px 4px 8px;
	}
}
</style>
