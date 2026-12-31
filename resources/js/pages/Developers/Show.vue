<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show as pluginShow } from '@/actions/App/Http/Controllers/PluginController';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Developer, DeveloperInactivePlugin, DeveloperPluginEntry, Plugin } from '@/types';
import { formatDate, formatNumber, formatPluginAllTimeHigh, formatPluginInstalls, formatRemovalDate, isNewAllTimeHigh, isNewPlugin } from '@/utils/formatting';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	developer: Developer;
	inactivePlugins: DeveloperInactivePlugin[];
}>();

const page = usePage();

const sortedPlugins = computed((): DeveloperPluginEntry[] => {
	return [...(props.developer.plugins ?? [])].sort(
		(firstEntry, secondEntry) => secondEntry.plugin.current_installs - firstEntry.plugin.current_installs,
	);
});

const lastUpdatedPlugin = computed((): Plugin | null => {
	const entries = props.developer.plugins ?? [];
	if (!entries.length) {
		return null;
	}
	return entries.reduce(
		(latest, entry) => (new Date(entry.plugin.updated_on) > new Date(latest.updated_on) ? entry.plugin : latest),
		entries[0].plugin,
	);
});

function formatDateOrDash(value: string | null): string {
	return value ? formatDate(value) : '—';
}

function daysAgoLabel(days: number): string {
	if (days <= 0) {
		return 'today';
	}
	if (days === 1) {
		return 'yesterday';
	}
	return `${formatNumber(days)} days ago`;
}

function coauthorLabel(entry: DeveloperPluginEntry): string | null {
	if (!entry.coauthors?.length) {
		return null;
	}
	return `with ${entry.coauthors.join(', ')}`;
}

function inactiveStatus(entry: DeveloperInactivePlugin): string {
	if (entry.state === 'unavailable') {
		return 'Unavailable';
	}
	const day = entry.removed_on ? formatRemovalDate(entry.removed_on) : '';
	return day ? `Removed ${day}` : 'Removed, date unknown';
}
</script>

