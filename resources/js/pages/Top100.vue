<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show } from '@/actions/App/Http/Controllers/PluginController';
import PluginTabs from '@/components/PluginTabs.vue';
import RankCoin from '@/components/RankCoin.vue';
import SectionHeader from '@/components/SectionHeader.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { RankedPlugin, Top100Metrics } from '@/types';
import { formatPluginInstalls, isNewPlugin } from '@/utils/formatting';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	metrics: Top100Metrics | null;
}>();

const page = usePage();

const podiumEntries = computed((): RankedPlugin[] => {
	if (!props.metrics?.rankings) {
		return [];
	}
	return props.metrics.rankings
		.filter((entry) => entry.rank <= 3)
		.sort((firstEntry, secondEntry) => firstEntry.rank - secondEntry.rank);
});

const listEntries = computed((): RankedPlugin[] => {
	if (!props.metrics?.rankings) {
		return [];
	}
	return props.metrics.rankings
		.filter((entry) => entry.rank > 3)
		.sort((firstEntry, secondEntry) => firstEntry.rank - secondEntry.rank);
});

function pluginDisplayName(entry: RankedPlugin): string {
	return entry.plugin.display || entry.plugin.name;
}

function isNew(entry: RankedPlugin): boolean {
	return isNewPlugin(entry.plugin, page.props.serverTime);
}

function installsText(entry: RankedPlugin): string {
	return formatPluginInstalls(entry.plugin, page.props.serverTime);
}
</script>

<template>
	<div class="top100">
		<SectionHeader title="Current Top 100 RuneLite Plugins" subtitle="Ranked by popularity, growth, player retention, and various other metrics.">
			<template #tabs>
				<PluginTabs />
			</template>
		</SectionHeader>

		<div v-if="!metrics || !metrics.rankings?.length" class="top100__empty">
			<p>Rankings are not yet available. Check back soon.</p>
		</div>

		<div v-else class="top100__content">

			<div
				v-for="entry in podiumEntries"
				:key="entry.plugin.id"
				class="top100__card"
				:class="{ 'top100__card--first': entry.rank === 1 }"
			>
				<div class="top100__card-coin">
					<RankCoin :rank="entry.rank" />
				</div>
				<div class="top100__card-plugin">
					<a
						:href="`https://runelite.net/plugin-hub/show/${entry.plugin.name}`"
						target="_blank"
						rel="noopener noreferrer"
						class="top100__card-name"
					>{{ pluginDisplayName(entry) }}</a>
					<span v-if="entry.plugin.author" class="top100__card-author">by {{ entry.plugin.author }}</span>
				</div>
				<div class="top100__card-installs">
					{{ installsText(entry) }}
					<span v-if="!isNew(entry)" class="top100__card-installs-label">installs</span>
				</div>
				<Link :href="show.url(entry.plugin.name)" class="top100__card-statistics">Stats</Link>
			</div>

			<!-- #4–#100 -->
			<div class="top100__list">
				<div
					v-for="(entry, index) in listEntries"
					:key="entry.plugin.id"
					class="top100__list-row"
					:class="index % 2 === 0 ? 'top100__list-row--even' : 'top100__list-row--odd'"
				>
					<span class="top100__list-rank">{{ entry.rank }}</span>
					<div class="top100__list-plugin">
						<a
							:href="`https://runelite.net/plugin-hub/show/${entry.plugin.name}`"
							target="_blank"
							rel="noopener noreferrer"
							class="top100__list-name"
						>{{ pluginDisplayName(entry) }}</a>
						<span v-if="entry.plugin.author" class="top100__list-author">by {{ entry.plugin.author }}</span>
					</div>
					<span class="top100__list-installs" :class="{ 'top100__list-installs--new': isNew(entry) }">{{ installsText(entry) }}<span v-if="!isNew(entry)" class="top100__list-installs-label"> installs</span></span>
					<Link :href="show.url(entry.plugin.name)" class="top100__list-statistics">Stats</Link>
				</div>
			</div>

		</div>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.top100 {
	@apply mx-auto flex w-full max-w-5xl flex-col gap-6 px-4 pt-4;
}

/* ── Header ── */

/* ── Empty state ── */

.top100__empty {
	@apply rounded-lg border border-neutral-700 bg-neutral-900 p-10 text-center text-gray-400;
}

/* ── Content wrapper ── */

.top100__content {
	@apply flex flex-col gap-3 -mx-4 sm:mx-0;
}

/* ══════════════════════════════════════════
   SHARED CARD STRUCTURE
══════════════════════════════════════════ */

.top100__card {
	@apply grid min-h-24 items-center border-y border-neutral-700 bg-neutral-900 py-2.5 sm:rounded-xl sm:border;
}

