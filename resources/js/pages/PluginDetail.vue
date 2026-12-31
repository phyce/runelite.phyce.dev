<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index as archiveIndex } from '@/actions/App/Http/Controllers/ArchiveController';
import { show as developerShow } from '@/actions/App/Http/Controllers/DeveloperController';
import { show } from '@/actions/App/Http/Controllers/PluginController';
import { show as tagShow } from '@/actions/App/Http/Controllers/TagController';
import InstallChart from '@/components/InstallChart.vue';
import ScrollRow from '@/components/ScrollRow.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Plugin, PluginDeveloper, PluginRemoval, PluginStory, PluginSuccessor, RelatedPlugins } from '@/types';
import { formatDate, formatNumber, formatPluginAllTimeHigh, formatPluginInstalls, formatRemovalDate, isNewPlugin } from '@/utils/formatting';
import { pluginHistoryLines } from '@/utils/pluginHistory';
import { webAddress } from '@/utils/webAddress';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	plugin: Plugin;
	related: RelatedPlugins | null;
	developers: PluginDeveloper[];
	tagLinks: { slug: string; label: string }[];
	removal: PluginRemoval | null;
	successor: PluginSuccessor | null;
	story: PluginStory | null;
}>();

const page = usePage();

const previousNames = computed(() => (props.plugin.previous_names ?? []).filter((name) => name).join(', '));
const unavailableReason = computed(() => (props.removal ? '' : (props.plugin.unavailable_reason ?? '').trim()));
const hasNotices = computed(() => props.removal !== null || unavailableReason.value !== '' || props.story !== null);
const repositoryAddress = computed(() => webAddress(props.plugin.git_repo));
const supportAddress = computed(() => webAddress(props.plugin.support));

function dateOrUnknown(value: string | null | undefined): string {
	return value ? formatDate(value) : 'Unknown';
}

const showsNew = computed(() => isNewPlugin(props.plugin, page.props.serverTime));

function installsOrUnknown(plugin: Plugin): string {
	return typeof plugin.current_installs === 'number' ? formatPluginInstalls(plugin, page.props.serverTime) : 'Unknown';
}

function allTimeHighOrUnknown(plugin: Plugin): string {
	return typeof plugin.all_time_high === 'number' ? formatPluginAllTimeHigh(plugin, page.props.serverTime) : 'Unknown';
}

function relatedInstalls(plugin: Plugin): string {
	const installs = formatPluginInstalls(plugin, page.props.serverTime);

	return isNewPlugin(plugin, page.props.serverTime) ? installs : `${installs} installs`;
}

const relatedEntries = computed(() => props.related?.entries ?? []);
const historyLines = computed(() => pluginHistoryLines(props.plugin, props.plugin.history));

const mainDeveloper = computed((): PluginDeveloper | null => props.developers[0] ?? null);
const contributors = computed((): PluginDeveloper[] => props.developers.slice(1));

const relatedHeading = computed(() =>
	relatedEntries.value.every((entry) => entry.reason === 'author')
		? 'More from this developer'
		: 'Related plugins',
);
</script>

