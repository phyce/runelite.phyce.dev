<script setup lang="ts">
import { computed } from 'vue';
import { show } from '@/actions/App/Http/Controllers/DeveloperController';
import DeveloperTabs from '@/components/DeveloperTabs.vue';
import SectionHeader from '@/components/SectionHeader.vue';
import SortSheet from '@/components/SortSheet.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { DeveloperIndex, DeveloperSummary } from '@/types';
import { formatDate, formatNumber } from '@/utils/formatting';
import { useListState } from '@/utils/listState';
import { visitTableLink } from '@/utils/tableLinks';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	developers: DeveloperIndex | null;
}>();

type SortField = 'name' | 'plugin_count' | 'total_installs' | 'contributing_since';
type SortDirection = 'asc' | 'desc';

const columns: { field: SortField; label: string; numeric: boolean; title?: string }[] = [
	{ field: 'name', label: 'Developer', numeric: false },
	{ field: 'plugin_count', label: 'Plugins', numeric: true },
	{ field: 'total_installs', label: 'Installs', numeric: true, title: 'Peak installs yesterday' },
	{ field: 'contributing_since', label: 'Contributing since', numeric: true },
];

const { searchInput, sortField, sortDirection } = useListState(
	'developersList',
	{ searchInput: '', sortField: 'total_installs' as SortField, sortDirection: 'desc' as SortDirection },
	{ sortField: columns.map((column) => column.field), sortDirection: ['asc', 'desc'] },
);

function handleSort(field: SortField): void {
	if (sortField.value === field) {
		sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
	} else {
		sortField.value = field;
		sortDirection.value = field === 'name' ? 'asc' : 'desc';
	}
}

const sortOptions: { key: string; label: string }[] = [
	{ key: 'name:asc', label: 'Name, A to Z' },
	{ key: 'name:desc', label: 'Name, Z to A' },
	{ key: 'plugin_count:desc', label: 'Most plugins' },
	{ key: 'plugin_count:asc', label: 'Fewest plugins' },
	{ key: 'total_installs:desc', label: 'Most installs' },
	{ key: 'total_installs:asc', label: 'Fewest installs' },
	{ key: 'contributing_since:desc', label: 'Newest contributors' },
	{ key: 'contributing_since:asc', label: 'Earliest contributors' },
];

const currentSortKey = computed(() => `${sortField.value}:${sortDirection.value}`);

function chooseSort(key: string): void {
	const [field, direction] = key.split(':') as [SortField, SortDirection];
	sortField.value = field;
	sortDirection.value = direction;
}

function sortIndicator(field: SortField): string {
	if (sortField.value !== field) return '↕';
	return sortDirection.value === 'asc' ? '↑' : '↓';
}

function ariaSort(field: SortField): 'ascending' | 'descending' | 'none' {
	if (sortField.value !== field) {
		return 'none';
	}

	return sortDirection.value === 'asc' ? 'ascending' : 'descending';
}

function getValue(developer: DeveloperSummary, field: SortField): string | number {
	switch (field) {
		case 'name': return developer.name.toLowerCase();
		case 'plugin_count': return developer.plugin_count;
		case 'total_installs': return developer.total_installs;
		case 'contributing_since': return developer.contributing_since ? new Date(developer.contributing_since).getTime() : 0;
	}
}

const sortedDevelopers = computed((): DeveloperSummary[] => {
	return [...(props.developers?.developers ?? [])].sort((firstDeveloper, secondDeveloper) => {
		const firstValue = getValue(firstDeveloper, sortField.value);
		const secondValue = getValue(secondDeveloper, sortField.value);
		const direction = sortDirection.value === 'asc' ? 1 : -1;
		if (typeof firstValue === 'number' && typeof secondValue === 'number') {
			return (firstValue - secondValue) * direction;
		}
		return String(firstValue).localeCompare(String(secondValue)) * direction;
	});
});

const positionBySlug = computed((): Map<string, number> => {
	return new Map(sortedDevelopers.value.map((developer, index) => [developer.slug, index + 1]));
});

const visibleDevelopers = computed((): DeveloperSummary[] => {
	const query = searchInput.value.trim().toLowerCase();
	if (!query) {
		return sortedDevelopers.value;
	}
	return sortedDevelopers.value.filter(
		(developer) => developer.name.toLowerCase().includes(query) || developer.slug.includes(query),
	);
});

</script>