<template>
	<div class="developer-profile">
		<section class="developer-profile__hero">
			<div class="developer-profile__hero-top">
				<div class="developer-profile__identity">
					<h1 class="developer-profile__name">{{ developer.name }}</h1>
					<p v-if="developer.aliases?.length" class="developer-profile__aliases">
						also listed as {{ developer.aliases.join(', ') }}
					</p>
				</div>

				<div class="developer-profile__ranks">
					<div class="developer-profile__rank">
						<span class="developer-profile__rank-value">#{{ developer.ranks.installs }}</span>
						<span class="developer-profile__rank-label">by installs</span>
					</div>
				</div>
			</div>

			<div class="developer-profile__figures">
				<div class="developer-profile__figure" title="Peak installs yesterday across their plugins">
					<span class="developer-profile__figure-label">Installs</span>
					<span class="developer-profile__figure-value">{{ formatNumber(developer.total_installs) }}</span>
				</div>
				<div class="developer-profile__figure" title="Highest count of active installs their plugins ever had, combined">
					<span class="developer-profile__figure-label">All-time high total</span>
					<span class="developer-profile__figure-value developer-profile__figure-value--peak">
						{{ formatNumber(developer.peak_installs) }}
					</span>
				</div>
			</div>

			<div class="developer-profile__facts">
				<div class="developer-profile__fact">
					<span class="developer-profile__fact-label" title="This developer started contributing on this date">Contributing since</span>
					<span class="developer-profile__fact-value">{{ formatDateOrDash(developer.contributing_since) }}</span>
				</div>
				<div class="developer-profile__fact">
					<span class="developer-profile__fact-label">Last update</span>
					<span class="developer-profile__fact-value">
						{{ developer.last_updated ? daysAgoLabel(developer.days_since_update) : '—' }}
					</span>
					<span v-if="lastUpdatedPlugin" class="developer-profile__fact-note">
						<Link :href="pluginShow.url(lastUpdatedPlugin.name)" class="developer-profile__fact-link">
							{{ lastUpdatedPlugin.display || lastUpdatedPlugin.name }}
						</Link>
						· {{ formatDate(lastUpdatedPlugin.updated_on) }}
					</span>
				</div>
			</div>
		</section>

		<!-- Plugins -->
		<section v-if="sortedPlugins.length" class="developer-profile__card">
			<h2 class="developer-profile__card-title">
				Plugins
				<span class="developer-profile__card-count">{{ formatNumber(sortedPlugins.length) }}</span>
			</h2>
			<div class="developer-profile__table-wrapper" scroll-region>
				<table class="developer-profile__table">
					<thead class="developer-profile__table-head">
						<tr>
							<th scope="col" class="developer-profile__head-cell">Plugin</th>
							<th scope="col" class="developer-profile__head-cell developer-profile__head-cell--numeric">Installs</th>
							<th scope="col" class="developer-profile__head-cell developer-profile__head-cell--numeric">All-time high</th>
							<th scope="col" class="developer-profile__head-cell developer-profile__head-cell--numeric">Since</th>
							<th scope="col" class="developer-profile__head-cell developer-profile__head-cell--numeric">Updated</th>
							<th scope="col" class="developer-profile__head-cell"></th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="(entry, index) in sortedPlugins"
							:key="entry.plugin.id"
							class="developer-profile__row"
							:class="index % 2 === 0 ? 'developer-profile__row--even' : 'developer-profile__row--odd'"
						>
							<td class="developer-profile__cell">
								<div class="developer-profile__plugin">
									<Link :href="pluginShow.url(entry.plugin.name)" class="developer-profile__plugin-name">
										{{ entry.plugin.display || entry.plugin.name }}
									</Link>
									<span v-if="coauthorLabel(entry)" class="developer-profile__plugin-coauthors">
										{{ coauthorLabel(entry) }}
									</span>
								</div>
							</td>
							<td
								class="developer-profile__cell developer-profile__cell--numeric"
								:class="{ 'developer-profile__cell--new': isNewPlugin(entry.plugin, page.props.serverTime) }"
							>
								{{ formatPluginInstalls(entry.plugin, page.props.serverTime) }}
							</td>
							<td
								class="developer-profile__cell developer-profile__cell--numeric developer-profile__cell--muted"
								:class="{ 'developer-profile__cell--new': isNewAllTimeHigh(entry.plugin, page.props.serverTime) }"
							>
								{{ formatPluginAllTimeHigh(entry.plugin, page.props.serverTime) }}
							</td>
							<td class="developer-profile__cell developer-profile__cell--numeric developer-profile__cell--muted" :class="{ 'developer-profile__cell--missing': !entry.contributing_since }">
								{{ formatDateOrDash(entry.contributing_since) }}
							</td>
							<td class="developer-profile__cell developer-profile__cell--numeric developer-profile__cell--muted">
								{{ formatDate(entry.plugin.updated_on) }}
							</td>
							<td class="developer-profile__cell developer-profile__cell--action">
								<Link :href="pluginShow.url(entry.plugin.name)" class="developer-profile__link-button">Stats</Link>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</section>

		<section v-if="inactivePlugins.length" class="developer-profile__card">
			<h2 class="developer-profile__card-title">
				No longer available
				<span class="developer-profile__card-count">{{ formatNumber(inactivePlugins.length) }}</span>
			</h2>
			<div class="developer-profile__table-wrapper" scroll-region>
				<table class="developer-profile__table developer-profile__table--inactive">
					<thead class="developer-profile__table-head">
						<tr>
							<th scope="col" class="developer-profile__head-cell">Plugin</th>
							<th scope="col" class="developer-profile__head-cell">Status</th>
							<th scope="col" class="developer-profile__head-cell">Reason</th>
							<th scope="col" class="developer-profile__head-cell developer-profile__head-cell--numeric">All-time high</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="(entry, index) in inactivePlugins"
							:key="entry.name"
							class="developer-profile__row"
							:class="index % 2 === 0 ? 'developer-profile__row--even' : 'developer-profile__row--odd'"
						>
							<td class="developer-profile__cell">
								<div class="developer-profile__plugin">
									<Link :href="pluginShow.url(entry.name)" class="developer-profile__plugin-name">
										{{ entry.display }}
									</Link>
								</div>
							</td>
							<td class="developer-profile__cell developer-profile__cell--status">
								{{ inactiveStatus(entry) }}
							</td>
							<td
								class="developer-profile__cell developer-profile__cell--reason"
								:class="{ 'developer-profile__cell--muted developer-profile__cell--missing': !entry.reason }"
							>
								{{ entry.reason || '—' }}
							</td>
							<td class="developer-profile__cell developer-profile__cell--numeric developer-profile__cell--muted developer-profile__cell--peak">
								{{ entry.all_time_high === null ? '—' : formatNumber(entry.all_time_high) }}
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</section>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.developer-profile {
	@apply mx-auto flex w-full max-w-5xl flex-col gap-3 px-4 py-3 sm:gap-4 sm:py-4;
}

