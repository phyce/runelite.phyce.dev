import { describe, expect, it } from 'vitest';
import type { ArchiveEntry, ArchiveFilter } from '@/types';
import { matchesReasons, reasonOptions, reasonsButtonText, sameReasons, searchReasons, showPluginsText, toggleReason } from '@/utils/archiveReasons';

const filters: ArchiveFilter[] = [
	{ key: 'all', label: 'All', count: 323 },
	{ key: 'notable', label: 'Notable', count: 4 },
	{ key: 'unmaintained', label: 'Unmaintained', count: 157 },
	{ key: 'broken', label: 'Broken', count: 9 },
	{ key: 'deleted-by-author', label: 'Deleted by author', count: 7 },
	{ key: 'retired-by-author', label: 'Retired by author', count: 2 },
	{ key: 'legacy-logins', label: 'Legacy logins are no longer supported by Jagex', count: 4 },
	{ key: 'none', label: 'No reason given', count: 82 },
	{ key: 'other', label: 'Other', count: 41 },
];

function entry(group: string, story: string | null = null): ArchiveEntry {
	return {
		name: `${group}-plugin`,
		display: `${group} plugin`,
		author: null,
		reason: group,
		group,
		removed_on: null,
		listed_for: null,
		listed_days: null,
		all_time_high: null,
		story,
	};
}

describe('the reasons button text', () => {
	it('reads all reasons with nothing selected', () => {
		expect(reasonsButtonText([], filters)).toBe('All reasons');
	});

	it('reads the reason itself with one selected', () => {
		expect(reasonsButtonText(['broken'], filters)).toBe('Broken');
		expect(reasonsButtonText(['legacy-logins'], filters)).toBe('Legacy logins are no longer supported by Jagex');
		expect(reasonsButtonText(['notable'], filters)).toBe('Notable');
	});

	it('counts the reasons with several selected', () => {
		expect(reasonsButtonText(['unmaintained', 'broken'], filters)).toBe('2 reasons');
		expect(reasonsButtonText(['notable', 'broken', 'none'], filters)).toBe('3 reasons');
	});

	it('falls back to the key for a reason it does not know', () => {
		expect(reasonsButtonText(['gone'], filters)).toBe('gone');
	});
});

describe('the reasons in the sheet', () => {
	it('leaves out all and keeps notable first', () => {
		expect(reasonOptions(filters).map((filter) => filter.key)).toEqual([
			'notable',
			'unmaintained',
			'broken',
			'deleted-by-author',
			'retired-by-author',
			'legacy-logins',
			'none',
			'other',
		]);
	});
});

describe('searching the reasons', () => {
	const options = reasonOptions(filters);
	const keys = (text: string): string[] => searchReasons(options, text).map((filter) => filter.key);

	it('returns every reason for empty or blank text', () => {
		expect(keys('')).toEqual(options.map((filter) => filter.key));
		expect(keys('   ')).toEqual(options.map((filter) => filter.key));
	});

	it('keeps the reasons whose name holds the text, whatever the case', () => {
		expect(keys('author')).toEqual(['deleted-by-author', 'retired-by-author']);
		expect(keys('AUTHOR')).toEqual(['deleted-by-author', 'retired-by-author']);
		expect(keys('jagex')).toEqual(['legacy-logins']);
	});

	it('needs every typed word, in any order', () => {
		expect(keys('author deleted')).toEqual(['deleted-by-author']);
		expect(keys('  by   retired ')).toEqual(['retired-by-author']);
		expect(keys('author broken')).toEqual([]);
	});

	it('returns nothing when no name matches', () => {
		expect(keys('zzz')).toEqual([]);
	});

	it('searches names, not keys or counts', () => {
		expect(keys('legacy-logins')).toEqual([]);
		expect(keys('157')).toEqual([]);
	});
});

describe('ticking a reason', () => {
	it('adds an unticked reason in the order of the filter list', () => {
		expect(toggleReason([], 'broken', filters)).toEqual(['broken']);
		expect(toggleReason(['broken'], 'unmaintained', filters)).toEqual(['unmaintained', 'broken']);
		expect(toggleReason(['broken', 'other'], 'notable', filters)).toEqual(['notable', 'broken', 'other']);
	});

	it('removes a ticked reason and keeps the rest in order', () => {
		expect(toggleReason(['unmaintained', 'broken', 'none'], 'broken', filters)).toEqual(['unmaintained', 'none']);
		expect(toggleReason(['broken'], 'broken', filters)).toEqual([]);
	});

	it('never selects all or a key the page does not have, and keeps each key once', () => {
		expect(toggleReason([], 'all', filters)).toEqual([]);
		expect(toggleReason(['broken'], 'gone', filters)).toEqual(['broken']);
		expect(toggleReason(['broken', 'broken', 'none'], 'other', filters)).toEqual(['broken', 'none', 'other']);
	});
});

describe('which rows a selection shows', () => {
	it('shows every row with nothing selected', () => {
		expect(matchesReasons(entry('broken'), [])).toBe(true);
	});

	it('shows a row whose group is any selected key', () => {
		expect(matchesReasons(entry('broken'), ['unmaintained', 'broken'])).toBe(true);
		expect(matchesReasons(entry('none'), ['unmaintained', 'broken'])).toBe(false);
	});

	it('reads notable as a row with a story', () => {
		expect(matchesReasons(entry('none', 'Why it left.'), ['notable'])).toBe(true);
		expect(matchesReasons(entry('none'), ['notable'])).toBe(false);
		expect(matchesReasons(entry('broken'), ['notable', 'broken'])).toBe(true);
	});
});

describe('the sheet helpers', () => {
	it('compares two selections in order', () => {
		expect(sameReasons([], [])).toBe(true);
		expect(sameReasons(['broken', 'none'], ['broken', 'none'])).toBe(true);
		expect(sameReasons(['broken', 'none'], ['none', 'broken'])).toBe(false);
		expect(sameReasons(['broken'], ['broken', 'none'])).toBe(false);
	});

	it('words the show button by the count', () => {
		expect(showPluginsText(166)).toBe('Show 166 plugins');
		expect(showPluginsText(1)).toBe('Show 1 plugin');
		expect(showPluginsText(0)).toBe('Show 0 plugins');
		expect(showPluginsText(1234)).toBe('Show 1,234 plugins');
	});
});
