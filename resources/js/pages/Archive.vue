<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index as archiveIndex } from '@/actions/App/Http/Controllers/ArchiveController';
import { show } from '@/actions/App/Http/Controllers/PluginController';
import ReasonsSheet from '@/components/ReasonsSheet.vue';
import SortSheet from '@/components/SortSheet.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { ArchiveEntry, ArchiveFilter } from '@/types';
import { ALL_REASONS, GROUP_SEPARATOR, matchesReasons, sameReasons } from '@/utils/archiveReasons';
import { formatNumber, formatRemovalDate } from '@/utils/formatting';
import { useListState } from '@/utils/listState';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	removedPlugins: ArchiveEntry[];
	filters: ArchiveFilter[];
	groups: string[];
}>();

type SortField = 'display' | 'author' | 'reason' | 'removed_on' | 'listed_days' | 'all_time_high';
type SortDirection = 'asc' | 'desc';

const columns: { field: SortField; label: string; modifier: string; numeric: boolean; text: boolean }[] = [
	{ field: 'display', label: 'Plugin', modifier: 'plugin', numeric: false, text: true },
	{ field: 'author', label: 'Author', modifier: 'author', numeric: false, text: true },
	{ field: 'reason', label: 'Reason', modifier: 'reason', numeric: false, text: true },
	{ field: 'removed_on', label: 'Removed', modifier: 'removed', numeric: false, text: false },
	{ field: 'listed_days', label: 'Listed for', modifier: 'listed', numeric: false, text: false },
	{ field: 'all_time_high', label: 'Peak installs', modifier: 'peak', numeric: true, text: false },
];

const { sortField, sortDirection } = useListState(
	'archiveList',
	{ sortField: 'removed_on' as SortField, sortDirection: 'desc' as SortDirection },
	{ sortField: columns.map((column) => column.field), sortDirection: ['asc', 'desc'] },
);

function handleSort(field: SortField): void {
	if (sortField.value === field) {
		sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
		return;
	}
	sortField.value = field;
	sortDirection.value = columns.find((column) => column.field === field)?.text ? 'asc' : 'desc';
}

const sortOptions: { key: string; label: string }[] = [
	{ key: 'display:asc', label: 'Name, A to Z' },
	{ key: 'display:desc', label: 'Name, Z to A' },
	{ key: 'author:asc', label: 'Author, A to Z' },
	{ key: 'author:desc', label: 'Author, Z to A' },
	{ key: 'reason:asc', label: 'Reason, A to Z' },
	{ key: 'reason:desc', label: 'Reason, Z to A' },
	{ key: 'removed_on:desc', label: 'Recently removed' },
	{ key: 'removed_on:asc', label: 'Removed longest ago' },
	{ key: 'listed_days:desc', label: 'Listed longest' },
	{ key: 'listed_days:asc', label: 'Listed shortest' },
	{ key: 'all_time_high:desc', label: 'Highest peak' },
	{ key: 'all_time_high:asc', label: 'Lowest peak' },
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
	if (sortField.value !== field) return 'none';
	return sortDirection.value === 'asc' ? 'ascending' : 'descending';
}

function sortValue(entry: ArchiveEntry, field: SortField): string | number | null {
	if (field === 'removed_on') {
		const time = entry.removed_on ? Date.parse(entry.removed_on) : Number.NaN;
		return Number.isNaN(time) ? null : time;
	}
	const value = entry[field];
	return value === '' || value === undefined ? null : value;
}

function compareNames(firstEntry: ArchiveEntry, secondEntry: ArchiveEntry): number {
	if (firstEntry.name === secondEntry.name) return 0;
	return firstEntry.name < secondEntry.name ? -1 : 1;
}

function compareEntries(firstEntry: ArchiveEntry, secondEntry: ArchiveEntry): number {
	const firstValue = sortValue(firstEntry, sortField.value);
	const secondValue = sortValue(secondEntry, sortField.value);

	if (firstValue === null || secondValue === null) {
		if (firstValue === secondValue) return compareNames(firstEntry, secondEntry);
		return firstValue === null ? 1 : -1;
	}

	const order =
		typeof firstValue === 'number' && typeof secondValue === 'number'
			? firstValue - secondValue
			: String(firstValue).localeCompare(String(secondValue), 'en', { sensitivity: 'base' });

	if (order === 0) return compareNames(firstEntry, secondEntry);
	return sortDirection.value === 'asc' ? order : -order;
}