.top100__card--first {
	@apply min-h-30.5;
}

.top100__card-coin {
	@apply size-18 justify-self-center;
}

.top100__card--first .top100__card-coin {
	@apply size-23.5;
}

.top100__card-plugin {
	@apply flex min-w-0 flex-col;
}

.top100__card-name {
	@apply truncate text-lg font-bold leading-tight text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.top100__card-author {
	@apply truncate text-sm text-gray-400;
}

.top100__card-installs {
	@apply flex items-baseline gap-1.5 text-lg font-bold tabular-nums text-gray-200;
}

.top100__card--first .top100__card-name,
.top100__card--first .top100__card-installs {
	@apply text-2xl;
}

.top100__card-installs-label {
	@apply text-sm font-normal text-gray-400;
}

/* ══════════════════════════════════════════
   LIST — #4–#100
══════════════════════════════════════════ */

.top100__list {
	@apply overflow-hidden border-y border-neutral-700 sm:rounded-xl sm:border;
}

.top100__list-row {
	@apply flex items-center gap-3 px-4 py-2.5 transition-colors duration-75;
}

.top100__list-row--even {
	@apply bg-neutral-900;
}

.top100__list-row--odd {
	background: #222222;
}

.top100__list-row:hover {
	background: #3a2010;
}

.top100__list-rank {
	@apply shrink-0 text-right text-sm font-medium tabular-nums text-gray-400;
}

.top100__list-plugin {
	@apply flex flex-1 flex-col gap-0 min-w-0;
}

.top100__list-name {
	@apply truncate text-sm font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.top100__list-author {
	@apply truncate text-xs text-gray-400;
}

.top100__list-installs {
	@apply shrink-0 text-right text-sm tabular-nums text-gray-300;
}

.top100__card-statistics,
.top100__list-statistics {
	@apply shrink-0 rounded px-2 py-1 text-xs font-medium transition-colors duration-100;
	background: rgba(197, 71, 4, 0.2);
	border: 1px solid rgba(255, 108, 33, 0.45);
	color: #fb923c;
}

.top100__card-statistics:hover,
.top100__list-statistics:hover {
	background: #c54704;
	border-color: #c54704;
	color: #fff;
}

@media (width >= 40rem) {
	.top100__card,
	.top100__list-row {
		@apply grid gap-0 pr-4 pl-0;
		grid-template-columns: 7.25rem minmax(0, 1fr) auto auto;
	}

	.top100__list-rank {
		@apply text-center;
	}

	.top100__card-installs,
	.top100__card-statistics,
	.top100__list-installs,
	.top100__list-statistics {
		@apply ml-4;
	}
}

@media (width < 40rem) {
	.top100__empty {
		@apply p-3;
	}

	.top100 {
		@apply gap-2 px-(--page-edge) pt-2;
	}

	.top100__content {
		@apply -mx-(--page-edge) gap-2;
	}

	.top100__card {
		@apply relative min-h-23 content-center;
		grid-template-columns: calc(var(--page-edge) * 2 + 4.25rem) minmax(0, 1fr);
		padding-right: calc(var(--page-chevron-room) + 0.25rem);
	}

	.top100__card--first {
		@apply min-h-27;
	}

	.top100__card-coin {
		@apply size-14;
		grid-row: 1 / span 2;
	}

	.top100__card--first .top100__card-coin {
		@apply size-17;
	}

	.top100__card-plugin {
		@apply self-end;
	}

	.top100__card-name,
	.top100__card-installs {
		@apply text-base;
	}

	.top100__card--first .top100__card-name,
	.top100__card--first .top100__card-installs {
		@apply text-xl;
	}

	.top100__card-installs {
		@apply self-start;
		grid-column: 2;
	}

	.top100__list-row {
		@apply relative min-h-14 pl-(--page-edge);
		padding-right: calc(var(--page-chevron-room) + 0.25rem);
	}

	.top100__list-installs:not(.top100__list-installs--new)::before {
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

	.top100__list-installs-label {
		@apply sr-only;
	}

	.top100__card-name,
	.top100__card-author,
	.top100__list-name,
	.top100__list-author {
		@apply overflow-visible whitespace-normal;
		text-overflow: clip;
		overflow-wrap: anywhere;
	}

	.top100__card-statistics,
	.top100__card-statistics:hover,
	.top100__list-statistics,
	.top100__list-statistics:hover {
		@apply absolute inset-0 z-1 self-stretch rounded-none border-0 bg-transparent p-0 text-sm;
		color: transparent;
	}

	.top100__card-statistics::after,
	.top100__list-statistics::after {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.top100__card-statistics:focus-visible,
	.top100__list-statistics:focus-visible {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}
}
</style>
