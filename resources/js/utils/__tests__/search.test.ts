import { describe, expect, it } from 'vitest';
import type { Plugin } from '@/types';
import { comparePluginNames, prepareSearchList, rankSearchResult, searchPlugins, searchPrepared } from '@/utils/formatting';

let nextId = 1;

function plugin(fields: Partial<Plugin>): Plugin {
	const id = nextId++;

	return {
		id,
		name: `plugin-${id}`,
		git_repo: '',
		display: `Plugin ${id}`,
		author: 'Someone',
		support: '',
		description: '',
		tags: '',
		warning: '',
		created_on: '2026-01-01T00:00:00Z',
		updated_on: '2026-01-01T00:00:00Z',
		all_time_high: 0,
		current_installs: 0,
		...fields,
	};
}

function names(plugins: Plugin[]): string[] {
	return plugins.map((entry) => entry.display);
}

describe('search tiers', () => {
	it('puts an exact display name above plugins that only mention the query and have more installs', () => {
		const exact = plugin({ display: 'GPU', current_installs: 120 });
		const tagged = plugin({ display: '117 HD', tags: 'hd,gpu,shaders', description: 'A gpu plugin with gpu shaders', current_installs: 900_000 });
		const described = plugin({ display: 'Frame Pacer', description: 'Smooths gpu frame times on any gpu', current_installs: 500_000 });

		expect(rankSearchResult(exact, 'gpu')).toEqual({ tier: 1, score: expect.any(Number) });
		expect(rankSearchResult(tagged, 'gpu')?.tier).toBe(6);
		expect(rankSearchResult(described, 'gpu')?.tier).toBe(7);
		expect(names(searchPlugins([described, tagged, exact], 'gpu'))).toEqual(['GPU', '117 HD', 'Frame Pacer']);
	});

	it('puts a name that starts with the query above one that only contains it', () => {
		const contains = plugin({ display: 'Better Lootbag Logger', description: 'lootbeam lootpile', current_installs: 80_000 });
		const prefix = plugin({ display: 'Loot Splitter', current_installs: 10 });

		expect(rankSearchResult(prefix, 'loot')?.tier).toBe(2);
		expect(rankSearchResult(contains, 'loot')?.tier).toBe(3);
		expect(rankSearchResult(contains, 'loot')!.score).toBeGreaterThan(rankSearchResult(prefix, 'loot')!.score);
		expect(names(searchPlugins([contains, prefix], 'loot'))).toEqual(['Loot Splitter', 'Better Lootbag Logger']);
	});

	it('puts an exact name above a name that starts with the query', () => {
		const exact = plugin({ display: 'Loot', current_installs: 1 });
		const prefix = plugin({ display: 'Loot Tracker', current_installs: 70_000 });

		expect(names(searchPlugins([prefix, exact], 'loot'))).toEqual(['Loot', 'Loot Tracker']);
	});

	it('puts every word found in the name in any order above an author match', () => {
		const words = plugin({ display: 'Helper for Quests', current_installs: 5 });
		const author = plugin({ display: 'Diary Tracker', author: 'quest helper', current_installs: 60_000 });

		expect(rankSearchResult(words, 'quest helper')?.tier).toBe(4);
		expect(rankSearchResult(author, 'quest helper')?.tier).toBe(5);
		expect(names(searchPlugins([author, words], 'quest helper'))).toEqual(['Helper for Quests', 'Diary Tracker']);
	});

	it('puts an author match above a tag match', () => {
		const tagged = plugin({ display: 'Clue Scroll Helper', tags: 'clues,adam,beginner', current_installs: 400_000 });
		const authored = plugin({ display: 'Bank Tags Plus', author: 'Adam', current_installs: 15 });
		const authorContains = plugin({ display: 'Ground Markers Plus', author: 'Adamantite', current_installs: 9 });

		expect(rankSearchResult(authored, 'adam')?.tier).toBe(5);
		expect(rankSearchResult(authorContains, 'adam')?.tier).toBe(5);
		expect(rankSearchResult(tagged, 'adam')?.tier).toBe(6);
		expect(names(searchPlugins([tagged, authorContains, authored], 'adam'))).toEqual(['Bank Tags Plus', 'Ground Markers Plus', 'Clue Scroll Helper']);
	});

	it('matches the author only at the start of a word', () => {
		const cases: [string, string][] = [
			['zom', 'zom'],
			['zom', 'Zom'],
			['jared', 'JaredEzz'],
			['jacobson', 'Zachary Jacobson'],
			['aiirik', 'kat and Aiirik'],
			['nh tr', 'NH Trainer'],
			['mogul', 'Gaige & Mogul'],
			['nicole', 'Patrick,Nicole'],
		];

		cases.forEach(([query, author]) => {
			expect(rankSearchResult(plugin({ display: 'Bank Organiser', author }), query)?.tier).toBe(5);
		});

		const middle = plugin({ display: 'Telegram Notifier', author: 'Smugpugdge' });

		expect(rankSearchResult(middle, 'gpu')).toEqual({ tier: 7, score: 1 });
	});

	it('puts a tag match above an author matched in the middle of a name', () => {
		const middle = plugin({ display: 'Telegram Notifier', author: 'Smugpugdge', current_installs: 90_000 });
		const tagged = plugin({ display: 'Sharper Shadows', tags: 'gpu,shaders', current_installs: 12 });

		expect(rankSearchResult(tagged, 'gpu')?.tier).toBe(6);
		expect(rankSearchResult(middle, 'gpu')?.tier).toBe(7);
		expect(names(searchPlugins([middle, tagged], 'gpu'))).toEqual(['Sharper Shadows', 'Telegram Notifier']);
	});

	it('needs every query word in the tags for a tag match', () => {
		const both = plugin({ display: 'Flipper', tags: 'grand exchange,flipping' });
		const one = plugin({ display: 'Shop Prices', tags: 'grand,shop' });

		expect(rankSearchResult(both, 'grand exchange')?.tier).toBe(6);
		expect(rankSearchResult(one, 'grand exchange')).toBeNull();
	});

	it('matches a hyphenated or underscored internal name typed with spaces', () => {
		const hyphen = plugin({ name: 'gauntlet-extended', display: 'The Gauntlet', current_installs: 3 });
		const underscore = plugin({ name: 'tick_counter', display: 'Ticks', current_installs: 2 });
		const prefix = plugin({ display: 'Gauntlet Extended Timers', current_installs: 90_000 });

		expect(rankSearchResult(hyphen, 'gauntlet extended')?.tier).toBe(1);
		expect(rankSearchResult(underscore, 'tick counter')?.tier).toBe(1);
		expect(rankSearchResult(hyphen, 'gauntlet-extended')?.tier).toBe(1);
		expect(names(searchPlugins([prefix, hyphen], 'gauntlet extended'))).toEqual(['The Gauntlet', 'Gauntlet Extended Timers']);
	});

	it('ignores case, outer spaces and runs of spaces in the query', () => {
		const exact = plugin({ display: 'Quest Helper' });

		expect(rankSearchResult(exact, '  QUEST    helper ')?.tier).toBe(1);
	});

	it('orders a tier by the old score, then installs, then display name', () => {
		const fewer = plugin({ display: 'Bravo Loot', current_installs: 10 });
		const more = plugin({ display: 'Charlie Loot', current_installs: 500 });
		const alpha = plugin({ display: 'Alpha Loot', current_installs: 10 });
		const scored = plugin({ display: 'Delta Lootbag', description: 'lootbeam lootpile', current_installs: 1 });

		expect(rankSearchResult(scored, 'loot')!.score).toBeGreaterThan(rankSearchResult(more, 'loot')!.score);
		expect(names(searchPlugins([fewer, more, alpha, scored], 'loot'))).toEqual(['Delta Lootbag', 'Charlie Loot', 'Alpha Loot', 'Bravo Loot']);
	});

	it('leaves out plugins that do not match and returns nothing for an empty query', () => {
		const match = plugin({ display: 'Loot Splitter' });
		const miss = plugin({ display: 'Bank Tags', author: 'Adam', tags: 'bank', description: 'Tags for the bank' });

		expect(rankSearchResult(miss, 'loot')).toBeNull();
		expect(names(searchPlugins([miss, match], 'loot'))).toEqual(['Loot Splitter']);
		expect(searchPlugins([miss, match], '   ')).toEqual([]);
	});
});