.developer-profile__hero {
	@apply -mx-4 flex flex-col gap-4 border-y border-neutral-700 p-4 sm:mx-0 sm:gap-5 sm:rounded-xl sm:border sm:p-6;
	background: #141414;
}

.developer-profile__hero-top {
	@apply flex items-start justify-between gap-4;
}

.developer-profile__identity {
	@apply flex min-w-0 flex-col gap-0.5;
}

.developer-profile__name {
	@apply truncate text-2xl font-bold tracking-tight text-orange-500 sm:text-3xl;
}

.developer-profile__aliases {
	@apply text-xs text-gray-400;
}

.developer-profile__figures {
	@apply flex flex-wrap items-end gap-x-8 gap-y-3 sm:gap-x-12;
}

.developer-profile__figure {
	@apply flex min-w-0 flex-col gap-0.5;
}

.developer-profile__figure-label {
	@apply text-xs font-medium uppercase tracking-wider text-gray-400;
}

.developer-profile__figure-value {
	@apply text-2xl font-bold tabular-nums text-gray-100 sm:text-3xl;
}

.developer-profile__figure-value--peak {
	@apply text-gray-400;
}

.developer-profile__facts {
	@apply grid grid-cols-1 gap-3 border-t pt-3 sm:grid-cols-2 sm:gap-4 sm:pt-4;
	border-color: #2a2a2a;
}

.developer-profile__fact {
	@apply flex min-w-0 flex-col gap-0.5;
}

.developer-profile__fact-label {
	@apply text-xs font-medium text-gray-400;
}

.developer-profile__fact-value {
	@apply text-base font-semibold text-gray-200;
}

.developer-profile__fact-note {
	@apply truncate text-xs text-gray-400;
}

