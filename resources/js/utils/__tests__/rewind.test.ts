import { describe, expect, it } from 'vitest';
import { cardContext, largestRise, runnerUpValue, spanText, yearStatistics } from '@/utils/rewind';
import type { RewindChanges, RewindDeveloperCard, RewindMetric, RewindNumbers, RewindPluginCard } from '@/utils/rewind';

function comeback(metric: Partial<RewindMetric> = {}): RewindPluginCard {
	return {
		key: 'biggest-comeback',
		title: 'Biggest comeback',
		kind: 'plugin',
		foil: false,
		winner: { name: 'ba-tiles', display: 'BA Tiles', author: null, released_on: null, removed_on: null },
		runners_up: [],
		metric: {
			label: 'Installs won back',
			value: 1322,
			high_month: { month: '2024-08', value: 6334 },
			low_month: { month: '2024-10', value: 5012 },
			recovery_month: { month: '2024-12', value: 7330 },
			...metric,
		},
		series: [],
	};
}

describe('the biggest comeback card', () => {
	it('says the same whatever its numbers are', () => {
		const line = cardContext(comeback());

		expect(line).not.toBeNull();
		expect(cardContext(comeback({ share: 28 }))).toBe(line);
		expect(cardContext(comeback({ high_month: undefined, low_month: undefined, recovery_month: undefined }))).toBe(line);
	});
});

function developerOfTheYear(): RewindDeveloperCard {
	return {
		key: 'developer-of-the-year',
		title: 'Developer of the year',
		kind: 'developer',
		foil: true,
		winner: { slug: 'llemonduck', name: 'LlemonDuck', plugins: 11, profile: true },
		runners_up: [
			{ slug: 'tictac7x', name: 'TicTac7x', plugins: 11, profile: true },
			{ slug: 'dappermickie', name: 'DapperMickie', plugins: 7, profile: true },
		],
		metric: {
			label: 'Installs gained',
			value: 369255,
			parts: [
				{ key: 'installs_gained', label: 'Installs gained', value: 369255, rank: 1 },
				{ key: 'plugins_released', label: 'Plugins released', value: 2, rank: 5 },
				{ key: 'updates_published', label: 'Updates published', value: 55, rank: 2 },
			],
		},
		series: [],
	};
}

describe('the developer of the year card', () => {
	it('has runners-up without a number', () => {
		expect(developerOfTheYear().runners_up.map((entry) => runnerUpValue(entry))).toEqual([null, null]);
	});
});

function pluginOfTheYear(metric: Partial<RewindMetric> = {}): RewindPluginCard {
	return {
		key: 'plugin-of-the-year',
		title: 'Plugin of the year',
		kind: 'plugin',
		foil: true,
		winner: { name: 'loot-filters', display: 'Loot Filters', author: null, released_on: null, removed_on: null },
		runners_up: [
			{ name: 'sailing', display: 'Sailing', author: null, released_on: null, removed_on: null },
			{ name: 'port-tasks', display: 'Port Tasks', author: null, released_on: null, removed_on: null },
		],
		metric: { label: 'Installs gained', value: 99539, installs: 99539, updates: 8, kept: 86.3, ...metric },
		series: [],
	};
}

describe('the plugin of the year card', () => {
	it('has runners-up without a number', () => {
		expect(pluginOfTheYear().runners_up.map((entry) => runnerUpValue(entry))).toEqual([null, null]);
	});
});

describe('the largest rise of a year', () => {
	it('starts from nothing on the day of release when the chart starts within a week of it', () => {
		expect(largestRise([['2025-11-26', 240328], ['2025-12-03', 320269], ['2025-12-17', 334222], ['2025-12-24', 324482]], '2025-11-21')).toEqual({
			from: { date: '2025-11-21', value: 0 },
			to: { date: '2025-12-17', value: 334222 },
			days: 26,
		});
	});

	it('leaves out the slow weeks before the jump of an older plugin', () => {
		expect(
			largestRise([['2024-11-05', 48596], ['2024-11-12', 48276], ['2024-11-19', 51290], ['2024-11-26', 52757], ['2024-12-03', 196628], ['2024-12-10', 214202], ['2024-12-17', 196826]], '2020-12-31'),
		).toEqual({ from: { date: '2024-11-26', value: 52757 }, to: { date: '2024-12-10', value: 214202 }, days: 14 });
	});

	it('ends at the first peak when a later and higher one is reached by a smaller rise', () => {
		expect(largestRise([['2026-01-01', 6450], ['2026-02-26', 64463], ['2026-04-23', 101107], ['2026-05-28', 92371], ['2026-09-17', 153339]], '2025-12-27')?.to).toEqual({ date: '2026-04-23', value: 101107 });
	});

	it('is missing when the installs never rose or there is no chart', () => {
		expect(largestRise([['2025-01-01', 900], ['2025-01-08', 900], ['2025-01-15', 850]], null)).toBeNull();
		expect(largestRise([], '2025-01-01')).toBeNull();
	});
});

