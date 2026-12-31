<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Component } from 'vue';
import { popular as developersPopular, show as developerShow } from '@/actions/App/Http/Controllers/DeveloperController';
import { index as historyIndex } from '@/actions/App/Http/Controllers/HistoryController';
import { topAbsolute } from '@/actions/App/Http/Controllers/MetricsController';
import { index as pluginsIndex, show as pluginShow } from '@/actions/App/Http/Controllers/PluginController';
import HomeCard from '@/components/HomeCard.vue';
import HomeLatestCard from '@/components/HomeLatestCard.vue';
import HomeRow from '@/components/HomeRow.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { HomeCardStatistic, HomeDeveloperEntry, HomePluginEntry, HomePluginSectionKey, HomeSection } from '@/types';
import { formatDate, formatDateTime, formatNumber, formatPluginInstalls, formatRelativeTime, formatSignedNumber, formatSignedPercent, isNewPlugin } from '@/utils/formatting';

defineOptions({ layout: AppLayout });

const props = defineProps<{
	sections: HomeSection[];
	dataThrough: string | null;
	moreLinks: { label: string; href: string }[];
}>();

const page = usePage();

const buttonComponents = import.meta.glob<Component>('../components/seasonalButtons/*.vue', { eager: true, import: 'default' });

const seasonalButtons = computed(() =>
	(page.props.seasonalLinks ?? []).flatMap((link) => {
		const component = buttonComponents[`../components/seasonalButtons/${link.button}.vue`];

		return component === undefined ? [] : [{ link, component }];
	}),
);

const quietLinks = computed(() => props.moreLinks.filter((link) => !(page.props.seasonalLinks ?? []).some((seasonal) => seasonal.href === link.href)));

interface SectionMeta {
	title: string;
	seeAll?: { href: string; label: string };
}

const sectionMeta: Record<HomeSection['key'], SectionMeta> = {
	trending: { title: 'Trending' },
	top_month: {
		title: 'Top this month',
		seeAll: { href: topAbsolute.url({ query: { period: '30d' } }), label: 'See all' },
	},
	new_releases: {
		title: 'New releases',
		seeAll: { href: pluginsIndex.url(), label: 'See all plugins' },
	},
	popular_recent: { title: 'Popular recent releases' },
	recently_updated: {
		title: 'Recently updated',
		seeAll: { href: pluginsIndex.url(), label: 'See all plugins' },
	},
	popular_developers: {
		title: 'Popular developers this week',
		seeAll: { href: developersPopular.url({ query: { period: 'week' } }), label: 'See all' },
	},
	latest: {
		title: 'Latest on the hub',
		seeAll: { href: historyIndex.url(), label: 'See the timeline' },
	},
};

function present(statistics: (HomeCardStatistic | null)[]): HomeCardStatistic[] {
	return statistics.filter((statistic): statistic is HomeCardStatistic => statistic !== null);
}

function installsStatistic(installs: number | null, label: string): HomeCardStatistic | null {
	return installs === null ? null : { value: formatNumber(installs), label };
}

function pluginInstallsStatistic(entry: HomePluginEntry, label: string): HomeCardStatistic | null {
	if (entry.current_installs === null) {
		return null;
	}

	const installCount = { current_installs: entry.current_installs, created_on: entry.created_on };

	return {
		value: formatPluginInstalls(installCount, page.props.serverTime),
		label: isNewPlugin(installCount, page.props.serverTime) ? '' : label,
	};
}

function gainStatistic(gain: number | null, label: string, gainPercent: number | null = null): HomeCardStatistic | null {
	if (gain === null) {
		return null;
	}

	return {
		value: formatSignedNumber(gain),
		label,
		tone: gain > 0 ? 'gain' : 'plain',
		badge: gainPercent !== null && gainPercent >= 0.05 ? formatSignedPercent(gainPercent) : undefined,
	};
}

function timeStatistic(date: string | null, verb: string, labelled: 'date' | 'verb'): HomeCardStatistic | null {
	if (!date) {
		return null;
	}

	const day = formatDate(date);
	const relative = props.dataThrough ? formatRelativeTime(date, props.dataThrough) : '';

	return {
		value: relative || day,
		label: labelled === 'date' && relative ? day : verb.toLowerCase(),
		hint: `${verb} ${formatDateTime(date)}`,
	};
}