<template>
	<div class="developers">
		<SectionHeader title="All Developers" subtitle="Developer index, ranked by total install count.">
			<template #tabs>
				<DeveloperTabs />
			</template>
		</SectionHeader>

		<div class="developers__controls">
			<input
				v-model="searchInput"
				class="developers__search"
				type="text"
				placeholder="Search developers by name…"
				autocomplete="off"
				spellcheck="false"
				aria-label="Search developers by name"
			/>
			<span class="developers__count">
				{{ formatNumber(visibleDevelopers.length) }}
				{{ visibleDevelopers.length === 1 ? 'developer' : 'developers' }}
			</span>
			<SortSheet :options="sortOptions" :current="currentSortKey" @choose="chooseSort" />
		</div>

		<div v-if="!visibleDevelopers.length" class="developers__empty">
			<p v-if="searchInput.trim()">No developers match “{{ searchInput }}”.</p>
			<p v-else>Developer data is not yet available. Check back soon.</p>
		</div>

		<div v-else class="developers__wrapper" scroll-region>
			<table class="developers__table">
				<thead class="developers__head">
					<tr>
						<th scope="col" class="developers__head-cell developers__head-cell--rank" title="Position in the full list">#</th>
						<th
							v-for="column in columns"
							:key="column.field"
							scope="col"
							class="developers__head-cell developers__head-cell--sortable"
							:class="{ 'developers__head-cell--numeric': column.numeric }"
							:title="column.title"
							:aria-sort="ariaSort(column.field)"
						>
							<button type="button" class="developers__sort-button" @click="handleSort(column.field)">
								{{ column.label }}
								<span :class="sortField === column.field ? 'developers__sort--active' : 'developers__sort--inactive'" aria-hidden="true">{{ sortIndicator(column.field) }}</span>
							</button>
						</th>
						<th scope="col" class="developers__head-cell"><span class="developers__head-cell-label">Profile</span></th>
					</tr>
				</thead>
				<tbody @click="visitTableLink">
					<tr
						v-for="(developer, index) in visibleDevelopers"
						:key="developer.slug"
						class="developers__row"
						:class="index % 2 === 0 ? 'developers__row--even' : 'developers__row--odd'"
					>
						<td class="developers__cell developers__cell--rank">{{ positionBySlug.get(developer.slug) }}</td>
						<td class="developers__cell">
							<a :href="show.url(developer.slug)" class="developers__name">{{ developer.name }}</a>
						</td>
						<td class="developers__cell developers__cell--numeric">{{ formatNumber(developer.plugin_count) }}</td>
						<td class="developers__cell developers__cell--numeric developers__cell--installs" title="Peak installs yesterday">
							{{ formatNumber(developer.total_installs) }}
						</td>
						<td class="developers__cell developers__cell--date" :class="{ 'developers__cell--missing': !developer.contributing_since }">
							{{ developer.contributing_since ? formatDate(developer.contributing_since) : '—' }}
						</td>
						<td class="developers__cell developers__cell--action">
							<a :href="show.url(developer.slug)" class="developers__profile-link">Profile</a>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.developers {
	@apply mx-auto flex w-full max-w-5xl flex-col gap-3 px-4 pt-2 sm:gap-4 sm:pt-4;
}

.developers__controls {
	@apply flex items-center gap-3;
}

.developers__search {
	@apply w-full max-w-sm rounded-md border border-neutral-600/70 bg-neutral-800 px-3 py-2 text-sm text-white placeholder:text-neutral-500 focus:border-orange-600/70 focus:outline-none focus:ring-1 focus:ring-orange-600/50;
}

.developers__count {
	@apply flex-shrink-0 text-xs tabular-nums text-gray-400;
}

.developers__empty {
	@apply rounded-lg border border-neutral-700 bg-neutral-900 p-10 text-center text-gray-400;
}

.developers__wrapper {
	position: relative;
	@apply -mx-4 overflow-x-auto border-y border-neutral-700 sm:mx-0 sm:rounded-xl sm:border;
	scrollbar-width: thin;
	scrollbar-color: #c54704 #1a1a1a;
}

.developers__wrapper::-webkit-scrollbar {
	height: 6px;
}

.developers__wrapper::-webkit-scrollbar-track {
	background: #1a1a1a;
}

.developers__wrapper::-webkit-scrollbar-thumb {
	background-color: #c54704;
	border-radius: 4px;
}

.developers__table {
	@apply w-full text-left text-sm;
}

.developers__head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.developers__head-cell {
	@apply px-2 py-2 text-xs font-medium uppercase tracking-wider text-gray-400 sm:px-4 sm:py-3;
	white-space: nowrap;
}

