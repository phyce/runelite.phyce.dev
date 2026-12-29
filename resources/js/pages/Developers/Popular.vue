<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { popular, show } from '@/actions/App/Http/Controllers/DeveloperController';
import DeveloperTabs from '@/components/DeveloperTabs.vue';
import ScrollRow from '@/components/ScrollRow.vue';
import SectionHeader from '@/components/SectionHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { DeveloperPeriod, DeveloperRankEntry, DeveloperRankings } from '@/types';
import { formatNumber, formatSignedNumber, formatSignedPercent } from '@/utils/formatting';
import { RANKING_PERIODS_WITH_ALL_TIME } from '@/utils/periods';
import { PERIOD_CACHE_TAG } from '@/utils/prefetch';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	rankings: DeveloperRankings | null;
	period: DeveloperPeriod;
}>();

const currentPeriod = ref<DeveloperPeriod>(props.period);

let latestPeriodRequest = 0;

function setPeriod(period: DeveloperPeriod): void {
	currentPeriod.value = period;

	const request = ++latestPeriodRequest;

	router.get(
		popular.url(),
		{ period },
		{
			preserveState: true,
			preserveScroll: true,
			invalidateCacheTags: [PERIOD_CACHE_TAG],
			onFinish: () => {
				if (request === latestPeriodRequest) {
					currentPeriod.value = props.period;
				}
			},
		},
	);
}

const isAllTime = computed(() => props.period === 'all');
const growthLabel = computed(() => (isAllTime.value ? 'Total installs' : 'Installs gained'));
const subtitle = computed(() => (isAllTime.value
	? 'Ranked by total install count across each developer\'s whole catalogue.'
	: 'Ranked by total install count gained in the selected time period.'));

const rows = computed((): DeveloperRankEntry[] => props.rankings?.entries ?? []);
</script>

<template>
	<div class="developer-popular">
		<SectionHeader title="Most Popular Developers" :subtitle="subtitle" wide-controls>
			<template #controls>
				<div class="developer-popular__periods">
					<ScrollRow>
						<button
							v-for="periodOption in RANKING_PERIODS_WITH_ALL_TIME"
							:key="periodOption.value"
							class="developer-popular__period-button"
							:class="currentPeriod === periodOption.value ? 'developer-popular__period-button--active' : 'developer-popular__period-button--inactive'"
							@click="setPeriod(periodOption.value)"
						>
							{{ periodOption.label }}
						</button>
					</ScrollRow>
				</div>
			</template>
			<template #tabs>
				<DeveloperTabs />
			</template>
		</SectionHeader>

		<div v-if="!rows.length" class="developer-popular__empty">
			<p>Developer growth data is not yet available for this period. Check back soon.</p>
		</div>

		<div v-else class="developer-popular__wrapper" scroll-region>
			<table class="developer-popular__table">
				<thead class="developer-popular__head">
					<tr>
						<th scope="col" class="developer-popular__head-cell developer-popular__head-cell--rank">#</th>
						<th scope="col" class="developer-popular__head-cell">Developer</th>
						<th scope="col" class="developer-popular__head-cell developer-popular__head-cell--numeric">Plugins</th>
						<th scope="col" class="developer-popular__head-cell developer-popular__head-cell--numeric" title="Peak installs yesterday">{{ growthLabel }}</th>
						<th scope="col" class="developer-popular__head-cell developer-popular__head-cell--numeric">Change</th>
						<th scope="col" class="developer-popular__head-cell"><span class="developer-popular__head-cell-label">Profile</span></th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="(entry, index) in rows"
						:key="entry.slug"
						class="developer-popular__row"
						:class="index % 2 === 0 ? 'developer-popular__row--even' : 'developer-popular__row--odd'"
					>
						<td class="developer-popular__cell developer-popular__cell--rank">{{ entry.rank }}</td>
						<td class="developer-popular__cell">
							<Link :href="show.url(entry.slug)" class="developer-popular__name">{{ entry.name }}</Link>
						</td>
						<td class="developer-popular__cell developer-popular__cell--numeric">{{ formatNumber(entry.plugin_count) }}</td>
						<td class="developer-popular__cell developer-popular__cell--numeric" title="Peak installs yesterday">
							<div class="developer-popular__installs">
								<span v-if="isAllTime" class="developer-popular__installs-total">{{ formatNumber(entry.absolute_growth) }}</span>
								<template v-else>
									<span
										class="developer-popular__installs-gain"
										:class="entry.absolute_growth >= 0 ? 'developer-popular__installs-gain--up' : 'developer-popular__installs-gain--down'"
									>{{ formatSignedNumber(entry.absolute_growth) }}</span>
									<span class="developer-popular__installs-total-caption">of {{ formatNumber(entry.total_installs) }}</span>
								</template>
							</div>
						</td>
						<td class="developer-popular__cell developer-popular__cell--percent">
							<span class="developer-popular__percent-value">{{ formatSignedPercent(entry.pct_growth) }}</span>
						</td>
						<td class="developer-popular__cell developer-popular__cell--action">
							<Link :href="show.url(entry.slug)" class="developer-popular__profile-link">Profile</Link>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.developer-popular {
	@apply mx-auto flex w-full max-w-5xl flex-col gap-3 px-4 pt-2 sm:gap-4 sm:pt-4;
}