function previousScore(entry: Plugin, query: string): number {
	if (!query.trim()) {
		return 0;
	}

	const searchTerms = query.toLowerCase().split(' ').filter(Boolean);
	let score = 0;
	const wordsInFields = new Set<string>();

	[entry.name, entry.display, entry.author, entry.description, entry.tags].forEach((field) => {
		if (field) {
			field
				.toLowerCase()
				.split(' ')
				.forEach((word) => wordsInFields.add(word));
		}
	});

	searchTerms.forEach((term) => {
		if (wordsInFields.has(term)) {
			score += 2;
		} else {
			wordsInFields.forEach((word) => {
				if (word.includes(term)) {
					score += 1;
				}
			});
		}
	});

	return score;
}

function previousText(text: string | null | undefined): string {
	return (text ?? '').toLowerCase().replace(/\s+/g, ' ').trim();
}

function previousRank(entry: Plugin, query: string): { tier: number; score: number } | null {
	const needle = previousText(query);

	if (needle === '') {
		return null;
	}

	const score = previousScore(entry, needle);
	const name = previousText(entry.name);
	const titles = [previousText(entry.display), name, previousText(name.replace(/[-_]/g, ' '))].filter((title) => title !== '');
	const words = needle.split(' ');
	const tags = previousText(entry.tags);
	const author = previousText((entry.author ?? '').replace(/[,&]/g, ' '));
	const tiers = [
		() => titles.includes(needle),
		() => titles.some((title) => title.startsWith(needle)),
		() => titles.some((title) => title.includes(needle)),
		() => words.every((word) => titles.some((title) => title.includes(word))),
		() => author.startsWith(needle) || author.includes(` ${needle}`),
		() => tags !== '' && words.every((word) => tags.includes(word)),
		() => score > 0,
	];
	const tier = tiers.findIndex((matches) => matches());

	return tier === -1 ? null : { tier: tier + 1, score };
}