describe('the days a year covers', () => {
	it('are left out for a whole year', () => {
		expect(spanText('2025-01-01', '2025-12-31')).toBeNull();
	});

	it('are shown for a year that starts late or is not over', () => {
		expect(spanText('2024-04-19', '2024-12-31')).toBe('19 April to 31 December 2024');
		expect(spanText('2026-01-01', '2026-11-18')).toBe('1 January to 18 November 2026');
	});
});

describe('a runner-up number', () => {
	it('follows its number with a share of one decimal', () => {
		expect(runnerUpValue({ value: 46017, share: 9.9 })).toBe('46,017 · 9.9%');
	});

	it('follows its number with a whole share and no decimal', () => {
		expect(runnerUpValue({ value: 49800, share: 18 })).toBe('49,800 · 18%');
	});

	it('shows a share of nothing', () => {
		expect(runnerUpValue({ value: 12071, share: 0 })).toBe('12,071 · 0%');
	});

	it('is only its number without a share', () => {
		expect(runnerUpValue({ value: 67228 })).toBe('67,228');
	});

	it('is nothing without a value', () => {
		expect(runnerUpValue({})).toBeNull();
	});
});

describe('the year in numbers', () => {
	const numbers = {
		plugins_start: { date: '2025-01-01', value: 1064 },
		plugins_end: { date: '2025-12-31', value: 1326 },
		installs_start: { date: '2025-01-01', value: 17609518 },
		installs_end: { date: '2025-12-31', value: 23952453 },
		developers_end: { date: '2025-12-31', value: 925 },
		new_developers: 213,
		players_peak: { date: '2025-11-22', value: 222000 },
		players_avg_start: { date: '2025-01-01', value: 120000 },
		players_avg_end: { date: '2025-12-31', value: 140000 },
		released: 291,
		removed: 40,
		updates_published: 2011,
	} as RewindNumbers;

	it('leaves out the installs across the hub, so eight figures pair up', () => {
		const statistics = yearStatistics(numbers);

		expect(statistics.map((statistic) => statistic.key)).toEqual([
			'plugins',
			'released',
			'removed',
			'updates',
			'developers',
			'new-developers',
			'players-peak',
			'players-average',
		]);
		expect(statistics.map((statistic) => statistic.label)).not.toContain('Installs across the hub');
	});

	it('has no change on any figure without the year before', () => {
		expect(yearStatistics(numbers).map((statistic) => statistic.change)).toEqual(Array(8).fill(null));
		expect(yearStatistics(numbers, {}).map((statistic) => statistic.change)).toEqual(Array(8).fill(null));
	});

	it('says where a figure started only when it has no change', () => {
		const changes = { plugins_end: { by: 262, percent: 25 } };
		const notes = Object.fromEntries(yearStatistics(numbers, changes).map((statistic) => [statistic.key, statistic.note]));

		expect(notes.plugins).toBeNull();
		expect(notes['players-average']).toBe('from 120,000');
	});

	it('puts each change on its own figure', () => {
		const changes: RewindChanges = {
			plugins_end: { by: 262, percent: 25 },
			released: { by: 144, percent: 98 },
			removed: { by: 3, percent: 10 },
			updates_published: { by: 1103, percent: 121 },
			developers_end: { by: 191, percent: 26 },
			new_developers: { by: 115, percent: 117 },
			players_peak: { by: 25772, percent: 11 },
			players_avg_end: { by: 66368, percent: 62 },
		};

		expect(yearStatistics(numbers, changes).map((statistic) => [statistic.key, statistic.change?.text, statistic.change?.direction])).toEqual([
			['plugins', '+262 (+25%)', 'up'],
			['released', '+144 (+98%)', 'up'],
			['removed', '+3 (+10%)', 'up'],
			['updates', '+1,103 (+121%)', 'up'],
			['developers', '+191 (+26%)', 'up'],
			['new-developers', '+115 (+117%)', 'up'],
			['players-peak', '+25,772 (+11%)', 'up'],
			['players-average', '+66,368 (+62%)', 'up'],
		]);
	});

	it('marks a fall with a minus sign, not a hyphen', () => {
		const change = yearStatistics(numbers, { players_avg_end: { by: -61044, percent: -35 } })[7]?.change;

		expect(change).toEqual({ text: '\u221261,044 (\u221235%)', direction: 'down' });
		expect(change?.text).not.toContain('-');
	});

	it('shows the number alone without a percentage or with one of 0', () => {
		const statistics = yearStatistics(numbers, {
			new_developers: { by: 213, percent: null },
			players_peak: { by: 3, percent: 0 },
			removed: { by: -2, percent: 0 },
		});

		expect(statistics.find((statistic) => statistic.key === 'new-developers')?.change).toEqual({ text: '+213', direction: 'up' });
		expect(statistics.find((statistic) => statistic.key === 'players-peak')?.change).toEqual({ text: '+3', direction: 'up' });
		expect(statistics.find((statistic) => statistic.key === 'removed')?.change).toEqual({ text: '\u22122', direction: 'down' });
	});

	it('leaves a figure without an entry unchanged', () => {
		const statistics = yearStatistics(numbers, { released: { by: 144, percent: 98 } });

		expect(statistics.filter((statistic) => statistic.change !== null).map((statistic) => statistic.key)).toEqual(['released']);
	});
});
