import type { Plugin } from '@/types';
import { calendarParts, dateTimeText, dayText, instantParts, isCalendarDay, timeText, visitorTimeZone } from '@/utils/dates';
import type { MonthStyle } from '@/utils/dates';

export function formatDate(dateString: string, timeZone: string = visitorTimeZone(), month: MonthStyle = 'long'): string {
	const parts = isCalendarDay(dateString) ? calendarParts(dateString) : instantParts(dateString, timeZone);

	return parts ? dayText(parts, month) : '';
}

export function formatRemovalDate(dateString: string): string {
	return formatDate(dateString, 'UTC');
}

export function formatDateTime(dateString: string, timeZone: string = visitorTimeZone(), month: MonthStyle = 'short'): string {
	if (isCalendarDay(dateString)) {
		return formatDate(dateString, timeZone, month);
	}

	const parts = instantParts(dateString, timeZone);

	return parts ? dateTimeText(parts, month) : '';
}

const MINUTE_MILLISECONDS = 60 * 1000;
const HOUR_MILLISECONDS = 60 * MINUTE_MILLISECONDS;
const DAY_MILLISECONDS = 24 * HOUR_MILLISECONDS;

function countOf(amount: number, unit: string): string {
	return `${amount} ${unit}${amount === 1 ? '' : 's'}`;
}

export function formatRelativeTime(dateString: string, referenceString: string): string {
	const elapsed = new Date(referenceString).getTime() - new Date(dateString).getTime();

	if (Number.isNaN(elapsed)) {
		return '';
	}
	if (elapsed < MINUTE_MILLISECONDS) {
		return 'just now';
	}
	if (elapsed < HOUR_MILLISECONDS) {
		return `${countOf(Math.floor(elapsed / MINUTE_MILLISECONDS), 'minute')} ago`;
	}
	if (elapsed < DAY_MILLISECONDS) {
		return `${countOf(Math.floor(elapsed / HOUR_MILLISECONDS), 'hour')} ago`;
	}

	const days = Math.floor(elapsed / DAY_MILLISECONDS);

	if (days < 14) {
		return `${countOf(days, 'day')} ago`;
	}
	if (days < 60) {
		return `${countOf(Math.floor(days / 7), 'week')} ago`;
	}
	if (days < 365) {
		return `${countOf(Math.floor(days / 30), 'month')} ago`;
	}
	return `${countOf(Math.floor(days / 365), 'year')} ago`;
}

export function formatChartDate(dateString: string, includeTime: boolean, timeZone: string = visitorTimeZone()): string {
	if (!includeTime) {
		return formatDate(dateString, timeZone, 'short');
	}

	const parts = instantParts(dateString, timeZone);

	return parts ? timeText(parts) : '';
}

export function formatNumber(value: number): string {
	return value.toLocaleString('en-US');
}

const NEW_PLUGIN_MILLISECONDS = 7 * DAY_MILLISECONDS;

export interface PluginInstallCount {
	current_installs: number;
	created_on?: string | null;
	removal_reason?: string | null;
	removal_group?: string | null;
}

function isRemovedPlugin(plugin: PluginInstallCount): boolean {
	return plugin.removal_reason !== undefined || plugin.removal_group !== undefined;
}

export function isNewPlugin(plugin: PluginInstallCount, serverTime: string): boolean {
	if (plugin.current_installs !== 0 || !plugin.created_on || isRemovedPlugin(plugin)) {
		return false;
	}

	return new Date(serverTime).getTime() - new Date(plugin.created_on).getTime() < NEW_PLUGIN_MILLISECONDS;
}

export function formatPluginInstalls(plugin: PluginInstallCount, serverTime: string): string {
	return isNewPlugin(plugin, serverTime) ? 'New' : formatNumber(plugin.current_installs);
}

export interface PluginAllTimeHigh extends PluginInstallCount {
	all_time_high: number;
}

export function isNewAllTimeHigh(plugin: PluginAllTimeHigh, serverTime: string): boolean {
	return plugin.all_time_high === 0 && isNewPlugin(plugin, serverTime);
}

export function formatPluginAllTimeHigh(plugin: PluginAllTimeHigh, serverTime: string): string {
	return isNewAllTimeHigh(plugin, serverTime) ? 'New' : formatNumber(plugin.all_time_high);
}

/** Signs and rounds an API percentage (already 0..100 scaled), e.g. 41432.11 → "+41,432%". */
export function formatSignedPercent(percent: number): string {
	const body =
		Math.abs(percent) >= 100
			? Math.round(percent).toLocaleString('en-US')
			: percent.toFixed(1);
	return `${percent >= 0 ? '+' : ''}${body}%`;
}

export function formatSignedNumber(value: number): string {
	return `${value >= 0 ? '+' : ''}${value.toLocaleString('en-US')}`;
}

export function truncateString(text: string, maximumLength: number): string {
	if (text.length <= maximumLength) {
		return text;
	}
	return text.slice(0, maximumLength) + '…';
}