<template>
	<div v-if="hasNotices" class="plugin-notices">
		<div v-if="removal" class="plugin-status" role="note">
			<svg class="plugin-status__icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
				<circle cx="10" cy="10" r="8" />
				<path d="M10 9v5" stroke-linecap="round" />
				<circle cx="10" cy="6.25" r="0.6" fill="currentColor" stroke="none" />
			</svg>
			<div v-if="successor" class="plugin-status__body">
				<p class="plugin-status__title">
					{{ successor.type === 'replaced' ? 'Replaced by' : 'Renamed to' }}
					<Link :href="show.url(successor.name)" class="plugin-status__successor">{{ successor.label }}</Link
					><span v-if="successor.date" class="plugin-status__date"> on {{ formatDate(successor.date) }}</span>
				</p>
				<p class="plugin-status__reason">
					This name left the Plugin Hub{{ removal.removed_on ? ` on ${formatRemovalDate(removal.removed_on)}` : ', date unknown' }}.
					<span class="plugin-status__label">Reason:</span> {{ removal.reason }}
				</p>
			</div>
			<div v-else class="plugin-status__body">
				<p class="plugin-status__title">
					Removed from the Plugin Hub<span class="plugin-status__date">{{ removal.removed_on ? ` on ${formatRemovalDate(removal.removed_on)}` : ', date unknown' }}</span>
				</p>
				<p class="plugin-status__reason"><span class="plugin-status__label">Reason:</span> {{ removal.reason }}</p>
				<Link :href="archiveIndex.url()" class="plugin-status__link">Browse the archive of removed plugins</Link>
			</div>
		</div>

		<p v-if="unavailableReason" class="plugin-unavailable" role="note">
			Marked unavailable on the Plugin Hub: {{ unavailableReason }}
		</p>

		<section v-if="story" class="plugin-story" aria-labelledby="plugin-story-title">
			<p class="plugin-story__eyebrow">Story</p>
			<h2 id="plugin-story-title" class="plugin-story__title">{{ story.title }}</h2>
			<div class="plugin-story__body" v-html="story.html" />
			<div class="plugin-story__sources">
				<h3 class="plugin-story__sources-title">Sources</h3>
				<ul class="plugin-story__source-list">
					<li v-for="(source, index) in story.sources" :key="`${index}-${source.url}`" class="plugin-story__source">
						<a :href="source.url" target="_blank" rel="noopener noreferrer" class="plugin-story__source-link">{{ source.label }}</a>
					</li>
				</ul>
			</div>
		</section>
	</div>

	<div class="plugin-detail" :class="{ 'plugin-detail--after-notices': hasNotices }">
		<!-- Info card -->
		<div class="plugin-detail__information">
			<h1 class="plugin-detail__title">
				{{ plugin.display || plugin.name }}
			</h1>
			<p v-if="previousNames" class="plugin-detail__previous">Previously called {{ previousNames }}</p>
			<p v-if="plugin.description" class="plugin-detail__description">{{ plugin.description }}</p>
			<p v-if="tagLinks.length" class="plugin-detail__tags" data-nosnippet>
				<ScrollRow>
					<template v-for="(tagLink, index) in tagLinks" :key="tagLink.slug"><Link
						:href="tagShow.url(tagLink.slug)"
						class="plugin-detail__tag-link"
					>{{ tagLink.label }}</Link><span v-if="index < tagLinks.length - 1">, </span></template>
				</ScrollRow>
			</p>

			<!-- Stats grid -->
			<div class="plugin-detail__statistics" data-nosnippet>
				<div class="plugin-detail__statistic" :class="{ 'plugin-detail__statistic--missing': !plugin.author }">
					<div class="plugin-detail__statistic-label">Author</div>
					<div
						class="plugin-detail__statistic-value"
						:title="plugin.author"
					>
						{{ plugin.author || 'Unknown' }}
					</div>
				</div>
				<div class="plugin-detail__statistic">
					<div class="plugin-detail__statistic-label">Last Update</div>
					<div class="plugin-detail__statistic-value">
						{{ dateOrUnknown(plugin.updated_on) }}
					</div>
				</div>
				<div class="plugin-detail__statistic">
					<div class="plugin-detail__statistic-label">All-time High</div>
					<div class="plugin-detail__statistic-value">
						{{ allTimeHighOrUnknown(plugin) }}
					</div>
				</div>
				<div class="plugin-detail__statistic">
					<div class="plugin-detail__statistic-label">Released On</div>
					<div class="plugin-detail__statistic-value">
						{{ dateOrUnknown(plugin.created_on) }}
					</div>
				</div>
				<div class="plugin-detail__statistic" :class="{ 'plugin-detail__statistic--new': showsNew }">
					<div class="plugin-detail__statistic-label">Active Installs</div>
					<div class="plugin-detail__statistic-value">
						{{ installsOrUnknown(plugin) }}
					</div>
				</div>
			</div>

			<!-- Links -->
			<div v-if="repositoryAddress || !removal || supportAddress" class="plugin-detail__links">
				<a
					v-if="repositoryAddress"
					class="plugin-detail__link"
					target="_blank"
					rel="noopener noreferrer"
					:href="repositoryAddress"
				>
					GitHub
				</a>
				<a
					v-if="!removal"
					class="plugin-detail__link"
					target="_blank"
					rel="noopener noreferrer"
					:href="`https://runelite.net/plugin-hub/show/${plugin.name}`"
				>
					RuneLite
				</a>
				<a
					v-if="supportAddress"
					class="plugin-detail__link"
					target="_blank"
					rel="noopener noreferrer"
					:href="supportAddress"
				>
					Support
				</a>
			</div>
		</div>

		<!-- Chart card -->
		<div class="plugin-detail__chart-card">
			<InstallChart :name="plugin.name" />
		</div>

		<div v-if="relatedEntries.length" class="plugin-detail__related">
			<h2 class="plugin-detail__related-title">{{ relatedHeading }}</h2>
			<div class="plugin-detail__related-grid">
				<ScrollRow snap>
					<Link
						v-for="entry in relatedEntries"
						:key="entry.plugin.id"
						:href="show.url(entry.plugin.name)"
						class="plugin-detail__related-card"
					>
						<span class="plugin-detail__related-name">{{ entry.plugin.display || entry.plugin.name }}</span>
						<span class="plugin-detail__related-meta">
							{{ relatedInstalls(entry.plugin) }}
							<template v-if="entry.plugin.author">· by {{ entry.plugin.author }}</template>
						</span>
						<span v-if="entry.shared_tags?.length" class="plugin-detail__related-tags">
							<span v-for="tag in entry.shared_tags" :key="tag" class="plugin-detail__related-tag">{{ tag }}</span>
						</span>
						<span v-else-if="entry.reason === 'author'" class="plugin-detail__related-reason">same developer</span>
					</Link>
				</ScrollRow>
			</div>
		</div>

		<section v-if="historyLines.length" class="plugin-history" aria-labelledby="plugin-history-title">
			<h2 id="plugin-history-title" class="plugin-history__title">History</h2>
			<ol class="plugin-history__list">
				<li v-for="line in historyLines" :key="line.key" class="plugin-history__item">
					<time class="plugin-history__date" :datetime="line.date">{{ line.dateText }}</time>
					<span class="plugin-history__text"><template v-for="(part, partIndex) in line.parts" :key="partIndex"><template v-if="part.kind === 'text'">{{ part.text }}</template><span v-else class="plugin-history__name"><Link
						v-if="part.linked"
						:href="show.url(part.name)"
						class="plugin-history__link"
					>{{ part.label }}</Link><template v-else>{{ part.label }}</template><template v-if="part.note">{{ ' ' }}<span class="plugin-history__name-note">{{ part.note }}</span></template></span></template><span v-if="line.reason" class="plugin-history__reason">{{ ` · ${line.reason}` }}</span></span>
				</li>
			</ol>
		</section>

		<aside v-if="mainDeveloper" class="plugin-detail__developer">
			<h2 class="plugin-detail__developer-title">Developer</h2>

			<div class="plugin-detail__developer-head">
				<Link
					v-if="mainDeveloper.slug"
					:href="developerShow.url(mainDeveloper.slug)"
					class="plugin-detail__developer-name"
				>{{ mainDeveloper.name }}</Link>
				<span v-else class="plugin-detail__developer-name plugin-detail__developer-name--plain">{{ mainDeveloper.name }}</span>
			</div>

			<div v-if="mainDeveloper.total_installs !== null" class="plugin-detail__developer-statistics">
				<div class="plugin-detail__developer-statistic" title="Peak installs yesterday across their plugins">
					<span class="plugin-detail__developer-statistic-value">{{ formatNumber(mainDeveloper.total_installs) }}</span>
					<span class="plugin-detail__developer-statistic-label">installs</span>
				</div>
				<div class="plugin-detail__developer-statistic">
					<span class="plugin-detail__developer-statistic-value">{{ formatNumber(mainDeveloper.plugin_count ?? 0) }}</span>
					<span class="plugin-detail__developer-statistic-label">{{ mainDeveloper.plugin_count === 1 ? 'plugin' : 'plugins' }}</span>
				</div>
				<div v-if="mainDeveloper.contributing_since" class="plugin-detail__developer-statistic">
					<span class="plugin-detail__developer-statistic-value plugin-detail__developer-statistic-value--date">
						{{ formatDate(mainDeveloper.contributing_since) }}
					</span>
					<span class="plugin-detail__developer-statistic-label">contributing since</span>
				</div>
			</div>

			<div v-if="contributors.length" class="plugin-detail__contributors">
				<h3 class="plugin-detail__contributors-title">
					{{ contributors.length === 1 ? 'Contributor' : 'Contributors' }}
				</h3>
				<ul class="plugin-detail__contributor-list">
					<li v-for="contributor in contributors" :key="contributor.name" class="plugin-detail__contributor">
						<Link
							v-if="contributor.slug"
							:href="developerShow.url(contributor.slug)"
							class="plugin-detail__contributor-name"
						>{{ contributor.name }}</Link>
						<span v-else class="plugin-detail__contributor-name plugin-detail__contributor-name--plain">
							{{ contributor.name }}
						</span>
						<span v-if="contributor.total_installs !== null" class="plugin-detail__contributor-meta">
							{{ formatNumber(contributor.total_installs) }} installs ·
							{{ formatNumber(contributor.plugin_count ?? 0) }}
							{{ contributor.plugin_count === 1 ? 'plugin' : 'plugins' }}
						</span>
					</li>
				</ul>
			</div>

			<Link
				v-if="mainDeveloper.slug"
				:href="developerShow.url(mainDeveloper.slug)"
				class="plugin-detail__developer-link"
			>View profile</Link>
		</aside>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.plugin-detail {
	@apply flex w-full flex-col gap-3 py-4 sm:px-4;
}

