import { describe, expect, it } from 'vitest';
import type { ApiEndpoint, ApiGroup, ApiHistoryEntry } from '@/utils/apiDocumentation';
import {
	API_LIST_STATE_KEY,
	API_OPENED_KEY,
	asHistoryEntry,
	endpointIdFromHash,
	filterEndpointGroups,
	listEntryFrom,
	readListState,
	rememberedValue,
	returnsToList,
	withRememberedValue,
} from '@/utils/apiDocumentation';

function endpoint(id: string, path: string, summary: string): ApiEndpoint {
	return { id, method: 'GET', path, summary, updates: null, parameters: [], example: null };
}

const groups: ApiGroup[] = [
	{
		key: 'plugins',
		label: 'Plugins',
		endpoints: [
			endpoint('plugins', '/plugins', 'Every plugin listed on the Plugin Hub'),
			endpoint('plugin-history', '/plugin/{name}/history', 'Hourly install counts for one plugin'),
			endpoint('plugin-daily', '/plugin/{name}/daily', 'Daily install peaks and hub events for one plugin'),
		],
	},
	{
		key: 'hub',
		label: 'Plugin Hub',
		endpoints: [
			endpoint('hub-history', '/hub/history', "The months of the hub's history feed"),
			endpoint('hub-stats', '/hub/stats', 'The whole hub in numbers, per day'),
		],
	},
	{
		key: 'status',
		label: 'Status',
		endpoints: [endpoint('status-plugin-sync', '/status/plugin-sync', 'The last run of the plugin sync')],
	},
];

const ids = (found: ApiGroup[]): string[][] => found.map((group) => group.endpoints.map((item) => item.id));
const keys = (found: ApiGroup[]): string[] => found.map((group) => group.key);

describe('filtering the endpoints', () => {
	it('returns every group as it is for empty or blank text', () => {
		expect(filterEndpointGroups(groups, '')).toEqual(groups);
		expect(filterEndpointGroups(groups, '   ')).toEqual(groups);
	});

	it('matches the path', () => {
		const found = filterEndpointGroups(groups, 'history');

		expect(keys(found)).toEqual(['plugins', 'hub']);
		expect(ids(found)).toEqual([['plugin-history'], ['hub-history']]);
	});

	it('matches the summary', () => {
		expect(ids(filterEndpointGroups(groups, 'peaks'))).toEqual([['plugin-daily']]);
		expect(ids(filterEndpointGroups(groups, 'last run'))).toEqual([['status-plugin-sync']]);
	});

	it('ignores case', () => {
		expect(ids(filterEndpointGroups(groups, 'HISTORY'))).toEqual([['plugin-history'], ['hub-history']]);
		expect(ids(filterEndpointGroups(groups, 'Hourly INSTALL'))).toEqual([['plugin-history']]);
	});

	it('needs every word, each from the path or the summary', () => {
		expect(ids(filterEndpointGroups(groups, 'hub history'))).toEqual([['hub-history']]);
		expect(ids(filterEndpointGroups(groups, 'plugin counts'))).toEqual([['plugin-history']]);
		expect(ids(filterEndpointGroups(groups, 'history peaks'))).toEqual([]);
	});

	it('drops the groups with no match', () => {
		expect(keys(filterEndpointGroups(groups, 'sync'))).toEqual(['status']);
		expect(filterEndpointGroups(groups, 'nothing-like-this')).toEqual([]);
	});

	it('keeps the group key and label and leaves the input alone', () => {
		const found = filterEndpointGroups(groups, 'stats');

		expect(found).toEqual([{ key: 'hub', label: 'Plugin Hub', endpoints: [groups[1].endpoints[1]] }]);
		expect(groups[1].endpoints).toHaveLength(2);
	});
});

describe('reading the endpoint from the address', () => {
	const known = new Set(['plugin-history', 'hub-stats']);

	it('returns a known id', () => {
		expect(endpointIdFromHash('#plugin-history', known)).toBe('plugin-history');
		expect(endpointIdFromHash('#hub%2Dstats', known)).toBe('hub-stats');
	});

	it('returns null for no hash, an unknown id or a broken one', () => {
		expect(endpointIdFromHash('', known)).toBeNull();
		expect(endpointIdFromHash('#', known)).toBeNull();
		expect(endpointIdFromHash('#plugins', known)).toBeNull();
		expect(endpointIdFromHash('#%E0%A4%A', known)).toBeNull();
		expect(endpointIdFromHash('plugin-history', known)).toBeNull();
	});
});

