<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show as pluginShow } from '@/actions/App/Http/Controllers/PluginController';
import { month as rewindMonth, year as rewindYear } from '@/actions/App/Http/Controllers/RewindController';
import HistoryUpdateCard from '@/components/HistoryUpdateCard.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatNumber } from '@/utils/formatting';
import { monthTitle, parseUpdate, pluralise } from '@/utils/history';
import type { HistoryUpdate } from '@/utils/history';
import { day, monthLastDay, monthPart } from '@/utils/rewind';
import type { RewindPoint } from '@/utils/rewind';

defineOptions({ layout: AppLayout });

interface HighlightPlugin {
	name: string;
	display: string;
	author: string | null;
	released_on: string | null;
	removed_on: string | null;
}

interface MonthRelease {
	name: string;
	display: string;
	author: string | null;
	date: string | null;
}

interface MonthRemoval extends MonthRelease {
	reason: string;
	peak: number | null;
}

const props = defineProps<{
	year: number;
	month: string;
	from: string | null;
	to: string | null;
	numbers: {
		plugins_start?: RewindPoint;
		plugins_end?: RewindPoint;
		released?: number;
		new_developers?: number;
		removed?: number;
	};
	highlights: {
		most_gained?: HighlightPlugin & { gain: number; start: number | null; end: number | null };
		fastest_growing?: HighlightPlugin & { gain_pct: number; gain: number | null; start: number | null; end: number | null };
		biggest_release?: HighlightPlugin & { installs: number; date: string | null };
	};
	releases: MonthRelease[];
	removals: MonthRemoval[];
	updates: Record<string, unknown>[];
	previous: string | null;
	next: string | null;
}>();

const LIST_LIMIT = 30;

const name = computed(() => monthTitle(props.month));
const heading = computed(() => `${name.value} on the RuneLite Plugin Hub`);
const yearUrl = computed(() => rewindYear.url(props.year));
const lastDay = computed(() => monthLastDay(props.month));

function totalNote(end: RewindPoint, start: RewindPoint | undefined, format: (value: number) => string): string | null {
	const parts: string[] = [];

	if (end.date !== lastDay.value) {
		parts.push(`on ${day(end.date)}`);
	}

	if (start) {
		parts.push(start.date.endsWith('-01') ? `from ${format(start.value)}` : `from ${format(start.value)} on ${day(start.date)}`);
	}

	return parts.length ? parts.join(', ') : null;
}

const statistics = computed(() => {
	const numbers = props.numbers;
	const list: { key: string; label: string; value: string; note: string | null }[] = [];

	if (numbers.plugins_end) {
		list.push({
			key: 'plugins',
			label: 'Plugins on the hub',
			value: formatNumber(numbers.plugins_end.value),
			note: totalNote(numbers.plugins_end, numbers.plugins_start, formatNumber),
		});
	}

	if (numbers.released !== undefined) {
		list.push({ key: 'released', label: 'Plugins released', value: formatNumber(numbers.released), note: null });
	}

	if (numbers.new_developers !== undefined) {
		list.push({ key: 'new-developers', label: 'New developers', value: formatNumber(numbers.new_developers), note: null });
	}

	if (numbers.removed !== undefined) {
		list.push({ key: 'removed', label: 'Removals', value: formatNumber(numbers.removed), note: null });
	}

	return list;
});

const highlightCards = computed(() => {
	const { most_gained: gained, fastest_growing: growing, biggest_release: release } = props.highlights;
	const cards: { key: string; title: string; plugin: HighlightPlugin; value: string; label: string; note: string | null }[] = [];

	if (gained) {
		cards.push({
			key: 'most-gained',
			title: 'Most installs gained',
			plugin: gained,
			value: `+${formatNumber(gained.gain)}`,
			label: 'installs gained',
			note: null,
		});
	}

	if (growing) {
		cards.push({
			key: 'fastest-growing',
			title: 'Fastest growing',
			plugin: growing,
			value: `+${growing.gain_pct.toLocaleString('en-US', { maximumFractionDigits: 1 })}%`,
			label: 'growth in installs',
			note: growing.start !== null && growing.end !== null ? `${formatNumber(growing.start)} to ${formatNumber(growing.end)}` : null,
		});
	}

	if (release) {
		cards.push({
			key: 'biggest-release',
			title: 'Biggest new release',
			plugin: release,
			value: formatNumber(release.installs),
			label: 'installs',
			note: release.released_on ? `Released ${day(release.released_on)}` : null,
		});
	}

	return cards;
});