.plugin-detail--after-notices {
	@apply pt-3;
}

.plugin-notices {
	@apply flex w-full flex-col gap-3 pt-4 sm:px-4;
}

.plugin-status {
	@apply flex items-start gap-3 px-4 py-3.5 sm:rounded-lg sm:px-5 sm:py-4;
	background: #181b20;
	border-top: 1px solid #2d333b;
	border-bottom: 1px solid #2d333b;
	box-shadow: inset 3px 0 0 #8193a8;
}

@media (width >= 40rem) {
	.plugin-status {
		border: 1px solid #2d333b;
	}
}

.plugin-status__icon {
	@apply mt-0.5 h-5 w-5 flex-shrink-0;
	color: #a3b1c2;
}

.plugin-status__body {
	@apply flex min-w-0 flex-col gap-1;
}

.plugin-status__title {
	@apply text-sm font-semibold text-gray-100 sm:text-base;
}

.plugin-status__date {
	@apply font-normal text-gray-300;
}

.plugin-status__successor {
	@apply text-orange-400 transition-colors duration-100 hover:text-orange-300 hover:underline;
	overflow-wrap: anywhere;
}

.plugin-status__reason {
	@apply text-sm break-words text-gray-300;
}

.plugin-status__label {
	@apply text-gray-400;
}