function previousSearch(list: Plugin[], query: string): Plugin[] {
	return list
		.flatMap((entry) => {
			const rank = previousRank(entry, query);

			return rank === null ? [] : [{ entry, rank }];
		})
		.sort(
			(left, right) =>
				left.rank.tier - right.rank.tier ||
				right.rank.score - left.rank.score ||
				(Number(right.entry.current_installs) || 0) - (Number(left.entry.current_installs) || 0) ||
				(left.entry.display || left.entry.name).localeCompare(right.entry.display || right.entry.name, 'en'),
		)
		.map(({ entry }) => entry);
}

const FIXTURE_DISPLAYS = [
	'GPU', '117 HD', 'Frame Pacer', 'Better Lootbag Logger', 'Loot Splitter', 'Loot', 'Loot Tracker', 'Helper for Quests',
	'Diary Tracker', 'Clue Scroll Helper', 'Bank Tags Plus', 'Ground Markers Plus', 'Bank Organiser', 'Telegram Notifier',
	'Sharper Shadows', 'Flipper', 'Shop Prices', 'The Gauntlet', 'Ticks', 'Gauntlet Extended Timers', 'Quest Helper',
	'Bravo Loot', 'Charlie Loot', 'Alpha Loot', 'Delta Lootbag', 'Bank Tags', '',
];
const FIXTURE_NAMES = ['gauntlet-extended', 'tick_counter', 'quest-helper', 'loot_tracker', 'gpu'];
const FIXTURE_AUTHORS = [
	'Someone', 'quest helper', 'Adam', 'Adamantite', 'zom', 'Zom', 'JaredEzz', 'Zachary Jacobson', 'kat and Aiirik',
	'NH Trainer', 'Gaige & Mogul', 'Patrick,Nicole', 'Smugpugdge', '',
];
const FIXTURE_TAGS = ['hd,gpu,shaders', 'clues,adam,beginner', 'gpu,shaders', 'grand exchange,flipping', 'grand,shop', 'bank', '', 'quests,helper'];
const FIXTURE_DESCRIPTIONS = ['A gpu plugin with gpu shaders', 'Smooths gpu frame times on any gpu', 'lootbeam lootpile', 'Tags for the bank', '', 'Helps with  quests\nand the Grand Exchange'];

function fixture(): Plugin[] {
	return Array.from({ length: 260 }, (_, index) => {
		const display = FIXTURE_DISPLAYS[index % FIXTURE_DISPLAYS.length];
		const round = Math.floor(index / FIXTURE_DISPLAYS.length);

		return plugin({
			name: index % 11 === 0 ? FIXTURE_NAMES[index % FIXTURE_NAMES.length] : `${display.toLowerCase().replace(/\s+/g, round % 2 ? '_' : '-') || 'unnamed'}-${round}`,
			display: round % 3 === 2 && display !== '' ? `${display} ${round}` : display,
			author: FIXTURE_AUTHORS[(index * 7) % FIXTURE_AUTHORS.length],
			tags: FIXTURE_TAGS[(index * 5) % FIXTURE_TAGS.length],
			description: FIXTURE_DESCRIPTIONS[(index * 3) % FIXTURE_DESCRIPTIONS.length],
			current_installs: (index * 37) % 9 === 0 ? 0 : ((index * 7919) % 400) * 10,
		});
	});
}

function ids(plugins: Plugin[]): number[] {
	return plugins.map((entry) => entry.id);
}

function foundEverywhere(entry: Plugin, query: string): boolean {
	const text = [entry.name, entry.display, entry.author, entry.description, entry.tags].join('\n').toLowerCase();

	return query
		.toLowerCase()
		.split(/\s+/)
		.filter(Boolean)
		.every((term) => text.includes(term));
}

