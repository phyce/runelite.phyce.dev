<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show } from '@/actions/App/Http/Controllers/PluginController';
import { index as tagsIndex } from '@/actions/App/Http/Controllers/TagController';
import AppLayout from '@/layouts/AppLayout.vue';
import type { TagDetail } from '@/types';
import { formatDate, formatNumber, formatPluginAllTimeHigh, formatPluginInstalls, isNewAllTimeHigh, isNewPlugin, truncateString } from '@/utils/formatting';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	tag: TagDetail;
	heading: string;
}>();

const page = usePage();

const facts = computed(() => [
	{ label: 'Rank by installs', value: `#${formatNumber(props.tag.ranks?.installs ?? 0)}` },
	{ label: 'Plugins', value: formatNumber(props.tag.plugin_count) },
	{ label: 'Total installs', value: formatNumber(props.tag.total_installs) },
	{ label: 'First used', value: props.tag.first_used ? formatDate(props.tag.first_used) : '—' },
	{ label: 'Last updated', value: props.tag.last_updated ? formatDate(props.tag.last_updated) : '—' },
]);

const rows = computed(() => props.tag.plugins ?? []);
</script>

<template>
	<div class="tag-plugins">
		<div class="tag-plugins__header">
			<h1 class="tag-plugins__title">{{ heading }}</h1>
			<p class="tag-plugins__subtitle">
				RuneLite plugins tagged {{ tag.name }}, ranked by install count.
				<Link :href="tagsIndex.url()" class="tag-plugins__all-link">All tags</Link>
			</p>
		</div>

		<div class="tag-plugins__facts">
			<div v-for="fact in facts" :key="fact.label" class="tag-plugins__fact">
				<span class="tag-plugins__fact-label">{{ fact.label }}</span>
				<span class="tag-plugins__fact-value">{{ fact.value }}</span>
			</div>
		</div>

		<div v-if="!rows.length" class="tag-plugins__empty">
			<p>No plugins found with this tag. Check back soon.</p>
		</div>

		<div v-else class="tag-plugins__wrapper" scroll-region>
			<table class="tag-plugins__table">
				<thead class="tag-plugins__head">
					<tr>
						<th scope="col" class="tag-plugins__head-cell tag-plugins__head-cell--rank" title="Position by install count">#</th>
						<th scope="col" class="tag-plugins__head-cell">Plugin</th>
						<th scope="col" class="tag-plugins__head-cell tag-plugins__head-cell--numeric">Installs</th>
						<th scope="col" class="tag-plugins__head-cell tag-plugins__head-cell--numeric">All-Time High</th>
						<th scope="col" class="tag-plugins__head-cell">Description</th>
						<th scope="col" class="tag-plugins__head-cell tag-plugins__head-cell--numeric">Updated</th>
						<th scope="col" class="tag-plugins__head-cell"><span class="tag-plugins__head-cell-label">Stats</span></th>
					</tr>
				</thead>
				<tbody>
					<tr
						v-for="(entry, index) in rows"
						:key="entry.plugin.id"
						:title="entry.plugin.warning"
						class="tag-plugins__row"
						:class="index % 2 === 0 ? 'tag-plugins__row--even' : 'tag-plugins__row--odd'"
					>
						<td class="tag-plugins__cell tag-plugins__cell--rank">{{ index + 1 }}</td>
						<td class="tag-plugins__cell">
							<a
								class="tag-plugins__name-link"
								:href="`https://runelite.net/plugin-hub/show/${entry.plugin.name}`"
								target="_blank"
								rel="noopener noreferrer"
							>{{ entry.plugin.display || entry.plugin.name }}</a>
							<span v-if="entry.plugin.author" class="tag-plugins__author">by {{ entry.plugin.author }}</span>
						</td>
						<td
							class="tag-plugins__cell tag-plugins__cell--numeric"
							:class="{ 'tag-plugins__cell--new': isNewPlugin(entry.plugin, page.props.serverTime) }"
						>{{ formatPluginInstalls(entry.plugin, page.props.serverTime) }}</td>
						<td
							class="tag-plugins__cell tag-plugins__cell--numeric tag-plugins__cell--secondary"
							:class="{ 'tag-plugins__cell--new': isNewAllTimeHigh(entry.plugin, page.props.serverTime) }"
						>{{ formatPluginAllTimeHigh(entry.plugin, page.props.serverTime) }}</td>
						<td class="tag-plugins__cell tag-plugins__cell--description">{{ truncateString(entry.plugin.description, 100) }}</td>
						<td class="tag-plugins__cell tag-plugins__cell--secondary tag-plugins__cell--date">{{ formatDate(entry.plugin.updated_on) }}</td>
						<td class="tag-plugins__cell tag-plugins__cell--action">
							<Link :href="show.url(entry.plugin.name)" class="tag-plugins__statistics-link">Stats</Link>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.tag-plugins {
	@apply mx-auto flex w-full max-w-6xl flex-col gap-3 px-4 pt-2 sm:gap-4 sm:pt-4;
}

.tag-plugins__header {
	@apply flex flex-col gap-0.5;
}

.tag-plugins__title {
	@apply text-xl font-bold tracking-tight text-orange-500 capitalize sm:text-2xl;
}

.tag-plugins__subtitle {
	@apply text-sm text-gray-400;
}

.tag-plugins__all-link {
	@apply text-orange-500 underline-offset-2 hover:underline;
}

.tag-plugins__facts {
	@apply grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5;
}