.plugin-status__link {
	@apply mt-1 self-start text-sm font-medium text-orange-400 underline-offset-2 transition-colors duration-100 hover:text-orange-300 hover:underline;
}

.plugin-unavailable {
	@apply px-4 py-2.5 text-sm break-words text-gray-300 sm:rounded-lg;
	background: #181b20;
	border-top: 1px solid #2d333b;
	border-bottom: 1px solid #2d333b;
	box-shadow: inset 3px 0 0 #8193a8;
}

@media (width >= 40rem) {
	.plugin-unavailable {
		border: 1px solid #2d333b;
	}
}

.plugin-story {
	@apply flex flex-col gap-3 p-4 sm:rounded-lg sm:p-6;
	background: #141414;
	border-top: 1px solid #2a2a2a;
	border-bottom: 1px solid #2a2a2a;
}

@media (width >= 40rem) {
	.plugin-story {
		border: 1px solid #2a2a2a;
	}
}

.plugin-story__eyebrow {
	@apply text-xs font-semibold uppercase tracking-widest text-orange-400;
}

.plugin-story__title {
	@apply -mt-1 text-lg font-semibold tracking-tight text-gray-100 sm:text-xl;
}

.plugin-story__body {
	@apply flex max-w-3xl flex-col gap-3 text-sm leading-relaxed break-words text-gray-300 sm:text-base;
}

.plugin-story__body :deep(h1),
.plugin-story__body :deep(h2),
.plugin-story__body :deep(h3),
.plugin-story__body :deep(h4) {
	@apply mt-2 text-base font-semibold text-gray-100;
}

.plugin-story__body :deep(a) {
	@apply text-orange-400 underline underline-offset-2 hover:text-orange-300;
}

.plugin-story__body :deep(ul) {
	@apply list-disc pl-5;
}

.plugin-story__body :deep(ol) {
	@apply list-decimal pl-5;
}

.plugin-story__body :deep(li + li) {
	@apply mt-1;
}

.plugin-story__body :deep(blockquote) {
	@apply border-l-2 border-neutral-600 pl-3 text-gray-400;
}

.plugin-story__body :deep(code) {
	@apply rounded bg-neutral-800 px-1 py-0.5 text-[0.85em];
}

.plugin-story__body :deep(pre) {
	@apply overflow-x-auto rounded bg-neutral-900 p-3;
}

.plugin-story__body :deep(img) {
	@apply h-auto max-w-full rounded;
}

.plugin-story__sources {
	@apply flex flex-col gap-1.5 border-t pt-3;
	border-color: #2a2a2a;
}