const updateEntries = computed(() =>
	props.updates
		.map((raw, index) => ({ date: typeof raw.date === 'string' ? raw.date : null, update: parseUpdate(raw, index) }))
		.filter((entry): entry is { date: string | null; update: HistoryUpdate } => entry.update !== null),
);

function monthUrl(month: string): string {
	return rewindMonth.url({ year: Number(month.slice(0, 4)), month: monthPart(month) });
}
</script>

<template>
	<Head :title="`${heading} | RuneLite Plugin Stats`" />

	<div class="rewind-month-page">
		<header class="rewind-month-page__intro">
			<h1 class="rewind-month-page__title">Plugin Hub in {{ name }}</h1>
			<dl v-if="statistics.length" class="rewind-month-page__statistics">
				<div v-for="statistic in statistics" :key="statistic.key" class="rewind-month-page__statistic">
					<dt class="rewind-month-page__statistic-label">{{ statistic.label }}</dt>
					<dd class="rewind-month-page__statistic-value">{{ statistic.value }}</dd>
					<dd v-if="statistic.note" class="rewind-month-page__statistic-note">{{ statistic.note }}</dd>
				</div>
			</dl>
		</header>

		<section v-if="highlightCards.length" class="rewind-month-page__section" aria-labelledby="month-highlights-title">
			<h2 id="month-highlights-title" class="rewind-month-page__section-title">Highlights</h2>
			<ul class="rewind-month-page__highlights">
				<li v-for="card in highlightCards" :key="card.key" class="rewind-month-page__highlight">
					<h3 class="rewind-month-page__highlight-title">{{ card.title }}</h3>
					<Link :href="pluginShow.url(card.plugin.name)" class="rewind-month-page__highlight-name">{{ card.plugin.display }}</Link>
					<span v-if="card.plugin.author" class="rewind-month-page__muted">by {{ card.plugin.author }}</span>
					<span v-if="card.plugin.removed_on" class="rewind-month-page__removed">Removed {{ day(card.plugin.removed_on) }}</span>
					<p class="rewind-month-page__highlight-number">
						<span class="rewind-month-page__highlight-value">{{ card.value }}</span>
						<span class="rewind-month-page__highlight-label">{{ card.label }}</span>
					</p>
					<p v-if="card.note" class="rewind-month-page__muted">{{ card.note }}</p>
				</li>
			</ul>
		</section>

		<section v-if="updateEntries.length" class="rewind-month-page__section" aria-labelledby="month-updates-title">
			<h2 id="month-updates-title" class="rewind-month-page__section-title">Major game {{ pluralise(updateEntries.length, 'update') }}</h2>
			<ol class="rewind-month-page__updates">
				<li v-for="entry in updateEntries" :key="entry.update.key" class="rewind-month-page__update">
					<time v-if="entry.date" :datetime="entry.date" class="rewind-month-page__update-date">{{ day(entry.date) }}</time>
					<HistoryUpdateCard :update="entry.update" />
				</li>
			</ol>
		</section>

		<section v-if="releases.length" class="rewind-month-page__section" aria-labelledby="month-releases-title">
			<h2 id="month-releases-title" class="rewind-month-page__section-title">
				{{ formatNumber(releases.length) }} {{ pluralise(releases.length, 'release') }}
			</h2>
			<ul class="rewind-month-page__list">
				<li v-for="release in releases.slice(0, LIST_LIMIT)" :key="release.name" class="rewind-month-page__item">
					<Link :href="pluginShow.url(release.name)" class="rewind-month-page__item-name">{{ release.display }}</Link>
					<span class="rewind-month-page__item-meta">
						<template v-if="release.author">by {{ release.author }}</template>
						<template v-if="release.author && release.date"> · </template>
						<time v-if="release.date" :datetime="release.date">{{ day(release.date) }}</time>
					</span>
				</li>
			</ul>
			<details v-if="releases.length > LIST_LIMIT" class="rewind-month-page__more">
				<summary class="rewind-month-page__more-toggle">Show all {{ formatNumber(releases.length) }}</summary>
				<ul class="rewind-month-page__list">
					<li v-for="release in releases.slice(LIST_LIMIT)" :key="release.name" class="rewind-month-page__item">
						<Link :href="pluginShow.url(release.name)" class="rewind-month-page__item-name">{{ release.display }}</Link>
						<span class="rewind-month-page__item-meta">
							<template v-if="release.author">by {{ release.author }}</template>
							<template v-if="release.author && release.date"> · </template>
							<time v-if="release.date" :datetime="release.date">{{ day(release.date) }}</time>
						</span>
					</li>
				</ul>
			</details>
		</section>

		<section v-if="removals.length" class="rewind-month-page__section" aria-labelledby="month-removals-title">
			<h2 id="month-removals-title" class="rewind-month-page__section-title">
				{{ formatNumber(removals.length) }} {{ pluralise(removals.length, 'removal') }}
			</h2>
			<ul class="rewind-month-page__list">
				<li v-for="removal in removals.slice(0, LIST_LIMIT)" :key="removal.name" class="rewind-month-page__item">
					<Link :href="pluginShow.url(removal.name)" class="rewind-month-page__item-name">{{ removal.display }}</Link>
					<span class="rewind-month-page__item-meta">
						{{ removal.reason }}<template v-if="removal.date"> · <time :datetime="removal.date">{{ day(removal.date) }}</time></template><template v-if="removal.peak !== null"> · peak {{ formatNumber(removal.peak) }} installs</template>
					</span>
				</li>
			</ul>
			<details v-if="removals.length > LIST_LIMIT" class="rewind-month-page__more">
				<summary class="rewind-month-page__more-toggle">Show all {{ formatNumber(removals.length) }}</summary>
				<ul class="rewind-month-page__list">
					<li v-for="removal in removals.slice(LIST_LIMIT)" :key="removal.name" class="rewind-month-page__item">
						<Link :href="pluginShow.url(removal.name)" class="rewind-month-page__item-name">{{ removal.display }}</Link>
						<span class="rewind-month-page__item-meta">
							{{ removal.reason }}<template v-if="removal.date"> · <time :datetime="removal.date">{{ day(removal.date) }}</time></template><template v-if="removal.peak !== null"> · peak {{ formatNumber(removal.peak) }} installs</template>
						</span>
					</li>
				</ul>
			</details>
		</section>

		<nav class="rewind-month-page__pager" aria-label="Months">
			<Link v-if="previous" :href="monthUrl(previous)" class="rewind-month-page__pager-link" rel="prev">← {{ monthTitle(previous) }}</Link>
			<Link :href="yearUrl" class="rewind-month-page__pager-link rewind-month-page__pager-link--year">Rewind {{ year }}</Link>
			<Link v-if="next" :href="monthUrl(next)" class="rewind-month-page__pager-link rewind-month-page__pager-link--next" rel="next">{{ monthTitle(next) }} →</Link>
		</nav>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.rewind-month-page {
	@apply mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 pt-4 pb-12 sm:gap-8 sm:pt-6;
}