.developer-profile__fact-link {
	@apply text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.developer-profile__ranks {
	@apply flex flex-shrink-0 gap-3;
}

.developer-profile__rank {
	@apply flex flex-col items-center rounded-lg px-4 py-2;
	background: rgba(197, 71, 4, 0.15);
	border: 1px solid rgba(255, 108, 33, 0.35);
}

.developer-profile__rank-value {
	@apply text-xl font-bold tabular-nums;
	color: #fb923c;
}

.developer-profile__rank-label {
	@apply text-xs text-gray-400;
}

.developer-profile__card {
	@apply -mx-4 flex flex-col gap-3 border-y border-neutral-700 p-4 sm:mx-0 sm:rounded-xl sm:border;
	background: #141414;
}

.developer-profile__card-title {
	@apply flex items-baseline gap-2 text-sm font-semibold uppercase tracking-widest text-gray-400;
}

.developer-profile__card-count {
	@apply text-xs font-medium tabular-nums text-gray-400;
}

.developer-profile__table-wrapper {
	@apply -mx-4 overflow-x-auto sm:mx-0 sm:rounded-lg sm:border sm:border-neutral-800;
	scrollbar-width: thin;
	scrollbar-color: #c54704 #1a1a1a;
}

.developer-profile__table-wrapper::-webkit-scrollbar {
	height: 6px;
}

.developer-profile__table-wrapper::-webkit-scrollbar-track {
	background: #1a1a1a;
}

.developer-profile__table-wrapper::-webkit-scrollbar-thumb {
	background-color: #c54704;
	border-radius: 4px;
}

.developer-profile__table {
	@apply w-full text-left text-sm;
}

.developer-profile__table-head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.developer-profile__head-cell {
	@apply px-3 py-2 text-xs font-medium uppercase tracking-wider text-gray-400 sm:px-4;
	white-space: nowrap;
}

.developer-profile__head-cell--numeric {
	@apply text-right;
	width: 1%;
}

.developer-profile__row {
	border-bottom: 1px solid #1e1e1e;
}

.developer-profile__row--even {
	background: #171717;
}

.developer-profile__row--odd {
	background: #1f1f1f;
}

.developer-profile__cell {
	@apply px-3 py-2 text-gray-300 sm:px-4;
}

.developer-profile__cell--numeric {
	@apply text-right font-medium tabular-nums text-gray-200;
	width: 1%;
	white-space: nowrap;
}

.developer-profile__cell--muted {
	@apply font-normal text-gray-400;
}

.developer-profile__cell--new {
	@apply font-medium text-gray-200;
}

.developer-profile__cell--action {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.developer-profile__cell--status {
	white-space: nowrap;
}

.developer-profile__plugin {
	@apply flex min-w-0 flex-col gap-0.5;
}

.developer-profile__plugin-name {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.developer-profile__plugin-coauthors {
	@apply text-xs text-gray-400;
}

.developer-profile__link-button {
	@apply rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.developer-profile__link-button:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

@media (width < 40rem) {
	.developer-profile {
		@apply gap-2 px-(--page-edge) pt-2 pb-0;
	}

	.developer-profile__hero,
	.developer-profile__card {
		@apply -mx-(--page-edge) gap-2 px-(--page-edge) py-3;
	}

	.developer-profile__card {
		@apply pb-0;
	}

	.developer-profile__figures {
		@apply gap-y-2;
	}

	.developer-profile__facts {
		@apply gap-2 pt-2;
	}

	.developer-profile__table-wrapper {
		@apply -mx-(--page-edge) overflow-visible;
	}

	.developer-profile__table-head {
		display: none;
	}

	.developer-profile__table,
	.developer-profile__table tbody {
		@apply block;
	}

	.developer-profile__row {
		@apply relative grid min-h-16 items-start gap-x-3 gap-y-0.5 py-3 pr-(--page-chevron-room) pl-(--page-edge);
		grid-template-columns: minmax(0, 1fr) auto;
		border-bottom: 1px solid #2e2e2e;
	}

	.developer-profile__row:last-child {
		border-bottom: 0;
	}

	.developer-profile__row--even,
	.developer-profile__row--odd {
		background: #171717;
	}

	.developer-profile__row:active {
		background: #3a2010;
	}

	.developer-profile__cell {
		@apply block w-auto p-0 text-sm leading-5;
	}

	.developer-profile__cell:first-child {
		@apply min-w-0;
		grid-column: 1;
		grid-row: 1 / span 2;
	}

	.developer-profile__plugin-name {
		@apply text-base;
		overflow-wrap: anywhere;
	}

	.developer-profile__plugin-name::after {
		@apply absolute inset-0 z-1;
		content: '';
	}

	.developer-profile__plugin-name::before {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.developer-profile__plugin-name:focus-visible {
		outline: none;
	}

	.developer-profile__plugin-name:focus-visible::after {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.developer-profile__plugin-coauthors {
		@apply text-sm;
		overflow-wrap: anywhere;
	}

	.developer-profile__cell:nth-child(2) {
		@apply text-base leading-6;
		grid-column: 2;
		grid-row: 1;
	}

	.developer-profile__cell--numeric:not(.developer-profile__cell--muted):not(.developer-profile__cell--new)::before {
		@apply bg-gray-400;
		content: '';
		display: inline-block;
		width: 0.85em;
		height: 0.85em;
		margin-right: 0.3em;
		vertical-align: -0.05em;
		-webkit-mask: var(--icon-installs) center / contain no-repeat;
		mask: var(--icon-installs) center / contain no-repeat;
	}

	.developer-profile__cell:nth-child(3) {
		grid-column: 2;
		grid-row: 2;
	}

	.developer-profile__cell:nth-child(3)::before {
		content: 'peak ';
	}

	.developer-profile__cell:nth-child(4),
	.developer-profile__cell:nth-child(5) {
		@apply text-left whitespace-nowrap;
		grid-column: 1 / -1;
	}

	.developer-profile__cell:nth-child(4)::before {
		content: 'Since ';
	}

	.developer-profile__cell:nth-child(5)::before {
		content: 'Updated ';
	}

	.developer-profile__cell--action,
	.developer-profile__cell--missing,
	.developer-profile__cell--muted.developer-profile__cell--new {
		display: none;
	}

	.developer-profile__table--inactive .developer-profile__cell:first-child {
		grid-row: 1;
	}

	.developer-profile__table--inactive .developer-profile__cell--status,
	.developer-profile__table--inactive .developer-profile__cell--reason {
		@apply text-left text-sm leading-5;
		grid-column: 1 / -1;
	}

	.developer-profile__table--inactive .developer-profile__cell--status {
		grid-row: 2;
	}

	.developer-profile__table--inactive .developer-profile__cell--reason {
		grid-row: 3;
		overflow-wrap: anywhere;
	}

	.developer-profile__table--inactive .developer-profile__cell--reason::before {
		content: none;
	}

	.developer-profile__table--inactive .developer-profile__cell--peak {
		@apply text-right;
		grid-column: 2;
		grid-row: 1;
	}

	.developer-profile__table--inactive .developer-profile__cell--peak::before {
		content: 'peak ';
	}
}
</style>