.plugin-story__sources-title {
	@apply text-xs font-medium uppercase tracking-wider text-gray-400;
}

.plugin-story__source-list {
	@apply flex flex-col gap-1;
}

.plugin-story__source {
	@apply text-sm break-words;
}

.plugin-story__source-link {
	@apply text-orange-400 transition-colors duration-100 hover:text-orange-300 hover:underline;
}

.plugin-detail__information {
	@apply p-4 sm:rounded-lg sm:p-6;
	background: #141414;
	border-top: 1px solid #2a2a2a;
	border-bottom: 1px solid #2a2a2a;
}

@media (width >= 40rem) {
	.plugin-detail__information {
		border: 1px solid #2a2a2a;
	}
}

.plugin-detail__title {
	@apply mb-1 text-xl font-semibold tracking-tight text-orange-500 sm:text-2xl;
}

.plugin-detail__previous {
	@apply mb-1 text-xs break-words text-gray-400;
}

.plugin-detail__description {
	@apply mb-1 text-sm text-gray-200;
}

.plugin-detail__tags {
	@apply mb-3 text-xs break-words text-gray-400;
}

.plugin-detail__tag-link {
	@apply text-gray-400 no-underline transition-colors duration-75 hover:text-orange-500;
}

.plugin-detail__statistics {
	@apply mb-4 grid grid-cols-2 gap-3 sm:gap-4;
}

.plugin-detail__statistic {
	@apply min-w-0;
}

.plugin-detail__statistic-label {
	@apply text-xs font-medium text-gray-300;
}

.plugin-detail__statistic-value {
	@apply truncate text-sm text-gray-100;
}

.plugin-detail__links {
	@apply flex flex-wrap gap-2;
}

.plugin-detail__link {
	@apply rounded-full border border-orange-600 px-4 py-1 text-sm text-orange-400 transition hover:bg-orange-600 hover:text-white;
}

.plugin-detail__chart-card {
	@apply p-3 sm:rounded-lg sm:p-4;
	background: #141414;
	border-top: 1px solid #2a2a2a;
	border-bottom: 1px solid #2a2a2a;
}

@media (width >= 40rem) {
	.plugin-detail__chart-card {
		border: 1px solid #2a2a2a;
	}
}

.plugin-detail__related {
	@apply flex flex-col gap-3 p-4 sm:rounded-lg sm:p-4;
	background: #141414;
	border-top: 1px solid #2a2a2a;
	border-bottom: 1px solid #2a2a2a;
}

@media (width >= 40rem) {
	.plugin-detail__related {
		border: 1px solid #2a2a2a;
	}
}

.plugin-detail__related-title {
	@apply text-sm font-semibold uppercase tracking-widest text-gray-400;
}

.plugin-detail__related-grid {
	@apply grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3;
}

.plugin-detail__related-card {
	@apply flex flex-col gap-1 rounded-lg p-3 transition-colors duration-100;
	background: #1c1c1c;
	border: 1px solid #2a2a2a;
}

.plugin-detail__related-card:hover {
	background: #3a2010;
	border-color: rgba(255, 108, 33, 0.4);
}

.plugin-detail__related-name {
	@apply truncate text-sm font-medium text-orange-400;
}

.plugin-detail__related-meta {
	@apply truncate text-xs text-gray-400;
}

.plugin-detail__related-tags {
	@apply mt-0.5 flex flex-wrap gap-1;
}

.plugin-detail__related-tag {
	@apply rounded-full px-2 py-0.5 text-xs;
	background: rgba(197, 71, 4, 0.18);
	border: 1px solid rgba(255, 108, 33, 0.3);
	color: #fb923c;
}

.plugin-detail__related-reason {
	@apply mt-0.5 text-xs text-gray-400;
}

.plugin-history {
	@apply flex flex-col gap-3 p-4 sm:rounded-lg sm:p-4;
	background: #141414;
	border-top: 1px solid #2a2a2a;
	border-bottom: 1px solid #2a2a2a;
}

@media (width >= 40rem) {
	.plugin-history {
		border: 1px solid #2a2a2a;
	}
}

.plugin-history__title {
	@apply text-sm font-semibold uppercase tracking-widest text-gray-400;
}

.plugin-history__list {
	@apply grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm;
}

.plugin-history__item {
	@apply col-span-full grid grid-cols-subgrid items-baseline;
}

.plugin-history__date {
	@apply whitespace-nowrap tabular-nums text-gray-400;
}

