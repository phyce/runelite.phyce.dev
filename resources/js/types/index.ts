export * from './authentication';

export interface SeasonalLink {
	label: string;
	href: string;
	prefix: string;
	button: string;
}

export interface Plugin {
	id: number;
	name: string;
	git_repo: string;
	display: string;
	author: string;
	support: string;
	description: string;
	tags: string;
	warning: string;
	created_on: string;
	updated_on: string;
	all_time_high: number;
	current_installs: number;
	unavailable_reason?: string;
	previous_names?: string[];
	history?: PluginHistoryEntry[];
}

export type PluginHistoryType = 'released' | 'removed' | 'restored' | 'renamed' | 'replaced';

export interface PluginHistoryName {
	name: string;
	display: string;
	linked: boolean;
}

export interface PluginHistoryEntry {
	date: string;
	type: PluginHistoryType;
	reason?: string;
	from?: PluginHistoryName;
	to?: PluginHistoryName;
	renamed_from?: PluginHistoryName;
}

export interface PluginRemoval {
	removed_on: string | null;
	reason: string;
}

export interface PluginSuccessor {
	type: 'renamed' | 'replaced';
	name: string;
	label: string;
	date: string | null;
}

export interface StorySource {
	label: string;
	url: string;
}

export interface PluginStory {
	title: string;
	html: string;
	sources: StorySource[];
}

export interface ArchiveEntry {
	name: string;
	display: string;
	author: string | null;
	reason: string;
	group: string;
	removed_on: string | null;
	listed_for: string | null;
	listed_days: number | null;
	all_time_high: number | null;
	story: string | null;
}

export interface ArchiveFilter {
	key: string;
	label: string;
	count: number;
}

export interface HomePluginEntry {
	name: string;
	display: string;
	author: string | null;
	current_installs: number | null;
	created_on: string | null;
	updated_on: string | null;
	gain: number | null;
	percent: number | null;
}

export interface HomeDeveloperEntry {
	slug: string;
	name: string;
	plugin_count: number | null;
	total_installs: number | null;
	absolute_growth: number | null;
}

export type HomeLatestType = 'releases' | 'restored' | 'removals' | 'update';

export interface HomeLatestPlugin {
	name: string;
	display?: string | null;
}

export interface HomeLatestItem {
	type: HomeLatestType;
	date?: string | null;
	count?: number | null;
	plugins?: HomeLatestPlugin[] | null;
	label?: string | null;
	title?: string | null;
	url?: string | null;
	reason?: string | null;
}

export type HomePluginSectionKey = 'trending' | 'top_month' | 'new_releases' | 'popular_recent' | 'recently_updated';

export type HomeSection =
	| { key: HomePluginSectionKey; entries: HomePluginEntry[] }
	| { key: 'popular_developers'; entries: HomeDeveloperEntry[] }
	| { key: 'latest'; entries: HomeLatestItem[] };

export interface HomeCardStatistic {
	value: string;
	label: string;
	hint?: string;
	badge?: string;
	tone?: 'gain' | 'plain';
}

export interface PluginHistoryData {
	count: number;
	date: string;
}

export interface GrowthEntry {
	rank: number;
	plugin: Plugin;
	absolute_growth: number;
	pct_growth: number;
	window_start: string;
	window_days: number;
}

export interface RankedPlugin {
	rank: number;
	plugin: Plugin;
	score: number;
	score_installs: number;
	score_growth_30d: number;
	score_retention: number;
	score_consistency: number;
	score_momentum_7d: number;
}

export interface Top100Metrics {
	computed_at: string;
	rankings: RankedPlugin[];
}

export type DeveloperPeriod = 'day' | 'week' | 'month' | 'year' | 'all';

export interface DeveloperRanks {
	installs: number;
}

/** Row shape for /developers/top, /developers/top/popular and /developers/top/growing. */
export interface DeveloperRankEntry {
	rank: number;
	slug: string;
	name: string;
	plugin_count: number;
	total_installs: number;
	contributing_since: string | null;
	absolute_growth: number;
	pct_growth: number;
}

export interface DeveloperRankings {
	window?: string;
	computed_at: string;
	entries: DeveloperRankEntry[];
}

export type TagPeriod = 'day' | 'week' | 'month' | 'year' | 'all';

export interface TagSummary {
	slug: string;
	name: string;
	plugin_count: number;
	total_installs: number;
	first_used?: string | null;
}

export interface TagRankEntry extends TagSummary {
	rank: number;
	absolute_growth: number;
	pct_growth: number;
}

export interface TagRankings {
	window?: string;
	computed_at: string;
	entries: TagRankEntry[];
}

export interface TagPluginEntry {
	plugin: Plugin;
	other_tags: string[];
}

export interface TagDetail {
	slug: string;
	name: string;
	aliases: string[] | null;
	plugin_count: number;
	first_used: string | null;
	days_used: number;
	last_updated: string | null;
	days_since_update: number;
	total_installs: number;
	peak_installs: number;
	ranks: { installs: number };
	plugins: TagPluginEntry[];
}

export interface DeveloperSummary {
	slug: string;
	name: string;
	plugin_count: number;
	total_installs: number;
	contributing_since: string | null;
}

export interface DeveloperIndex {
	computed_at: string;
	count: number;
	developers: DeveloperSummary[];
}

export interface PluginDeveloper {
	slug: string | null;
	name: string;
	plugin_count: number | null;
	total_installs: number | null;
	contributing_since: string | null;
}

export interface DeveloperPluginEntry {
	plugin: Plugin;
	coauthors: string[] | null;
	contributing_since: string | null;
}

export interface Developer {
	slug: string;
	name: string;
	aliases: string[] | null;

	plugin_count: number;
	contributing_since: string | null;
	days_contributing: number;
	last_updated: string | null;
	days_since_update: number;

	total_installs: number;
	peak_installs: number;

	ranks: DeveloperRanks;
	plugins: DeveloperPluginEntry[];
}

export type DeveloperInactiveState = 'unavailable' | 'removed';

export interface DeveloperInactivePlugin {
	name: string;
	display: string;
	state: DeveloperInactiveState;
	reason: string;
	removed_on: string | null;
	all_time_high: number | null;
}

export interface RelatedEntry {
	plugin: Plugin;
	score: number;
	shared_tags: string[] | null;
	same_author: boolean;
	reason: 'tags' | 'author';
}

export interface RelatedPlugins {
	plugin: string;
	computed_at: string;
	entries: RelatedEntry[];
}