describe('reading the saved list', () => {
	const groupKeys = ['plugins', 'developers', 'hub', 'status'];

	it('reads a saved list and keeps the open groups in page order', () => {
		expect(readListState({ filter: 'history', open: ['status', 'plugins'], top: 412.5 }, groupKeys)).toEqual({
			filter: 'history',
			open: ['plugins', 'status'],
			top: 412.5,
		});
	});

	it('drops groups the page does not have and never scrolls above the top', () => {
		expect(readListState({ filter: '', open: ['gone', 'hub', 3], top: -20 }, groupKeys)).toEqual({ filter: '', open: ['hub'], top: 0 });
	});

	it('returns null for anything that is not a saved list', () => {
		expect(readListState(undefined, groupKeys)).toBeNull();
		expect(readListState(null, groupKeys)).toBeNull();
		expect(readListState('history', groupKeys)).toBeNull();
		expect(readListState({ filter: 'a', open: 'plugins', top: 0 }, groupKeys)).toBeNull();
		expect(readListState({ filter: 1, open: [], top: 0 }, groupKeys)).toBeNull();
		expect(readListState({ filter: '', open: [], top: Number.NaN }, groupKeys)).toBeNull();
		expect(readListState({ filter: '', open: [] }, groupKeys)).toBeNull();
	});
});

describe('the history entry', () => {
	const entry: ApiHistoryEntry = {
		page: { component: 'ApiDocumentation', url: '/api', rememberedState: { seoTags: '<meta>' } },
		documentScrollPosition: { top: 120, left: 0 },
	};

	it('accepts only entries that hold a page', () => {
		expect(asHistoryEntry(entry)).toBe(entry);
		expect(asHistoryEntry(null)).toBeNull();
		expect(asHistoryEntry({})).toBeNull();
		expect(asHistoryEntry({ page: null })).toBeNull();
		expect(asHistoryEntry('page')).toBeNull();
	});

	it('adds a remembered value and keeps everything else', () => {
		const next = withRememberedValue(entry, API_OPENED_KEY, 'plugin-history');

		expect(next.page.rememberedState).toEqual({ seoTags: '<meta>', [API_OPENED_KEY]: 'plugin-history' });
		expect(next.page.component).toBe('ApiDocumentation');
		expect(next.documentScrollPosition).toEqual({ top: 120, left: 0 });
		expect(entry.page.rememberedState).toEqual({ seoTags: '<meta>' });
	});

	it('adds a remembered value to a page with none yet', () => {
		const bare: ApiHistoryEntry = { page: { url: '/api' } };

		expect(rememberedValue(withRememberedValue(bare, API_LIST_STATE_KEY, { filter: '' }), API_LIST_STATE_KEY)).toEqual({ filter: '' });
		expect(rememberedValue(bare, API_LIST_STATE_KEY)).toBeUndefined();
		expect(rememberedValue(null, API_LIST_STATE_KEY)).toBeUndefined();
	});

	it('turns an endpoint entry into the list entry at the top of the page', () => {
		const opened: ApiHistoryEntry = {
			page: { component: 'ApiDocumentation', url: 'https://example.test/api#plugin-history', rememberedState: { [API_OPENED_KEY]: 'plugin-history', seoTags: '<meta>' } },
			documentScrollPosition: { top: 640, left: 0 },
			scrollRegions: [],
		};
		const list = listEntryFrom(opened);

		expect(list.page.url).toBe('https://example.test/api');
		expect(list.page.rememberedState).toEqual({ [API_OPENED_KEY]: null, seoTags: '<meta>' });
		expect(list.documentScrollPosition).toEqual({ top: 0, left: 0 });
		expect(list.scrollRegions).toEqual([]);
		expect(returnsToList(list, 'plugin-history')).toBe(false);
		expect(listEntryFrom({ page: {} }).page).toEqual({ rememberedState: { [API_OPENED_KEY]: null } });
	});

	it('goes back to the list only from the endpoint the list opened', () => {
		const opened = withRememberedValue(entry, API_OPENED_KEY, 'plugin-history');

		expect(returnsToList(opened, 'plugin-history')).toBe(true);
		expect(returnsToList(opened, 'hub-stats')).toBe(false);
		expect(returnsToList(opened, null)).toBe(false);
		expect(returnsToList(entry, 'plugin-history')).toBe(false);
		expect(returnsToList(withRememberedValue(entry, API_OPENED_KEY, null), 'plugin-history')).toBe(false);
		expect(returnsToList(null, 'plugin-history')).toBe(false);
	});
});