.plugin-history__text {
	@apply min-w-0 break-words text-gray-200;
}

.plugin-history__link {
	@apply text-orange-400 transition-colors duration-100 hover:text-orange-300 hover:underline;
}

.plugin-history__name-note {
	@apply text-xs text-gray-400;
}

.plugin-history__reason {
	@apply text-gray-400;
}

.plugin-detail__developer {
	@apply flex flex-col gap-4 p-4 sm:rounded-lg sm:p-6;
	background: #141414;
	border-top: 1px solid #2a2a2a;
	border-bottom: 1px solid #2a2a2a;
}

@media (width >= 40rem) {
	.plugin-detail__developer {
		border: 1px solid #2a2a2a;
	}
}

.plugin-detail__developer-title {
	@apply text-sm font-semibold uppercase tracking-widest text-gray-400;
}

.plugin-detail__developer-head {
	@apply flex flex-wrap items-baseline gap-x-3 gap-y-1;
}

.plugin-detail__developer-name {
	@apply text-xl font-semibold tracking-tight text-orange-500 transition-colors duration-100 hover:text-orange-400 sm:text-2xl;
}

.plugin-detail__developer-name--plain {
	@apply text-gray-200;
}

.plugin-detail__developer-statistics {
	@apply flex flex-wrap gap-x-8 gap-y-3;
}

.plugin-detail__developer-statistic {
	@apply flex min-w-0 flex-col;
}

.plugin-detail__developer-statistic-value {
	@apply text-lg font-bold tabular-nums text-gray-100;
}

.plugin-detail__developer-statistic-value--date {
	@apply text-base font-semibold;
}

.plugin-detail__developer-statistic-label {
	@apply text-xs text-gray-400;
}

.plugin-detail__contributors {
	@apply flex flex-col gap-2 border-t pt-3;
	border-color: #2a2a2a;
}

.plugin-detail__contributors-title {
	@apply text-xs font-medium uppercase tracking-wider text-gray-400;
}

.plugin-detail__contributor-list {
	@apply flex flex-col gap-1.5;
}

.plugin-detail__contributor {
	@apply flex flex-wrap items-baseline gap-x-2;
}

.plugin-detail__contributor-name {
	@apply text-sm font-medium text-orange-400 transition-colors duration-100 hover:text-orange-300;
}

.plugin-detail__contributor-name--plain {
	@apply text-gray-300;
}

.plugin-detail__contributor-meta {
	@apply text-xs tabular-nums text-gray-400;
}

.plugin-detail__developer-link {
	@apply mt-auto self-start rounded-full border border-orange-600 px-4 py-1 text-sm text-orange-400 transition hover:bg-orange-600 hover:text-white;
}

/* ── Desktop layout: developer card fills the space beside the info card ── */

@media (min-width: 1024px) {
	.plugin-detail {
		@apply grid grid-cols-2;
	}

	.plugin-detail__information {
		grid-column: 1;
		grid-row: 1;
	}

	.plugin-detail__developer {
		grid-column: 2;
		grid-row: 1;
	}

	.plugin-detail__chart-card {
		grid-column: 1 / -1;
		grid-row: 2;
	}

	.plugin-detail__related {
		grid-column: 1 / -1;
		grid-row: 3;
	}

	.plugin-history {
		grid-column: 1 / -1;
	}
}

