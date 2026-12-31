<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { show as about } from '@/actions/App/Http/Controllers/AboutController';
import { show as apiDocumentation } from '@/actions/App/Http/Controllers/ApiDocumentationController';
import { index as archiveIndex } from '@/actions/App/Http/Controllers/ArchiveController';
import { index as developersIndex } from '@/actions/App/Http/Controllers/DeveloperController';
import { index as historyIndex } from '@/actions/App/Http/Controllers/HistoryController';
import { index as homeIndex } from '@/actions/App/Http/Controllers/HomeController';
import { index as pluginsIndex } from '@/actions/App/Http/Controllers/PluginController';
import { show as stats } from '@/actions/App/Http/Controllers/StatsController';
import { index as tagsIndex } from '@/actions/App/Http/Controllers/TagController';
import SeasonalShine from '@/components/SeasonalShine.vue';

interface NavigationLink {
	href: string;
	label: string;
	exact: boolean;
	detailPrefix?: string;
	seasonal?: boolean;
}

const page = usePage();

const links: NavigationLink[] = [
	{ href: homeIndex.url(), label: 'Home', exact: true },
	{ href: pluginsIndex.url(), label: 'Plugins', exact: false, detailPrefix: '/plugin/' },
	{ href: developersIndex.url(), label: 'Developers', exact: false },
	{ href: tagsIndex.url(), label: 'Tags', exact: false, detailPrefix: '/tag/' },
	{ href: historyIndex.url(), label: 'History', exact: true },
	{ href: archiveIndex.url(), label: 'Archive', exact: true },
];

const endLinks: NavigationLink[] = [
	{ href: about.url(), label: 'About', exact: true },
	{ href: apiDocumentation.url(), label: 'API', exact: true },
	{ href: stats.url(), label: 'Stats', exact: true },
];

const seasonalLinks = computed((): NavigationLink[] =>
	(page.props.seasonalLinks ?? []).map((link) => ({ href: link.href, label: link.label, exact: false, detailPrefix: link.prefix, seasonal: true })),
);

const currentPath = computed(() => new URL(page.url, 'http://x').pathname);

function isActive(link: NavigationLink): boolean {
	if (link.exact) {
		return currentPath.value === link.href;
	}
	return currentPath.value.startsWith(link.href) || (link.detailPrefix !== undefined && currentPath.value.startsWith(link.detailPrefix));
}

function linkClass(link: NavigationLink): string {
	if (isActive(link)) {
		return 'app-navigation__link--active';
	}

	return link.seasonal ? 'app-navigation__link--seasonal' : 'app-navigation__link--inactive';
}
</script>

<template>
	<nav class="app-navigation" :class="{ 'app-navigation--seasonal': seasonalLinks.length }">
		<div class="app-navigation__inner">
			<div class="app-navigation__group">
				<Link
					v-for="link in [...links, ...seasonalLinks]"
					:key="link.href"
					:href="link.href"
					class="app-navigation__link"
					:class="linkClass(link)"
				>
					{{ link.label }}
					<SeasonalShine v-if="link.seasonal" :plays="!isActive(link)" />
				</Link>
			</div>
			<div class="app-navigation__group app-navigation__group--end">
				<Link
					v-for="link in endLinks"
					:key="link.href"
					:href="link.href"
					class="app-navigation__link"
					:class="linkClass(link)"
				>
					{{ link.label }}
				</Link>
			</div>
		</div>
	</nav>
</template>

<style scoped>
@reference "tailwindcss";

.app-navigation {
	@apply hidden border-b border-neutral-700 bg-neutral-900 px-4 sm:block;
}

.app-navigation__inner {
	@apply flex gap-1 overflow-x-auto py-2;
	scrollbar-width: none;
}

.app-navigation__inner::-webkit-scrollbar {
	display: none;
}

.app-navigation__group {
	@apply flex flex-shrink-0 gap-1;
}

.app-navigation__group--end {
	@apply ml-auto;
}

.app-navigation__link {
	@apply relative flex-shrink-0 rounded-full px-3 py-1 text-sm transition-colors;
}

.app-navigation__link--active {
	@apply bg-orange-700 text-white;
}

.app-navigation__link--inactive {
	@apply text-gray-400 hover:bg-neutral-700 hover:text-white;
}

.app-navigation__link--seasonal {
	@apply hover:text-white;
	color: #ff6c21;
	box-shadow: inset 0 0 0 1px #ff6c21;
}

.app-navigation__link--seasonal:hover {
	background: #c54704;
}

@media (width < 52rem) {
	.app-navigation--seasonal .app-navigation__link {
		@apply px-2;
	}
}

@media (width < 47rem) {
	.app-navigation--seasonal {
		@apply px-2;
	}

	.app-navigation--seasonal .app-navigation__inner,
	.app-navigation--seasonal .app-navigation__group {
		@apply gap-0.5;
	}

	.app-navigation--seasonal .app-navigation__link {
		@apply px-1.5 leading-5;
		font-size: 13px;
	}
}
</style>