const visiblePlugins = computed((): ArchiveEntry[] => {
	const filtered = props.groups.length === 0 ? props.removedPlugins : props.removedPlugins.filter((entry) => matchesReasons(entry, props.groups));
	return [...filtered].sort(compareEntries);
});

const summary = computed((): string => {
	const count = props.removedPlugins.length;
	return count === 1
		? '1 plugin has been removed from the RuneLite Plugin Hub.'
		: `${formatNumber(count)} plugins have been removed from the RuneLite Plugin Hub.`;
});

function isLit(key: string): boolean {
	return props.groups.length === 0 ? key === ALL_REASONS : props.groups.includes(key);
}

function groupsUrl(groups: string[]): string {
	return groups.length === 0 ? archiveIndex.url() : archiveIndex.url({ query: { group: groups.join(GROUP_SEPARATOR) } });
}

function applyGroups(groups: string[]): void {
	if (sameReasons(groups, props.groups)) return;
	router.replace({
		url: groupsUrl(groups),
		props: (current) => ({ ...current, groups }),
		preserveState: true,
		preserveScroll: true,
	});
}

function selectGroup(key: string): void {
	applyGroups(key === ALL_REASONS ? [] : [key]);
}
</script>

<template>
	<div class="archive">
		<div class="archive__header">
			<h1 class="archive__title">Removed Plugins</h1>
			<p v-if="removedPlugins.length" class="archive__summary">{{ summary }}</p>
		</div>

		<div v-if="removedPlugins.length" class="archive__filters" role="group" aria-label="Filter by removal reason">
			<button
				v-for="filter in filters"
				:key="filter.key"
				type="button"
				class="archive__filter"
				:class="isLit(filter.key) ? 'archive__filter--active' : 'archive__filter--inactive'"
				:aria-pressed="isLit(filter.key)"
				:title="filter.label"
				@click="selectGroup(filter.key)"
			>
				<span class="archive__filter-label">{{ filter.label }}</span>
				<span class="archive__filter-count">{{ formatNumber(filter.count) }}</span>
			</button>
		</div>

		<div v-if="removedPlugins.length" class="archive__bar">
			<ReasonsSheet :filters="filters" :selected="groups" :shown="visiblePlugins.length" @change="applyGroups" />
			<div class="archive__sorting">
				<p class="archive__shown">{{ formatNumber(visiblePlugins.length) }} {{ visiblePlugins.length === 1 ? 'plugin' : 'plugins' }}</p>
				<div class="archive__sort">
					<SortSheet :options="sortOptions" :current="currentSortKey" @choose="chooseSort" />
				</div>
			</div>
		</div>

		<div v-if="!removedPlugins.length" class="archive__empty">
			<p>The archive is empty right now. Check back soon.</p>
		</div>

		<div v-else class="archive__wrapper" scroll-region>
			<table class="archive__table">
				<colgroup>
					<col v-for="column in columns" :key="column.field" :class="`archive__column archive__column--${column.modifier}`" />
				</colgroup>
				<thead class="archive__head">
					<tr>
						<th
							v-for="column in columns"
							:key="column.field"
							scope="col"
							class="archive__head-cell archive__head-cell--sortable"
							:class="{ 'archive__head-cell--numeric': column.numeric }"
							:aria-sort="ariaSort(column.field)"
						>
							<button type="button" class="archive__sort-button" @click="handleSort(column.field)">
								{{ column.label }}
								<span :class="sortField === column.field ? 'archive__sort--active' : 'archive__sort--inactive'" aria-hidden="true">{{ sortIndicator(column.field) }}</span>
							</button>
						</th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="(entry, index) in visiblePlugins"
						:key="entry.name"
						class="archive__row"
						:class="index % 2 === 0 ? 'archive__row--even' : 'archive__row--odd'"
					>
						<td class="archive__cell archive__cell--plugin">
							<div class="archive__plugin">
								<span class="archive__plugin-line">
									<Link :href="show.url(entry.name)" class="archive__plugin-name">{{ entry.display }}</Link>
									<Link v-if="entry.story" :href="show.url(entry.name)" class="archive__story" :title="entry.story">Story</Link>
								</span>
								<span v-if="entry.story" class="archive__story-summary">{{ entry.story }}</span>
							</div>
						</td>
						<td class="archive__cell archive__cell--author" :class="{ 'archive__cell--missing': !entry.author }">{{ entry.author ?? '—' }}</td>
						<td class="archive__cell archive__cell--reason">{{ entry.reason }}</td>
						<td class="archive__cell archive__cell--nowrap" :class="{ 'archive__cell--missing': !entry.removed_on }">{{ entry.removed_on ? formatRemovalDate(entry.removed_on) : 'Unknown' }}</td>
						<td class="archive__cell archive__cell--nowrap" :class="{ 'archive__cell--missing': !entry.listed_for }">{{ entry.listed_for ?? '—' }}</td>
						<td class="archive__cell archive__cell--numeric" :class="{ 'archive__cell--missing': entry.all_time_high === null }">{{ entry.all_time_high === null ? '—' : formatNumber(entry.all_time_high) }}</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.archive {
	@apply mx-auto flex w-full max-w-6xl flex-col gap-3 px-4 pt-2 pb-6 sm:gap-4 sm:pt-4;
}