@media (width < 40rem) {
	.plugin-notices {
		@apply gap-2 pt-2;
	}

	.plugin-status,
	.plugin-unavailable {
		@apply px-(--page-edge) py-3;
	}

	.plugin-story {
		@apply gap-2 px-(--page-edge) py-3;
	}

	.plugin-story__body {
		@apply gap-2;
	}

	.plugin-story__sources {
		@apply pt-2;
	}

	.plugin-status__link {
		@apply inline-flex min-h-11 items-center;
	}

	.plugin-status__successor {
		@apply relative;
	}

	.plugin-status__successor::after {
		@apply absolute;
		content: '';
		inset: -0.75rem -0.5rem;
	}

	.plugin-detail {
		@apply grid gap-0 pt-2 pb-0;
		grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
	}

	.plugin-detail__information,
	.plugin-detail__statistics,
	.plugin-detail__links {
		display: contents;
	}

	.plugin-detail__title,
	.plugin-detail__previous,
	.plugin-detail__description,
	.plugin-detail__tags,
	.plugin-detail__statistic,
	.plugin-detail__chart-card,
	.plugin-detail__related,
	.plugin-history,
	.plugin-detail__developer {
		grid-column: 1 / -1;
	}

	.plugin-detail__tags,
	.plugin-detail__statistic:nth-child(2),
	.plugin-detail__statistic:nth-child(4),
	.plugin-detail__link {
		overflow-anchor: none;
	}

	.plugin-detail__title {
		@apply px-(--page-edge);
		order: 1;
	}

	.plugin-detail__previous {
		@apply px-(--page-edge);
		order: 2;
	}

	.plugin-detail__statistic:nth-child(1) {
		@apply mb-1 px-(--page-edge);
		order: 3;
	}

	.plugin-detail__statistic:nth-child(1) .plugin-detail__statistic-label {
		@apply sr-only;
	}

	.plugin-detail__statistic:nth-child(1) .plugin-detail__statistic-value {
		@apply text-sm whitespace-normal text-gray-300;
		overflow-wrap: anywhere;
	}

	.plugin-detail__statistic:nth-child(1) .plugin-detail__statistic-value::before {
		content: 'by ';
	}

	.plugin-detail__statistic--missing {
		display: none;
	}

	.plugin-detail__description {
		@apply mb-0 px-(--page-edge);
		order: 4;
	}

	.plugin-detail__statistic:nth-child(5) {
		@apply mt-2 flex flex-col-reverse px-(--page-edge) pt-3;
		order: 5;
		background: #141414;
		border-top: 1px solid #2a2a2a;
	}

	.plugin-detail__statistic:nth-child(5) .plugin-detail__statistic-value {
		@apply text-3xl leading-9 font-bold tracking-tight tabular-nums;
	}

	.plugin-detail__statistic:nth-child(5) .plugin-detail__statistic-label {
		@apply text-sm font-normal text-gray-400 lowercase;
	}

	.plugin-detail__statistic--new .plugin-detail__statistic-label {
		@apply opacity-0;
	}

	.plugin-detail__statistic:nth-child(3) {
		@apply flex items-baseline gap-1.5 px-(--page-edge) pt-1;
		order: 6;
		background: #141414;
	}

	.plugin-detail__statistic:nth-child(3) .plugin-detail__statistic-label {
		@apply text-sm font-normal text-gray-400;
	}

	.plugin-detail__statistic:nth-child(3) .plugin-detail__statistic-value {
		@apply text-sm font-semibold tabular-nums;
	}

	.plugin-detail__chart-card {
		@apply px-(--page-edge) pt-2;
		order: 7;
		border-top: 0;
	}

	.plugin-detail__chart-card :deep(.series-chart__presets) {
		margin-inline-start: calc(var(--page-edge) * -1);
		--scroll-row-pad: var(--page-edge);
	}

	.plugin-detail__statistic:nth-child(4),
	.plugin-detail__statistic:nth-child(2) {
		@apply mt-2 flex min-h-16 flex-col justify-center gap-0.5 px-(--page-edge) py-3;
		grid-column: auto;
		background: #141414;
		border-top: 1px solid #2a2a2a;
		border-bottom: 1px solid #2a2a2a;
	}

	.plugin-detail__statistic:nth-child(4) {
		order: 8;
		border-right: 1px solid #2a2a2a;
	}

	.plugin-detail__statistic:nth-child(2) {
		order: 9;
	}

	.plugin-detail__statistic:nth-child(4) .plugin-detail__statistic-label,
	.plugin-detail__statistic:nth-child(2) .plugin-detail__statistic-label {
		@apply font-normal text-gray-400;
	}

	.plugin-detail__link {
		@apply flex min-h-12 items-center justify-between gap-2 rounded-none border-0 px-(--page-edge) py-2 text-sm font-medium;
		order: 10;
		background: #141414;
		border-bottom: 1px solid #2a2a2a;
	}

	.plugin-detail__link:nth-child(odd) {
		border-right: 1px solid #2a2a2a;
	}

	.plugin-detail__link:last-child:nth-child(odd) {
		grid-column: 1 / -1;
		border-right: 0;
	}

	.plugin-detail__link::after {
		content: '↗';
		@apply text-base;
	}

	.plugin-detail__link:focus-visible {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.plugin-detail__tags {
		@apply mt-4 block text-sm;
		order: 11;
		margin-bottom: -0.4375rem;
		--scroll-row-gap: 0.25rem;
	}

	.plugin-detail__tags::before {
		@apply mb-px block px-(--page-edge) text-sm font-semibold tracking-widest text-gray-400 uppercase;
		content: 'Tags';
	}

	.plugin-detail__tag-link + span {
		display: none;
	}

	.plugin-detail__tag-link {
		@apply relative inline-flex flex-none items-center rounded-full px-3 text-sm whitespace-nowrap text-gray-200;
		min-height: 1.875rem;
		margin-block: 0.4375rem;
		background-color: #1c1c1c;
		box-shadow: inset 0 0 0 1px #333;
	}

	.plugin-detail__tag-link::after {
		@apply absolute;
		content: '';
		inset: -0.4375rem 0;
	}

	.plugin-detail__tag-link:hover {
		color: #ff6c21;
	}

	.plugin-detail__tag-link:active {
		background-color: #3a2010;
	}

	.plugin-detail__related {
		@apply mt-2 gap-2 px-(--page-edge) py-3;
		order: 13;
	}

	.plugin-detail__related-grid {
		@apply -mx-(--page-edge) block;
		--scroll-row-background: #141414;
		--scroll-row-room: var(--page-edge);
		--scroll-row-gap: 0.5rem;
		--scroll-row-focus-offset: -0.4375rem;
	}

	.plugin-detail__related-grid :deep(.scroll-row__track) {
		display: grid;
		grid-auto-flow: column;
		grid-template-rows: repeat(2, auto);
		grid-auto-columns: auto;
	}

	.plugin-detail__related-grid :deep(.scroll-row__track)::after {
		grid-row: 1 / -1;
		margin-inline-start: -1px;
	}

	.plugin-detail__related-card {
		@apply min-w-0 gap-0.5 self-stretch;
		width: 15rem;
		scroll-snap-align: start;
	}

	.plugin-detail__related-card:only-child {
		grid-row: 1 / -1;
	}

	.plugin-detail__related-name {
		@apply text-base;
	}

	.plugin-detail__related-meta {
		@apply text-sm;
	}

	.plugin-detail__related-tags {
		@apply mt-1.5;
	}

	.plugin-history {
		@apply mt-2 gap-2 px-(--page-edge) py-3;
		order: 14;
	}

	.plugin-detail__developer {
		@apply mt-2 gap-2 px-(--page-edge) py-3;
		order: 12;
	}

	.plugin-detail__developer:has(.plugin-detail__contributors) {
		@apply pb-0;
	}

	.plugin-detail__developer-head {
		@apply relative -mx-(--page-edge) -my-2.5 block;
	}

	.plugin-detail__developer-name {
		@apply flex min-h-12 items-center py-2.5 pl-(--page-edge) text-xl;
		padding-right: calc(var(--page-chevron-room) + 0.25rem);
		overflow-wrap: anywhere;
	}

	.plugin-detail__developer-name::after {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.plugin-detail__developer-name--plain::after {
		display: none;
	}

	.plugin-detail__developer-name:active {
		background: #3a2010;
	}

	.plugin-detail__developer-name:focus-visible {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.plugin-detail__developer-statistics {
		@apply gap-x-6 gap-y-2;
	}

	.plugin-detail__developer-statistic-label {
		@apply text-sm;
	}

	.plugin-detail__contributors {
		@apply pt-2;
	}

	.plugin-detail__contributor-list {
		@apply -mx-(--page-edge) gap-0;
	}

	.plugin-detail__contributor {
		@apply relative min-h-12 content-center py-1.5 pl-(--page-edge);
		padding-right: calc(var(--page-chevron-room) + 0.25rem);
		border-top: 1px solid #222;
	}

	.plugin-detail__contributor-name {
		@apply text-base;
		overflow-wrap: anywhere;
	}

	.plugin-detail__contributor-name::after {
		@apply absolute inset-0;
		content: '';
	}

	.plugin-detail__contributor-name::before {
		@apply absolute top-1/2 right-(--page-chevron) size-2;
		content: '';
		border-top: 2px solid #737373;
		border-right: 2px solid #737373;
		transform: translateY(-50%) rotate(45deg);
	}

	.plugin-detail__contributor-name--plain::before {
		display: none;
	}

	.plugin-detail__contributor:has(.plugin-detail__contributor-name:active) {
		background: #3a2010;
	}

	.plugin-detail__contributor-name:focus-visible {
		outline: none;
	}

	.plugin-detail__contributor-name:focus-visible::after {
		outline: 2px solid #ff6c21;
		outline-offset: -2px;
	}

	.plugin-detail__contributor-meta {
		@apply text-sm;
	}

	.plugin-detail__developer-link {
		display: none;
	}
}
</style>