.rewind-month-page__intro {
	@apply flex flex-col gap-2 rounded-xl p-5 sm:p-6;
	background: #141414;
	border: 1px solid #2a2a2a;
}

.rewind-month-page__title {
	@apply text-2xl font-bold tracking-tight text-orange-500 sm:text-3xl;
}

.rewind-month-page__statistics {
	@apply mt-2 grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-4;
}

.rewind-month-page__statistic {
	@apply flex min-w-0 flex-col;
}

.rewind-month-page__statistic-label {
	@apply text-xs text-gray-400;
}

.rewind-month-page__statistic-value {
	@apply text-xl font-bold text-gray-100 tabular-nums;
}

.rewind-month-page__statistic-note {
	@apply text-[0.7rem] leading-snug text-gray-500;
}

.rewind-month-page__section {
	@apply flex flex-col gap-3;
}

.rewind-month-page__section-title {
	@apply border-l-2 pl-3 text-lg font-bold tracking-tight text-gray-100 sm:text-xl;
	border-color: #ff6c21;
}

.rewind-month-page__highlights {
	@apply grid grid-cols-1 gap-3 md:grid-cols-3;
}

.rewind-month-page__highlight {
	@apply relative flex min-w-0 flex-col gap-1 overflow-hidden rounded-xl p-5;
	background: #161616;
	border: 1px solid #2c2c2c;
}