.tag-plugins__fact {
	@apply flex flex-col gap-0.5 rounded-lg border border-neutral-700 bg-neutral-900 px-3 py-2;
}

.tag-plugins__fact-label {
	@apply text-xs text-gray-500;
}

.tag-plugins__fact-value {
	@apply text-sm font-semibold tabular-nums text-gray-200;
}

.tag-plugins__empty {
	@apply rounded-xl border border-neutral-700 bg-neutral-900 p-6 text-sm text-gray-400;
}

.tag-plugins__wrapper {
	position: relative;
	@apply -mx-4 overflow-x-auto border-y border-neutral-700 sm:mx-0 sm:rounded-xl sm:border;
}

.tag-plugins__table {
	@apply w-full text-left text-sm;
}

.tag-plugins__head {
	background: #0d0d0d;
	border-bottom: 1px solid #2a2a2a;
}

.tag-plugins__head-cell {
	@apply px-4 py-3 text-xs font-medium uppercase tracking-wider text-gray-400;
	white-space: nowrap;
}

.tag-plugins__head-cell--rank {
	@apply w-10 text-right;
}

.tag-plugins__head-cell--numeric {
	@apply text-right;
}

.tag-plugins__row {
	@apply transition-colors duration-75;
	border-bottom: 1px solid #1e1e1e;
}

.tag-plugins__row--even {
	@apply bg-neutral-900;
}

.tag-plugins__row--odd {
	background: #222222;
}

.tag-plugins__row:hover {
	background: #3a2010;
}

.tag-plugins__cell {
	@apply px-4 py-2.5 text-gray-300;
}

.tag-plugins__cell--rank {
	@apply text-right text-xs tabular-nums text-gray-500;
}

.tag-plugins__cell--numeric {
	@apply text-right tabular-nums font-medium text-gray-200;
	width: 1%;
	white-space: nowrap;
}

.tag-plugins__cell--secondary {
	@apply text-gray-400;
}

.tag-plugins__cell--new {
	@apply text-gray-200;
}

.tag-plugins__cell--description {
	@apply text-gray-400;
}

.tag-plugins__cell--date {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.tag-plugins__cell--action {
	@apply text-right;
	width: 1%;
	white-space: nowrap;
}

.tag-plugins__name-link {
	@apply font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.tag-plugins__author {
	@apply ml-2 text-xs text-gray-500;
}

.tag-plugins__statistics-link {
	@apply rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.tag-plugins__statistics-link:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

.tag-plugins__head-cell-label {
	@apply sr-only;
}

@media (width < 40rem) {
	.tag-plugins {
		@apply gap-2 px-(--page-edge);
	}

	.tag-plugins__empty {
		@apply p-3;
	}

	.tag-plugins__fact {
		@apply p-3;
	}

	.tag-plugins__wrapper {
		@apply -mx-(--page-edge) overflow-visible;
	}

	.tag-plugins__head {
		display: none;
	}

	.tag-plugins__table,
	.tag-plugins__table tbody {
		@apply block;
	}

	.tag-plugins__row {
		@apply relative grid min-h-16 items-start gap-x-3 gap-y-0.5 py-3 pr-(--page-chevron-room) pl-(--page-edge);
		grid-template-columns: auto minmax(0, 1fr) auto;
		border-bottom: 1px solid #2e2e2e;
	}

	.tag-plugins__row:last-child {
		border-bottom: 0;
	}

	.tag-plugins__row--even,
	.tag-plugins__row--odd {
		background: #171717;
	}

	.tag-plugins__row:active {
		background: #3a2010;
	}

	.tag-plugins__cell {
		@apply block w-auto p-0;
	}

	.tag-plugins__cell--description {
		display: none;
	}

	.tag-plugins__cell--rank {
		@apply min-w-7 text-sm leading-6;
		grid-column: 1;
		grid-row: 1 / span 3;
	}

	.tag-plugins__cell:nth-child(2) {
		@apply flex min-w-0 flex-col gap-0.5;
		grid-column: 2;
		grid-row: 1 / span 2;
	}

	.tag-plugins__name-link {
		@apply text-base;
		overflow-wrap: anywhere;
	}

	.tag-plugins__author {
		@apply ml-0 text-sm;
		overflow-wrap: anywhere;
	}

	.tag-plugins__cell--date {
		@apply text-left text-sm whitespace-normal;
		grid-column: 2 / span 2;
		grid-row: 3;
	}

	.tag-plugins__cell--date::before {
		content: 'Updated ';
	}

	.tag-plugins__cell--numeric {
		@apply text-right text-base;
		grid-column: 3;
		grid-row: 1;
	}

	.tag-plugins__cell--numeric.tag-plugins__cell--secondary {
		@apply text-sm font-normal;
		grid-row: 2;
	}

	.tag-plugins__cell--numeric.tag-plugins__cell--secondary::before {
		content: 'peak ';
	}

	.tag-plugins__cell--secondary.tag-plugins__cell--new {
		display: none;
	}

	.tag-plugins__cell--numeric:not(.tag-plugins__cell--secondary):not(.tag-plugins__cell--new)::before {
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

	.tag-plugins__cell--action {
		display: contents;
	}

	.tag-plugins__statistics-link,
	.tag-plugins__statistics-link:hover {
		@apply absolute inset-0 z-1 rounded-none border-0 bg-transparent p-0 text-sm;
		color: transparent;
	}

	.tag-plugins__statistics-link::after {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.tag-plugins__statistics-link:focus-visible {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}
}
</style>