.developer-popular__periods {
	@apply flex flex-shrink-0 flex-wrap gap-1.5 sm:gap-2;
}

.developer-popular__period-button {
	@apply rounded-full px-3 py-1 text-sm font-medium transition-colors duration-100 sm:px-4;
}

.developer-popular__period-button--active {
	background: #c54704;
	border: 1px solid #c54704;
	color: #fff;
}

.developer-popular__period-button--inactive {
	@apply bg-neutral-800 text-gray-400;
	border: 1px solid #333;
}

.developer-popular__period-button--inactive:hover {
	background: #3a2010;
	color: #ff6c21;
	border-color: rgba(255, 108, 33, 0.3);
}

.developer-popular__empty {
	@apply rounded-lg border border-neutral-700 bg-neutral-900 p-10 text-center text-gray-400;
}

.developer-popular__wrapper {
	position: relative;
	@apply -mx-4 overflow-x-auto border-y border-neutral-700 sm:mx-0 sm:rounded-xl sm:border;
	scrollbar-width: thin;
	scrollbar-color: #c54704 #1a1a1a;
}

.developer-popular__wrapper::-webkit-scrollbar {
	height: 6px;
}

.developer-popular__wrapper::-webkit-scrollbar-track {
	background: #1a1a1a;
}

.developer-popular__wrapper::-webkit-scrollbar-thumb {
	background-color: #c54704;
	border-radius: 4px;
}

.developer-popular__table {
	@apply w-full text-left text-sm;
}

.developer-popular__head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.developer-popular__head-cell {
	@apply px-2 py-2 text-xs font-medium uppercase tracking-wider text-gray-400 sm:px-4 sm:py-3;
	white-space: nowrap;
}

.developer-popular__head-cell--rank {
	@apply w-8 text-right sm:w-12;
	padding-right: 0;
}

.developer-popular__head-cell--numeric {
	@apply text-right;
	width: 1%;
}

.developer-popular__row {
	@apply transition-colors duration-75;
	border-bottom: 1px solid #1e1e1e;
}

.developer-popular__row--even {
	@apply bg-neutral-900;
}

.developer-popular__row--odd {
	background: #222222;
}

.developer-popular__row:hover {
	background: #3a2010;
}

.developer-popular__cell {
	@apply px-2 py-1.5 text-gray-300 sm:px-4 sm:py-2.5;
}

.developer-popular__cell--rank {
	@apply w-8 text-right text-sm font-medium tabular-nums text-gray-400 sm:w-12;
	padding-right: 0;
}

.developer-popular__cell--numeric {
	@apply text-right font-medium tabular-nums text-gray-200;
	width: 1%;
	white-space: nowrap;
}