const nameOrder = new Intl.Collator('en', { sensitivity: 'base' });

function shownPluginName(plugin: Pick<Plugin, 'name' | 'display'>): string {
	return plugin.display || plugin.name;
}

export function comparePluginNames(first: Pick<Plugin, 'name' | 'display'>, second: Pick<Plugin, 'name' | 'display'>): number {
	return nameOrder.compare(shownPluginName(first), shownPluginName(second)) || nameOrder.compare(first.name, second.name);
}

export interface SearchRank {
	tier: number;
	score: number;
}

export interface SearchEntry {
	plugin: Plugin;
	text: string;
	words: Set<string>;
	titles: string[];
	tags: string;
	author: string;
	installs: number;
	label: string;
}

interface SearchQuery {
	needle: string;
	terms: string[];
}

interface RankedEntry {
	entry: SearchEntry;
	rank: SearchRank;
}

const preparedLists = new WeakMap<Plugin[], SearchEntry[]>();
const labelOrder = new Intl.Collator('en');

function searchText(text: string | null | undefined): string {
	return (text ?? '').toLowerCase().replace(/\s+/g, ' ').trim();
}

function searchQuery(query: string): SearchQuery | null {
	const needle = searchText(query);

	return needle === '' ? null : { needle, terms: needle.split(' ') };
}

export function prepareSearchEntry(plugin: Plugin): SearchEntry {
	const fields = [plugin.name, plugin.display, plugin.author, plugin.description, plugin.tags].flatMap((field) => (field ? [field.toLowerCase()] : []));
	const words = new Set<string>();

	fields.forEach((field) => field.split(' ').forEach((word) => words.add(word)));

	const name = searchText(plugin.name);

	return {
		plugin,
		text: fields.join('\n'),
		words,
		titles: [searchText(plugin.display), name, searchText(name.replace(/[-_]/g, ' '))].filter((title) => title !== ''),
		tags: searchText(plugin.tags),
		author: searchText((plugin.author ?? '').replace(/[,&]/g, ' ')),
		installs: Number(plugin.current_installs) || 0,
		label: plugin.display || plugin.name,
	};
}

export function prepareSearchList(plugins: Plugin[]): SearchEntry[] {
	let entries = preparedLists.get(plugins);

	if (entries === undefined) {
		entries = plugins.map(prepareSearchEntry);
		preparedLists.set(plugins, entries);
	}

	return entries;
}

function scoreEntry(entry: SearchEntry, terms: string[]): number {
	let score = 0;

	terms.forEach((term) => {
		if (entry.words.has(term)) {
			score += 2;

			return;
		}

		entry.words.forEach((word) => {
			if (word.includes(term)) {
				score += 1;
			}
		});
	});

	return score;
}

export function scoreSearchResult(plugin: Plugin, query: string): number {
	if (!query.trim()) {
		return 0;
	}

	return scoreEntry(prepareSearchEntry(plugin), query.toLowerCase().split(' ').filter(Boolean));
}

function matchedTier(entry: SearchEntry, { needle, terms }: SearchQuery): number {
	const { titles, author, tags } = entry;

	if (titles.includes(needle)) {
		return 1;
	}
	if (titles.some((title) => title.startsWith(needle))) {
		return 2;
	}
	if (titles.some((title) => title.includes(needle))) {
		return 3;
	}
	if (terms.every((term) => titles.some((title) => title.includes(term)))) {
		return 4;
	}
	if (author.startsWith(needle) || author.includes(` ${needle}`)) {
		return 5;
	}
	if (tags !== '' && terms.every((term) => tags.includes(term))) {
		return 6;
	}

	return 7;
}

function rankEntry(entry: SearchEntry, query: SearchQuery): SearchRank | null {
	if (!query.terms.every((term) => entry.text.includes(term))) {
		return null;
	}

	return { tier: matchedTier(entry, query), score: scoreEntry(entry, query.terms) };
}

export function rankSearchResult(plugin: Plugin, query: string): SearchRank | null {
	const parsed = searchQuery(query);

	return parsed === null ? null : rankEntry(prepareSearchEntry(plugin), parsed);
}

function compareRanked(left: RankedEntry, right: RankedEntry): number {
	return (
		left.rank.tier - right.rank.tier ||
		right.rank.score - left.rank.score ||
		right.entry.installs - left.entry.installs ||
		labelOrder.compare(left.entry.label, right.entry.label)
	);
}

export function searchPrepared(entries: SearchEntry[], query: string): Plugin[] {
	const parsed = searchQuery(query);

	if (parsed === null) {
		return [];
	}

	const ranked: RankedEntry[] = [];

	entries.forEach((entry) => {
		const rank = rankEntry(entry, parsed);

		if (rank !== null) {
			ranked.push({ entry, rank });
		}
	});

	return ranked.sort(compareRanked).map(({ entry }) => entry.plugin);
}

export function searchPlugins(plugins: Plugin[], query: string): Plugin[] {
	return searchPrepared(prepareSearchList(plugins), query);
}