.rewind-month-page__highlight::before {
	@apply pointer-events-none absolute inset-x-0 top-0 h-1;
	content: '';
	background: #c54704;
}

.rewind-month-page__highlight-title {
	@apply text-xs font-semibold tracking-wider text-orange-400/80 uppercase;
}

.rewind-month-page__highlight-name {
	@apply text-xl font-bold text-orange-300 hover:text-orange-200;
	overflow-wrap: anywhere;
}

.rewind-month-page__highlight-number {
	@apply mt-2 flex items-baseline gap-2;
}

.rewind-month-page__highlight-value {
	@apply text-3xl font-extrabold tracking-tight text-white tabular-nums;
}

.rewind-month-page__highlight-label {
	@apply text-sm text-orange-300/90;
}

.rewind-month-page__muted {
	@apply text-sm text-gray-400;
	overflow-wrap: anywhere;
}

.rewind-month-page__removed {
	@apply flex items-center self-start px-2 text-xs font-medium;
	height: 20px;
	border-radius: 10px;
	background: rgba(239, 68, 68, 0.14);
	color: #fca5a5;
}

.rewind-month-page__updates {
	@apply grid grid-cols-1 gap-4 lg:grid-cols-2;
}

.rewind-month-page__update {
	@apply flex min-w-0 flex-col gap-1.5;
}

.rewind-month-page__update-date {
	@apply text-xs font-medium text-gray-400;
}

.rewind-month-page__list {
	@apply grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3;
}

.rewind-month-page__item {
	@apply flex min-w-0 flex-col rounded-lg px-3 py-2;
	background: #1a1a1a;
	border: 1px solid #262626;
}

.rewind-month-page__item-name {
	@apply font-medium text-orange-300 hover:text-orange-200;
	overflow-wrap: anywhere;
}

.rewind-month-page__item-meta {
	@apply text-xs text-gray-400;
	overflow-wrap: anywhere;
}

.rewind-month-page__more {
	@apply flex flex-col gap-2;
}

.rewind-month-page__more[open] > .rewind-month-page__more-toggle {
	display: none;
}

.rewind-month-page__more-toggle {
	@apply relative flex cursor-pointer items-center self-start px-3 text-sm font-medium text-orange-300 hover:text-orange-200;
	width: fit-content;
	height: 30px;
	border-radius: 15px;
	background: rgba(255, 108, 33, 0.12);
	border: 1px solid rgba(255, 108, 33, 0.35);
	list-style: none;
}

.rewind-month-page__more-toggle::after,
.rewind-month-page__pager-link::after {
	@apply absolute inset-x-0;
	content: '';
	top: 50%;
	height: 44px;
	transform: translateY(-50%);
}

.rewind-month-page__more-toggle::-webkit-details-marker {
	display: none;
}

.rewind-month-page__pager {
	@apply grid grid-cols-2 items-center gap-3 border-t pt-4 text-sm sm:flex sm:justify-between;
	border-color: #2a2a2a;
}

.rewind-month-page__pager-link {
	@apply relative flex items-center justify-self-start px-3 font-medium text-gray-200 transition-colors duration-100 hover:text-orange-300;
	height: 30px;
	border-radius: 15px;
	background: #1f1f1f;
	border: 1px solid #333;
}

.rewind-month-page__pager-link--next {
	@apply col-start-2 justify-self-end;
}

.rewind-month-page__pager-link--year {
	@apply col-span-2 row-start-2 justify-self-center text-orange-300;
}

@media (width < 40rem) {
	.rewind-month-page {
		@apply gap-2 px-(--page-edge) pt-2 pb-2;
	}

	.rewind-month-page__intro {
		@apply p-3;
	}

	.rewind-month-page__section {
		@apply mt-2 gap-2;
	}

	.rewind-month-page__highlights,
	.rewind-month-page__updates {
		@apply gap-2;
	}

	.rewind-month-page__highlight {
		@apply p-3;
	}

	.rewind-month-page__pager {
		@apply mt-2 gap-2 pt-2;
	}
}
</style>