function pluginStatistics(key: HomePluginSectionKey, entry: HomePluginEntry): HomeCardStatistic[] {
	switch (key) {
		case 'trending':
			return present([gainStatistic(entry.gain, 'this week'), pluginInstallsStatistic(entry, 'installs')]);
		case 'top_month':
			return present([gainStatistic(entry.gain, 'in 30 days', entry.percent), pluginInstallsStatistic(entry, 'installs')]);
		case 'new_releases':
			return present([timeStatistic(entry.created_on, 'Released', 'date'), pluginInstallsStatistic(entry, 'installs so far')]);
		case 'popular_recent':
			return present([pluginInstallsStatistic(entry, 'installs'), timeStatistic(entry.created_on, 'Released', 'verb')]);
		case 'recently_updated':
			return present([timeStatistic(entry.updated_on, 'Updated', 'date'), pluginInstallsStatistic(entry, 'installs')]);
	}
}

function developerStatistics(entry: HomeDeveloperEntry): HomeCardStatistic[] {
	return present([gainStatistic(entry.absolute_growth, 'this week'), installsStatistic(entry.total_installs, 'installs')]);
}

function pluginCount(count: number | null): string | null {
	return count === null ? null : `${formatNumber(count)} ${count === 1 ? 'plugin' : 'plugins'}`;
}

function sectionId(section: HomeSection): string {
	return `home-section-${section.key.replace(/_/g, '-')}`;
}
</script>

<template>
	<div class="home">
		<h1 class="home__title">What's happening on the RuneLite Plugin Hub</h1>

		<div v-if="seasonalButtons.length" class="home__seasonal">
			<component :is="button.component" v-for="button in seasonalButtons" :key="button.link.href" :link="button.link" />
		</div>

		<p v-if="quietLinks.length" class="home__more">
			<Link v-for="link in quietLinks" :key="link.href" :href="link.href" class="home__more-link">{{ link.label }}</Link>
		</p>

		<div v-if="!sections.length" class="home__empty">
			<p>The homepage lists are being rebuilt. Check back in a few minutes.</p>
		</div>

		<HomeRow
			v-for="section in sections"
			:key="section.key"
			:heading-id="sectionId(section)"
			:title="sectionMeta[section.key].title"
			:see-all="sectionMeta[section.key].seeAll"
			:wide="section.key === 'latest'"
		>
			<template v-if="section.key === 'latest'">
				<HomeLatestCard v-for="(item, index) in section.entries" :key="`${item.type}-${item.date ?? ''}-${index}`" :item="item" />
			</template>

			<template v-else-if="section.key === 'popular_developers'">
				<HomeCard
					v-for="developer in section.entries"
					:key="developer.slug"
					:href="developerShow.url(developer.slug)"
					:title="developer.name"
					:subtitle="pluginCount(developer.plugin_count)"
					:statistics="developerStatistics(developer)"
				/>
			</template>

			<template v-else>
				<HomeCard
					v-for="plugin in section.entries"
					:key="plugin.name"
					:href="pluginShow.url(plugin.name)"
					:title="plugin.display"
					:subtitle="plugin.author ? `by ${plugin.author}` : null"
					:statistics="pluginStatistics(section.key, plugin)"
				/>
			</template>
		</HomeRow>
	</div>
</template>

<style scoped>
@reference "tailwindcss";

.home {
	@apply flex w-full flex-col gap-8 overflow-x-clip pt-4 pb-10 sm:gap-10 sm:pt-6;
	padding-inline: max(1rem, (100% - var(--page-column-width)) / 2);
}

.home__title {
	@apply sr-only;
}

.home__seasonal {
	@apply hidden;
}

.home__more {
	@apply flex flex-wrap gap-x-4 gap-y-1 text-sm;
}

.home__more-link {
	@apply text-orange-400 underline-offset-2 hover:text-orange-300 hover:underline;
}

.home__empty {
	@apply rounded-lg border border-neutral-700 bg-neutral-900 p-10 text-center text-gray-400;
}

@media (width < 40rem) {
	.home {
		@apply gap-4 px-(--page-edge) pt-2 pb-0;
	}

	.home__seasonal {
		@apply -mb-2 flex flex-col gap-2;
	}

	.home__empty {
		@apply p-3;
	}
}
</style>