.developers__head-cell--rank {
	@apply w-8 text-right sm:w-12;
	padding-right: 0;
}

.developers__head-cell--numeric {
	@apply text-right;
	width: 1%;
}

.developers__head-cell--sortable {
	@apply relative cursor-pointer select-none;
}

.developers__sort-button {
	text-transform: inherit;
	text-align: inherit;
	cursor: inherit;
}

.developers__sort-button::after {
	@apply absolute inset-0;
	content: '';
}

.developers__sort-button:focus-visible {
	outline: none;
}

.developers__sort-button:focus-visible::after {
	outline: 2px solid #ff6c21;
	outline-offset: -2px;
}

.developers__head-cell--sortable:hover {
	color: #ff6c21;
}

.developers__sort--active {
	color: #ff6c21;
}

.developers__sort--inactive {
	@apply text-gray-700;
}

.developers__row {
	@apply transition-colors duration-75;
	border-bottom: 1px solid #1e1e1e;
}

.developers__row--even {
	@apply bg-neutral-900;
}

.developers__row--odd {
	background: #222222;
}

.developers__row:hover {
	background: #3a2010;
}

.developers__cell {
	@apply px-2 py-1.5 text-gray-300 sm:px-4 sm:py-2.5;
}

.developers__cell--rank {
	@apply w-8 text-right text-sm font-medium tabular-nums text-gray-400 sm:w-12;
	padding-right: 0;
}

.developers__cell--numeric {
	@apply text-right tabular-nums;
	width: 1%;
	white-space: nowrap;
}

.developers__cell--date {
	@apply text-right text-gray-400;
	width: 1%;
	white-space: nowrap;
}

.developers__cell--action {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.developers__cell--installs {
	@apply font-bold text-gray-200;
}

.developers__name {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.developers__profile-link {
	@apply rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.developers__profile-link:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.developers__head-cell-label {
	@apply sr-only;
}

@media (width < 40rem) {
	.developers {
		@apply gap-2 px-(--page-edge);
	}

	.developers__empty {
		@apply p-3;
	}

	.developers__controls {
		@apply flex-wrap gap-y-2;
	}

	.developers__search {
		@apply min-h-11 max-w-none basis-full text-base;
	}

	.developers__count {
		@apply flex-1 text-sm;
	}

	.developers__wrapper {
		@apply -mx-(--page-edge) overflow-visible;
	}

	.developers__head {
		display: none;
	}

	.developers__table,
	.developers__table tbody {
		@apply block;
	}

	.developers__row {
		@apply relative flex min-h-16 flex-wrap items-baseline gap-x-1 py-3 pr-(--page-chevron-room);
		padding-left: calc(var(--page-edge) + 3rem);
		border-bottom: 1px solid #2e2e2e;
	}

	.developers__row:last-child {
		border-bottom: 0;
	}

	.developers__row--even,
	.developers__row--odd {
		background: #171717;
	}

	.developers__row:active {
		background: #3a2010;
	}

	.developers__cell {
		@apply block w-auto p-0 text-right text-base leading-6;
	}

	.developers__cell--rank {
		@apply absolute top-3 left-(--page-edge) w-auto min-w-9 text-sm leading-6;
	}

	.developers__cell:nth-child(2) {
		@apply min-w-0 flex-1 pr-2 text-left;
		order: 1;
	}

	.developers__name {
		@apply text-base;
		overflow-wrap: anywhere;
	}

	.developers__name::after {
		@apply absolute inset-0 z-1;
		content: '';
	}

	.developers__name::before {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.developers__name:focus-visible {
		outline: none;
	}

	.developers__name:focus-visible::after {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.developers__cell:nth-child(3) {
		@apply mr-2 flex-none text-left text-sm font-normal leading-5 text-gray-400;
		order: 4;
	}

	.developers__cell:nth-child(3)::before {
		content: 'Plugins ';
	}

	.developers__cell--action {
		display: none;
	}

	.developers__row::before {
		content: '';
		flex-basis: 100%;
		height: 0;
		order: 3;
	}

	.developers__cell--installs {
		order: 2;
	}

	.developers__cell--installs::before {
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

	.developers__cell--date {
		@apply min-w-0 text-left text-sm leading-5 whitespace-normal text-gray-400;
		flex: 0 1 auto;
		order: 5;
	}

	.developers__cell--date::before {
		content: 'Since ';
	}

	.developers__cell--missing {
		display: none;
	}
}
</style>