.archive__header {
	@apply flex flex-col gap-0.5;
}

.archive__title {
	@apply text-xl font-bold tracking-tight text-orange-500 sm:text-2xl;
}

.archive__summary {
	@apply text-sm text-gray-400;
}

.archive__filters {
	@apply flex flex-wrap gap-1.5 sm:gap-2;
}

.archive__filter {
	@apply inline-flex min-w-0 items-center gap-1.5 rounded-full px-3 py-1 text-sm font-medium transition-colors duration-100;
	max-width: min(16rem, 100%);
}

.archive__filter-label {
	@apply min-w-0 truncate;
}

.archive__filter--active {
	background: #c54704;
	border: 1px solid #c54704;
	color: #fff;
}

.archive__filter--inactive {
	@apply bg-neutral-800 text-gray-400;
	border: 1px solid #333;
}

.archive__filter--inactive:hover {
	background: #3a2010;
	color: #ff6c21;
	border-color: rgba(255, 108, 33, 0.3);
}

.archive__filter-count {
	@apply shrink-0 text-xs tabular-nums opacity-75;
}

.archive__empty {
	@apply rounded-lg border border-neutral-700 bg-neutral-900 p-10 text-center text-gray-400;
}

.archive__wrapper {
	position: relative;
	@apply -mx-4 overflow-x-auto border-y border-neutral-700 sm:mx-0 sm:rounded-xl sm:border;
	scrollbar-width: thin;
	scrollbar-color: #c54704 #1a1a1a;
}

.archive__wrapper::-webkit-scrollbar {
	height: 6px;
}

.archive__wrapper::-webkit-scrollbar-track {
	background: #1a1a1a;
}

.archive__wrapper::-webkit-scrollbar-thumb {
	background-color: #c54704;
	border-radius: 4px;
}

.archive__table {
	@apply w-full text-left text-sm;
	table-layout: fixed;
	min-width: 58rem;
}

.archive__column--plugin {
	width: 17%;
}

.archive__column--author {
	width: 15%;
}

.archive__column--removed {
	width: 11rem;
}

.archive__column--listed {
	width: 10.5rem;
}

.archive__column--peak {
	width: 9rem;
}

.archive__head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.archive__head-cell {
	@apply px-2 py-2 text-xs font-medium uppercase tracking-wider text-gray-400 sm:px-4 sm:py-3;
	white-space: nowrap;
}

.archive__head-cell--sortable {
	@apply relative cursor-pointer select-none;
}

.archive__sort-button {
	text-transform: inherit;
	text-align: inherit;
	cursor: inherit;
}

.archive__sort-button::after {
	@apply absolute inset-0;
	content: '';
}

.archive__sort-button:focus-visible {
	outline: none;
}

.archive__sort-button:focus-visible::after {
	outline: 2px solid #ff6c21;
	outline-offset: -2px;
}

.archive__head-cell--sortable:hover {
	color: #ff6c21;
}

.archive__head-cell--numeric {
	@apply text-right;
}

.archive__sort--active {
	color: #ff6c21;
}

.archive__sort--inactive {
	@apply text-gray-700;
}