.developer-popular__cell--percent {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.developer-popular__cell--action {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.developer-popular__name {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.developer-popular__installs {
	@apply flex flex-col items-end gap-0 sm:flex-row sm:items-baseline sm:justify-end sm:gap-1.5;
}

.developer-popular__installs-total {
	@apply text-sm font-bold tabular-nums text-gray-200;
}

.developer-popular__installs-gain {
	@apply text-sm font-bold tabular-nums;
}

.developer-popular__installs-gain--up {
	color: #4ade80;
}

.developer-popular__installs-gain--down {
	@apply text-gray-300;
}

.developer-popular__installs-total-caption {
	@apply text-xs tabular-nums text-gray-400;
}

.developer-popular__percent-value {
	@apply text-sm font-medium tabular-nums text-gray-300;
}

.developer-popular__profile-link {
	@apply rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.developer-popular__profile-link:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.developer-popular__head-cell-label {
	@apply sr-only;
}

@media (width < 40rem) {
	.developer-popular {
		@apply gap-2 px-(--page-edge);
	}

	.developer-popular__empty {
		@apply p-3;
	}

	.developer-popular__periods {
		@apply -mx-(--page-edge) block;
	}

	.developer-popular__period-button {
		@apply relative inline-flex min-w-11 flex-shrink-0 items-center justify-center;
		min-height: 1.875rem;
		margin-block: 0.4375rem;
		border-width: 0;
	}

	.developer-popular__period-button::after {
		@apply absolute;
		content: '';
		inset: -0.4375rem 0;
	}

	.developer-popular__period-button--inactive,
	.developer-popular__period-button--inactive:hover {
		box-shadow: inset 0 0 0 1px #333;
	}

	.developer-popular__period-button--inactive:hover {
		box-shadow: inset 0 0 0 1px rgba(255, 108, 33, 0.3);
	}

	.developer-popular__wrapper {
		@apply -mx-(--page-edge) overflow-visible;
	}

	.developer-popular__head {
		display: none;
	}

	.developer-popular__table,
	.developer-popular__table tbody {
		@apply block;
	}

	.developer-popular__row {
		@apply relative flex min-h-16 flex-wrap items-baseline gap-x-1 py-3 pr-(--page-chevron-room);
		padding-left: calc(var(--page-edge) + 2.5rem);
		border-bottom: 1px solid #2e2e2e;
	}

	.developer-popular__row:last-child {
		border-bottom: 0;
	}

	.developer-popular__row--even,
	.developer-popular__row--odd {
		background: #171717;
	}

	.developer-popular__row:active {
		background: #3a2010;
	}

	.developer-popular__cell {
		@apply block w-auto p-0 text-right text-base leading-6;
	}

	.developer-popular__cell--rank {
		@apply absolute top-3 left-(--page-edge) w-auto min-w-7 text-sm leading-6;
	}

	.developer-popular__cell:nth-child(2) {
		@apply min-w-0 flex-1 pr-2 text-left;
		order: 1;
	}

	.developer-popular__name {
		@apply text-base;
		overflow-wrap: anywhere;
	}

	.developer-popular__name::after {
		@apply absolute inset-0 z-1;
		content: '';
	}

	.developer-popular__name::before {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.developer-popular__name:focus-visible {
		outline: none;
	}

	.developer-popular__name:focus-visible::after {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.developer-popular__cell:nth-child(3) {
		@apply min-w-0 flex-1 text-left text-sm font-normal leading-5 text-gray-400;
		order: 4;
	}

	.developer-popular__cell:nth-child(3)::before {
		content: 'Plugins ';
	}

	.developer-popular__cell--action {
		display: none;
	}

	.developer-popular__row::before,
	.developer-popular__row::after {
		content: '';
		flex-basis: 100%;
		height: 0;
	}

	.developer-popular__row::before {
		order: 3;
	}

	.developer-popular__row::after {
		order: 6;
	}

	.developer-popular__cell:nth-child(4),
	.developer-popular__cell:nth-child(5),
	.developer-popular__installs {
		display: contents;
	}

	.developer-popular__installs-total,
	.developer-popular__installs-gain {
		@apply text-base leading-6;
		order: 2;
	}

	.developer-popular__installs-total-caption {
		@apply text-sm leading-5;
		order: 5;
	}

	.developer-popular__installs-total::before {
		@apply bg-gray-400;
		content: '';
		display: inline-block;
		width: 0.85em;
		height: 0.85em;
		margin-right: 0.3em;
		vertical-align: -0.05em;
		-webkit-mask: var(--icon-downloads) center / contain no-repeat;
		mask: var(--icon-downloads) center / contain no-repeat;
	}

	.developer-popular__percent-value {
		@apply ml-auto text-sm leading-5;
		order: 7;
	}
}
</style>