describe('search over the prepared plugin list', () => {
	const list = fixture();
	const ONE_WORD = ['gpu', 'loot', 'quest', 'helper', 'adam', 'bank', 'tags', 'zom', 'shaders', 'grand', 'gauntlet', 'tick', 'e', 'a', 'lo', 'nicole', 'plus', 'gauntlet-extended', 'tick_counter', 'QUEST', '  loot ', 'x', 'zzz', 'h'];
	const SEVERAL_WORDS = ['quest helper', 'quest h', 'grand exchange', 'gpu shaders', 'loot tracker', 'bank tags plus', 'gauntlet extended', 'nh tr', 'loot zzz', 'a e', 'helper quest'];

	it('has a fixture of at least 200 plugins', () => {
		expect(list.length).toBeGreaterThanOrEqual(200);
	});

	it('keeps the order of a one-word search exactly as before', () => {
		ONE_WORD.forEach((query) => {
			expect(ids(searchPlugins(list, query)), query).toEqual(ids(previousSearch(list, query)));
		});
	});

	it('finds something for most one-word queries in the fixture', () => {
		expect(ONE_WORD.filter((query) => searchPlugins(list, query).length > 0).length).toBeGreaterThan(18);
	});

	it('keeps only plugins where every typed word matches, in the order the old search gave them', () => {
		SEVERAL_WORDS.forEach((query) => {
			const expected = previousSearch(list, query).filter((entry) => foundEverywhere(entry, query));

			expect(ids(searchPlugins(list, query)), query).toEqual(ids(expected));
		});
	});

	it('drops plugins that match only one of the typed words', () => {
		const before = previousSearch(list, 'quest h');
		const after = searchPlugins(list, 'quest h');

		expect(after.length).toBeGreaterThan(0);
		expect(after.length).toBeLessThan(before.length);
		after.forEach((entry) => expect(foundEverywhere(entry, 'quest h')).toBe(true));
		expect(searchPlugins(list, 'loot zzz')).toEqual([]);
	});

	it('matches a word in the description or the author, not only in the name', () => {
		const described = plugin({ display: 'Frame Pacer', description: 'Smooths gpu frame times' });
		const authored = plugin({ display: 'Bank Organiser', author: 'Gaige & Mogul' });
		const neither = plugin({ display: 'Frame Pacer' });

		expect(rankSearchResult(described, 'pacer gpu')).toEqual({ tier: 7, score: expect.any(Number) });
		expect(rankSearchResult(authored, 'bank mogul')?.tier).toBe(7);
		expect(rankSearchResult(neither, 'pacer gpu')).toBeNull();
	});

	it('prepares a list once and reuses it for every query', () => {
		const prepared = prepareSearchList(list);

		expect(prepareSearchList(list)).toBe(prepared);
		expect(prepareSearchList([...list])).not.toBe(prepared);
		expect(ids(searchPrepared(prepared, 'gpu'))).toEqual(ids(searchPlugins(list, 'gpu')));
		expect(searchPrepared(prepared, '  ')).toEqual([]);
	});
});

describe('the plugin name order', () => {
	it('orders by the shown name, not the address name', () => {
		const plugins = [
			plugin({ name: 'aaa-zulrah-helper', display: 'Zulrah Helper' }),
			plugin({ name: 'zzz-agility', display: 'Agility Plus' }),
			plugin({ name: 'mmm-bank', display: 'Bank Tags' }),
		];

		expect(names([...plugins].sort(comparePluginNames))).toEqual(['Agility Plus', 'Bank Tags', 'Zulrah Helper']);
	});

	it('ignores case and accents, and falls back to the address name when no name is shown', () => {
		const plugins = [
			plugin({ name: 'b-plugin', display: 'banana' }),
			plugin({ name: 'c-plugin', display: '' }),
			plugin({ name: 'a-plugin', display: 'Apple' }),
			plugin({ name: 'e-plugin', display: 'Éclair' }),
			plugin({ name: 'd-plugin', display: 'date' }),
		];

		expect([...plugins].sort(comparePluginNames).map((entry) => entry.name)).toEqual(['a-plugin', 'b-plugin', 'c-plugin', 'd-plugin', 'e-plugin']);
	});

	it('gives two plugins with the same shown name a fixed order by address name', () => {
		const first = plugin({ name: 'alpha', display: 'Same Name' });
		const second = plugin({ name: 'beta', display: 'same name' });

		expect(comparePluginNames(first, second)).toBeLessThan(0);
		expect(comparePluginNames(second, first)).toBeGreaterThan(0);
	});
});