.archive__row {
	@apply transition-colors duration-75;
	border-bottom: 1px solid #1e1e1e;
}

.archive__row--even {
	@apply bg-neutral-900;
}

.archive__row--odd {
	background: #222222;
}

.archive__row:hover {
	background: #3a2010;
}

.archive__cell {
	@apply px-2 py-1.5 align-top text-gray-300 sm:px-4 sm:py-2.5;
}

.archive__cell--author {
	@apply text-gray-400;
	overflow-wrap: anywhere;
}

.archive__cell--reason {
	@apply text-gray-300;
	overflow-wrap: anywhere;
}

.archive__cell--nowrap {
	@apply text-gray-400;
	white-space: nowrap;
}

.archive__cell--numeric {
	@apply text-right tabular-nums font-medium text-gray-200;
	white-space: nowrap;
}

.archive__plugin {
	@apply flex min-w-0 flex-col gap-0.5;
}

.archive__plugin-line {
	@apply flex flex-wrap items-center gap-x-2 gap-y-0.5;
}

.archive__plugin-name {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
	overflow-wrap: anywhere;
}

.archive__story {
	@apply rounded-full px-2 py-0.5 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.18);
	border: 1px solid rgba(255, 108, 33, 0.3);
	color: #fb923c;
}

.archive__story:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.archive__story-summary {
	@apply text-xs text-gray-400;
	overflow-wrap: anywhere;
}
.archive__bar {
	display: none;
}

@media (width < 40rem) {
	.archive {
		@apply gap-2 px-(--page-edge) pb-0;
	}

	.archive__empty {
		@apply p-3;
	}

	.archive__filters {
		display: none;
	}

	.archive__bar {
		@apply flex flex-col gap-2;
	}

	.archive__sorting {
		@apply flex items-center justify-between gap-3;
	}

	.archive__shown {
		@apply flex-none text-sm whitespace-nowrap text-gray-400 tabular-nums;
	}

	.archive__sort {
		@apply min-w-0;
	}

	.archive__wrapper {
		@apply -mx-(--page-edge) overflow-visible;
	}

	.archive__table {
		@apply block;
		min-width: 0;
	}

	.archive__table colgroup,
	.archive__head {
		display: none;
	}

	.archive__table tbody {
		@apply block;
	}

	.archive__row {
		@apply relative flex min-h-16 flex-wrap items-baseline gap-x-3 gap-y-0.5 py-3 pr-(--page-chevron-room) pl-(--page-edge);
		border-bottom: 1px solid #2e2e2e;
	}

	.archive__row:last-child {
		border-bottom: 0;
	}

	.archive__row--even,
	.archive__row--odd {
		background: #171717;
	}

	.archive__row:active {
		background: #3a2010;
	}

	.archive__cell {
		@apply block p-0 text-sm leading-5 whitespace-normal text-gray-400;
	}

	.archive__cell--plugin {
		@apply min-w-0 flex-1;
		order: 1;
	}

	.archive__plugin-name {
		@apply text-base;
	}

	.archive__plugin-name::after {
		@apply absolute inset-0 z-1;
		content: '';
	}

	.archive__plugin-name::before {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.archive__plugin-name:focus-visible {
		outline: none;
	}

	.archive__plugin-name:focus-visible::after {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.archive__story-summary {
		@apply text-sm;
	}

	.archive__cell--numeric {
		@apply flex-none text-base leading-6 whitespace-nowrap;
		order: 2;
	}

	.archive__cell--numeric::before {
		@apply text-sm font-normal text-gray-400;
		content: 'peak ';
	}

	.archive__cell--reason {
		@apply min-w-0 basis-full text-gray-300;
		order: 3;
	}

	.archive__cell--author {
		@apply min-w-0;
		order: 4;
	}

	.archive__cell--author::before {
		content: 'by ';
	}

	.archive__cell--reason + .archive__cell--nowrap {
		order: 5;
	}

	.archive__cell--reason + .archive__cell--nowrap::before {
		content: 'Removed ';
	}

	.archive__cell--nowrap + .archive__cell--nowrap {
		order: 6;
	}

	.archive__cell--nowrap + .archive__cell--nowrap::before {
		content: 'Listed for ';
	}

	.archive__cell--missing {
		display: none;
	}
}
</style>
